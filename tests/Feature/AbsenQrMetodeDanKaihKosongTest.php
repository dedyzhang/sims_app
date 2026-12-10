<?php

namespace Tests\Feature;

use App\Models\KaihJawaban;
use App\Models\Kelas;
use App\Models\Setting;
use App\Models\Siswa;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Temuan uji emulator aplikasi Android (10-12-2026):
 * - Menu/halaman Absen QR ditawarkan walau metode sekolah 'wajah' → siswa isi KAIH, buka kamera,
 *   lalu selalu ditolak "dikunci" (berisiko dinilai reviewer Play sebagai fitur tak berfungsi).
 * - Simpan KAIH tanpa pertanyaan aktif → 500 (Undefined array key "jawaban").
 */
class AbsenQrMetodeDanKaihKosongTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // Wajib daftar wajah (default on) mengalihkan siswa ke /wajah-saya — tak relevan di sini.
        Setting::set('wajib_daftar_wajah', '0');
    }

    private function siswaUser(): User
    {
        $kelas = Kelas::create(['tingkat' => 7, 'kelas' => 'A']);
        $user = User::create(['username' => 'siswa_qr_metode', 'password' => Hash::make('x'), 'access' => 'siswa']);
        Siswa::create([
            'id_login' => $user->uuid, 'id_kelas' => $kelas->uuid,
            'nama' => 'Siswa QR Metode', 'nis' => '444001', 'jk' => 'L',
        ]);

        return $user;
    }

    public function test_metode_wajah_menyembunyikan_menu_dan_scan_qr(): void
    {
        Setting::set('cara_absensi_guru', 'wajah');
        Setting::set('kaih_wajib_sebelum_absen', '0');
        $user = $this->siswaUser();

        $this->actingAs($user)->get(route('dashboard'))
            ->assertOk()
            ->assertDontSee(route('absen.qr'), false);

        $this->actingAs($user)->get(route('absen.qr'))
            ->assertOk()
            ->assertSee('bukan QR', false)
            ->assertDontSee('Scan QR — Absen', false);
    }

    public function test_metode_barcode_menampilkan_menu_dan_scan_qr(): void
    {
        Setting::set('cara_absensi_guru', 'barcode');
        Setting::set('kaih_wajib_sebelum_absen', '0');
        $user = $this->siswaUser();

        $this->actingAs($user)->get(route('dashboard'))
            ->assertOk()
            ->assertSee(route('absen.qr'), false);

        $this->actingAs($user)->get(route('absen.qr'))
            ->assertOk()
            ->assertDontSee('bukan QR', false);
    }

    public function test_simpan_kaih_tanpa_pertanyaan_aktif_tidak_error(): void
    {
        $user = $this->siswaUser();

        $this->actingAs($user)->post(route('kaih.simpan'), ['refleksi' => 'Semangat belajar'])
            ->assertRedirect(route('kaih.isi'));

        $this->assertTrue(KaihJawaban::where('id_siswa', $user->siswa->uuid)->exists());
    }
}
