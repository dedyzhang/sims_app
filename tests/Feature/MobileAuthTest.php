<?php

namespace Tests\Feature;

use App\Models\Kelas;
use App\Models\MobileBiometricToken;
use App\Models\MobileLoginCode;
use App\Models\Orangtua;
use App\Models\Setting;
use App\Models\Siswa;
use App\Models\User;
use App\Models\UserFcmToken;
use App\Support\LoginPengguna;
use App\Support\ModeUjian;
use App\Support\PollingWidget;
use Illuminate\Cache\RateLimiter;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Pintu login aplikasi Android (kontrak APK, FL 07-12-2026):
 * POST /api/mobile/auth/login → {"code"} → /mobile/auth/continue#code → sesi web;
 * POST/DELETE /api/mobile/auth/biometric. Data dummy semua.
 */
class MobileAuthTest extends TestCase
{
    use RefreshDatabase;

    private const POLA_64 = '/^[A-Za-z0-9]{64}$/';

    protected function setUp(): void
    {
        parent::setUp();

        // RateLimiter app ini terlanjur memakai cache FILE (config ter-cache di laptop; TestCase baru
        // mengganti cache.default ke array SETELAH RateLimiter dibuat). Isolasi ke array supaya
        // hitungan percobaan gagal tak terbawa antar-tes/antar-run & tak mengotori cache lokal.
        $limiter = $this->app->make(RateLimiter::class);
        (new \ReflectionProperty($limiter, 'cache'))->setValue($limiter, Cache::store('array'));
    }

    private function guru(string $username = 'guru_mobile', ?string $pin = '246810', array $extra = []): User
    {
        return User::create(array_merge([
            'username' => $username,
            'password' => Hash::make('rahasia123'),
            'pin' => $pin ? Hash::make($pin) : null,
            'access' => 'guru',
        ], $extra));
    }

    private function siswa(string $username, string $nis): User
    {
        $kelas = Kelas::firstOrCreate(['tingkat' => 9, 'kelas' => 'MB']);
        $u = User::create(['username' => $username, 'password' => Hash::make('rahasia123'), 'access' => 'siswa']);
        Siswa::create(['id_login' => $u->uuid, 'id_kelas' => $kelas->uuid, 'nama' => 'Siswa '.$nis, 'nis' => $nis, 'jk' => 'L', 'face_descriptor' => [0.1, 0.2]]);

        return $u;
    }

    private function loginApi(array $data): TestResponse
    {
        return $this->postJson('/api/mobile/auth/login', $data);
    }

    private function kodeUntuk(string $credential, string $password = 'rahasia123', array $extra = []): string
    {
        return $this->loginApi(array_merge(['credential' => $credential, 'method' => 'password', 'password' => $password], $extra))
            ->assertOk()->json('code');
    }

    private function tukar(string $kode): TestResponse
    {
        return $this->postJson('/mobile/auth/continue', ['code' => $kode]);
    }

    private function hitungQuery(callable $aksi): int
    {
        $n = 0;
        DB::listen(function () use (&$n) {
            $n++;
        });
        $aksi();

        return $n;
    }

    // ── Login password & PIN ────────────────────────────────────────────────────────────

    public function test_login_password_sukses_mengembalikan_kode_64_karakter_saja(): void
    {
        $guru = $this->guru();

        $res = $this->loginApi(['credential' => 'guru_mobile', 'method' => 'password', 'password' => 'rahasia123'])
            ->assertOk()
            ->assertJsonMissingPath('biometric_token');

        $kode = $res->json('code');
        $this->assertMatchesRegularExpression(self::POLA_64, $kode);
        // Disimpan HANYA sbg hash.
        $this->assertDatabaseMissing('mobile_login_codes', ['code_hash' => $kode]);
        $this->assertDatabaseHas('mobile_login_codes', ['code_hash' => hash('sha256', $kode), 'user_uuid' => $guru->uuid]);
        $this->assertGuest('web');
    }

    public function test_login_pin_sukses(): void
    {
        $this->guru();

        $kode = $this->loginApi(['credential' => 'guru_mobile', 'method' => 'pin', 'pin' => '246810'])
            ->assertOk()->json('code');

        $this->assertMatchesRegularExpression(self::POLA_64, $kode);
    }

