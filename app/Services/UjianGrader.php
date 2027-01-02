<?php

namespace App\Services;

use App\Models\Ujian;
use App\Models\UjianAttempt;
use App\Models\UjianJawaban;
use App\Models\UjianSoal;
use App\Support\MatchText;
use Illuminate\Support\Facades\DB;

/**
 * Penilaian otomatis untuk tipe soal objektif (mcq/mcq_complex/true_false/match).
 * Esai TIDAK pernah dinilai di sini — selalu menunggu guru (lihat
 * UjianGradingController & selesaikanPenilaianEssai(), keduanya Fase 4).
 */
class UjianGrader
{
    /** @return array{is_benar: ?bool, skor: float} */
    public function scoreObjective(UjianSoal $soal, object $jawaban): array
    {
        return match ($soal->tipe) {
            'mcq', 'true_false' => $this->scoreSingleSelect($soal, $jawaban),
            'mcq_complex'        => $this->scoreMultiSelect($soal, $jawaban),
            'match'              => $this->scoreMatch($soal, $jawaban),
            default              => ['is_benar' => null, 'skor' => 0], // essay
        };
    }

    private function scoreSingleSelect(UjianSoal $soal, object $jawaban): array
    {
        $opsiBenar = $soal->opsi->firstWhere('is_benar', true);
        $dijawab = !empty($jawaban->id_opsi_dipilih);
        $benar = $opsiBenar && $jawaban->id_opsi_dipilih === $opsiBenar->uuid;

        $skor = 0;
        if ($benar) {
            $skor = $soal->poin;
        } elseif ($dijawab) {
            $poinSalah = $soal->meta['poin_salah'] ?? 0;
            $skor = $poinSalah != 0 ? (float) $poinSalah : 0;
        }

        return ['is_benar' => $benar, 'skor' => $skor];
    }

    /**
     * is_benar SELALU berarti "100% benar" (dipakai pembahasan & Excel Analisis), TAK
     * berubah walau skor_mode='proporsional' — yang berubah cuma skor_diperoleh.
     *
     * skor_mode='proporsional': "Poin" berarti poin PER OPSI BENAR (bukan total soal) —
     * perkalian langsung poin × jumlah opsi benar yg dipilih (tanpa hukuman opsi salah
     * yg ikut dipilih). skor_mode='all_or_nothing' (default): "Poin" adalah TOTAL soal
     * apa adanya (poinEfektif() mengembalikan poin mentah utk mode ini, TANPA dikali
     * jumlah opsi) — semua-atau-tidak-sama-sekali tak punya konsep "per item".
     */
    private function scoreMultiSelect(UjianSoal $soal, object $jawaban): array
    {
        $benarUuids = $soal->opsi->where('is_benar', true)->pluck('uuid')->sort()->values();
        $dipilih = collect($jawaban->opsi_dipilih_multi ?? [])->sort()->values();
        $benar = $benarUuids->all() === $dipilih->all();
        $dijawab = $dipilih->isNotEmpty();

        // Anti-spekulasi: jika siswa memilih seluruh opsi yang ada (N dari N opsi),
        // otomatis dianggap tidak sah dan skor 0 (mencegah trik memborong semua pilihan)
        $totalOpsi = $soal->opsi->count();
        if ($totalOpsi > 1 && $dipilih->count() >= $totalOpsi) {
            return ['is_benar' => false, 'skor' => 0];
        }

        if ($soal->skor_mode === 'proporsional' && $benarUuids->isNotEmpty()) {
            $benarDipilih = $benarUuids->intersect($dipilih)->count();
            $skor = round($soal->poin * $benarDipilih, 2);

            if (!$benar && $dijawab) {
                $skor += (float) ($soal->meta['poin_salah'] ?? 0);
            }

            return ['is_benar' => $benar, 'skor' => $skor];
        }

        // all_or_nothing (default): himpunan opsi terpilih harus PERSIS sama dgn opsi benar.
        $skor = 0;
        if ($benar) {
            $skor = $soal->poinEfektif();
        } elseif ($dijawab) {
            $poinSalah = $soal->meta['poin_salah'] ?? 0;
            $skor = $poinSalah != 0 ? (float) $poinSalah : 0;
        }
        return ['is_benar' => $benar, 'skor' => $skor];
    }

