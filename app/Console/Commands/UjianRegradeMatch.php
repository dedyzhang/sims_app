<?php

namespace App\Console\Commands;

use App\Models\Siswa;
use App\Models\Ujian;
use App\Models\UjianAttempt;
use App\Models\UjianJawaban;
use App\Models\UjianKelas;
use App\Models\UjianSoal;
use App\Services\UjianGrader;
use App\Support\MatchText;
use App\Support\RichText;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Nilai ulang soal MENCOCOKKAN (tipe 'match') yg terlanjur bernilai 0 krn bug PAS019
 * (FL 01-12-2026): kunci jawaban siswa = teks pasangan versi RichText::clean(), sedangkan
 * penilai lama membandingkan === dgn HTML Word mentah di DB. UjianGrader::scoreMatch kini
 * memakai teks ternormalisasi (App\Support\MatchText); command ini menerapkannya ke jawaban
 * yg SUDAH dinilai.
 *
 * - BAWAAN = SIMULASI: tabel nilai lama vs baru, tanpa mengubah apa pun. Menulis HANYA dgn
 *   --jalankan (+ konfirmasi); --dry-run selalu menang.
 * - Hanya baris ujian_jawaban soal match (skor_diperoleh, is_benar) + skor_objektif/total_skor
 *   attempt yg berubah. Soal tipe lain TIDAK disentuh.
 * - total_skor dihitung ulang lewat UjianGrader::normalisasiSkor + mode skor yg sama dgn
 *   penilaian biasa (UjianGrader::modeSkorUjian). Attempt yg total tersimpannya TAK SAMA dgn
 *   hitung ulang (tanda ada perubahan lain di luar soal match) DILEWATI & dilaporkan.
 * - Nilai TIDAK ditransfer otomatis — tetap lewat tombol "Transfer Semua".
 * - Satu DB transaction + cek data tak berubah selama proses; idempoten (aman diulang).
 * - Query tetap per potongan 300 attempt (bukan per siswa).
 */
class UjianRegradeMatch extends Command
{
    protected $signature = 'ujian:regrade-match
        {ujian : UUID ujian}
        {--dry-run : Simulasi saja (bawaan) — tampilkan nilai lama vs baru tanpa mengubah data}
        {--jalankan : Simpan perubahan nilai ke database (tetap ditanya konfirmasi)}';

    protected $description = 'Nilai ulang soal MENCOCOKKAN yang terlanjur bernilai 0 karena teks pasangan tidak cocok (hanya soal tipe match)';

    private const UKURAN_POTONGAN = 300;
    private const TOLERANSI_TOTAL = 0.01;