    public function test_login_orang_tua_pakai_p_titik_nis_sama_dgn_web(): void
    {
        $kelas = Kelas::create(['tingkat' => 7, 'kelas' => 'PO']);
        $siswa = Siswa::create(['nama' => 'Anak Mobile', 'nis' => '77001', 'id_kelas' => $kelas->uuid, 'jk' => 'L']);
        $ortu = User::create(['username' => 'ortu_sudah_ganti', 'password' => 'ortu12345', 'access' => 'orangtua']);
        Orangtua::create(['id_siswa' => $siswa->uuid, 'id_login' => $ortu->uuid]);

        $kode = $this->kodeUntuk('P.77001', 'ortu12345');
        $this->tukar($kode)->assertOk();

        $this->assertAuthenticatedAs($ortu->fresh());
    }

    // ── 401 / 422 ───────────────────────────────────────────────────────────────────────

    public function test_password_salah_dan_akun_tak_ada_dijawab_401_dgn_pesan_sama(): void
    {
        $this->guru();

        $salah = $this->loginApi(['credential' => 'guru_mobile', 'method' => 'password', 'password' => 'keliru'])->assertStatus(401);
        $takAda = $this->loginApi(['credential' => 'tidak_ada_orangnya', 'method' => 'password', 'password' => 'keliru'])->assertStatus(401);

        $this->assertSame($salah->json('message'), $takAda->json('message'), 'Jawaban tak boleh membocorkan akun ada/tidak.');
        $this->assertSame(0, MobileLoginCode::count());
    }

    public function test_pin_salah_atau_user_tanpa_pin_dijawab_401(): void
    {
        $this->guru();
        $this->guru('guru_tanpa_pin', null);

        $this->loginApi(['credential' => 'guru_mobile', 'method' => 'pin', 'pin' => '111111'])
            ->assertStatus(401)->assertJsonPath('message', 'Kredensial atau PIN salah.');
        $this->loginApi(['credential' => 'guru_tanpa_pin', 'method' => 'pin', 'pin' => '111111'])
            ->assertStatus(401)->assertJsonPath('message', 'Kredensial atau PIN salah.');
    }

    public function test_input_tidak_valid_dijawab_422(): void
    {
        $this->guru();

        $this->loginApi([])->assertStatus(422)->assertJsonValidationErrors(['credential', 'method']);
        $this->loginApi(['credential' => 'guru_mobile', 'method' => 'sidikjari', 'password' => 'x'])->assertStatus(422)->assertJsonValidationErrors(['method']);
        $this->loginApi(['credential' => 'guru_mobile', 'method' => 'password'])->assertStatus(422)->assertJsonValidationErrors(['password']);
        $this->loginApi(['credential' => 'guru_mobile', 'method' => 'pin'])->assertStatus(422)->assertJsonValidationErrors(['pin']);
        $this->loginApi(['credential' => 'guru_mobile', 'method' => 'pin', 'pin' => '12ab'])->assertStatus(422)->assertJsonValidationErrors(['pin']);
    }

    // ── 429 ─────────────────────────────────────────────────────────────────────────────

    public function test_lima_kali_salah_pada_satu_akun_kena_429(): void
    {
        $this->guru();

        for ($i = 0; $i < 5; $i++) {
            $this->loginApi(['credential' => 'guru_mobile', 'method' => 'password', 'password' => 'keliru'])->assertStatus(401);
        }

        $this->loginApi(['credential' => 'guru_mobile', 'method' => 'password', 'password' => 'rahasia123'])
            ->assertStatus(429)->assertHeader('Content-Type', 'application/json');
    }

    public function test_login_sukses_berulang_tidak_menghabiskan_jatah(): void
    {
        $this->guru();

        for ($i = 0; $i < 7; $i++) {
            $this->kodeUntuk('guru_mobile');
        }
        $this->assertSame(7, MobileLoginCode::count());
    }

    public function test_batas_per_ip_hanya_menghitung_percobaan_gagal(): void
    {
        // 12 akun x 5 salah = 60 gagal dari 1 IP (tak satu pun akun kena batas per-akun).
        for ($a = 1; $a <= 12; $a++) {
            $this->guru('guru_ip_'.$a);
            for ($i = 0; $i < 5; $i++) {
                $this->loginApi(['credential' => 'guru_ip_'.$a, 'method' => 'password', 'password' => 'keliru'])->assertStatus(401);
            }
        }

        $this->guru('guru_ip_baru');
        $this->loginApi(['credential' => 'guru_ip_baru', 'method' => 'password', 'password' => 'rahasia123'])
            ->assertStatus(429)
            ->assertJsonPath('message', 'Terlalu banyak percobaan login dari jaringan ini. Coba lagi sebentar lagi.');
    }

