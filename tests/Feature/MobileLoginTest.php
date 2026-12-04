<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\ModeUjian;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class MobileLoginTest extends TestCase
{
    public function createApplication()
    {
        $app = parent::createApplication();
        $app['config']->set([
            'app.key' => 'base64:'.base64_encode(random_bytes(32)),
            'app.debug' => false,
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'database.connections.sqlite.url' => null,
            'session.driver' => 'array',
        ]);

        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('users', function (Blueprint $table): void {
            $table->uuid('uuid')->primary();
            $table->string('username')->unique();
            $table->string('identifier')->nullable();
            $table->string('password');
            $table->string('pin')->nullable();
            $table->string('access');
            $table->boolean('must_change_password')->default(false);
            $table->timestamp('last_seen_at')->nullable();
            $table->rememberToken();
            $table->timestamps();
        });

        Schema::create('user_fcm_tokens', function (Blueprint $table): void {
            $table->uuid('uuid')->primary();
            $table->uuid('user_uuid');
            $table->string('token', 512)->unique();
            $table->string('device_type')->nullable();
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('settings', function (Blueprint $table): void {
            $table->id();
            $table->string('key')->unique();
            $table->text('value')->nullable();
            $table->timestamps();
        });
    }

    public function test_password_login_creates_browser_session_and_cannot_be_replayed_after_logout(): void
    {
        $user = $this->account();

        $this->get(route('mobile.auth.show'))
            ->assertOk()
            ->assertHeader('Content-Security-Policy')
            ->assertSee('mobile-preview');
        $this->assertGuest();

        $code = $this->issue('909090');
        $this->assertGuest();

        $this->post(route('mobile.auth.preview'), ['code' => $code])
            ->assertOk()
            ->assertSee('••••_app')
            ->assertDontSee($user->username);
        $this->assertGuest();

        $this->post(route('mobile.auth.confirm'), ['code' => $code])
            ->assertRedirect(route('dashboard'))
            ->assertCookie(Auth::guard()->getRecallerName());
        $this->assertAuthenticatedAs($user);

        $this->post(route('logout'))->assertRedirect(route('login'));
        $this->assertGuest();

        $this->post(route('mobile.auth.confirm'), ['code' => $code])->assertStatus(410);
        $this->assertGuest();
    }

    public function test_pin_with_leading_zero_redirects_student_to_exam_without_remember_cookie(): void
    {
        $user = $this->account(['access' => 'siswa']);
        ModeUjian::aktifkan();

        $code = $this->postJson(route('mobile.auth.login'), [
            'credential' => $user->username,
            'method' => 'pin',
            'pin' => '042156',
            'remember' => true,
        ])->assertOk()->json('code');

        $this->post(route('mobile.auth.confirm'), ['code' => $code])
            ->assertRedirect(route('ujian.siswa.index'))
            ->assertCookieMissing(Auth::guard()->getRecallerName());
        $this->assertAuthenticatedAs($user);
    }

    public function test_password_reset_requirement_is_applied_before_dashboard(): void
    {
        $user = $this->account(['must_change_password' => true]);

        $this->post(route('mobile.auth.confirm'), ['code' => $this->issue($user->username)])
            ->assertRedirect(route('ganti.password'));
    }

    public function test_browser_session_for_another_account_is_not_replaced(): void
    {
        $user = $this->account();
        $other = $this->account(['username' => 'akun_lain']);
        $code = $this->issue($user->username);

        $this->actingAs($other)->post(route('mobile.auth.preview'), ['code' => $code])->assertStatus(409);
        $this->post(route('mobile.auth.confirm'), ['code' => $code])->assertStatus(409);
        $this->assertAuthenticatedAs($other);
    }

    public function test_grants_expire_and_are_revoked_when_password_changes(): void
    {
        $user = $this->account();
        $changed = $this->issue($user->username);
        $user->update(['password' => 'SandiDummyBaru']);

        $this->post(route('mobile.auth.confirm'), ['code' => $changed])->assertStatus(410);

        $expired = $this->issue($user->username, 'SandiDummyBaru');
        $this->travel(121)->seconds();

        $this->post(route('mobile.auth.preview'), ['code' => $expired])->assertStatus(410);
        $this->assertGuest();
    }

    public function test_invalid_input_and_failed_credentials_are_handled_and_rate_limited(): void
    {
        $user = $this->account();
        $this->postJson(route('mobile.auth.login'), [
            'credential' => ['invalid'],
            'method' => 'pin',
            'pin' => '1234',
        ])->assertUnprocessable()->assertJsonValidationErrors(['credential', 'pin']);

        $invalidPin = ['credential' => $user->username, 'method' => 'pin', 'pin' => '111111'];

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->postJson(route('mobile.auth.login'), $invalidPin)
                ->assertUnauthorized()
                ->assertJsonMissingPath('code');
        }

        $this->postJson(route('mobile.auth.login'), $invalidPin)->assertStatus(429);
        $this->assertGuest();
    }

    public function test_fcm_token_is_registered_only_after_valid_credentials(): void
    {
        $guru = $this->account();
        $siswa = $this->account(['username' => 'dummy_siswa', 'identifier' => '808080', 'access' => 'siswa']);
        $token = 'fcm-dummy-'.str_repeat('a', 150);

        // Kredensial salah: token tidak boleh tersimpan.
        $this->postJson(route('mobile.auth.login'), [
            'credential' => $guru->username, 'method' => 'password', 'password' => 'salah', 'fcm_token' => $token,
        ])->assertUnauthorized();
        $this->assertDatabaseCount('user_fcm_tokens', 0);

        // Login sukses: token tersimpan untuk user itu sebagai perangkat android.
        $this->postJson(route('mobile.auth.login'), [
            'credential' => $guru->username, 'method' => 'password', 'password' => 'SandiDummyUji', 'fcm_token' => $token,
        ])->assertOk()->assertJsonStructure(['code']);
        $this->assertDatabaseHas('user_fcm_tokens', ['token' => $token, 'user_uuid' => $guru->uuid, 'device_type' => 'android']);

        // HP yang sama login akun lain lewat PIN: token pindah, tidak terduplikasi.
        $this->postJson(route('mobile.auth.login'), [
            'credential' => $siswa->username, 'method' => 'pin', 'pin' => '042156', 'fcm_token' => $token,
        ])->assertOk();
        $this->assertDatabaseCount('user_fcm_tokens', 1);
        $this->assertDatabaseHas('user_fcm_tokens', ['token' => $token, 'user_uuid' => $siswa->uuid]);

        // Token terlalu panjang ditolak validasi; login tanpa token tetap jalan.
        $this->postJson(route('mobile.auth.login'), [
            'credential' => $guru->username, 'method' => 'password', 'password' => 'SandiDummyUji', 'fcm_token' => str_repeat('b', 513),
        ])->assertUnprocessable()->assertJsonValidationErrors(['fcm_token']);
        $this->postJson(route('mobile.auth.login'), [
            'credential' => $guru->username, 'method' => 'password', 'password' => 'SandiDummyUji',
        ])->assertOk();
        $this->assertDatabaseCount('user_fcm_tokens', 1);
    }

    public function test_legacy_web_password_and_pin_still_create_normal_sessions(): void
    {
        $user = $this->account();

        $this->post(route('login.post'), [
            'credential' => $user->username,
            'password' => 'SandiDummyUji',
        ])->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($user);

        $this->post(route('logout'))->assertRedirect(route('login'));
        $this->postJson(route('login.pin'), [
            'credential' => $user->username,
            'pin' => '042156',
        ])->assertOk()->assertJsonPath('redirect', route('dashboard'));
        $this->assertAuthenticatedAs($user);
    }

    public function test_biometric_token_requires_opt_in_and_valid_credentials(): void
    {
        $user = $this->account();
        $payload = [
            'credential' => $user->username,
            'method' => 'password',
            'password' => 'SandiDummyUji',
        ];

        $this->postJson(route('mobile.auth.login'), $payload)->assertOk()->assertJsonMissingPath('biometric_token');
        $this->postJson(route('mobile.auth.login'), [
            ...$payload, 'enroll_biometric' => true, 'password' => 'salah',
        ])->assertUnauthorized()->assertJsonMissingPath('biometric_token');
        $user->update(['must_change_password' => true]);
        $this->postJson(route('mobile.auth.login'), [
            ...$payload, 'enroll_biometric' => true,
        ])->assertOk()->assertJsonMissingPath('biometric_token');
    }

    public function test_biometric_login_reuses_browser_confirmation_for_its_own_account(): void
    {
        $user = $this->account(['access' => 'siswa']);
        $other = $this->account(['username' => 'dummy_lain']);
        ModeUjian::aktifkan();

        $token = $this->enrollBiometric($user);
        $code = $this->postJson(route('mobile.auth.biometric'), [
            'credential' => $other->username,
        ], ['Authorization' => 'Bearer '.$token])->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')->json('code');
        $this->assertGuest();

        $this->post(route('mobile.auth.preview'), ['code' => $code])->assertOk()->assertSee('••••_app');
        $this->post(route('mobile.auth.confirm'), ['code' => $code])
            ->assertRedirect(route('ujian.siswa.index'))
            ->assertCookieMissing(Auth::guard()->getRecallerName());
        $this->assertAuthenticatedAs($user);
        $this->post(route('mobile.auth.confirm'), ['code' => $code])->assertStatus(410);
    }

    public function test_biometric_revocation_invalidates_token_and_unconfirmed_browser_code(): void
    {
        $token = $this->enrollBiometric($this->account());
        $headers = ['Authorization' => 'Bearer '.$token];
        $code = $this->postJson(route('mobile.auth.biometric'), [], $headers)->assertOk()->json('code');

        $this->deleteJson(route('mobile.auth.biometric.revoke'), [], $headers)->assertNoContent();
        $this->deleteJson(route('mobile.auth.biometric.revoke'), [], $headers)->assertNoContent();
        $this->postJson(route('mobile.auth.biometric'), [], $headers)->assertUnauthorized();
        $this->post(route('mobile.auth.confirm'), ['code' => $code])->assertStatus(410);
        $this->assertGuest();
    }

    public function test_biometric_token_expires_and_is_invalidated_by_credential_changes(): void
    {
        $user = $this->account();
        $oldToken = $this->enrollBiometric($user);
        $user->update(['pin' => Hash::make('216540')]);
        $this->postJson(route('mobile.auth.biometric'), [], [
            'Authorization' => 'Bearer '.$oldToken,
        ])->assertUnauthorized();

        $token = $this->enrollBiometric($user);
        $this->travel(31)->days();
        $this->postJson(route('mobile.auth.biometric'), [], [
            'Authorization' => 'Bearer '.$token,
        ])->assertUnauthorized();
    }

    public function test_web_logout_removes_fcm_token_registered_by_mobile_login(): void
    {
        $user = $this->account();
        $other = $this->account(['username' => 'dummy_lain', 'identifier' => '808080']);
        $token = 'fcm-dummy-'.str_repeat('c', 150);
        $otherToken = 'fcm-dummy-'.str_repeat('d', 150);

        $code = $this->postJson(route('mobile.auth.login'), [
            'credential' => $user->username, 'method' => 'password', 'password' => 'SandiDummyUji', 'fcm_token' => $token,
        ])->assertOk()->json('code');
        $this->postJson(route('mobile.auth.login'), [
            'credential' => $other->username, 'method' => 'password', 'password' => 'SandiDummyUji', 'fcm_token' => $otherToken,
        ])->assertOk();

        $this->post(route('mobile.auth.confirm'), ['code' => $code])->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($user);

        $this->post(route('logout'))->assertRedirect(route('login'));
        $this->assertGuest();
        $this->assertDatabaseMissing('user_fcm_tokens', ['token' => $token]);
        $this->assertDatabaseHas('user_fcm_tokens', ['token' => $otherToken, 'user_uuid' => $other->uuid]);
    }

    public function test_web_logout_keeps_fcm_token_that_moved_to_another_account(): void
    {
        $user = $this->account();
        $other = $this->account(['username' => 'dummy_lain', 'identifier' => '808080']);
        $token = 'fcm-dummy-'.str_repeat('e', 150);

        $code = $this->postJson(route('mobile.auth.login'), [
            'credential' => $user->username, 'method' => 'password', 'password' => 'SandiDummyUji', 'fcm_token' => $token,
        ])->assertOk()->json('code');
        $this->post(route('mobile.auth.confirm'), ['code' => $code])->assertRedirect(route('dashboard'));

        // HP yang sama lalu dipakai login akun lain: token pindah ke akun itu.
        $this->postJson(route('mobile.auth.login'), [
            'credential' => $other->username, 'method' => 'password', 'password' => 'SandiDummyUji', 'fcm_token' => $token,
        ])->assertOk();

        $this->post(route('logout'))->assertRedirect(route('login'));
        $this->assertDatabaseHas('user_fcm_tokens', ['token' => $token, 'user_uuid' => $other->uuid]);
    }

    public function test_biometric_login_session_also_removes_fcm_token_on_logout(): void
    {
        $user = $this->account();
        $token = 'fcm-dummy-'.str_repeat('f', 150);
        $biometric = $this->enrollBiometric($user);

        $code = $this->postJson(route('mobile.auth.biometric'), ['fcm_token' => $token], [
            'Authorization' => 'Bearer '.$biometric,
        ])->assertOk()->json('code');
        $this->post(route('mobile.auth.confirm'), ['code' => $code])->assertRedirect(route('dashboard'));
        $this->assertDatabaseHas('user_fcm_tokens', ['token' => $token, 'user_uuid' => $user->uuid]);

        $this->post(route('logout'))->assertRedirect(route('login'));
        $this->assertDatabaseMissing('user_fcm_tokens', ['token' => $token]);
    }

    public function test_biometric_rate_limit_blocks_invalid_burst_without_blocking_other_nat_users(): void
    {
        $userA = $this->account();
        $userB = $this->account(['username' => 'dummy_nat', 'identifier' => '707070']);
        $tokenA = $this->enrollBiometric($userA);
        $tokenB = $this->enrollBiometric($userB);

        for ($i = 0; $i < 30; $i++) {
            $this->postJson(route('mobile.auth.biometric'), [], [
                'Authorization' => 'Bearer '.str_repeat('x', 64),
            ])->assertUnauthorized();
        }

        $this->postJson(route('mobile.auth.biometric'), [], [
            'Authorization' => 'Bearer '.str_repeat('x', 64),
        ])->assertStatus(429);

        // User lain di IP NAT yang sama tetap dapat login dengan token biometrik yang valid.
        $this->postJson(route('mobile.auth.biometric'), [], [
            'Authorization' => 'Bearer '.$tokenA,
        ])->assertOk()->assertJsonStructure(['code']);
        $this->postJson(route('mobile.auth.biometric'), [], [
            'Authorization' => 'Bearer '.$tokenB,
        ])->assertOk()->assertJsonStructure(['code']);
    }

    private function enrollBiometric(User $user): string
    {
        return $this->postJson(route('mobile.auth.login'), [
            'credential' => $user->username,
            'method' => 'password',
            'password' => 'SandiDummyUji',
            'enroll_biometric' => true,
        ])->assertOk()->assertJsonStructure(['code', 'biometric_token'])->json('biometric_token');
    }

    private function account(array $attributes = []): User
    {
        return User::create($attributes + [
            'username' => 'dummy_app',
            'identifier' => '909090',
            'password' => 'SandiDummyUji',
            'pin' => Hash::make('042156'),
            'access' => 'admin',
        ]);
    }

    private function issue(string $credential, string $password = 'SandiDummyUji'): string
    {
        return $this->postJson(route('mobile.auth.login'), [
            'credential' => $credential,
            'method' => 'password',
            'password' => $password,
            'remember' => true,
        ])->assertOk()->assertHeader('Cache-Control', 'no-store, private')->json('code');
    }
}