    /** Sama semantik poin dgn scoreMultiSelect() (lihat komentar di sana) — proporsional: poin PER PASANGAN; all_or_nothing: poin TOTAL apa adanya. */
    private function scoreMatch(UjianSoal $soal, object $jawaban): array
    {
        $pairs = collect($soal->meta['pairs'] ?? [])->map(fn($p) => [
            'left'  => $p['left'] ?? $p['kiri'] ?? '',
            'right' => $p['right'] ?? $p['kanan'] ?? '',
        ])->filter(fn($p) => $p['left'] !== '' || $p['right'] !== '')->values();

        $total = $pairs->count();
        if ($total === 0) {
            return ['is_benar' => false, 'skor' => 0];
        }

        $jawabanPasangan = $jawaban->jawaban_pasangan ?? [];
        $dijawab = !empty($jawabanPasangan);
        // Dicocokkan lewat teks TERNORMALISASI, bukan === (bug PAS019 01-12-2026): kunci jawaban
        // siswa = versi RichText::clean() yg dikirim ke browser, sedangkan meta.pairs di DB bisa
        // HTML Word mentah — lihat App\Support\MatchText.
        $petaJawaban = MatchText::petaJawaban($jawabanPasangan);
        $benarCount = 0;
        foreach ($pairs as $p) {
            if (MatchText::sama(MatchText::jawabanUntuk($petaJawaban, $p['left']), $p['right'])) {
                $benarCount++;
            }
        }
        $benar = $benarCount === $total;

        if ($soal->skor_mode === 'all_or_nothing') {
            $skor = 0;
            if ($benar) {
                $skor = $soal->poinEfektif();
            } elseif ($dijawab) {
                $poinSalah = $soal->meta['poin_salah'] ?? 0;
                $skor = $poinSalah != 0 ? (float) $poinSalah : 0;
            }
            return ['is_benar' => $benar, 'skor' => $skor];
        }

        // proporsional (default): poin = jumlah pasangan benar.
        $skor = round($soal->poin * $benarCount, 2);
        if (!$benar && $dijawab) {
            $skor += (float) ($soal->meta['poin_salah'] ?? 0);
        }

        return ['is_benar' => $benar, 'skor' => $skor];
    }

    /**
     * Nilai semua jawaban non-esai pada attempt, tandai butuh_penilaian_manual kalau
     * ada esai. Kalau TIDAK ada esai sama sekali, langsung final (status='dinilai')
     * dan transfer ke Nilai PTS/PAS/Sumatif otomatis lewat UjianNilaiTransfer.
     *
     * @param  bool  $terkunci  true HANYA bila pemanggil membaca $attempt dgn lockForUpdate() di
     *                          transaksi yg sama & baru memindahkannya dari in_progress (kumpul manual/
     *                          otomatis): tak ada yg bisa mengubah attempt/jawabannya, jadi total
     *                          dihitung dari data yg baru dinilai tanpa membaca ulang. Hitung massal &
     *                          nilai ulang tetap membaca ulang — guru bisa sedang menilai esai.
     */
    public function finalisasiObjektif(UjianAttempt $attempt, bool $terkunci = false): void
    {
        $ujian = $attempt->ujianKelas?->ujian;
        $soalById = $ujian?->getCachedSoalDanOpsi()?->keyBy('uuid')
            ?? UjianSoal::where('id_ujian', $attempt->ujianKelas->ujian->uuid)->with('opsi')->get()->keyBy('uuid');
        $jawabanList = UjianJawaban::where('id_attempt', $attempt->uuid)->get();

        $skorObjektif = 0;
        $updates = [];
        $now = now()->toDateTimeString();

        foreach ($jawabanList as $jawaban) {
            $soal = $soalById->get($jawaban->id_soal);
            if (!$soal || $soal->tipe === 'essay') {
                $skorObjektif += (float) $jawaban->skor_diperoleh; // essay: 0 sampai dinilai guru
                continue;
            }

            $hasil = $this->scoreObjective($soal, $jawaban);
            $jawaban->is_benar = $hasil['is_benar'];
            $jawaban->skor_diperoleh = $hasil['skor'];
            $skorObjektif += $hasil['skor'];

            $updates[] = [
                'uuid'           => $jawaban->uuid,
                'id_attempt'     => $attempt->uuid,
                'id_soal'        => $jawaban->id_soal,
                'is_benar'       => $hasil['is_benar'] ? 1 : 0,
                'skor_diperoleh' => $hasil['skor'],
                'updated_at'     => $now,
            ];
        }

        // Optimasi Performa: Simpan seluruh skor objektif dalam 1 bulk upsert alih-alih 50 UPDATE query terpisah
        if (!empty($updates)) {
            UjianJawaban::upsert(
                $updates,
                ['id_attempt', 'id_soal'],
                ['is_benar', 'skor_diperoleh', 'updated_at']
            );
        }

        $adaEsaiBelumDinilai = $this->adaEsaiBelumDinilai($soalById, $jawabanList);
        $update = ['skor_objektif' => $skorObjektif, 'butuh_penilaian_manual' => $adaEsaiBelumDinilai];

        if (!$adaEsaiBelumDinilai) {
            $attempt->update($update);
            if ($terkunci) {
                $this->finalisasi($attempt, $soalById, $jawabanList);
            } else {
                $this->finalisasi($attempt->fresh(), $soalById);
            }
            return;
        }

        $attempt->update($update);
    }