    // ── Tidak pernah 3xx ────────────────────────────────────────────────────────────────

    public function test_endpoint_api_tidak_pernah_redirect_walau_tanpa_header_json(): void
    {
        $this->guru();

        // Tanpa Accept: application/json (form biasa) — dulu jalur validasi/limiter Laravel = 302.
        $r = $this->post('/api/mobile/auth/login', []);
        $r->assertStatus(422);
        $this->assertStringContainsString('application/json', $r->headers->get('Content-Type'));

        for ($i = 0; $i < 5; $i++) {
            $this->post('/api/mobile/auth/login', ['credential' => 'guru_mobile', 'method' => 'password', 'password' => 'keliru'])->assertStatus(401);
        }
        $r = $this->post('/api/mobile/auth/login', ['credential' => 'guru_mobile', 'method' => 'password', 'password' => 'keliru']);
        $r->assertStatus(429);
        $this->assertStringContainsString('application/json', $r->headers->get('Content-Type'));

        $r = $this->get('/api/mobile/auth/login');
        $r->assertStatus(405);
        $this->assertStringContainsString('application/json', $r->headers->get('Content-Type'));

        $r = $this->post('/api/mobile/auth/biometric');
        $r->assertStatus(401);
        $this->assertStringContainsString('application/json', $r->headers->get('Content-Type'));

        $r = $this->post('/api/mobile/auth/tidak-ada');
        $r->assertStatus(404);
        $this->assertStringContainsString('application/json', $r->headers->get('Content-Type'));
    }

    public function test_database_sibuk_dijawab_503_json(): void
    {
        $this->mock(LoginPengguna::class, function ($mock) {
            $mock->shouldReceive('cariAkunTahanSibuk')->andThrow(
                new QueryException('mysql', 'select 1', [], new \PDOException('SQLSTATE[HY000] [1040] Too many connections'))
            );
        });

        $this->loginApi(['credential' => 'siapa_saja', 'method' => 'password', 'password' => 'x'])
            ->assertStatus(503)
            ->assertHeader('Retry-After')
            ->assertJsonPath('message', 'Server sedang sibuk, silakan coba masuk lagi dalam beberapa detik.');
    }

    // ── Kode sekali pakai → sesi web ────────────────────────────────────────────────────

    public function test_halaman_jembatan_bisa_dibuka_tanpa_login(): void
    {
        $r = $this->get('/mobile/auth/continue')->assertOk()->assertSee('Sedang masuk', false);
        $this->assertStringContainsString('no-store', $r->headers->get('Cache-Control'));
    }

    public function test_kode_membuat_sesi_web_dan_hanya_bisa_dipakai_sekali(): void
    {
        $guru = $this->guru();
        $kode = $this->kodeUntuk('guru_mobile');

        $this->tukar($kode)->assertOk()->assertJsonPath('redirect', route('dashboard'));
        $this->assertAuthenticatedAs($guru->fresh());

        Auth::logout();
        $this->tukar($kode)->assertStatus(401);
        $this->assertGuest('web');
    }

    public function test_kode_kedaluwarsa_ditolak(): void
    {
        $this->guru();
        $kode = $this->kodeUntuk('guru_mobile');

        $this->travel(MobileLoginCode::BERLAKU_DETIK + 1)->seconds();

        $this->tukar($kode)->assertStatus(401);
        $this->assertGuest('web');
    }

    public function test_kode_format_salah_422_dan_kode_asal_401(): void
    {
        $this->tukar('pendek')->assertStatus(422);
        $this->tukar(str_repeat('a', 64))->assertStatus(401);
    }

    public function test_remember_hanya_berlaku_utk_login_password(): void
    {
        $this->guru();
        $recaller = Auth::guard('web')->getRecallerName();

        $kode = $this->kodeUntuk('guru_mobile', 'rahasia123', ['remember' => true]);
        $this->tukar($kode)->assertOk()->assertCookie($recaller);

        Auth::logout();
        $kodePin = $this->loginApi(['credential' => 'guru_mobile', 'method' => 'pin', 'pin' => '246810', 'remember' => true])->json('code');
        $this->tukar($kodePin)->assertOk()->assertCookieMissing($recaller);
    }

    public function test_wajib_ganti_password_diarahkan_ke_halaman_ganti_password(): void
    {
        $this->guru('guru_baru', null, ['must_change_password' => true]);
        $kode = $this->kodeUntuk('guru_baru');

        $this->tukar($kode)->assertOk()->assertJsonPath('redirect', route('ganti.password'));
    }

