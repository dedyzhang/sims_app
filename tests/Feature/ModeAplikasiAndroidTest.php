<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\AplikasiAndroid;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ModeAplikasiAndroidTest extends TestCase
{
    use RefreshDatabase;

    private const UA_APP = 'Mozilla/5.0 (Linux; Android 16; wv) Chrome/140 Mobile Safari/537.36 SimsApp/1';

    public function test_penanda_user_agent(): void
    {
        $req = fn (string $ua) => Request::create('/', 'GET', server: ['HTTP_USER_AGENT' => $ua]);
        $this->assertTrue(AplikasiAndroid::dari($req(self::UA_APP)));
        $this->assertFalse(AplikasiAndroid::dari($req('Mozilla/5.0 Chrome/140 Mobile Safari/537.36')));
        // Browser ujian punya penanda sendiri, bukan WebView utama.
        $this->assertFalse(AplikasiAndroid::dari($req('Mozilla/5.0 wv SIMS-SMP-Exam/1')));
    }

    public function test_dashboard_dari_aplikasi_tanpa_footer_situs(): void
    {
        $guru = User::create(['username' => 'UJI-app-guru', 'password' => Hash::make('password'), 'access' => 'guru']);

        $this->actingAs($guru)->withHeader('User-Agent', self::UA_APP)->get('/dashboard')
            ->assertOk()
            ->assertSee('data-sims-app="android"', false)
            ->assertDontSee('Seluruh hak cipta dilindungi');

        $this->actingAs($guru)->withHeader('User-Agent', 'Mozilla/5.0 Chrome/140')->get('/dashboard')
            ->assertOk()
            ->assertDontSee('data-sims-app="android"', false)
            ->assertSee('Seluruh hak cipta dilindungi');
    }
}
