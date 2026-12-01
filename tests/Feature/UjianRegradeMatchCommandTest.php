<?php

namespace Tests\Feature;

use App\Models\Kelas;
use App\Models\Pelajaran;
use App\Models\Siswa;
use App\Models\Ujian;
use App\Models\UjianAttempt;
use App\Models\UjianJawaban;
use App\Models\UjianKelas;
use App\Models\UjianSoal;
use App\Models\UjianSoalOpsi;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * `ujian:regrade-match` — nilai ulang HANYA soal mencocokkan yg terlanjur dinilai 0 krn bug
 * pencocokan teks (PAS019, 01-12-2026). Default SIMULASI; menulis hanya dgn --jalankan.
 * Total poin ujian ini: mcq 10 (all_or_nothing) + match proporsional 2 × 3 pasangan = 16.
 * Semua data DUMMY.
 */
class UjianRegradeMatchCommandTest extends TestCase
{
    use RefreshDatabase;

    private const KIRI_WORD = [
        '<p class="MsoNormal" style="margin-bottom: .0001pt;"><span lang="IN">Bonus demografi disebut juga<o:p></o:p></span></p>',
        '<p class="MsoNormal"><span lang="IN">Agama Islam dibawa oleh<span style="mso-spacerun: yes;">&nbsp;</span>orang Persia</span></p>',
        '<p class="MsoNormal">Pusat&nbsp;perdagangan</p>',
    ];
    private const KANAN_WORD = ['<p class="MsoNormal">Jendela peluang</p>', '<p class="MsoNormal">Gujarat</p>', '<p class="MsoNormal">Malaka</p>'];
    private const KIRI_SISWA = ['<p>Bonus demografi disebut juga</p>', '<p>Agama Islam dibawa olehorang Persia</p>', '<p>Pusat perdagangan</p>'];
    private const KANAN_SISWA = ['<p>Jendela peluang</p>', '<p>Gujarat</p>', '<p>Malaka</p>'];

    private Ujian $ujian;
    private UjianKelas $ujianKelas;
    private UjianSoal $soalMcq;
    private UjianSoal $soalMatch;
    private string $opsiBenar;
    private Kelas $kelas;

    protected function setUp(): void
    {
        parent::setUp();
        $admin = User::create(['username' => 'admin_regrade', 'password' => Hash::make('rahasia123'), 'access' => 'admin']);
        $this->kelas = Kelas::create(['tingkat' => 8, 'kelas' => 'Y']);
        $this->ujian = Ujian::create([
            'id_pelajaran' => Pelajaran::create(['nama' => 'IPS Regrade', 'kkm' => 75])->uuid,
            'created_by' => $admin->uuid, 'judul' => 'PAS Dummy Regrade', 'jenis' => 'pas',
            'target_nilai' => 'pas', 'durasi_menit' => 60, 'status' => 'published',
        ]);
        $this->ujianKelas = UjianKelas::create(['id_ujian' => $this->ujian->uuid, 'id_kelas' => $this->kelas->uuid, 'token_masuk' => 'RGD001']);

        $this->soalMcq = UjianSoal::create(['id_ujian' => $this->ujian->uuid, 'tipe' => 'mcq', 'teks_soal' => 'Ibu kota?', 'poin' => 10, 'urutan' => 1]);
        $this->opsiBenar = UjianSoalOpsi::create(['id_soal' => $this->soalMcq->uuid, 'teks_opsi' => 'Jakarta', 'is_benar' => true, 'urutan' => 1])->uuid;
        UjianSoalOpsi::create(['id_soal' => $this->soalMcq->uuid, 'teks_opsi' => 'Bandung', 'is_benar' => false, 'urutan' => 2]);

        $pairs = [];
        foreach (self::KIRI_WORD as $i => $kiri) {
            $pairs[] = ['left' => $kiri, 'right' => self::KANAN_WORD[$i]];
        }
        $this->soalMatch = UjianSoal::create([
            'id_ujian' => $this->ujian->uuid, 'tipe' => 'match', 'teks_soal' => 'Pasangkan!', 'poin' => 2,
            'urutan' => 2, 'meta' => ['pairs' => $pairs], 'skor_mode' => 'proporsional',
        ]);
    }

