<?php

namespace Tests\Feature;

use App\Models\Guru;
use App\Models\Kelas;
use App\Models\Ngajar;
use App\Models\NilaiPenjabaran;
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
 * Permintaan FL 09-12-2026: di Data Pelajaran ada toggle per pelajaran utk menampilkan /
 * menyembunyikan pelajaran itu di Cetak Rapor (tabel nilai + halaman penjabaran). Data dummy.
 */
class PelajaranTampilRaporTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::create(['username' => 'admin_tampil', 'password' => Hash::make('rahasia123'), 'access' => 'admin']);
    }

    public function test_pelajaran_baru_bawaan_tampil_di_rapor(): void
    {
        $p = Pelajaran::create(['nama' => 'IPA Uji', 'urutan' => 1]);
        $this->assertTrue($p->tampil_rapor);
        $this->assertTrue($p->fresh()->tampil_rapor, 'Default kolom DB = tampil.');
    }

    public function test_admin_bisa_mematikan_dan_menyalakan_toggle(): void
    {
        $p = Pelajaran::create(['nama' => 'Seni Budaya Uji', 'urutan' => 1]);

        $this->actingAs($this->admin)
            ->patchJson(route('pelajaran.tampilRapor', $p->uuid), ['tampil_rapor' => false])
            ->assertOk()->assertJson(['success' => true, 'tampil_rapor' => false]);
        $this->assertFalse($p->fresh()->tampil_rapor);

        $this->actingAs($this->admin)
            ->patchJson(route('pelajaran.tampilRapor', $p->uuid), ['tampil_rapor' => true])
            ->assertOk()->assertJson(['tampil_rapor' => true]);
        $this->assertTrue($p->fresh()->tampil_rapor);

        $this->actingAs($this->admin)
            ->patchJson(route('pelajaran.tampilRapor', $p->uuid), ['tampil_rapor' => 'bukan-boolean'])
            ->assertUnprocessable();
    }

    public function test_guru_tidak_bisa_mengubah_toggle(): void
    {
        $p = Pelajaran::create(['nama' => 'PJOK Uji', 'urutan' => 1]);
        $guru = User::create(['username' => 'guru_tampil', 'password' => Hash::make('rahasia123'), 'access' => 'guru']);
        Guru::create(['id_login' => $guru->uuid, 'nama' => 'Guru Tampil', 'nik' => '9850000009', 'jk' => 'L', 'face_descriptor' => [0.1, 0.2]]);

        $res = $this->actingAs($guru)->patchJson(route('pelajaran.tampilRapor', $p->uuid), ['tampil_rapor' => false]);
        $this->assertContains($res->status(), [302, 403], 'Guru biasa tak boleh mengubah data pelajaran.');
        $this->assertTrue($p->fresh()->tampil_rapor);
    }

    public function test_halaman_data_pelajaran_menampilkan_toggle_sesuai_status(): void
    {
        Pelajaran::create(['nama' => 'Tampil Uji', 'urutan' => 1]);
        Pelajaran::create(['nama' => 'Sembunyi Uji', 'urutan' => 2, 'tampil_rapor' => false]);

        $html = $this->actingAs($this->admin)->get(route('pelajaran.index'))->assertOk()->getContent();
        $this->assertStringContainsString('Tampil di Rapor', $html);
        $this->assertSame(1, substr_count($html, 'x-data="{ on: true, busy: false }"'));
        $this->assertSame(1, substr_count($html, 'x-data="{ on: false, busy: false }"'));
    }

    public function test_cetak_rapor_melewati_pelajaran_yang_dimatikan_termasuk_penjabarannya(): void
    {
        $sem = Semester::create(['tahun' => '2026/2027', 'semester' => 1, 'aktif' => true]);
        $kelas = Kelas::create(['tingkat' => 8, 'kelas' => 'TR']);
        $wali = User::create(['username' => 'wali_tampil', 'password' => Hash::make('rahasia123'), 'access' => 'guru']);
        $guruWali = Guru::create(['id_login' => $wali->uuid, 'nama' => 'Wali Tampil', 'nik' => '9850000001', 'jk' => 'P', 'face_descriptor' => [0.1, 0.2]]);
        Walikelas::create(['id_kelas' => $kelas->uuid, 'id_guru' => $guruWali->uuid]);
        $siswa = Siswa::create(['id_kelas' => $kelas->uuid, 'nis' => '98501', 'nama' => 'Siswa Tampil', 'jk' => 'L']);

        $tampil = Pelajaran::create(['nama' => 'Matematika Kelihatan', 'urutan' => 1, 'kkm' => 75]);
        $sembunyi = Pelajaran::create(['nama' => 'Mapel Tersembunyi Rapor', 'urutan' => 2, 'kkm' => 75, 'tampil_rapor' => false]);

        foreach ([$tampil, $sembunyi] as $p) {
            $ng = Ngajar::create(['id_guru' => $guruWali->uuid, 'id_pelajaran' => $p->uuid, 'id_kelas' => $kelas->uuid, 'kkm' => 75]);
            RaporKonfirmasi::create(['id_ngajar' => $ng->uuid, 'id_semester' => $sem->id]);
            $k = PenjabaranKomponen::create(['id_pelajaran' => $p->uuid, 'nama' => 'Komponen '.$p->nama, 'urutan' => 1]);
            NilaiPenjabaran::create(['id_ngajar' => $ng->uuid, 'id_siswa' => $siswa->uuid, 'id_komponen' => $k->uuid, 'id_semester' => $sem->id, 'nilai' => 80]);
        }

        $html = $this->actingAs($this->admin)
            ->get(route('cetak.rapor', ['kelas' => $kelas->uuid, 'siswa' => $siswa->uuid]))
            ->assertOk()->getContent();

        $this->assertStringContainsString('Matematika Kelihatan', $html);
        $this->assertStringContainsString('Komponen Matematika Kelihatan', $html, 'Penjabaran mapel yg tampil tetap tercetak.');
        $this->assertStringNotContainsString('Mapel Tersembunyi Rapor', $html, 'Mapel yg dimatikan tak muncul di tabel nilai maupun penjabaran.');

        // Dinyalakan lagi → muncul kembali.
        $sembunyi->update(['tampil_rapor' => true]);
        $this->actingAs($this->admin)
            ->get(route('cetak.rapor', ['kelas' => $kelas->uuid, 'siswa' => $siswa->uuid]))
            ->assertOk()->assertSee('Mapel Tersembunyi Rapor')->assertSee('Komponen Mapel Tersembunyi Rapor');
    }
}