    public function test_mode_ujian_siswa_lain_bisa_masuk_di_browser_ujian_yg_sama(): void
    {
        $siswaA = $this->siswa('siswa_mobile_a', '88001');
        $siswaB = $this->siswa('siswa_mobile_b', '88002');
        ModeUjian::aktifkan();

        $kode = $this->kodeUntuk('siswa_mobile_b');

        // Browser ujian masih login sbg siswa A — halaman jembatan TIDAK dipantulkan ke /ujian/saya.
        $this->actingAs($siswaA)->get('/mobile/auth/continue')->assertOk();
        $this->actingAs($siswaA)->tukar($kode)
            ->assertOk()
            ->assertJsonPath('redirect', route('ujian.siswa.index'));

        $this->assertAuthenticatedAs($siswaB->fresh());
        // Profil siswa tetap disimpan di sesi spt login web (beban halaman ujian).
        $this->assertTrue(session()->has('profil_siswa_'.$siswaB->uuid));
    }

    public function test_mode_ujian_halaman_lain_tetap_terkunci_utk_siswa(): void
    {
        $siswa = $this->siswa('siswa_terkunci', '88003');
        ModeUjian::aktifkan();

        $this->actingAs($siswa)->get(route('dashboard'))->assertRedirect(route('ujian.siswa.index'));
    }

    // ── Biometrik ───────────────────────────────────────────────────────────────────────

    public function test_enroll_pakai_lalu_cabut_biometrik(): void
    {
        $guru = $this->guru();

        $res = $this->loginApi(['credential' => 'guru_mobile', 'method' => 'password', 'password' => 'rahasia123', 'enroll_biometric' => true])->assertOk();
        $token = $res->json('biometric_token');
        $this->assertMatchesRegularExpression(self::POLA_64, $token);
        $this->assertMatchesRegularExpression(self::POLA_64, $res->json('code'));
        $this->assertDatabaseHas('mobile_biometric_tokens', ['token_hash' => hash('sha256', $token), 'user_uuid' => $guru->uuid]);
        $this->assertDatabaseMissing('mobile_biometric_tokens', ['token_hash' => $token]);

        $kode = $this->withToken($token)->postJson('/api/mobile/auth/biometric')->assertOk()->json('code');
        $this->assertMatchesRegularExpression(self::POLA_64, $kode);
        $this->tukar($kode)->assertOk();
        $this->assertAuthenticatedAs($guru->fresh());

        $this->withToken($token)->deleteJson('/api/mobile/auth/biometric')->assertNoContent();
        $this->withToken($token)->postJson('/api/mobile/auth/biometric')->assertStatus(401);
        // Cabut ulang tetap 204 (idempoten).
        $this->withToken($token)->deleteJson('/api/mobile/auth/biometric')->assertNoContent();
    }

    public function test_biometrik_kedaluwarsa_atau_token_asal_ditolak_401(): void
    {
        $this->guru();
        $token = $this->loginApi(['credential' => 'guru_mobile', 'method' => 'password', 'password' => 'rahasia123', 'enroll_biometric' => true])
            ->json('biometric_token');

        $this->withToken(str_repeat('Z', 64))->postJson('/api/mobile/auth/biometric')->assertStatus(401);
        $this->withToken('pendek')->postJson('/api/mobile/auth/biometric')->assertStatus(401);
        $this->postJson('/api/mobile/auth/biometric')->assertStatus(401);

        $this->travel(MobileBiometricToken::BERLAKU_HARI + 1)->days();
        $this->withToken($token)->postJson('/api/mobile/auth/biometric')->assertStatus(401);
    }

    public function test_enroll_berulang_tidak_menumpuk_maks_lima_aktif(): void
    {
        $this->guru();
        $tokens = [];
        for ($i = 0; $i < 6; $i++) {
            $tokens[] = $this->loginApi(['credential' => 'guru_mobile', 'method' => 'password', 'password' => 'rahasia123', 'enroll_biometric' => true])
                ->json('biometric_token');
            $this->travel(1)->seconds();
        }

        $this->assertSame(MobileBiometricToken::MAKS_AKTIF_PER_USER, MobileBiometricToken::whereNull('revoked_at')->count());
        $this->withToken($tokens[0])->postJson('/api/mobile/auth/biometric')->assertStatus(401);
        $this->withToken($tokens[5])->postJson('/api/mobile/auth/biometric')->assertOk();
    }

