<?php

namespace Tests\Feature;

use App\Models\Guru;
use App\Models\Kelas;
use App\Models\KokurikulerSiswa;
use App\Models\Semester;
use App\Models\Setting;
use App\Models\Siswa;
use App\Models\User;
use App\Models\Walikelas;
use App\Support\ModulAktif;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Fitur Kokurikuler (permintaan FL 04-12-2026): wali kelas mengisi deskripsi kokurikuler per
 * siswa per semester (mirip catatan wali kelas) lewat menu Wali Kelas; tercetak di rapor TEPAT
 * SEBELUM tanda tangan wali kelas & kepala sekolah. Bisa ON/OFF di Pengaturan (modul
 * 'kokurikuler', bawaan OFF supaya rapor tak tiba-tiba berubah). Data dummy.
 */
class KokurikulerTest extends TestCase
{
    use RefreshDatabase;

    /** Judul bagian di rapor (bukan sekadar kata "Kokurikuler", yg juga ada di nama dummy). */
    private const JUDUL_BAGIAN = '<div class="sub-h">Kokurikuler</div>';

    private User $admin;
    private User $wali;
    private Semester $semester;
    private Kelas $kelas;
    private Siswa $siswaA;
    private Siswa $siswaB;
    private Siswa $siswaLain;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::create(['username' => 'admin_kokuri', 'password' => Hash::make('rahasia123'), 'access' => 'admin']);
        $this->semester = Semester::create(['tahun' => '2026/2027', 'semester' => 1, 'aktif' => true]);
        $this->kelas = Kelas::create(['tingkat' => 8, 'kelas' => 'K']);
        $kelasLain = Kelas::create(['tingkat' => 8, 'kelas' => 'L']);

        $this->wali = User::create(['username' => 'wali_kokuri', 'password' => Hash::make('rahasia123'), 'access' => 'guru']);
        $guru = Guru::create(['id_login' => $this->wali->uuid, 'nama' => 'Wali Kokurikuler', 'nik' => '9820000001', 'jk' => 'P', 'face_descriptor' => [0.1, 0.2]]);
        Walikelas::create(['id_kelas' => $this->kelas->uuid, 'id_guru' => $guru->uuid]);