    public function handle(UjianGrader $grader): int
    {
        $ujian = Ujian::with('pelajaran')->find($this->argument('ujian'));
        if (! $ujian) {
            $this->error('Ujian tidak ditemukan: ' . $this->argument('ujian'));

            return self::FAILURE;
        }
        $simpan = $this->option('jalankan') && ! $this->option('dry-run');

        $soalList = UjianSoal::where('id_ujian', $ujian->uuid)->with('opsi')->get();
        $soalMatch = $soalList->where('tipe', 'match')->keyBy('uuid');
        $this->info("Ujian: {$ujian->judul}");
        if ($soalMatch->isEmpty()) {
            $this->info('Ujian ini tidak punya soal mencocokkan — tidak ada yang perlu dinilai ulang.');

            return self::SUCCESS;
        }

        $totalPoin = (int) $soalList->sum(fn (UjianSoal $s) => $s->poinEfektif());
        $modeSkor = UjianGrader::modeSkorUjian($ujian);
        // Peta teks ternormalisasi per soal — dihitung SEKALI, utk laporan pasangan tak dikenal.
        $kiriDikenal = $soalMatch->map(fn (UjianSoal $s) => $this->setTernormalisasi($s, 'left'));
        $kananDikenal = $soalMatch->map(fn (UjianSoal $s) => $this->setTernormalisasi($s, 'right'));

        $ujianKelas = UjianKelas::where('id_ujian', $ujian->uuid)->with('kelas')->get()->keyBy('uuid');
        $attempts = UjianAttempt::whereIn('id_ujian_kelas', $ujianKelas->keys())
            ->where('status', '!=', UjianAttempt::STATUS_DIBATALKAN)
            ->get(['uuid', 'id_ujian_kelas', 'id_siswa', 'status', 'skor_objektif', 'total_skor']);

        // Belum pernah dinilai (Mode Ujian) / masih mengerjakan → dilewati: nanti dinilai dgn aturan baru.
        $diperiksa = $attempts->filter(fn (UjianAttempt $a) => $a->status === UjianAttempt::STATUS_DINILAI
            || ($a->status === UjianAttempt::STATUS_SUBMITTED && $a->skor_objektif !== null))->values();
        $belumDinilai = $attempts->where('status', UjianAttempt::STATUS_SUBMITTED)->whereNull('skor_objektif')->count();
        $mengerjakan = $attempts->where('status', UjianAttempt::STATUS_IN_PROGRESS)->count();

        $namaSiswa = Siswa::whereIn('id_login', UjianAttempt::select('id_siswa')->whereIn('id_ujian_kelas', $ujianKelas->keys()))
            ->pluck('nama', 'id_login');
        $labelKelas = fn (UjianAttempt $a) => ($k = $ujianKelas->get($a->id_ujian_kelas)?->kelas) ? $k->tingkat . $k->kelas : '-';

        $perubahan = [];
        $janggal = [];
        $takCocok = [];
        $now = now()->toDateTimeString();

        foreach ($diperiksa->chunk(self::UKURAN_POTONGAN) as $potongan) {
            $idAttempt = $potongan->pluck('uuid');
            $jawabanMatch = UjianJawaban::whereIn('id_attempt', $idAttempt)->whereIn('id_soal', $soalMatch->keys())
                ->get(['uuid', 'id_attempt', 'id_soal', 'jawaban_pasangan', 'is_benar', 'skor_diperoleh'])
                ->groupBy('id_attempt');
            $jumlahSkor = UjianJawaban::whereIn('id_attempt', $idAttempt)->groupBy('id_attempt')
                ->selectRaw('id_attempt, SUM(skor_diperoleh) AS jumlah')->pluck('jumlah', 'id_attempt');

            foreach ($potongan as $attempt) {
                $lamaMatch = 0.0;
                $baruMatch = 0.0;
                $baris = [];
                foreach ($jawabanMatch->get($attempt->uuid, collect()) as $jawaban) {
                    $soal = $soalMatch->get($jawaban->id_soal);
                    $hasil = $grader->scoreObjective($soal, $jawaban);
                    $lama = (float) $jawaban->skor_diperoleh;
                    $baru = (float) $hasil['skor'];
                    $lamaMatch += $lama;
                    $baruMatch += $baru;
                    if (abs($lama - $baru) > 0.004 || (bool) $jawaban->is_benar !== (bool) $hasil['is_benar']) {
                        $baris[] = [
                            'uuid' => $jawaban->uuid, 'id_attempt' => $attempt->uuid, 'id_soal' => $jawaban->id_soal,
                            'is_benar' => $hasil['is_benar'] ? 1 : 0, 'skor_diperoleh' => $baru, 'updated_at' => $now,
                        ];
                    }
                    $this->catatTakCocok($takCocok, $soal, $jawaban, $kiriDikenal[$soal->uuid], $kananDikenal[$soal->uuid]);
                }
                if ($baris === []) {
                    continue; // sudah benar — idempoten
                }

                $jumlahLama = (float) ($jumlahSkor[$attempt->uuid] ?? 0);
                $jumlahBaru = $jumlahLama - $lamaMatch + $baruMatch;
                $totalLama = $attempt->total_skor === null ? null : (float) $attempt->total_skor;
                $totalBaru = null;
                if ($attempt->status === UjianAttempt::STATUS_DINILAI) {
                    $hitungUlangLama = UjianGrader::normalisasiSkor($jumlahLama, $totalPoin, $modeSkor);
                    if ($totalLama === null || abs($hitungUlangLama - $totalLama) > self::TOLERANSI_TOTAL) {
                        $janggal[] = [$namaSiswa[$attempt->id_siswa] ?? '(tanpa nama)', $labelKelas($attempt), $this->angka($totalLama), $this->angka($hitungUlangLama)];
                        continue;
                    }
                    $totalBaru = UjianGrader::normalisasiSkor($jumlahBaru, $totalPoin, $modeSkor);
                }

                $perubahan[] = [
                    'attempt'          => $attempt,
                    'baris'            => $baris,
                    'skor_objektif'    => $attempt->skor_objektif === null ? null : round((float) $attempt->skor_objektif - $lamaMatch + $baruMatch, 2),
                    'total_skor'       => $totalBaru,
                    'tampil'           => [
                        $namaSiswa[$attempt->id_siswa] ?? '(tanpa nama)', $labelKelas($attempt),
                        $attempt->status === UjianAttempt::STATUS_DINILAI ? 'dinilai' : 'menunggu esai',
                        $this->angka($lamaMatch), $this->angka($baruMatch),
                        $this->angka($totalLama), $totalBaru === null ? '(menunggu esai)' : $this->angka($totalBaru),
                    ],
                ];
            }
        }

        $this->laporkan($perubahan, $janggal, $takCocok, $soalMatch, $diperiksa->count(), $belumDinilai, $mengerjakan, $totalPoin, $modeSkor);

        if ($perubahan === []) {
            $this->info('Tidak ada nilai yang perlu diubah.');

            return self::SUCCESS;
        }
        if (! $simpan) {
            $this->warn('SIMULASI (dry-run) — tidak ada data yang diubah.');
            $this->line("Untuk menyimpan: php artisan ujian:regrade-match {$ujian->uuid} --jalankan");

            return self::SUCCESS;
        }
        if (! $this->confirm('Simpan perubahan nilai untuk ' . count($perubahan) . ' siswa?', false)) {
            $this->warn('Dibatalkan — tidak ada data yang diubah.');

            return self::FAILURE;
        }

        try {
            $this->simpan($perubahan, $now);
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info('Selesai — nilai ' . count($perubahan) . ' siswa diperbarui.');
        $this->warn('Nilai di Nilai PTS/PAS/rapor BELUM berubah: buka Hasil Ujian lalu tekan "Transfer Semua" agar nilai baru masuk.');

        return self::SUCCESS;
    }

    /** @param array<int,array> $perubahan */
    private function simpan(array $perubahan, string $now): void
    {
        DB::transaction(function () use ($perubahan, $now) {
            $semua = collect($perubahan);

            // Data yg dihitung tadi tak boleh berubah di tengah jalan (mis. guru sedang menilai esai).
            foreach ($semua->chunk(self::UKURAN_POTONGAN) as $potongan) {
                $kini = UjianAttempt::whereIn('uuid', $potongan->pluck('attempt.uuid'))->lockForUpdate()
                    ->get(['uuid', 'status', 'skor_objektif', 'total_skor'])->keyBy('uuid');
                foreach ($potongan as $p) {
                    $a = $p['attempt'];
                    $k = $kini->get($a->uuid);
                    if (! $k || $k->status !== $a->status || (string) $k->skor_objektif !== (string) $a->skor_objektif || (string) $k->total_skor !== (string) $a->total_skor) {
                        throw new RuntimeException('Data nilai berubah saat proses berjalan (mis. guru sedang menilai). Tidak ada yang disimpan — jalankan ulang perintah ini.');
                    }
                }
            }

            foreach ($semua->flatMap(fn ($p) => $p['baris'])->chunk(self::UKURAN_POTONGAN) as $baris) {
                UjianJawaban::upsert($baris->values()->all(), ['id_attempt', 'id_soal'], ['is_benar', 'skor_diperoleh', 'updated_at']);
            }

            // Satu UPDATE ... CASE per potongan (bukan 1 UPDATE per siswa).
            foreach ($semua->chunk(self::UKURAN_POTONGAN) as $potongan) {
                $kasusObjektif = '';
                $kasusTotal = '';
                $ikatObjektif = [];
                $ikatTotal = [];
                $uuid = [];
                foreach ($potongan as $p) {
                    $uuid[] = $p['attempt']->uuid;
                    $kasusObjektif .= ' WHEN ? THEN ?';
                    array_push($ikatObjektif, $p['attempt']->uuid, $p['skor_objektif']);
                    if ($p['total_skor'] !== null) {
                        $kasusTotal .= ' WHEN ? THEN ?';
                        array_push($ikatTotal, $p['attempt']->uuid, $p['total_skor']);
                    }
                }
                $sql = "UPDATE ujian_attempts SET skor_objektif = CASE uuid{$kasusObjektif} ELSE skor_objektif END"
                    . ($kasusTotal !== '' ? ", total_skor = CASE uuid{$kasusTotal} ELSE total_skor END" : '')
                    . ', updated_at = ? WHERE uuid IN (' . implode(', ', array_fill(0, count($uuid), '?')) . ')';
                DB::update($sql, [...$ikatObjektif, ...$ikatTotal, $now, ...$uuid]);
            }
        });
    }

    private function laporkan(array $perubahan, array $janggal, array $takCocok, Collection $soalMatch, int $diperiksa, int $belumDinilai, int $mengerjakan, int $totalPoin, string $modeSkor): void
    {
        $this->line("Soal mencocokkan: {$soalMatch->count()} · total poin ujian: {$totalPoin} · mode skor: {$modeSkor}");

        if ($perubahan !== []) {
            $this->newLine();
            $this->info('Nilai yang akan berubah:');
            $this->table(['Siswa', 'Kelas', 'Status', 'Skor match lama', 'Skor match baru', 'Total lama', 'Total baru'], array_column($perubahan, 'tampil'));
        }

        if ($janggal !== []) {
            $this->newLine();
            $this->warn('DILEWATI — total tersimpan tidak sama dengan hitung ulang (ada perubahan lain di luar soal mencocokkan). Cek manual:');
            $this->table(['Siswa', 'Kelas', 'Total tersimpan', 'Hitung ulang (sebelum perbaikan)'], $janggal);
        }

        if ($takCocok !== []) {
            $this->newLine();
            $this->warn('Pasangan di jawaban siswa yang TETAP tidak cocok dengan soal setelah normalisasi (teks soal kemungkinan diubah) — cek manual:');
            $urutan = $soalMatch->map(fn (UjianSoal $s) => $s->urutan);
            $this->table(['Soal no.', 'Sisi', 'Teks di jawaban siswa', 'Jumlah siswa'], collect($takCocok)
                ->sortBy(fn ($t) => [$urutan[$t['soal']] ?? 0, $t['sisi']])
                ->map(fn ($t) => [$urutan[$t['soal']] ?? '?', $t['sisi'], $t['teks'], count($t['attempt'])])
                ->values()->all());
        }

        $this->newLine();
        $this->line('Ringkasan: ' . $diperiksa . ' siswa diperiksa · ' . count($perubahan) . ' perlu diubah · '
            . count($janggal) . ' dilewati (total janggal) · ' . $belumDinilai . ' belum dinilai (akan dinilai otomatis dengan aturan baru) · '
            . $mengerjakan . ' masih mengerjakan.');
    }

    /** @return array<string,true> */
    private function setTernormalisasi(UjianSoal $soal, string $sisi): array
    {
        $alias = $sisi === 'left' ? 'kiri' : 'kanan';
        $set = [];
        foreach ($soal->meta['pairs'] ?? [] as $p) {
            $set[MatchText::normalize($p[$sisi] ?? $p[$alias] ?? '')] = true;
        }

        return $set;
    }

    private function catatTakCocok(array &$takCocok, UjianSoal $soal, UjianJawaban $jawaban, array $kiriDikenal, array $kananDikenal): void
    {
        foreach ((array) ($jawaban->jawaban_pasangan ?? []) as $kiri => $kanan) {
            foreach ([['kiri', (string) $kiri, $kiriDikenal], ['kanan', is_scalar($kanan) ? (string) $kanan : '', $kananDikenal]] as [$sisi, $teks, $dikenal]) {
                $normal = MatchText::normalize($teks);
                if ($normal === '' || isset($dikenal[$normal])) {
                    continue;
                }
                $kunci = $soal->uuid . '|' . $sisi . '|' . $normal;
                $takCocok[$kunci] ??= ['soal' => $soal->uuid, 'sisi' => $sisi, 'teks' => Str::limit(RichText::toPlainText($teks), 80), 'attempt' => []];
                $takCocok[$kunci]['attempt'][$jawaban->id_attempt] = true;
            }
        }
    }

    private function angka(?float $nilai): string
    {
        return $nilai === null ? '-' : rtrim(rtrim(number_format($nilai, 2, '.', ''), '0'), '.');
    }
}