    /**
     * Hitung nilai massal untuk siswa yang berstatus 'submitted' pada satu kelas tertentu.
     * Dipanggil on-demand saat unduh analisis per kelas agar server tidak menghitung seluruh kelas lain.
     */
    public function finalisasiObjektifKelas(\App\Models\UjianKelas $ujianKelas): int
    {
        $attempts = UjianAttempt::where('id_ujian_kelas', $ujianKelas->uuid)
            ->where('status', UjianAttempt::STATUS_SUBMITTED)
            ->whereNull('skor_objektif')
            ->get();

        $count = 0;
        foreach ($attempts as $attempt) {
            $this->finalisasiObjektif($attempt);
            $count++;
        }

        return $count;
    }

    /**
     * Seperti finalisasiObjektifKelas(), tapi hanya SATU proses hitung per kelas-ujian pada satu
     * waktu (cache lock). Saat Mode Ujian aktif, nilai tak dihitung waktu siswa mengumpulkan —
     * ditunda ke sini — jadi dulu beberapa guru yg membuka/me-refresh halaman Hasil bersamaan
     * menjalankan hitungan berat yg SAMA berbarengan (CPU tinggi, server melambat, request
     * siswa ikut menumpuk). Laporan/permintaan FL 30-11-2026.
     *
     * @param  int  $tungguDetik  0 = jangan menunggu: kalau sedang dihitung proses lain,
     *                            langsung kembalikan null (pemanggil menampilkan data yg ada).
     * @return int|null jumlah attempt yg dinilai, atau null bila kelas ini sedang dihitung proses lain
     */
    public function finalisasiObjektifKelasTerkunci(\App\Models\UjianKelas $ujianKelas, int $tungguDetik = 0): ?int
    {
        // Kunci kedaluwarsa sendiri (300 dtk) bila proses pemegangnya mati di tengah jalan.
        $kunci = \Illuminate\Support\Facades\Cache::lock('ujian_finalisasi_kelas_' . $ujianKelas->uuid, 300);

        try {
            $dapat = $tungguDetik > 0 ? $kunci->block($tungguDetik) : $kunci->get();
        } catch (\Illuminate\Contracts\Cache\LockTimeoutException) {
            $dapat = false;
        }
        if (! $dapat) {
            return null;
        }

        try {
            return $this->finalisasiObjektifKelas($ujianKelas);
        } finally {
            $kunci->release();
        }
    }

    /**
     * Hitung nilai massal untuk semua siswa yang berstatus 'submitted' pada ujian ini.
     * TAK lagi dipakai halaman Hasil (sejak 30-11-2026 hanya kelas yg dibuka yg dihitung, lewat
     * finalisasiObjektifKelasTerkunci) — dipertahankan utk pemakaian manual/command.
     */
    public function finalisasiObjektifSemua(Ujian $ujian): int
    {
        $idUjianKelas = $ujian->kelas()->pluck('uuid');
        $attempts = UjianAttempt::whereIn('id_ujian_kelas', $idUjianKelas)
            ->where('status', UjianAttempt::STATUS_SUBMITTED)
            ->whereNull('skor_objektif')
            ->get();

        $count = 0;
        foreach ($attempts as $attempt) {
            $this->finalisasiObjektif($attempt);
            $count++;
        }

        return $count;
    }

    /**
     * Dipanggil guru setelah menilai (salah satu) jawaban esai. Kalau itu ternyata
     * esai TERAKHIR yg tersisa (semua soal esai sudah terjawab & dinilai), attempt
     * difinalisasi penuh dan nilai ditransfer otomatis. Kalau masih ada esai lain yg
     * belum dinilai, attempt tetap 'submitted' menunggu sisanya.
     */
    public function selesaikanPenilaianEssai(UjianAttempt $attempt): void
    {
        DB::transaction(function () use ($attempt) {
            $locked = UjianAttempt::where('uuid', $attempt->uuid)->lockForUpdate()->first();
            if (!$locked || $locked->status !== UjianAttempt::STATUS_SUBMITTED) {
                return;
            }

            $soalById = UjianSoal::where('id_ujian', $locked->ujianKelas->ujian->uuid)->get()->keyBy('uuid');
            $jawabanList = UjianJawaban::where('id_attempt', $locked->uuid)->get();

            if ($this->adaEsaiBelumDinilai($soalById, $jawabanList)) {
                return;
            }

            $this->finalisasi($locked, $soalById, $jawabanList);
        });
    }

