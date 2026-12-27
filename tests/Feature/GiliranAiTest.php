<?php

namespace Tests\Feature;

use App\Models\Guru;
use App\Models\User;
use App\Services\GeminiService;
use App\Support\GiliranAi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use RuntimeException;
use Tests\TestCase;

/** Permintaan AI dibatasi supaya tidak menahan banyak proses server sekaligus. */
class GiliranAiTest extends TestCase
{
    use RefreshDatabase;

    private User $guru;

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('ai.max_concurrent', 2);
        config()->set('ai.total_timeout', 120);
        $this->guru = User::create(['username' => 'ga_'.Str::random(6), 'password' => Hash::make('password'), 'access' => 'guru']);
        Guru::create(['id_login' => $this->guru->uuid, 'nama' => 'Guru Contoh', 'nik' => Str::random(8), 'jk' => 'L', 'face_descriptor' => [0.1]]);
        $this->guru->setGeminiApiKey('kunci-uji-lokal');
        $this->guru->save();
    }

    private function minta(): TestResponse
    {
        return $this->actingAs($this->guru)->postJson(route('rpm.generate'), ['topik' => 'Salam', 'mapel' => 'Bahasa Inggris']);
    }

    private function aiMenjawab(int $kali): void
    {
        $this->mock(GeminiService::class)->shouldReceive('generate')->times($kali)
            ->andReturn(['text' => 'Isi RPM', 'model' => 'uji', 'prompt_tokens' => 1, 'completion_tokens' => 1]);
    }

    public function test_satu_guru_hanya_satu_permintaan(): void
    {
        $this->aiMenjawab(1);
        $jalan = GiliranAi::ambil($this->guru->uuid);
        $this->assertInstanceOf(GiliranAi::class, $jalan);

        $this->minta()->assertStatus(429)->assertJson(['ok' => false, 'penuh' => true, 'message' => 'Permintaan AI Anda sebelumnya masih berjalan. Tunggu sampai selesai, lalu coba lagi.']);
        $this->assertSame(0, RateLimiter::attempts('ai:rpm_digital_generate:'.$this->guru->uuid), 'Ditolak karena penuh tidak menghabiskan jatah.');

        unset($jalan);
        $this->minta()->assertOk();
    }

    public function test_guru_berikutnya_ditolak_bila_semua_tempat_terpakai(): void
    {
        $this->aiMenjawab(1);
        $lain = [GiliranAi::ambil('guru-1'), GiliranAi::ambil('guru-2')];

        $this->minta()->assertStatus(429)->assertJson(['penuh' => true, 'message' => 'AI sedang dipakai banyak guru. Tunggu sebentar, lalu coba lagi.']);
        $this->actingAs($this->guru)->post(route('rpm.generate-pdf'), ['file' => UploadedFile::fake()->create('materi.pdf', 10, 'application/pdf')], ['Accept' => 'application/json'])
            ->assertStatus(429)->assertJson(['penuh' => true]);

        unset($lain[0]);
        $this->minta()->assertOk();
    }

    public function test_giliran_dilepas_walau_ai_gagal(): void
    {
        $this->mock(GeminiService::class)->shouldReceive('generate')->times(3)->andThrow(new RuntimeException('Server Google sedang sibuk.'));
        foreach ([1, 2, 3] as $_) {
            $this->minta()->assertStatus(502)->assertJsonMissing(['penuh' => true]);
        }
        $this->assertInstanceOf(GiliranAi::class, GiliranAi::ambil($this->guru->uuid));
    }

    /** Proses yang mati (misalnya dihentikan hosting) tidak mengunci guru selamanya. */
    public function test_kunci_yang_tertinggal_kedaluwarsa(): void
    {
        $mati = GiliranAi::ambil($this->guru->uuid);
        $this->travel(140)->seconds();
        $this->assertInstanceOf(JsonResponse::class, GiliranAi::ambil($this->guru->uuid));
        $this->travel(15)->seconds();
        $baru = GiliranAi::ambil($this->guru->uuid);
        $this->assertInstanceOf(GiliranAi::class, $baru);

        unset($mati); // proses lama yang terlambat selesai tidak melepas kunci milik permintaan baru
        $this->assertInstanceOf(JsonResponse::class, GiliranAi::ambil($this->guru->uuid));
    }

    public function test_semua_model_dibatasi_waktu_total(): void
    {
        $this->freezeSecond();
        config()->set('ai.model', 'model-a');
        config()->set('ai.fallback_models', ['model-b', 'model-c', 'model-d']);
        config()->set('ai.total_timeout', 100);
        $batas = [];
        Http::fake(function ($request, $options) use (&$batas) {
            $batas[] = $options['timeout'];
            $this->travel($options['timeout'])->seconds();
            throw new ConnectionException('cURL error 28: Operation timed out');
        });

        try {
            app(GeminiService::class)->generate('Buat usulan', ['api_key' => 'kunci-uji-lokal', 'retries' => 1, 'timeout' => 60, 'switch_on_timeout' => true, 'deadline' => GiliranAi::tenggat()]);
            $this->fail('Seharusnya gagal.');
        } catch (RuntimeException $e) {
            $this->assertSame('AI terlalu lama menjawab. Coba lagi beberapa menit.', $e->getMessage());
        }
        $this->assertSame([60, 40], $batas);
    }
}
