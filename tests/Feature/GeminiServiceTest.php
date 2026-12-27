<?php

namespace Tests\Feature;

use App\Exceptions\AiProviderUnavailableException;
use App\Services\GeminiService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

class GeminiServiceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config()->set('cache.default', 'array');
        Cache::flush();
        config()->set('ai.provider', 'gemini');
        config()->set('ai.api_key', 'test-key');
        config()->set('ai.model', 'gemini-test');
        config()->set('ai.fallback_models', []);
        // Router provider dimatikan secara default agar tiap skenario menguji satu provider;
        // perilaku failover diuji terpisah di test router di bawah.
        config()->set('ai.fallback_providers', []);
        config()->set('ai.free_tier_only', true);
        config()->set('ai.openrouter.api_key', 'openrouter-test-key');
        config()->set('ai.openrouter.base_url', 'https://openrouter.ai/api/v1');
        config()->set('ai.openrouter.model', 'openrouter/free');
        config()->set('ai.openrouter.fallback_models', []);
        config()->set('ai.openrouter.free_only', true);
        config()->set('ai.openrouter.site_url', 'http://localhost');
        config()->set('ai.openrouter.site_name', 'SIMS Test');
        config()->set('ai.ninerouter.api_key', 'ninerouter-test-key');
        config()->set('ai.ninerouter.base_url', 'http://127.0.0.1:20128/v1');
        config()->set('ai.ninerouter.model', 'FL-OpenCode');
        config()->set('ai.ninerouter.fallback_models', []);
    }

    /**
     * Kuota free tier Gemini = jumlah request per model per hari. Saat model utama
     * habis, fitur harus pindah ke model cadangan (ember kuota terpisah), bukan gagal.
     */
    public function test_kuota_model_utama_habis_pindah_ke_model_cadangan(): void
    {
        config()->set('ai.model', 'gemini-3.5-flash');
        config()->set('ai.fallback_models', ['gemini-3.1-flash-lite']);

        Http::fake([
            '*gemini-3.5-flash*' => Http::response($this->kuotaHarianHabis(), 429),
            '*gemini-3.1-flash-lite*' => Http::response($this->jawabanSukses('RPM cadangan')),
        ]);

        $result = app(GeminiService::class)->generate('Buat RPM');

        $this->assertSame('RPM cadangan', $result['text']);
        // Model yang dilaporkan harus model yang BENAR-BENAR dipakai (untuk audit ai_usage_logs).
        $this->assertSame('gemini-3.1-flash-lite', $result['model']);
    }

    /** Retry pada 429 justru memotong kuota harian lagi — permintaan yang ditolak jangan diulang. */
    public function test_permintaan_yang_kena_kuota_tidak_diulang(): void
    {
        config()->set('ai.retries', 3);

        Http::fake(['*' => Http::response($this->kuotaHarianHabis(), 429)]);

        try {
            app(GeminiService::class)->generate('Buat RPM');
        } catch (RuntimeException $e) {
            // diharapkan gagal
        }

        $terkirim = 0;
        Http::assertSent(function () use (&$terkirim) {
            $terkirim++;

            return true;
        });
        $this->assertSame(1, $terkirim, 'Permintaan 429 tidak boleh diulang: tiap percobaan memotong kuota.');
    }

    public function test_semua_model_habis_memberi_pesan_kuota_harian(): void
    {
        config()->set('ai.fallback_models', ['gemini-cadangan']);

        Http::fake(['*' => Http::response($this->kuotaHarianHabis(), 429)]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Kuota gratis');

        app(GeminiService::class)->generate('Buat RPM');
    }

    public function test_semua_model_free_habis_mengunci_panggilan_berikutnya_sampai_reset(): void
    {
        config()->set('ai.model', 'gemini-3.5-flash');
        config()->set('ai.fallback_models', ['gemini-3.1-flash-lite']);

        Http::fake(['*' => Http::response($this->kuotaHarianHabis(), 429)]);

        try {
            app(GeminiService::class)->generate('Buat RPM');
            $this->fail('Permintaan pertama seharusnya gagal karena semua model free habis.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('Kuota gratis', $e->getMessage());
        }

        try {
            app(GeminiService::class)->generate('Buat RPM lagi');
            $this->fail('Permintaan kedua seharusnya ditahan sampai reset kuota free tier.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('tidak akan mencoba lagi sampai kuota free tier reset', $e->getMessage());
            $this->assertStringContainsString('Perkiraan reset', $e->getMessage());
        }

        $terkirim = 0;
        Http::assertSent(function () use (&$terkirim) {
            $terkirim++;

            return true;
        });

        $this->assertSame(2, $terkirim, 'Hanya request pertama yang boleh mencoba model utama dan cadangan.');
    }

    /** Gemini 3 memakai thinkingLevel; 2.5 memakai thinkingBudget. Salah kunci = HTTP 400. */
    public function test_konfigurasi_berpikir_menyesuaikan_keluarga_model(): void
    {
        config()->set('ai.model', 'gemini-2.5-flash');

        Http::fake(['*' => Http::response($this->jawabanSukses('ok'))]);

        app(GeminiService::class)->generate('Buat RPM', ['thinking_level' => 'low']);

        Http::assertSent(function ($request) {
            $cfg = $request->data()['generationConfig']['thinkingConfig'] ?? [];

            return array_key_exists('thinkingBudget', $cfg)
                && $cfg['thinkingBudget'] === 0
                && ! array_key_exists('thinkingLevel', $cfg);
        });
    }

    public function test_openrouter_free_model_menggunakan_endpoint_chat_completion(): void
    {
        config()->set('ai.provider', 'openrouter');
        config()->set('ai.openrouter.model', 'openrouter/free');

        Http::fake([
            'https://openrouter.ai/api/v1/chat/completions' => Http::response($this->jawabanOpenRouterSukses('Soal berhasil dibuat')),
        ]);

        $result = app(GeminiService::class)->generate('Buat soal', [
            'system' => 'Instruksi khusus guru.',
            'max_output_tokens' => 512,
        ]);

        $this->assertSame('Soal berhasil dibuat', $result['text']);
        $this->assertSame('openrouter/free', $result['model']);
        $this->assertSame(12, $result['prompt_tokens']);
        $this->assertSame(8, $result['completion_tokens']);

        Http::assertSent(function ($request) {
            $data = $request->data();

            return $request->url() === 'https://openrouter.ai/api/v1/chat/completions'
                && $request->hasHeader('Authorization', 'Bearer openrouter-test-key')
                && ($data['model'] ?? null) === 'openrouter/free'
                && ($data['max_tokens'] ?? null) === 512
                && ($data['stream'] ?? null) === false
                && ($data['messages'][0]['role'] ?? null) === 'system'
                && ($data['messages'][1]['content'] ?? null) === 'Buat soal';
        });
    }

    public function test_ninerouter_menggunakan_endpoint_chat_completion(): void
    {
        config()->set('ai.provider', 'ninerouter');

        Http::fake([
            'http://127.0.0.1:20128/v1/chat/completions' => Http::response($this->jawabanOpenRouterSukses('Jawaban 9Router', 'FL-OpenCode')),
        ]);

        $result = app(GeminiService::class)->generate('Halo');

        $this->assertSame('Jawaban 9Router', $result['text']);
        $this->assertSame('FL-OpenCode', $result['model']);

        Http::assertSent(function ($request) {
            $data = $request->data();

            return $request->url() === 'http://127.0.0.1:20128/v1/chat/completions'
                && $request->hasHeader('Authorization', 'Bearer ninerouter-test-key')
                && ($data['model'] ?? null) === 'FL-OpenCode'
                && ($data['stream'] ?? null) === false;
        });
    }

    public function test_ninerouter_kuota_habis_dialihkan_ke_openrouter(): void
    {
        config()->set('ai.provider', 'ninerouter');
        config()->set('ai.fallback_providers', ['openrouter']);

        Http::fake([
            'http://127.0.0.1:20128/v1/chat/completions' => Http::response(['error' => ['message' => 'rate limit']], 429),
            'https://openrouter.ai/api/v1/chat/completions' => Http::response($this->jawabanOpenRouterSukses('Cadangan OpenRouter')),
        ]);

        $result = app(GeminiService::class)->generate('Halo');

        $this->assertSame('Cadangan OpenRouter', $result['text']);
        $this->assertSame('openrouter/free', $result['model']);
    }

    public function test_openrouter_free_only_menolak_model_berbayar_sebelum_request_terkirim(): void
    {
        config()->set('ai.provider', 'openrouter');
        config()->set('ai.openrouter.model', 'google/gemini-3.1-flash');
        Http::fake();

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('free-only aktif');

        try {
            app(GeminiService::class)->generate('Buat soal');
        } finally {
            Http::assertNothingSent();
        }
    }

    public function test_openrouter_429_pindah_ke_model_free_cadangan(): void
    {
        config()->set('ai.provider', 'openrouter');
        config()->set('ai.openrouter.model', 'qwen/qwen3-coder:free');
        config()->set('ai.openrouter.fallback_models', ['openrouter/free']);

        Http::fake([
            'https://openrouter.ai/api/v1/chat/completions' => Http::sequence()
                ->push(['error' => ['message' => 'Rate limit exceeded']], 429)
                ->push($this->jawabanOpenRouterSukses('Jawaban cadangan'), 200),
        ]);

        $result = app(GeminiService::class)->generate('Buat soal');

        $this->assertSame('Jawaban cadangan', $result['text']);
        $this->assertSame('openrouter/free', $result['model']);

        $models = [];
        Http::assertSent(function ($request) use (&$models) {
            $models[] = $request->data()['model'] ?? null;

            return true;
        });

        $this->assertSame(['qwen/qwen3-coder:free', 'openrouter/free'], $models);
    }

    /**
     * Router provider: saat kuota Gemini habis, guru tidak boleh melihat error —
     * permintaan dialihkan ke provider cadangan yang punya jatah sendiri.
     */
    public function test_kuota_provider_utama_habis_dialihkan_ke_provider_cadangan(): void
    {
        config()->set('ai.fallback_providers', ['openrouter']);

        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::response($this->kuotaHarianHabis(), 429),
            'https://openrouter.ai/api/v1/chat/completions' => Http::response($this->jawabanOpenRouterSukses('Jawaban dari cadangan')),
        ]);

        $result = app(GeminiService::class)->generate('Buat soal');

        $this->assertSame('Jawaban dari cadangan', $result['text']);
        $this->assertSame('openrouter/free', $result['model']);
    }

    /** OpenRouter utama: bila kuota free habis (429), langsung dialihkan ke Gemini. */
    public function test_kuota_openrouter_habis_dialihkan_ke_gemini(): void
    {
        config()->set('ai.provider', 'openrouter');
        config()->set('ai.fallback_providers', ['gemini']);
        config()->set('ai.openrouter.free_daily_limit', 50);

        Http::fake([
            'https://openrouter.ai/api/v1/chat/completions' => Http::response([
                'error' => ['message' => 'Rate limit exceeded'],
            ], 429),
            'https://generativelanguage.googleapis.com/*' => Http::response($this->jawabanSukses('Jawaban dari Gemini')),
        ]);

        $result = app(GeminiService::class)->generate('Buat soal');

        $this->assertSame('Jawaban dari Gemini', $result['text']);
        $this->assertSame('gemini-test', $result['model']);
    }

    /** Provider utama down (5xx) juga layak dialihkan, bukan dilempar ke guru. */
    public function test_provider_utama_error_server_dialihkan_ke_provider_cadangan(): void
    {
        config()->set('ai.fallback_providers', ['openrouter']);

        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::response(['error' => ['message' => 'Service unavailable']], 503),
            'https://openrouter.ai/api/v1/chat/completions' => Http::response($this->jawabanOpenRouterSukses('Jawaban dari cadangan')),
        ]);

        $this->assertSame('Jawaban dari cadangan', app(GeminiService::class)->generate('Buat soal')['text']);
    }

    /** Kesalahan permintaan (4xx selain 429) bukan urusan kuota — jangan buang kuota cadangan. */
    public function test_kesalahan_permintaan_tidak_dialihkan_ke_provider_cadangan(): void
    {
        config()->set('ai.fallback_providers', ['openrouter']);

        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::response(['error' => ['message' => 'Invalid argument']], 400),
            'https://openrouter.ai/api/v1/chat/completions' => Http::response($this->jawabanOpenRouterSukses('Tidak boleh terpakai')),
        ]);

        try {
            app(GeminiService::class)->generate('Buat soal');
            $this->fail('Kesalahan permintaan seharusnya dilempar, bukan dialihkan.');
        } catch (RuntimeException) {
            Http::assertNotSent(fn ($request) => str_contains($request->url(), 'openrouter.ai'));
        }
    }

    /** Provider cadangan tanpa API key dilewati, bukan dicoba lalu gagal. */
    public function test_provider_cadangan_tanpa_api_key_dilewati(): void
    {
        config()->set('ai.fallback_providers', ['openrouter']);
        config()->set('ai.openrouter.api_key', null);

        Http::fake(['*' => Http::response($this->kuotaHarianHabis(), 429)]);

        $this->expectException(RuntimeException::class);

        try {
            app(GeminiService::class)->generate('Buat soal');
        } finally {
            Http::assertNotSent(fn ($request) => str_contains($request->url(), 'openrouter.ai'));
        }
    }

    /** Bila semua provider gagal, pesan harus menyebut kegagalan cadangan juga. */
    public function test_semua_provider_gagal_pesannya_menyebut_cadangan(): void
    {
        config()->set('ai.fallback_providers', ['openrouter']);

        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::response($this->kuotaHarianHabis(), 429),
            'https://openrouter.ai/api/v1/chat/completions' => Http::response(['error' => ['message' => 'Rate limit exceeded']], 429),
        ]);

        try {
            app(GeminiService::class)->generate('Buat soal');
            $this->fail('Semua provider gagal seharusnya melempar exception.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('Layanan cadangan AI Asisten SIMS juga gagal', $e->getMessage());
        }
    }

    private function jawabanOpenRouterSukses(string $teks, ?string $model = null): array
    {
        $payload = [
            'choices' => [[
                'finish_reason' => 'stop',
                'message' => ['content' => $teks],
            ]],
            'usage' => ['prompt_tokens' => 12, 'completion_tokens' => 8],
        ];

        if ($model !== null) {
            $payload['model'] = $model;
        }

        return $payload;
    }

    private function jawabanSukses(string $teks): array
    {
        return [
            'candidates' => [[
                'finishReason' => 'STOP',
                'content' => ['parts' => [['text' => $teks]]],
            ]],
            'usageMetadata' => ['promptTokenCount' => 10, 'candidatesTokenCount' => 5],
        ];
    }

    private function kuotaHarianHabis(): array
    {
        return [
            'error' => [
                'code' => 429,
                'status' => 'RESOURCE_EXHAUSTED',
                'message' => 'You exceeded your current quota.',
                'details' => [[
                    '@type' => 'type.googleapis.com/google.rpc.QuotaFailure',
                    'violations' => [[
                        'quotaMetric' => 'generativelanguage.googleapis.com/generate_content_free_tier_requests',
                        'quotaId' => 'GenerateRequestsPerDayPerProjectPerModel-FreeTier',
                        'quotaValue' => '20',
                    ]],
                ]],
            ],
        ];
    }

    public function test_catatan_berpikir_model_tidak_ikut_ke_jawaban(): void
    {
        Http::fake([
            '*' => Http::response([
                'candidates' => [[
                    'finishReason' => 'STOP',
                    'content' => ['parts' => [
                        ['text' => 'Need to double-check the format here.', 'thought' => true],
                        ['text' => 'PERENCANAAN PEMBELAJARAN MENDALAM'],
                    ]],
                ]],
                'usageMetadata' => ['promptTokenCount' => 10, 'candidatesTokenCount' => 5],
            ]),
        ]);

        $result = app(GeminiService::class)->generate('Buat RPM');

        $this->assertSame('PERENCANAAN PEMBELAJARAN MENDALAM', $result['text']);
        $this->assertStringNotContainsString('Need to double-check', $result['text']);
    }

    public function test_jawaban_terpotong_max_tokens_tanpa_auto_continue_mengembalikan_parsial(): void
    {
        Http::fake([
            '*' => Http::response([
                'candidates' => [[
                    'finishReason' => 'MAX_TOKENS',
                    'content' => ['parts' => [['text' => 'IDENTIFIKASI Murid: Fase C, kelas 5 SD yang']]],
                ]],
                'usageMetadata' => ['promptTokenCount' => 10, 'candidatesTokenCount' => 4096],
            ]),
        ]);

        // Tanpa auto_continue: partial tetap dikembalikan (flag truncated) agar
        // pemakaian token bisa dilog dan guru tidak kehilangan teks yang sudah dibayar.
        $result = app(GeminiService::class)->generate('Buat RPM');

        $this->assertStringContainsString('IDENTIFIKASI Murid: Fase C', $result['text']);
        $this->assertTrue($result['truncated'] ?? false);
        $this->assertSame(1, $result['api_calls'] ?? 0);
        $this->assertCount(1, $result['chunks'] ?? []);
    }

    public function test_jawaban_terpotong_dilanjutkan_otomatis_bila_auto_continue_aktif(): void
    {
        Http::fake([
            '*' => Http::sequence()
                ->push([
                    'candidates' => [[
                        'finishReason' => 'MAX_TOKENS',
                        'content' => ['parts' => [['text' => 'IDENTIFIKASI Murid: Fase C']]],
                    ]],
                    'usageMetadata' => ['promptTokenCount' => 10, 'candidatesTokenCount' => 4000],
                ])
                ->push([
                    'candidates' => [[
                        'finishReason' => 'STOP',
                        'content' => ['parts' => [['text' => "\nDESAIN PEMBELAJARAN\nTujuan pembelajaran lengkap."]]],
                    ]],
                    'usageMetadata' => ['promptTokenCount' => 12, 'candidatesTokenCount' => 120],
                ]),
        ]);

        $result = app(GeminiService::class)->generate('Buat RPM', [
            'auto_continue_on_max_tokens' => true,
            'max_continuations' => 2,
            'max_output_tokens' => 8192,
        ]);

        $this->assertStringContainsString('IDENTIFIKASI Murid: Fase C', $result['text']);
        $this->assertStringContainsString('DESAIN PEMBELAJARAN', $result['text']);
        $this->assertSame(1, $result['continuations'] ?? 0);
        $this->assertSame(2, $result['api_calls'] ?? 0);
        $this->assertCount(2, $result['chunks'] ?? []);
        Http::assertSentCount(2);
    }

    public function test_lanjutan_tidak_mengirim_ulang_body_materi_penuh(): void
    {
        $marker = 'MARKER_MATERI_UNIK_XYZ_'.str_repeat('isi-materi-panjang-', 40);
        $prompt = "Buat RPM siap pakai untuk guru.\n"
            ."Fokus/topik RPM: \"Ekosistem\".\n"
            ."Gunakan Bahasa Indonesia.\n\n"
            ."MATERI FILE:\n{$marker}\n\n"
            .'Format: IDENTIFIKASI + DESAIN + PENGALAMAN BELAJAR.';

        Http::fake([
            '*' => Http::sequence()
                ->push([
                    'candidates' => [[
                        'finishReason' => 'MAX_TOKENS',
                        'content' => ['parts' => [['text' => 'IDENTIFIKASI Murid: awal dokumen ']]],
                    ]],
                    'usageMetadata' => ['promptTokenCount' => 100, 'candidatesTokenCount' => 4000],
                ])
                ->push([
                    'candidates' => [[
                        'finishReason' => 'STOP',
                        'content' => ['parts' => [['text' => 'DESAIN PEMBELAJARAN lengkap.']]],
                    ]],
                    'usageMetadata' => ['promptTokenCount' => 40, 'candidatesTokenCount' => 80],
                ]),
        ]);

        $result = app(GeminiService::class)->generate($prompt, [
            'auto_continue_on_max_tokens' => true,
            'max_continuations' => 2,
        ]);

        $this->assertStringContainsString('DESAIN PEMBELAJARAN', $result['text']);
        Http::assertSentCount(2);

        $requests = Http::recorded();
        $this->assertCount(2, $requests);

        $firstBody = json_encode($requests[0][0]->data());
        $secondBody = json_encode($requests[1][0]->data());

        $this->assertStringContainsString($marker, $firstBody);
        // Hop lanjutan: body materi diganti recap, bukan di-replay penuh.
        $this->assertStringNotContainsString($marker, $secondBody);
        $this->assertStringContainsString('Materi sumber dihilangkan', $secondBody);
        $this->assertStringContainsString('Lanjutkan dokumen', $secondBody);
    }

    public function test_lanjutan_menyatukan_overlap_duplikat_di_teks(): void
    {
        Http::fake([
            '*' => Http::sequence()
                ->push([
                    'candidates' => [[
                        'finishReason' => 'MAX_TOKENS',
                        'content' => ['parts' => [['text' => 'LAMPIRAN 1: Soal pilihan ganda tentang ekosistem']]],
                    ]],
                    'usageMetadata' => ['promptTokenCount' => 10, 'candidatesTokenCount' => 100],
                ])
                ->push([
                    'candidates' => [[
                        'finishReason' => 'STOP',
                        'content' => ['parts' => [['text' => 'tentang ekosistem hutan. 1. Pilihan A']]],
                    ]],
                    'usageMetadata' => ['promptTokenCount' => 8, 'candidatesTokenCount' => 20],
                ]),
        ]);

        $result = app(GeminiService::class)->generate('Buat RPM', [
            'auto_continue_on_max_tokens' => true,
            'max_continuations' => 2,
        ]);

        $this->assertSame(
            'LAMPIRAN 1: Soal pilihan ganda tentang ekosistem hutan. 1. Pilihan A',
            $result['text'],
        );
    }

    public function test_max_continuations_habis_mengembalikan_teks_parsial_dengan_flag_truncated(): void
    {
        Http::fake([
            '*' => Http::sequence()
                ->push([
                    'candidates' => [[
                        'finishReason' => 'MAX_TOKENS',
                        'content' => ['parts' => [['text' => 'Bagian dokumen yang belum selesai']]],
                    ]],
                    'usageMetadata' => ['promptTokenCount' => 10, 'candidatesTokenCount' => 4096],
                ])
                ->push([
                    'candidates' => [[
                        'finishReason' => 'MAX_TOKENS',
                        'content' => ['parts' => [['text' => ' lanjutan masih terpotong']]],
                    ]],
                    'usageMetadata' => ['promptTokenCount' => 12, 'candidatesTokenCount' => 4096],
                ]),
        ]);

        $result = app(GeminiService::class)->generate('Buat RPM', [
            'auto_continue_on_max_tokens' => true,
            'max_continuations' => 1,
        ]);

        $this->assertStringContainsString('Bagian dokumen yang belum selesai', $result['text']);
        $this->assertTrue($result['truncated'] ?? false);
        $this->assertSame(2, $result['api_calls'] ?? 0);
        $this->assertCount(2, $result['chunks'] ?? []);
        Http::assertSentCount(2);
    }

    public function test_openrouter_length_dilanjutkan_otomatis(): void
    {
        config()->set('ai.provider', 'openrouter');

        Http::fake([
            'https://openrouter.ai/api/v1/chat/completions' => Http::sequence()
                ->push([
                    'choices' => [[
                        'finish_reason' => 'length',
                        'message' => ['content' => 'Bagian awal RPM'],
                    ]],
                    'usage' => ['prompt_tokens' => 20, 'completion_tokens' => 500],
                    'model' => 'openrouter/free',
                ])
                ->push([
                    'choices' => [[
                        'finish_reason' => 'stop',
                        'message' => ['content' => 'lanjutan sisa dokumen lengkap.'],
                    ]],
                    'usage' => ['prompt_tokens' => 30, 'completion_tokens' => 80],
                    'model' => 'openrouter/free',
                ]),
        ]);

        $result = app(GeminiService::class)->generate('Buat RPM', [
            'auto_continue_on_max_tokens' => true,
            'max_continuations' => 2,
        ]);

        $this->assertSame(
            'Bagian awal RPMlanjutan sisa dokumen lengkap.',
            $result['text'],
        );
        $this->assertSame(2, $result['api_calls'] ?? 0);
        Http::assertSentCount(2);
    }

    public function test_thinking_level_dan_batas_token_diteruskan_ke_gemini(): void
    {
        config()->set('ai.model', 'gemini-3.5-flash');

        Http::fake(['*' => Http::response($this->jawabanSukses('ok'))]);

        app(GeminiService::class)->generate('Buat RPM', [
            'thinking_level' => 'low',
            'max_output_tokens' => 8192,
        ]);

        Http::assertSent(function ($request) {
            $cfg = $request->data()['generationConfig'] ?? [];

            return ($cfg['thinkingConfig']['thinkingLevel'] ?? null) === 'low'
                && ($cfg['maxOutputTokens'] ?? null) === 8192;
        });
    }

    /** Server Google sibuk pada satu model (503): coba model cadangan, jangan langsung menyerah. */
    public function test_model_sibuk_pindah_ke_model_cadangan(): void
    {
        config()->set('ai.model', 'gemini-3.5-flash');
        config()->set('ai.fallback_models', ['gemini-3.1-flash-lite']);
        Http::fake([
            '*gemini-3.5-flash*' => Http::response($this->modelSibuk(), 503),
            '*gemini-3.1-flash-lite*' => Http::response($this->jawabanSukses('Usulan cadangan')),
        ]);

        foreach (['server' => [], 'guru' => ['api_key' => 'kunci-guru', 'retries' => 1]] as $opsi) {
            $hasil = app(GeminiService::class)->generate('Buat usulan', $opsi);
            $this->assertSame('Usulan cadangan', $hasil['text']);
            $this->assertSame('gemini-3.1-flash-lite', $hasil['model']);
        }
    }

    /** Model yang sudah dicabut Google (404) dilewati, tidak menghentikan rantai. */
    public function test_model_yang_sudah_tidak_tersedia_dilewati(): void
    {
        config()->set('ai.model', 'gemini-lama');
        config()->set('ai.fallback_models', ['gemini-3.1-flash-lite']);
        Http::fake([
            '*gemini-lama*' => Http::response(['error' => ['message' => 'no longer available']], 404),
            '*gemini-3.1-flash-lite*' => Http::response($this->jawabanSukses('Tetap jalan')),
        ]);

        $this->assertSame('Tetap jalan', app(GeminiService::class)->generate('Buat usulan', ['api_key' => 'kunci-guru'])['text']);
    }

    /** Semua sibuk, termasuk bila ada model cadangan yang sudah dicabut: pesannya tetap "sibuk". */
    public function test_semua_model_sibuk_memberi_pesan_yang_jelas(): void
    {
        config()->set('ai.model', 'gemini-3.5-flash');
        config()->set('ai.fallback_models', ['gemini-2.5-flash', 'gemini-lama']);
        Http::fake([
            '*gemini-lama*' => Http::response(['error' => ['message' => 'no longer available']], 404),
            '*' => Http::response($this->modelSibuk(), 503),
        ]);

        $this->expectException(AiProviderUnavailableException::class);
        $this->expectExceptionMessage('Server Google sedang sibuk. Coba lagi beberapa menit.');
        app(GeminiService::class)->generate('Buat usulan', ['api_key' => 'kunci-guru', 'retries' => 1]);
    }

    /** Model yang diam sampai batas waktu dilewati, hanya bila pemanggil memintanya. */
    public function test_model_yang_lambat_pindah_ke_model_cadangan(): void
    {
        config()->set('ai.model', 'gemini-3.5-flash');
        config()->set('ai.fallback_models', ['gemini-3.1-flash-lite']);
        Http::fake(fn ($request) => str_contains($request->url(), 'gemini-3.5-flash')
            ? throw new ConnectionException('cURL error 28: Operation timed out after 60001 milliseconds')
            : Http::response($this->jawabanSukses('Usulan cadangan')));
        $opsi = ['api_key' => 'kunci-guru', 'retries' => 1];

        $hasil = app(GeminiService::class)->generate('Buat usulan', $opsi + ['switch_on_timeout' => true]);
        $this->assertSame(['Usulan cadangan', 'gemini-3.1-flash-lite'], [$hasil['text'], $hasil['model']]);

        $this->expectExceptionMessage('Gagal menghubungi layanan AI.');
        app(GeminiService::class)->generate('Buat usulan', $opsi);
    }

    public function test_semua_model_lambat_memberi_pesan_yang_jelas(): void
    {
        config()->set('ai.fallback_models', ['gemini-3.1-flash-lite']);
        $dicoba = 0;
        Http::fake(function () use (&$dicoba) {
            $dicoba++;
            throw new ConnectionException('cURL error 28: Operation timed out');
        });

        try {
            app(GeminiService::class)->generate('Buat usulan', ['api_key' => 'kunci-guru', 'retries' => 1, 'switch_on_timeout' => true]);
            $this->fail('Seharusnya gagal.');
        } catch (AiProviderUnavailableException $e) {
            $this->assertSame('AI terlalu lama menjawab. Coba lagi beberapa menit.', $e->getMessage());
            $this->assertSame(2, $dicoba);
        }
    }

    /** Internet putus: tidak ada gunanya mencoba model lain di server yang sama. */
    public function test_koneksi_putus_tidak_mencoba_model_lain(): void
    {
        config()->set('ai.fallback_models', ['gemini-3.1-flash-lite']);
        $dicoba = 0;
        Http::fake(function () use (&$dicoba) {
            $dicoba++;
            throw new ConnectionException('cURL error 6: Could not resolve host');
        });

        try {
            app(GeminiService::class)->generate('Buat usulan', ['api_key' => 'kunci-guru', 'retries' => 1, 'switch_on_timeout' => true]);
            $this->fail('Seharusnya gagal.');
        } catch (AiProviderUnavailableException) {
            $this->assertSame(1, $dicoba);
        }
    }

    /** Hanya model yang dicabut: salah konfigurasi, jadi tidak dialihkan diam-diam ke provider lain. */
    public function test_semua_model_dicabut_dilaporkan_sebagai_salah_konfigurasi(): void
    {
        config()->set('ai.fallback_providers', ['openrouter']);
        Http::fake(['https://generativelanguage.googleapis.com/*' => Http::response(['error' => ['message' => 'not found']], 404)]);

        try {
            app(GeminiService::class)->generate('Buat usulan');
            $this->fail('Seharusnya gagal.');
        } catch (RuntimeException $e) {
            $this->assertNotInstanceOf(AiProviderUnavailableException::class, $e);
            $this->assertStringContainsString('tidak tersedia lagi', $e->getMessage());
            Http::assertNotSent(fn ($request) => str_contains($request->url(), 'openrouter.ai'));
        }
    }

    /** Model dicabut tidak boleh menghalangi pindah ke kunci sekolah saat kuota kunci guru habis. */
    public function test_model_dicabut_tidak_menghalangi_kunci_sekolah(): void
    {
        config()->set('ai.model', 'gemini-3.5-flash');
        config()->set('ai.fallback_models', ['gemini-lama']);
        Http::fake(fn ($request) => match (true) {
            str_contains($request->url(), 'gemini-lama') => Http::response(['error' => ['message' => 'no longer available']], 404),
            str_contains($request->url(), 'kunci-guru') => Http::response($this->kuotaHarianHabis(), 429),
            default => Http::response($this->jawabanSukses('Kunci sekolah')),
        });

        $hasil = app(GeminiService::class)->generate('Buat usulan', ['api_key' => 'kunci-guru']);
        $this->assertSame('Kunci sekolah', $hasil['text']);
        $this->assertTrue($hasil['used_school_key']);
    }

    /** Baca foto dan PDF memakai rantai model yang sama. */
    public function test_baca_foto_dan_pdf_ikut_pindah_model_saat_sibuk(): void
    {
        config()->set('ai.model', 'gemini-3.5-flash');
        config()->set('ai.fallback_models', ['gemini-3.1-flash-lite']);
        Http::fake([
            '*gemini-3.5-flash*' => Http::response($this->modelSibuk(), 503),
            '*gemini-3.1-flash-lite*' => Http::response($this->jawabanSukses('Isi halaman')),
        ]);
        $ai = app(GeminiService::class);

        $this->assertSame('Isi halaman', $ai->visionText([['binary' => 'x', 'mime' => 'image/png']])['text']);
        $this->assertSame('Isi halaman', $ai->documentText([['binary' => '%PDF-1.4', 'mime' => 'application/pdf']])['text']);
    }

    private function modelSibuk(): array
    {
        return ['error' => ['code' => 503, 'status' => 'UNAVAILABLE', 'message' => 'This model is currently experiencing high demand.']];
    }
}
