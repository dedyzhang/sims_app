<?php

namespace Tests\Feature;

use App\Models\Guru;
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
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Tombol "Nilai Ulang" per siswa di halaman Hasil (permintaan FL 03-12-2026): siswa sudah menjawab
 * tapi nilainya 0 — attempt sempat dinilai saat jawabannya belum terbaca, & penilaian otomatis
 * halaman Hasil hanya memproses attempt yg BELUM pernah dinilai. Data dummy.
 */
class UjianNilaiUlangTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private Ujian $ujian;
    private UjianKelas $ujianKelas;
    private UjianSoal $soalPg;
    private string $opsiBenar;
    private Kelas $kelas;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::create(['username' => 'admin_nilai_ulang', 'password' => Hash::make('rahasia123'), 'access' => 'admin']);
        $this->kelas = Kelas::create(['tingkat' => 6, 'kelas' => 'C']);
        $this->ujian = Ujian::create([
            'id_pelajaran' => Pelajaran::create(['nama' => 'IPA Nilai Ulang', 'kkm' => 75])->uuid,
            'created_by' => $this->admin->uuid, 'judul' => 'PAS IPA Dummy', 'jenis' => 'pas',
            'target_nilai' => 'pas', 'durasi_menit' => 60, 'status' => 'published',
        ]);
        $this->ujianKelas = UjianKelas::create(['id_ujian' => $this->ujian->uuid, 'id_kelas' => $this->kelas->uuid, 'token_masuk' => 'NLU001']);
        $this->soalPg = UjianSoal::create(['id_ujian' => $this->ujian->uuid, 'tipe' => 'mcq', 'teks_soal' => '2+2?', 'poin' => 10, 'urutan' => 1]);
        $this->opsiBenar = UjianSoalOpsi::create(['id_soal' => $this->soalPg->uuid, 'teks_opsi' => '4', 'is_benar' => true, 'urutan' => 1])->uuid;
        UjianSoalOpsi::create(['id_soal' => $this->soalPg->uuid, 'teks_opsi' => '5', 'is_benar' => false, 'urutan' => 2]);
    }

    private function siswa(string $username): User
    {
        $u = User::create(['username' => $username, 'password' => Hash::make('rahasia123'), 'access' => 'siswa']);
        Siswa::create(['id_login' => $u->uuid, 'id_kelas' => $this->kelas->uuid, 'nama' => ucfirst($username), 'nis' => (string) random_int(10000, 99999), 'jk' => 'L', 'face_descriptor' => [0.1, 0.2]]);

        return $u;
    }

    /** Attempt yg TERSIMPAN dgn nilai 0 walau jawaban PG-nya benar (jawaban terbaca belakangan). */
    private function attemptNol(string $status, array $tambahan = []): UjianAttempt
    {
        $siswa = $this->siswa('siswa_nlu_' . substr(md5(uniqid('', true)), 0, 6));
        $attempt = UjianAttempt::create(array_merge([
            'id_ujian_kelas' => $this->ujianKelas->uuid, 'id_siswa' => $siswa->uuid, 'urutan_soal' => [], 'urutan_opsi' => [],
            'status' => $status, 'skor_objektif' => 0, 'total_skor' => $status === UjianAttempt::STATUS_DINILAI ? 0 : null,
        ], $tambahan));
        UjianJawaban::create(['id_attempt' => $attempt->uuid, 'id_soal' => $this->soalPg->uuid, 'id_opsi_dipilih' => $this->opsiBenar, 'is_benar' => false, 'skor_diperoleh' => 0]);

        return $attempt;
    }

    public function test_selesai_dinilai_tapi_nol_dihitung_ulang_jadi_benar(): void
    {
        $attempt = $this->attemptNol(UjianAttempt::STATUS_DINILAI);

        $this->actingAs($this->admin)->post(route('ujian.hasil.nilaiUlang', [$this->ujian, $attempt]))
            ->assertRedirect()->assertSessionHas('success');

        $attempt->refresh();
        $this->assertSame(UjianAttempt::STATUS_DINILAI, $attempt->status);
        $this->assertEquals(100, $attempt->total_skor);
        $this->assertEquals(10, $attempt->skor_objektif);
        $this->assertTrue((bool) UjianJawaban::where('id_attempt', $attempt->uuid)->value('is_benar'));
    }

    /** Kasus di tangkapan layar: "Menunggu Penilaian" (esai belum dinilai) + 0.0 sementara. */
    public function test_menunggu_penilaian_esai_skor_objektif_dihitung_ulang_status_tetap(): void
    {
        $esai = UjianSoal::create(['id_ujian' => $this->ujian->uuid, 'tipe' => 'essay', 'teks_soal' => 'Jelaskan!', 'poin' => 10, 'urutan' => 2]);
        $attempt = $this->attemptNol(UjianAttempt::STATUS_SUBMITTED, ['butuh_penilaian_manual' => true]);
        UjianJawaban::create(['id_attempt' => $attempt->uuid, 'id_soal' => $esai->uuid, 'jawaban_esai' => 'Jawaban esai', 'skor_diperoleh' => 0]);

        $this->actingAs($this->admin)->post(route('ujian.hasil.nilaiUlang', [$this->ujian, $attempt]))->assertRedirect();

        $attempt->refresh();
        $this->assertEquals(10, $attempt->skor_objektif);
        $this->assertSame(UjianAttempt::STATUS_SUBMITTED, $attempt->status, 'Esai belum dinilai guru → tetap menunggu penilaian.');
    }

    public function test_skor_esai_dari_guru_tidak_berubah(): void
    {
        $esai = UjianSoal::create(['id_ujian' => $this->ujian->uuid, 'tipe' => 'essay', 'teks_soal' => 'Jelaskan!', 'poin' => 10, 'urutan' => 2]);
        $attempt = $this->attemptNol(UjianAttempt::STATUS_DINILAI);
        UjianJawaban::create(['id_attempt' => $attempt->uuid, 'id_soal' => $esai->uuid, 'jawaban_esai' => 'Jawaban esai', 'skor_diperoleh' => 7, 'dinilai_manual' => true]);

        $this->actingAs($this->admin)->post(route('ujian.hasil.nilaiUlang', [$this->ujian, $attempt]))->assertRedirect();

        $this->assertEquals(7, UjianJawaban::where('id_attempt', $attempt->uuid)->where('id_soal', $esai->uuid)->value('skor_diperoleh'));
        $this->assertEquals(85, $attempt->fresh()->total_skor, '(10 PG + 7 esai) / 20 poin × 100.');
    }

    public function test_nilai_berubah_setelah_tertransfer_ditandai_perlu_transfer_ulang(): void
    {
        $attempt = $this->attemptNol(UjianAttempt::STATUS_DINILAI, ['status_transfer_nilai' => 'berhasil']);

        $this->actingAs($this->admin)->post(route('ujian.hasil.nilaiUlang', [$this->ujian, $attempt]))
            ->assertSessionHas('success', fn ($pesan) => str_contains($pesan, 'Transfer'));

        $this->assertSame('belum', $attempt->fresh()->status_transfer_nilai, 'Nilai rapor belum ikut berubah → status transfer kembali "Belum".');
    }

    public function test_nilai_tidak_berubah_status_transfer_tetap(): void
    {
        $attempt = $this->attemptNol(UjianAttempt::STATUS_DINILAI, ['status_transfer_nilai' => 'berhasil', 'skor_objektif' => 10, 'total_skor' => 100]);
        UjianJawaban::where('id_attempt', $attempt->uuid)->update(['is_benar' => true, 'skor_diperoleh' => 10]);

        $this->actingAs($this->admin)->post(route('ujian.hasil.nilaiUlang', [$this->ujian, $attempt]))->assertRedirect();

        $this->assertSame('berhasil', $attempt->fresh()->status_transfer_nilai);
    }

    public function test_hanya_utk_ujian_yang_sudah_dikumpulkan_dan_milik_ujian_ini(): void
    {
        $sedang = $this->attemptNol(UjianAttempt::STATUS_IN_PROGRESS);
        $this->actingAs($this->admin)->post(route('ujian.hasil.nilaiUlang', [$this->ujian, $sedang]))->assertStatus(422);
        $this->assertSame(UjianAttempt::STATUS_IN_PROGRESS, $sedang->fresh()->status);

        $ujianLain = Ujian::create([
            'id_pelajaran' => $this->ujian->id_pelajaran, 'created_by' => $this->admin->uuid, 'judul' => 'Ujian Lain',
            'jenis' => 'pas', 'target_nilai' => 'pas', 'durasi_menit' => 60, 'status' => 'published',
        ]);
        $attempt = $this->attemptNol(UjianAttempt::STATUS_DINILAI);
        $this->actingAs($this->admin)->post(route('ujian.hasil.nilaiUlang', [$ujianLain, $attempt]))->assertNotFound();
    }

    public function test_guru_yang_tak_mengelola_ujian_ditolak(): void
    {
        $attempt = $this->attemptNol(UjianAttempt::STATUS_DINILAI);
        $guruLain = User::create(['username' => 'guru_lain_nlu', 'password' => Hash::make('rahasia123'), 'access' => 'guru']);
        Guru::create(['id_login' => $guruLain->uuid, 'nama' => 'Guru Lain', 'nik' => '9810000001', 'jk' => 'L', 'face_descriptor' => [0.1, 0.2]]);

        $this->actingAs($guruLain)->post(route('ujian.hasil.nilaiUlang', [$this->ujian, $attempt]))->assertForbidden();
        $this->assertEquals(0, $attempt->fresh()->total_skor);
    }

    public function test_tombol_muncul_utk_yang_sudah_dikumpulkan_saja(): void
    {
        $dikumpulkan = $this->attemptNol(UjianAttempt::STATUS_SUBMITTED);
        $sedang = $this->attemptNol(UjianAttempt::STATUS_IN_PROGRESS);

        $html = $this->actingAs($this->admin)->get(route('ujian.hasil.index', $this->ujian) . '?kelas=' . $this->kelas->uuid)->assertOk()->getContent();

        $this->assertStringContainsString(route('ujian.hasil.nilaiUlang', [$this->ujian, $dikumpulkan]), $html);
        $this->assertStringNotContainsString(route('ujian.hasil.nilaiUlang', [$this->ujian, $sedang]), $html);
        $this->assertStringContainsString('aria-label="Nilai Ulang"', $html);
    }
}
