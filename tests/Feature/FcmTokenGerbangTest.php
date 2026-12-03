<?php

namespace Tests\Feature;

use App\Models\Guru;
use App\Models\Kelas;
use App\Models\Setting;
use App\Models\Siswa;
use App\Models\User;
use App\Models\UserFcmToken;
use App\Support\ModeUjian;
use App\Support\PollingWidget;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Laporan FL 03-12-2026: aplikasi Android mengirim POST fcm-token di SETIAP halaman (log produksi
 * SMP: 1.000–1.800 percobaan per pengguna) — tak bisa diperbaiki di APK lagi. Saat Mode Ujian aktif
 * (atau toggle "Pendaftaran HP untuk Push Notification" OFF) permintaan itu kini ditolak di GERBANG
 * (TolakFcmTokenDini) — sebelum sesi, cek login & middleware lain — dgn jawaban 403 yg SAMA dgn
 * EnforceModeUjian, jadi perilaku APK tak berubah. Jumlah request tetap (ditentukan APK).
 */
class FcmTokenGerbangTest extends TestCase
{
    use RefreshDatabase;

    private const JSON_MODE_UJIAN = 'Mode Ujian sedang aktif. Akses terbatas hanya ke ruang ujian.';

    private function guru(): User
    {
        $u = User::create(['username' => 'guru_fcm_gerbang', 'password' => Hash::make('rahasia123'), 'access' => 'guru']);
        Guru::create(['id_login' => $u->uuid, 'nama' => 'Guru Gerbang', 'nik' => '9800000001', 'jk' => 'L', 'face_descriptor' => [0.1, 0.2]]);

        return $u;
    }

    private function siswa(): User
    {
        $kelas = Kelas::create(['tingkat' => 8, 'kelas' => 'G']);
        $u = User::create(['username' => 'siswa_fcm_gerbang', 'password' => Hash::make('rahasia123'), 'access' => 'siswa']);
        Siswa::create(['id_login' => $u->uuid, 'id_kelas' => $kelas->uuid, 'nama' => 'Siswa Gerbang', 'nis' => '9801', 'jk' => 'L', 'face_descriptor' => [0.1, 0.2]]);

        return $u;
    }

    public function test_mode_ujian_ditolak_dgn_jawaban_sama_utk_siswa_guru_dan_tamu(): void
    {
        $siswa = $this->siswa();
        $guru = $this->guru();
        ModeUjian::aktifkan();

        foreach ([$siswa, $guru] as $user) {
            $this->actingAs($user)->postJson('/notifications/fcm-token', ['token' => 'tok-a'])
                ->assertStatus(403)
                ->assertExactJson(['ok' => false, 'redirect' => route('ujian.siswa.index'), 'message' => self::JSON_MODE_UJIAN]);
        }
        $this->assertSame(0, UserFcmToken::count(), 'Selama Mode Ujian tak ada token yg disimpan.');
    }

    public function test_alamat_lama_apk_juga_dijaga(): void
    {
        $guru = $this->guru();
        ModeUjian::aktifkan();

        $this->actingAs($guru)->postJson('/fcm/token', ['token' => 'tok-lama'])
            ->assertStatus(403)->assertJsonPath('message', self::JSON_MODE_UJIAN);
    }

    /** Inti perbaikan: ditolak SEBELUM sesi dibuka & tanpa query database apa pun. */
    public function test_penolakan_tanpa_sesi_dan_tanpa_query(): void
    {
        ModeUjian::aktifkan();
        $this->postJson('/notifications/fcm-token', ['token' => 'tok-pemanasan']); // memuat cache pengaturan

        $query = 0;
        DB::listen(function () use (&$query) { $query++; });
        $res = $this->postJson('/notifications/fcm-token', ['token' => 'tok-b']);

        $res->assertStatus(403);
        $this->assertSame(0, $query, 'Gerbang tak boleh menyentuh database.');
        $res->assertCookieMissing(config('session.cookie'));
    }

    public function test_toggle_pendaftaran_hp_off_ditolak_di_luar_mode_ujian(): void
    {
        $guru = $this->guru();
        Setting::set(PollingWidget::settingKey('fcm_token'), '0');

        $this->actingAs($guru)->postJson('/notifications/fcm-token', ['token' => 'tok-c'])
            ->assertStatus(403)->assertJsonPath('ok', false);
        $this->assertSame(0, UserFcmToken::count());
    }

    public function test_kondisi_normal_tetap_tersimpan_seperti_biasa(): void
    {
        $guru = $this->guru();

        $this->actingAs($guru)->postJson('/notifications/fcm-token', ['token' => 'tok-d', 'device_type' => 'android'])
            ->assertOk()->assertJsonPath('ok', true);
        $this->assertDatabaseHas('user_fcm_tokens', ['user_uuid' => $guru->uuid, 'token' => 'tok-d']);
    }

    /** Gerbang hanya POST — hapus token saat logout (DELETE) tak disentuh. */
    public function test_hapus_token_saat_logout_tidak_dicegat_gerbang(): void
    {
        $guru = $this->guru();
        UserFcmToken::create(['user_uuid' => $guru->uuid, 'token' => 'tok-e', 'device_type' => 'android']);
        ModeUjian::aktifkan();

        $this->actingAs($guru)->deleteJson('/notifications/fcm-token', ['token' => 'tok-e'])->assertOk();
        $this->assertDatabaseMissing('user_fcm_tokens', ['token' => 'tok-e']);
    }
}
