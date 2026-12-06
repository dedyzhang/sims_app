<?php

namespace Tests\Feature;

use App\Models\Ekskul;
use App\Models\Guru;
use App\Models\Kelas;
use App\Models\Ngajar;
use App\Models\NilaiPas;
use App\Models\NilaiPenjabaran;
use App\Models\NilaiRapor;
use App\Models\Pelajaran;
use App\Models\PenjabaranKomponen;
use App\Models\RaporKonfirmasi;
use App\Models\Semester;
use App\Models\Siswa;
use App\Models\User;
use App\Models\Walikelas;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Permintaan FL 06-12-2026: di Rekap Nilai (Nilai Rapor) & Cetak Rapor, yg tampil HANYA nilai
 * yg sudah dikonfirmasi guru mapel (tabel rapor_konfirmasi per ngajar+semester). Yg belum → "-".
 * Nilai/deskripsi yg belum dikonfirmasi tak boleh ikut terkirim ke halaman. Data dummy.
 */
class RaporKonfirmasiTampilTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $wali;

    private Semester $semester;

    private Kelas $kelas;

    private Siswa $siswa;

    private Ngajar $ngA;   // sudah dikonfirmasi

    private Ngajar $ngB;   // belum dikonfirmasi

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::create(['username' => 'admin_konf', 'password' => Hash::make('rahasia123'), 'access' => 'admin']);
        $this->semester = Semester::create(['tahun' => '2026/2027', 'semester' => 1, 'aktif' => true]);
        $this->kelas = Kelas::create(['tingkat' => 9, 'kelas' => 'KF']);

        $this->wali = User::create(['username' => 'wali_konf', 'password' => Hash::make('rahasia123'), 'access' => 'guru']);
        $guruWali = Guru::create(['id_login' => $this->wali->uuid, 'nama' => 'Wali Konfirmasi', 'nik' => '9850000001', 'jk' => 'P', 'face_descriptor' => [0.1, 0.2]]);
        Walikelas::create(['id_kelas' => $this->kelas->uuid, 'id_guru' => $guruWali->uuid]);

        $guruMapel = User::create(['username' => 'guru_mapel_konf', 'password' => Hash::make('rahasia123'), 'access' => 'guru']);
        $guru = Guru::create(['id_login' => $guruMapel->uuid, 'nama' => 'Guru Belum Konfirmasi', 'nik' => '9850000002', 'jk' => 'L', 'face_descriptor' => [0.1, 0.2]]);

        $this->siswa = Siswa::create(['id_kelas' => $this->kelas->uuid, 'nis' => '98501', 'nama' => 'Siswa Konfirmasi', 'jk' => 'L']);

        $this->ngA = $this->mapel('Mapel Sudah Konfirmasi', 'MSK', 1, $guru, 88, 'DESK-POS-SUDAH');
        $this->ngB = $this->mapel('Mapel Belum Konfirmasi', 'MBK', 2, $guru, 67, 'DESK-POS-RAHASIA');

        $this->konfirmasi($this->ngA);
    }

    private function mapel(string $nama, string $kode, int $urutan, Guru $guru, int $nilai, string $pos): Ngajar
    {
        $p = Pelajaran::create(['nama' => $nama, 'kode' => $kode, 'urutan' => $urutan, 'kkm' => 75]);
        $ng = Ngajar::create(['id_guru' => $guru->uuid, 'id_pelajaran' => $p->uuid, 'id_kelas' => $this->kelas->uuid, 'kkm' => 75]);
        NilaiRapor::create([
            'id_ngajar' => $ng->uuid, 'id_siswa' => $this->siswa->uuid, 'id_semester' => $this->semester->id,
            'nilai' => $nilai, 'deskripsi_positif' => $pos, 'deskripsi_negatif' => $pos.'-NEG',
        ]);

        return $ng;
    }

    private function konfirmasi(Ngajar $ng, ?int $idSemester = null): void
    {
        RaporKonfirmasi::create(['id_ngajar' => $ng->uuid, 'id_semester' => $idSemester ?? $this->semester->id]);
    }

    private function rekap(string $jenis = 'rapor', ?User $user = null): string
    {
        return $this->actingAs($user ?? $this->admin)
            ->get(route('rekap.nilai', ['jenis' => $jenis, 'kelas' => $this->kelas->uuid]))
            ->assertOk()->getContent();
    }

    private function rapor(?User $user = null): string
    {
        return $this->actingAs($user ?? $this->admin)
            ->get(route('cetak.rapor', ['kelas' => $this->kelas->uuid, 'siswa' => $this->siswa->uuid]))
            ->assertOk()->getContent();
    }

    // ── Rekap Nilai ────────────────────────────────────────────────────────────

    public function test_rekap_rapor_hanya_menampilkan_nilai_yang_sudah_dikonfirmasi(): void
    {
        $html = $this->rekap();

        $this->assertMatchesRegularExpression('/data-mapel="Mapel Sudah Konfirmasi"[^>]*>88<\/td>/', $html);
        $this->assertStringContainsString('title="Nilai belum dikonfirmasi guru mapel">-</td>', $html);
        $this->assertDoesNotMatchRegularExpression('/>67<\/td>/', $html, 'Nilai yg belum dikonfirmasi tak boleh tampil.');
        $this->assertStringNotContainsString('DESK-POS-RAHASIA', $html, 'Deskripsinya juga tak boleh ikut terkirim.');
        // Rata² hanya dari nilai yg sudah dikonfirmasi (88), bukan (88+67)/2 = 78.
        $this->assertDoesNotMatchRegularExpression('/>78<\/td>/', $html);
        // Keterangan & daftar mapel yg belum dikonfirmasi (utk ditagih wali kelas).
        $this->assertStringContainsString('= nilai belum dikonfirmasi guru mapel', $html);
        $this->assertStringContainsString('1 mapel belum dikonfirmasi guru mapel', $html);
        $this->assertStringContainsString('Mapel Belum Konfirmasi — Guru Belum Konfirmasi', $html);
    }

    public function test_rekap_setelah_guru_konfirmasi_nilainya_muncul(): void
    {
        $this->konfirmasi($this->ngB);
        $html = $this->rekap();

        $this->assertMatchesRegularExpression('/data-mapel="Mapel Belum Konfirmasi"[^>]*>67<\/td>/', $html);
        $this->assertStringNotContainsString('title="Nilai belum dikonfirmasi guru mapel"', $html);
        $this->assertStringNotContainsString('mapel belum dikonfirmasi guru mapel', $html);
    }

    public function test_konfirmasi_semester_lain_tidak_dihitung(): void
    {
        $lama = Semester::create(['tahun' => '2025/2026', 'semester' => 2, 'aktif' => false]);
        $this->konfirmasi($this->ngB, $lama->id);

        $this->assertStringContainsString('title="Nilai belum dikonfirmasi guru mapel">-</td>', $this->rekap());
    }

    public function test_wali_kelas_melihat_aturan_yang_sama(): void
    {
        $html = $this->rekap('rapor', $this->wali);

        $this->assertMatchesRegularExpression('/data-mapel="Mapel Sudah Konfirmasi"[^>]*>88<\/td>/', $html);
        $this->assertStringContainsString('title="Nilai belum dikonfirmasi guru mapel">-</td>', $html);
        $this->assertStringNotContainsString('DESK-POS-RAHASIA', $html);
    }

    public function test_rekap_pts_dan_pas_tidak_berubah(): void
    {
        // Konfirmasi = konfirmasi NILAI RAPOR akhir semester; tab PTS/PAS tetap menampilkan nilainya.
        NilaiPas::create(['id_ngajar' => $this->ngB->uuid, 'id_siswa' => $this->siswa->uuid, 'id_semester' => $this->semester->id, 'nilai' => 59]);
        $html = $this->rekap('pas');

        $this->assertMatchesRegularExpression('/>59<\/td>/', $html);
        $this->assertStringNotContainsString('title="Nilai belum dikonfirmasi guru mapel"', $html);
    }

    // ── Cetak Rapor ────────────────────────────────────────────────────────────

    public function test_cetak_rapor_nilai_belum_dikonfirmasi_tercetak_strip(): void
    {
        $html = $this->rapor();

        $this->assertStringContainsString('<td rowspan="2" class="t-nilai">88</td>', $html);
        $this->assertStringContainsString('DESK-POS-SUDAH', $html);
        $this->assertStringContainsString('<td rowspan="2" class="t-nilai">-</td>', $html);
        $this->assertStringNotContainsString('<td rowspan="2" class="t-nilai">67</td>', $html);
        $this->assertStringNotContainsString('DESK-POS-RAHASIA', $html, 'Capaian yg belum dikonfirmasi tak boleh tercetak.');
        // Info di toolbar (layar saja, tidak tercetak) utk ditagih ke guru mapel.
        $this->assertStringContainsString('1 mapel belum dikonfirmasi guru mapel', $html);
        $this->assertStringContainsString('Mapel Belum Konfirmasi (Guru Belum Konfirmasi)', $html);
    }

    public function test_cetak_rapor_setelah_konfirmasi_nilai_tercetak(): void
    {
        $this->konfirmasi($this->ngB);
        $html = $this->rapor($this->wali);

        $this->assertStringContainsString('<td rowspan="2" class="t-nilai">67</td>', $html);
        $this->assertStringContainsString('DESK-POS-RAHASIA', $html);
        $this->assertStringNotContainsString('<td rowspan="2" class="t-nilai">-</td>', $html);
        $this->assertStringNotContainsString('mapel belum dikonfirmasi guru mapel', $html);
    }

    public function test_ekskul_dari_mapel_yang_belum_dikonfirmasi_tercetak_strip(): void
    {
        $ngEks = $this->mapel('Pramuka Konf', 'PRK', 3, Guru::where('nama', 'Guru Belum Konfirmasi')->first(), 90, 'DESK-EKSKUL-RAHASIA');
        Ekskul::create(['nama' => 'Pramuka Konf', 'id_pelajaran' => $ngEks->id_pelajaran, 'urutan' => 1, 'aktif' => true]);

        $html = $this->rapor();
        $this->assertStringContainsString('<td style="width:24%">Pramuka Konf</td><td>-</td>', $html);
        // formatEkskul() meng-lcfirst deskripsi ("dESK-…"), jadi cek tanpa huruf pertama.
        $this->assertStringNotContainsString('ESK-EKSKUL-RAHASIA', $html);

        $this->konfirmasi($ngEks);
        $this->assertStringContainsString('ESK-EKSKUL-RAHASIA', $this->rapor(), 'Setelah dikonfirmasi, predikat & deskripsi ekskul tercetak.');
    }

    public function test_penjabaran_mapel_belum_dikonfirmasi_tercetak_strip(): void
    {
        $komp = PenjabaranKomponen::create(['id_pelajaran' => $this->ngB->id_pelajaran, 'nama' => 'Listening Konf', 'urutan' => 1]);
        NilaiPenjabaran::create(['id_ngajar' => $this->ngB->uuid, 'id_siswa' => $this->siswa->uuid, 'id_komponen' => $komp->uuid, 'id_semester' => $this->semester->id, 'nilai' => 93]);

        $html = $this->rapor();
        $this->assertStringContainsString('Listening Konf', $html, 'Komponen tetap terdaftar (menunggu konfirmasi).');
        $this->assertStringContainsString('<td style="width:10%; text-align:center">-</td>', $html);
        $this->assertStringNotContainsString('>93<', $html);
        $this->assertStringContainsString('<td style="text-align:center"><b>-</b></td>', $html, 'Jumlah/Rata-rata juga "-".');

        $this->konfirmasi($this->ngB);
        $html = $this->rapor();
        $this->assertStringContainsString('<td style="width:10%; text-align:center">93</td>', $html);
        $this->assertStringContainsString('Terlampaui', $html);
    }
}