    public function test_biometrik_salah_berulang_kena_429(): void
    {
        for ($i = 0; $i < 30; $i++) {
            $this->withToken(str_repeat('Q', 64))->postJson('/api/mobile/auth/biometric')->assertStatus(401);
        }
        $this->withToken(str_repeat('Q', 64))->postJson('/api/mobile/auth/biometric')->assertStatus(429);
    }

    // ── Token FCM ───────────────────────────────────────────────────────────────────────

    public function test_fcm_token_hanya_disimpan_setelah_login_valid_dan_tak_dobel(): void
    {
        $guru = $this->guru();

        $this->loginApi(['credential' => 'guru_mobile', 'method' => 'password', 'password' => 'keliru', 'fcm_token' => 'fcm-dummy-1'])->assertStatus(401);
        $this->assertSame(0, UserFcmToken::count(), 'Kredensial salah → token tak boleh tersimpan.');

        $this->kodeUntuk('guru_mobile', 'rahasia123', ['fcm_token' => 'fcm-dummy-1']);
        $this->kodeUntuk('guru_mobile', 'rahasia123', ['fcm_token' => 'fcm-dummy-1']);

        $this->assertSame(1, UserFcmToken::count(), 'Login ulang dgn HP yg sama tak menambah baris.');
        $this->assertDatabaseHas('user_fcm_tokens', ['token' => 'fcm-dummy-1', 'user_uuid' => $guru->uuid, 'device_type' => 'android']);
    }

    public function test_fcm_token_pindah_ke_user_yg_terakhir_login_di_hp_itu(): void
    {
        $this->guru();
        $lain = $this->guru('guru_lain');

        $this->kodeUntuk('guru_mobile', 'rahasia123', ['fcm_token' => 'fcm-hp-bersama']);
        $this->kodeUntuk('guru_lain', 'rahasia123', ['fcm_token' => 'fcm-hp-bersama']);

        $this->assertSame(1, UserFcmToken::count());
        $this->assertDatabaseHas('user_fcm_tokens', ['token' => 'fcm-hp-bersama', 'user_uuid' => $lain->uuid]);
    }

    public function test_fcm_token_dilewati_saat_mode_ujian_atau_pendaftaran_hp_off_login_tetap_sukses(): void
    {
        $this->guru();

        ModeUjian::aktifkan();
        $this->kodeUntuk('guru_mobile', 'rahasia123', ['fcm_token' => 'fcm-ujian']);
        ModeUjian::nonaktifkan();

        Setting::set(PollingWidget::settingKey('fcm_token'), '0');
        $this->kodeUntuk('guru_mobile', 'rahasia123', ['fcm_token' => 'fcm-off']);

        $this->assertSame(0, UserFcmToken::count());
    }

    // ── Beban server: jumlah query tetap kecil (tanpa N+1) ─────────────────────────────

    public function test_jumlah_query_login_dan_tukar_kode_tetap_kecil(): void
    {
        $this->guru();
        $this->kodeUntuk('guru_mobile'); // pemanasan (memo pengaturan dll.)

        $nLogin = $this->hitungQuery(fn () => $this->kodeUntuk('guru_mobile'));
        $nLoginLengkap = $this->hitungQuery(fn () => $this->kodeUntuk('guru_mobile', 'rahasia123', ['fcm_token' => 'fcm-q', 'enroll_biometric' => true]));

        $kode = $this->kodeUntuk('guru_mobile');
        $nTukar = $this->hitungQuery(fn () => $this->tukar($kode)->assertOk());

        $this->assertLessThanOrEqual(3, $nLogin, "login: $nLogin query");
        $this->assertLessThanOrEqual(8, $nLoginLengkap, "login + fcm + biometrik: $nLoginLengkap query");
        $this->assertLessThanOrEqual(5, $nTukar, "tukar kode: $nTukar query");
    }

    // ── Login web tidak terganggu ───────────────────────────────────────────────────────

    public function test_login_web_password_dan_pin_tetap_jalan(): void
    {
        $guru = $this->guru();

        $this->get('/login')->assertOk();
        $this->post('/login', ['credential' => 'guru_mobile', 'password' => 'rahasia123'])->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($guru->fresh());

        Auth::logout();
        $this->postJson('/login/pin', ['credential' => 'guru_mobile', 'pin' => '246810'])
            ->assertOk()->assertJsonPath('redirect', route('dashboard'));
    }
}