    /**
     * Fallback sinkron kalau attempt lewat batas_waktu_pada — dipakai baik oleh
     * siswa sendiri (fallback saat render/poll, lihat UjianSiswaController) maupun
     * command sapuan `ujian:auto-submit` (Fase 4). selesai_pada dipatok ke
     * batas_waktu_pada (bukan now()) demi keadilan skor waktu.
     */
    public function autoSubmitKarenaWaktuHabis(UjianAttempt $attempt): void
    {
        DB::transaction(function () use ($attempt) {
            $locked = UjianAttempt::where('uuid', $attempt->uuid)->lockForUpdate()->first();
            if (!$locked || $locked->status !== UjianAttempt::STATUS_IN_PROGRESS) {
                return;
            }
            $locked->update([
                'status'       => UjianAttempt::STATUS_SUBMITTED,
                'selesai_pada' => $locked->batas_waktu_pada ?? now(),
                'auto_submit'  => true,
            ]);
            $this->finalisasiObjektif($locked, terkunci: true);
        });
    }

    private function adaEsaiBelumDinilai($soalById, $jawabanList): bool
    {
        $soalEssai = $soalById->where('tipe', 'essay');
        if ($soalEssai->isEmpty()) {
            return false;
        }

        $jawabanEssaiBySoal = $jawabanList->filter(fn ($j) => $soalById->get($j->id_soal)?->tipe === 'essay')->keyBy('id_soal');

        foreach ($soalEssai as $soal) {
            $jawaban = $jawabanEssaiBySoal->get($soal->uuid);
            if (!$jawaban || !$jawaban->dinilai_manual) {
                return true; // belum dijawab sama sekali, ATAU sudah dijawab tapi belum dinilai guru
            }
        }

        return false;
    }

    /**
     * Normalisasi skor mentah ke skala final sesuai setting per-mapel (Pelajaran::
     * mode_skor_ujian): 'rata_rata' (default) menormalisasi ke skala 0-100 (skor ÷
     * totalPoin × 100); 'jumlah' memakai total poin apa adanya (bisa >100 kalau total
     * poin soal ujian ini >100). Dipakai baik utk skor FINAL (finalisasi(), semua soal
     * termasuk esai) maupun skor SEMENTARA (UjianAttempt::skorSementara(), esai msh 0)
     * — skala HARUS sama persis di keduanya, supaya angkanya "naik" begitu esai selesai
     * dinilai, bukan lompat skala.
     */
    public static function normalisasiSkor(float $skorMentah, int $totalPoin, string $modeSkor): float
    {
        return in_array($modeSkor, ['jumlah', 'akumulasi'], true)
            ? round($skorMentah, 2)
            : ($totalPoin > 0 ? round($skorMentah / $totalPoin * 100, 2) : 0);
    }

    /**
     * Mode skor efektif ujian: mode_skor ujian, KECUALI 'rata_rata' (bawaan) yg ditimpa
     * setting per-mapel Pelajaran::mode_skor_ujian bila ada. Dipisah dari finalisasi() (isi
     * sama persis) supaya command ujian:regrade-match memakai aturan yg IDENTIK.
     */
    public static function modeSkorUjian(Ujian $ujian): string
    {
        $modeSkor = $ujian->mode_skor ?? 'rata_rata';
        if ($modeSkor === 'rata_rata' && ($pelajaranMode = $ujian->pelajaran?->mode_skor_ujian)) {
            $modeSkor = $pelajaranMode;
        }

        return $modeSkor;
    }

    /** Hitung total_skor final, tutup attempt, transfer nilai otomatis. */
    private function finalisasi(UjianAttempt $attempt, $soalById = null, $jawabanList = null): void
    {
        $soalById ??= UjianSoal::where('id_ujian', $attempt->ujianKelas->ujian->uuid)->get()->keyBy('uuid');
        $jawabanList ??= UjianJawaban::where('id_attempt', $attempt->uuid)->get();

        $skorTotal = $jawabanList->sum(fn ($j) => (float) $j->skor_diperoleh);
        $totalPoin = (int) $soalById->sum(fn (UjianSoal $s) => $s->poinEfektif());
        $modeSkor = self::modeSkorUjian($attempt->ujianKelas->ujian);

        $totalSkorFinal = self::normalisasiSkor($skorTotal, $totalPoin, $modeSkor);

        $attempt->update([
            'total_skor'             => $totalSkorFinal,
            'status'                 => UjianAttempt::STATUS_DINILAI,
            'butuh_penilaian_manual' => false,
        ]);

        // app(UjianNilaiTransfer::class)->transfer($attempt->fresh()); // Dinonaktifkan: Menggunakan tombol Transfer Semua secara massal
    }
}