        $this->siswaA = Siswa::create(['id_kelas' => $this->kelas->uuid, 'nis' => '98201', 'nama' => 'Andi Kokurikuler', 'jk' => 'L']);
        $this->siswaB = Siswa::create(['id_kelas' => $this->kelas->uuid, 'nis' => '98202', 'nama' => 'Bunga Kokurikuler', 'jk' => 'P']);
        $this->siswaLain = Siswa::create(['id_kelas' => $kelasLain->uuid, 'nis' => '98203', 'nama' => 'Siswa Kelas Lain', 'jk' => 'L']);
    }

    private function aktifkan(): void
    {
        Setting::set(ModulAktif::settingKey('kokurikuler'), '1');
    }

    private function rapor(Siswa $siswa): string
    {
        return $this->actingAs($this->admin)
            ->get(route('cetak.rapor', ['kelas' => $siswa->id_kelas, 'siswa' => $siswa->uuid]))
            ->assertOk()->getContent();
    }

    // ── Pengaturan ─────────────────────────────────────────────────────────────

    public function test_modul_ada_di_pengaturan_bawaan_off_dan_bisa_dinyalakan(): void
    {
        $this->assertArrayHasKey('kokurikuler', ModulAktif::semua());
        $this->assertFalse(ModulAktif::aktif('kokurikuler'), 'Bawaan OFF.');

        $this->aktifkan();
        $this->assertTrue(ModulAktif::aktif('kokurikuler'));
    }

    // ── Pengisian oleh wali kelas ──────────────────────────────────────────────

    public function test_walikelas_melihat_siswa_kelasnya_utk_semester_aktif(): void
    {
        $this->aktifkan();

        $this->actingAs($this->wali)->get(route('walikelas.kokurikuler.index'))
            ->assertOk()
            ->assertSee('Andi Kokurikuler')
            ->assertSee('Bunga Kokurikuler')
            ->assertDontSee('Siswa Kelas Lain')
            ->assertSee('2026/2027');
    }

    public function test_walikelas_menyimpan_deskripsi_hanya_utk_siswa_kelasnya(): void
    {
        $this->aktifkan();

        $this->actingAs($this->wali)->post(route('walikelas.kokurikuler.simpan'), ['deskripsi' => [
            $this->siswaA->uuid => '  Aktif memimpin kelompok dalam proyek bank sampah.  ',
            $this->siswaB->uuid => '',
            $this->siswaLain->uuid => 'Disusupkan dari kelas lain',
        ]])->assertRedirect()->assertSessionHas('success');

        $this->assertSame('Aktif memimpin kelompok dalam proyek bank sampah.', KokurikulerSiswa::where('id_siswa', $this->siswaA->uuid)->where('id_semester', $this->semester->id)->value('deskripsi'));
        $this->assertNull(KokurikulerSiswa::where('id_siswa', $this->siswaB->uuid)->value('deskripsi'));
        $this->assertSame(0, KokurikulerSiswa::where('id_siswa', $this->siswaLain->uuid)->count(), 'Siswa kelas lain tak boleh tersimpan.');
    }

    public function test_simpan_ulang_memperbarui_bukan_menggandakan(): void
    {
        $this->aktifkan();
        foreach (['Versi pertama.', 'Versi revisi.'] as $teks) {
            $this->actingAs($this->wali)->post(route('walikelas.kokurikuler.simpan'), ['deskripsi' => [$this->siswaA->uuid => $teks]]);
        }

        $this->assertSame(1, KokurikulerSiswa::where('id_siswa', $this->siswaA->uuid)->count());
        $this->assertSame('Versi revisi.', KokurikulerSiswa::where('id_siswa', $this->siswaA->uuid)->value('deskripsi'));
        $this->actingAs($this->wali)->get(route('walikelas.kokurikuler.index'))->assertSee('Versi revisi.');
    }

    public function test_deskripsi_terlalu_panjang_ditolak(): void
    {
        $this->aktifkan();

        $this->actingAs($this->wali)->post(route('walikelas.kokurikuler.simpan'), ['deskripsi' => [$this->siswaA->uuid => str_repeat('a', 1001)]])
            ->assertSessionHasErrors();
        $this->assertSame(0, KokurikulerSiswa::count());
    }

    public function test_guru_yang_bukan_walikelas_ditolak(): void
    {
        $this->aktifkan();
        $guruBiasa = User::create(['username' => 'guru_biasa_kokuri', 'password' => Hash::make('rahasia123'), 'access' => 'guru']);
        Guru::create(['id_login' => $guruBiasa->uuid, 'nama' => 'Guru Biasa', 'nik' => '9820000002', 'jk' => 'L', 'face_descriptor' => [0.1, 0.2]]);

        $this->actingAs($guruBiasa)->get(route('walikelas.kokurikuler.index'))->assertForbidden();
        $this->actingAs($guruBiasa)->post(route('walikelas.kokurikuler.simpan'), ['deskripsi' => [$this->siswaA->uuid => 'x']])->assertForbidden();
        $this->assertSame(0, KokurikulerSiswa::count());
    }

    public function test_modul_off_menu_tersembunyi_dan_halaman_ditolak(): void
    {
        $this->actingAs($this->wali)->get(route('walikelas.kokurikuler.index'))->assertForbidden();
        $this->actingAs($this->wali)->get(route('walikelas.siswa.index'))->assertOk()
            ->assertDontSee(route('walikelas.kokurikuler.index'), false);

        $this->aktifkan();
        $this->actingAs($this->wali)->get(route('walikelas.siswa.index'))->assertOk()
            ->assertSee(route('walikelas.kokurikuler.index'), false);
    }

    // ── Rapor ──────────────────────────────────────────────────────────────────

    public function test_rapor_menampilkan_kokurikuler_tepat_sebelum_tanda_tangan(): void
    {
        $this->aktifkan();
        KokurikulerSiswa::create(['id_siswa' => $this->siswaA->uuid, 'id_semester' => $this->semester->id, 'deskripsi' => 'Ananda konsisten menjaga kebersihan lingkungan sekolah.']);

        $html = $this->rapor($this->siswaA);
        $posKokuri = strpos($html, 'Ananda konsisten menjaga kebersihan lingkungan sekolah.');

        $this->assertStringContainsString(self::JUDUL_BAGIAN, $html);
        $this->assertNotFalse($posKokuri);
        $this->assertLessThan($posKokuri, strpos($html, self::JUDUL_BAGIAN), 'Isi berada di bawah judul bagiannya.');
        $this->assertGreaterThan(strpos($html, 'Ketidakhadiran'), $posKokuri, 'Sesudah Ketidakhadiran.');
        $this->assertLessThan(strpos($html, 'Orang Tua / Wali Murid'), $posKokuri, 'Sebelum blok tanda tangan.');
    }

    public function test_rapor_hanya_memakai_deskripsi_semester_aktif(): void
    {
        $this->aktifkan();
        $semesterLalu = Semester::create(['tahun' => '2025/2026', 'semester' => 2, 'aktif' => false]);
        KokurikulerSiswa::create(['id_siswa' => $this->siswaA->uuid, 'id_semester' => $semesterLalu->id, 'deskripsi' => 'Catatan semester lalu.']);

        $this->assertStringNotContainsString('Catatan semester lalu.', $this->rapor($this->siswaA));
    }

    public function test_rapor_tanpa_bagian_kokurikuler_saat_modul_off(): void
    {
        KokurikulerSiswa::create(['id_siswa' => $this->siswaA->uuid, 'id_semester' => $this->semester->id, 'deskripsi' => 'Tidak boleh tampil.']);

        $html = $this->rapor($this->siswaA);
        $this->assertStringNotContainsString(self::JUDUL_BAGIAN, $html);
        $this->assertStringNotContainsString('Tidak boleh tampil.', $html);
    }
}