    /**
     * Buat attempt + jawaban dgn nilai TERSIMPAN spt hasil bug (match selalu 0).
     * @param array<string,string>|null $pasangan
     */
    private function attempt(string $nama, string $status, ?float $skorObjektif, ?float $totalSkor, bool $mcqBenar, ?array $pasangan): UjianAttempt
    {
        $user = User::create(['username' => 'rg_' . strtolower(str_replace(' ', '_', $nama)), 'password' => Hash::make('rahasia123'), 'access' => 'siswa']);
        Siswa::create(['id_login' => $user->uuid, 'id_kelas' => $this->kelas->uuid, 'nama' => $nama, 'nis' => (string) random_int(10000, 99999), 'jk' => 'P', 'face_descriptor' => [0.1, 0.2]]);
        $attempt = UjianAttempt::create([
            'id_ujian_kelas' => $this->ujianKelas->uuid, 'id_siswa' => $user->uuid, 'urutan_soal' => [], 'urutan_opsi' => [],
            'status' => $status, 'skor_objektif' => $skorObjektif, 'total_skor' => $totalSkor,
        ]);
        UjianJawaban::create(['id_attempt' => $attempt->uuid, 'id_soal' => $this->soalMcq->uuid, 'id_opsi_dipilih' => $mcqBenar ? $this->opsiBenar : null, 'is_benar' => $mcqBenar, 'skor_diperoleh' => $mcqBenar ? 10 : 0]);
        if ($pasangan !== null) {
            UjianJawaban::create(['id_attempt' => $attempt->uuid, 'id_soal' => $this->soalMatch->uuid, 'jawaban_pasangan' => $pasangan, 'is_benar' => false, 'skor_diperoleh' => 0]);
        }

        return $attempt;
    }

    private function jawabanSiswa(array $ganti = []): array
    {
        $j = [];
        foreach (self::KIRI_SISWA as $i => $kiri) {
            $j[$ganti['kiri'][$i] ?? $kiri] = $ganti['kanan'][$i] ?? self::KANAN_SISWA[$i];
        }

        return $j;
    }

    /** Snapshot nilai yg relevan — utk membuktikan simulasi/eksekusi ulang tak mengubah apa pun. */
    private function snapshot(): array
    {
        return [
            DB::table('ujian_attempts')->orderBy('uuid')->get(['uuid', 'status', 'skor_objektif', 'total_skor'])->map(fn ($r) => (array) $r)->all(),
            DB::table('ujian_jawaban')->orderBy('uuid')->get(['uuid', 'is_benar', 'skor_diperoleh', 'jawaban_pasangan'])->map(fn ($r) => (array) $r)->all(),
        ];
    }

    /** @return array<string,UjianAttempt> */
    private function skenario(): array
    {
        return [
            // Semua benar, tersimpan 0 → match 6, total (10+6)/16 = 100.
            'benar'     => $this->attempt('Siswa Benar Semua', UjianAttempt::STATUS_DINILAI, 10, 62.5, true, $this->jawabanSiswa()),
            // Gujarat/Malaka tertukar → match 2 (cuma pasangan 1), total 2/16 = 12,5.
            'sebagian'  => $this->attempt('Siswa Sebagian', UjianAttempt::STATUS_DINILAI, 0, 0, false, $this->jawabanSiswa(['kanan' => [1 => '<p>Malaka</p>', 2 => '<p>Gujarat</p>']])),
            // Teks kiri versi lama BERBEDA (bukan cuma spasi/HTML) → pasangan itu tak bisa dicocokkan, dilaporkan.
            'teksBeda'  => $this->attempt('Siswa Teks Lama', UjianAttempt::STATUS_DINILAI, 10, 62.5, true, $this->jawabanSiswa(['kiri' => [0 => '<p>Istilah lain bonus demografi</p>']])),
            // Esai belum dinilai (submitted, skor_objektif sudah ada) → skor_objektif ikut naik, total tetap kosong.
            'menunggu'  => $this->attempt('Siswa Menunggu Esai', UjianAttempt::STATUS_SUBMITTED, 10, null, true, $this->jawabanSiswa()),
            // Belum pernah dinilai (Mode Ujian) → DILEWATI, nanti dinilai otomatis dgn aturan baru.
            'belum'     => $this->attempt('Siswa Belum Dinilai', UjianAttempt::STATUS_SUBMITTED, null, null, true, $this->jawabanSiswa()),
            'mengerjakan' => $this->attempt('Siswa Masih Mengerjakan', UjianAttempt::STATUS_IN_PROGRESS, null, null, true, $this->jawabanSiswa()),
            // Total tersimpan tak sama dgn hitung ulang (ada perubahan lain di luar match) → DILEWATI & ditandai.
            'tidakKonsisten' => $this->attempt('Siswa Total Janggal', UjianAttempt::STATUS_DINILAI, 10, 99, true, $this->jawabanSiswa()),
        ];
    }

