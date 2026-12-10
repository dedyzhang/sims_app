<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** Widget AI generatif hanya untuk peran yang diizinkan route-nya; konten AI bisa dilaporkan. */
class LaporanAiTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $access): User
    {
        return User::create(['username' => 'UJI-ai-' . $access, 'password' => Hash::make('password'), 'access' => $access]);
    }

    public function test_siswa_dan_ortu_tidak_melihat_widget_ai_yang_ditolak_route(): void
    {
        foreach (['siswa', 'orangtua'] as $peran) {
            $u = $this->user($peran);
            $this->actingAs($u)->get('/dashboard')->assertOk()->assertDontSee('AI Asisten SIMS');
            $this->actingAs($u)->postJson('/ai/chat', ['message' => 'halo'])->assertForbidden();
        }
    }

    public function test_guru_melihat_widget_ai_dengan_tautan_laporan(): void
    {
        $this->actingAs($this->user('guru'))->get('/dashboard')->assertOk()
            ->assertSee('AI Asisten SIMS')
            ->assertSee('Laporkan jawaban AI')
            ->assertSee('kategori=konten_ai', false);
    }

    public function test_formulir_masukan_terisi_dari_tautan_laporan_dan_tersimpan(): void
    {
        $guru = $this->user('guru');
        $this->actingAs($guru)->get('/masukan/buat?kategori=konten_ai&subjek=Laporan+jawaban+AI%3A+AI+Asisten+SIMS')
            ->assertOk()
            ->assertSee('value="konten_ai" selected', false)
            ->assertSee('Laporan jawaban AI: AI Asisten SIMS');

        $this->actingAs($guru)->post('/masukan', [
            'category' => 'konten_ai',
            'subject' => 'Laporan jawaban AI: AI Asisten SIMS',
            'message' => 'Jawaban AI berisi informasi yang tidak pantas untuk siswa.',
        ])->assertRedirect();
        $this->assertDatabaseHas('user_feedback', ['category' => 'konten_ai', 'user_uuid' => $guru->uuid]);
    }

    public function test_kategori_tak_dikenal_diabaikan(): void
    {
        $this->actingAs($this->user('guru'))->get('/masukan/buat?kategori=bukan_kategori')->assertOk()->assertDontSee('value="bukan_kategori"', false)->assertDontSee('selected>Laporan Konten AI', false);
    }
}