    public function test_default_simulasi_menampilkan_lama_vs_baru_tanpa_mengubah_db(): void
    {
        $this->skenario();
        $sebelum = $this->snapshot();

        $this->artisan('ujian:regrade-match', ['ujian' => $this->ujian->uuid])
            ->expectsOutputToContain('SIMULASI')
            // Tiap teks harapan unik per baris tabel (satu baris output hanya memenuhi satu harapan).
            ->expectsOutputToContain('Siswa Benar Semua')
            ->expectsOutputToContain('87.5')   // Siswa Teks Lama: 62,5 → 87,5
            ->expectsOutputToContain('12.5')   // Siswa Sebagian: 0 → 12,5
            ->expectsOutputToContain('Istilah lain bonus demografi')   // laporan pasangan tetap tak cocok
            ->expectsOutputToContain('Siswa Total Janggal')
            ->doesntExpectOutputToContain('Siswa Belum Dinilai')
            ->assertExitCode(0);

        $this->assertSame($sebelum, $this->snapshot(), 'Simulasi TIDAK boleh mengubah database.');
    }

    public function test_flag_dry_run_menang_atas_jalankan(): void
    {
        $this->skenario();
        $sebelum = $this->snapshot();

        $this->artisan('ujian:regrade-match', ['ujian' => $this->ujian->uuid, '--dry-run' => true, '--jalankan' => true])
            ->expectsOutputToContain('SIMULASI')
            ->assertExitCode(0);

        $this->assertSame($sebelum, $this->snapshot());
    }

    public function test_jalankan_memperbarui_hanya_soal_match_dan_idempoten(): void
    {
        $a = $this->skenario();

        $this->artisan('ujian:regrade-match', ['ujian' => $this->ujian->uuid, '--jalankan' => true])
            ->expectsConfirmation('Simpan perubahan nilai untuk 4 siswa?', 'yes')
            ->expectsOutputToContain('Transfer Semua')
            ->assertExitCode(0);

        $jawabanMatch = fn (string $k) => UjianJawaban::where('id_attempt', $a[$k]->uuid)->where('id_soal', $this->soalMatch->uuid)->first();
        $jawabanMcq = fn (string $k) => UjianJawaban::where('id_attempt', $a[$k]->uuid)->where('id_soal', $this->soalMcq->uuid)->first();

        $this->assertEquals(6, $jawabanMatch('benar')->skor_diperoleh);
        $this->assertTrue((bool) $jawabanMatch('benar')->is_benar);
        $this->assertEquals(100, $a['benar']->fresh()->total_skor);
        $this->assertEquals(16, $a['benar']->fresh()->skor_objektif);

        $this->assertEquals(2, $jawabanMatch('sebagian')->skor_diperoleh);
        $this->assertFalse((bool) $jawabanMatch('sebagian')->is_benar);
        $this->assertEquals(12.5, $a['sebagian']->fresh()->total_skor);

        $this->assertEquals(4, $jawabanMatch('teksBeda')->skor_diperoleh, '2 pasangan yg masih cocok tetap dihitung.');
        $this->assertEquals(87.5, $a['teksBeda']->fresh()->total_skor);

        $this->assertEquals(16, $a['menunggu']->fresh()->skor_objektif);
        $this->assertNull($a['menunggu']->fresh()->total_skor);
        $this->assertSame(UjianAttempt::STATUS_SUBMITTED, $a['menunggu']->fresh()->status);

        // Dilewati: tak disentuh sama sekali.
        $this->assertEquals(0, $jawabanMatch('belum')->skor_diperoleh);
        $this->assertNull($a['belum']->fresh()->skor_objektif);
        $this->assertEquals(0, $jawabanMatch('mengerjakan')->skor_diperoleh);
        $this->assertEquals(0, $jawabanMatch('tidakKonsisten')->skor_diperoleh);
        $this->assertEquals(99, $a['tidakKonsisten']->fresh()->total_skor);

        // Soal NON-match tak pernah diubah.
        $this->assertEquals(10, $jawabanMcq('benar')->skor_diperoleh);
        $this->assertEquals(0, $jawabanMcq('sebagian')->skor_diperoleh);

        // Dijalankan ulang → tak ada lagi yg berubah (idempoten), tanpa pertanyaan konfirmasi.
        $sesudah = $this->snapshot();
        $this->artisan('ujian:regrade-match', ['ujian' => $this->ujian->uuid, '--jalankan' => true])
            ->expectsOutputToContain('Tidak ada nilai yang perlu diubah')
            ->assertExitCode(0);
        $this->assertSame($sesudah, $this->snapshot());
    }

    public function test_batal_konfirmasi_tidak_mengubah_db(): void
    {
        $this->skenario();
        $sebelum = $this->snapshot();

        $this->artisan('ujian:regrade-match', ['ujian' => $this->ujian->uuid, '--jalankan' => true])
            ->expectsConfirmation('Simpan perubahan nilai untuk 4 siswa?', 'no')
            ->assertExitCode(1);

        $this->assertSame($sebelum, $this->snapshot());
    }

    public function test_ujian_tidak_ditemukan(): void
    {
        $this->artisan('ujian:regrade-match', ['ujian' => '00000000-0000-0000-0000-000000000000'])
            ->expectsOutputToContain('tidak ditemukan')
            ->assertExitCode(1);
    }
}
