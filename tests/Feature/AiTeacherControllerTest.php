<?php

namespace Tests\Feature;

use App\Models\AiTeacherHistory;
use App\Models\AiDocument;
use App\Models\AiUsageLog;
use App\Models\Setting;
use App\Models\User;
use App\Services\GeminiService;
use App\Support\SchoolLetterhead;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Mockery\MockInterface;
use Tests\TestCase;
use ZipArchive;

class AiTeacherControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Tes tool default memakai jalur Gemini (mock generate). Tes OpenRouter live meng-override sendiri.
        config()->set('ai.provider', 'gemini');
        config()->set('ai.api_key', 'gemini-test-key');
        config()->set('ai.fallback_providers', []);

        // Asisten Guru wajib API key pribadi; isi otomatis untuk staf yang generate AI.
        User::created(function (User $user) {
            if ($user->hasGeminiApiKey()) {
                return;
            }
            if (in_array($user->access, ['siswa', 'orangtua'], true)) {
                return;
            }
            $user->forceFill([
                'gemini_api_key' => \Illuminate\Support\Facades\Crypt::encryptString('AIzaSyTestPersonalKeyForFeatureTests01'),
                'gemini_api_key_hint' => 'ts01',
            ])->saveQuietly();
        });
    }

    public function test_generator_soal_bisa_memakai_materi_dari_file_docx(): void
    {
        $user = User::create([
            'username' => 'guru-ai',
            'password' => 'password',
            'access' => 'guru',
            'gemini_account' => 'guru@belajar.id',
        ]);

        $filePath = tempnam(sys_get_temp_dir(), 'quiz-docx');
        $this->makeDocx($filePath, 'Siklus air terdiri dari evaporasi, kondensasi, presipitasi, dan infiltrasi.');

        $capturedPrompt = '';
        $this->mock(GeminiService::class, function (MockInterface $mock) use (&$capturedPrompt) {
            $mock->shouldReceive('generate')
                ->once()
                ->withArgs(function (string $prompt, array $options) use (&$capturedPrompt) {
                    $capturedPrompt = $prompt;

                    return str_contains($prompt, 'Siklus air terdiri dari evaporasi')
                        && str_contains($prompt, 'Fokus topik: "Daur air"')
                        && str_contains($prompt, 'SOAL EVALUASI [MATA PELAJARAN / TOPIK]')
                        && str_contains($prompt, 'Petunjuk Pengerjaan')
                        && str_contains($prompt, 'Kunci Jawaban & Pedoman Penilaian')
                        && ($options['max_output_tokens'] ?? null) === 4096
                        && ($options['thinking_level'] ?? null) === 'low'
                        && str_contains((string) ($options['answer_style'] ?? ''), 'dokumen soal teks polos');
                })
                ->andReturn([
                    'text' => "1. Contoh soal\n\nKUNCI JAWABAN: A",
                    'model' => 'gemini-test',
                    'prompt_tokens' => 12,
                    'completion_tokens' => 8,
                ]);
        });

        $response = $this->actingAs($user)->postJson(route('ai.teacher.quiz'), [
            'topik' => 'Daur air',
            'jumlah' => 1,
            'jenis' => 'pg',
            'tingkat' => 'sedang',
            'jenjang' => 'Kelas 5 SD',
            'file' => new UploadedFile(
                $filePath,
                'materi-daur-air.docx',
                'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                null,
                true,
            ),
        ]);

        $response->assertOk()
            ->assertJsonPath('ok', true);
        $this->assertStringStartsWith(SchoolLetterhead::schoolName(), (string) $response->json('answer'));
        $this->assertStringContainsString("1. Contoh soal\n\nKUNCI JAWABAN: A", (string) $response->json('answer'));

        $this->assertStringContainsString('MATERI FILE:', $capturedPrompt);
        $this->assertDatabaseHas('ai_usage_logs', [
            'user_uuid' => $user->uuid,
            'feature' => 'teacher_quiz',
            'status' => 'success',
        ]);
    }

    public function test_generator_soal_bisa_memakai_pdf_scan_via_ai_studio(): void
    {
        $user = User::create([
            'username' => 'guru-ai-pdf-scan',
            'password' => 'password',
            'access' => 'guru',
            'gemini_account' => 'guru-pdf@belajar.id',
        ]);

        $filePath = tempnam(sys_get_temp_dir(), 'quiz-pdf-scan');
        file_put_contents($filePath, "%PDF-1.4\n1 0 obj\n<<>>\nendobj\n%%EOF");

        $capturedPrompt = '';
        $this->mock(GeminiService::class, function (MockInterface $mock) use (&$capturedPrompt) {
            $mock->shouldReceive('documentText')
                ->once()
                ->withArgs(fn (array $documents, array $options) => ($documents[0]['mime'] ?? '') === 'application/pdf'
                    && str_contains((string) ($documents[0]['name'] ?? ''), 'scan-bab-ekosistem.pdf')
                    && trim((string) ($options['api_key'] ?? '')) !== '')
                ->andReturn([
                    'text' => 'Ekosistem sawah memiliki padi sebagai produsen dan belalang sebagai konsumen.',
                    'model' => 'gemini-test',
                    'prompt_tokens' => 20,
                    'completion_tokens' => 30,
                ]);
            $mock->shouldReceive('generate')
                ->once()
                ->withArgs(function (string $prompt) use (&$capturedPrompt) {
                    $capturedPrompt = $prompt;

                    return str_contains($prompt, 'Ekosistem sawah memiliki padi')
                        && str_contains($prompt, 'MATERI FILE:');
                })
                ->andReturn([
                    'text' => "1. Contoh soal ekosistem\n\nKUNCI JAWABAN: A",
                    'model' => 'gemini-test',
                    'prompt_tokens' => 12,
                    'completion_tokens' => 8,
                ]);
        });

        $response = $this->actingAs($user)->postJson(route('ai.teacher.quiz'), [
            'topik' => 'Ekosistem sawah',
            'jumlah' => 1,
            'jenis' => 'pg',
            'tingkat' => 'sedang',
            'jenjang' => 'Kelas 5 SD',
            'file' => new UploadedFile(
                $filePath,
                'scan-bab-ekosistem.pdf',
                'application/pdf',
                null,
                true,
            ),
        ]);

        $response->assertOk()->assertJsonPath('ok', true);
        $this->assertStringContainsString('Ekosistem sawah memiliki padi', $capturedPrompt);
        $this->assertDatabaseHas('ai_usage_logs', [
            'user_uuid' => $user->uuid,
            'feature' => 'teacher_pdf_extract',
            'status' => 'success',
        ]);
        $this->assertDatabaseHas('ai_usage_logs', [
            'user_uuid' => $user->uuid,
            'feature' => 'teacher_quiz',
            'status' => 'success',
        ]);
    }

    public function test_pdf_scan_panjang_memakai_teks_ocr_sebagai_sumber_rag(): void
    {
        Storage::fake('local');
        config()->set('ai.max_input_chars', 80);
        config()->set('ai.rag.queue_ingest', false);
        config()->set('ai.rag.chunk_chars', 2000);
        config()->set('ai.rag.chunk_overlap', 0);

        $user = User::create([
            'username' => 'guru-ai-pdf-scan-long',
            'password' => 'password',
            'access' => 'guru',
            'gemini_account' => 'guru-pdf-long@belajar.id',
        ]);

        $filePath = tempnam(sys_get_temp_dir(), 'quiz-pdf-scan-long');
        file_put_contents($filePath, "%PDF-1.4\n1 0 obj\n<<>>\nendobj\n%%EOF");

        $ocrText = str_repeat('Bab ekosistem sawah menjelaskan padi sebagai produsen utama. ', 8);
        $capturedPrompt = '';
        $this->mock(GeminiService::class, function (MockInterface $mock) use ($ocrText, &$capturedPrompt) {
            $mock->shouldReceive('documentText')
                ->once()
                ->andReturn([
                    'text' => $ocrText,
                    'model' => 'gemini-test',
                    'prompt_tokens' => 20,
                    'completion_tokens' => 120,
                ]);
            $mock->shouldReceive('embed')
                ->atLeast()
                ->once()
                ->andReturn([0.1, 0.2, 0.3]);
            $mock->shouldReceive('generate')
                ->once()
                ->withArgs(function (string $prompt) use (&$capturedPrompt) {
                    $capturedPrompt = $prompt;

                    return str_contains($prompt, 'Bab ekosistem sawah menjelaskan padi')
                        && str_contains($prompt, 'MATERI FILE:');
                })
                ->andReturn([
                    'text' => "1. Contoh soal dari RAG\n\nKUNCI JAWABAN: A",
                    'model' => 'gemini-test',
                    'prompt_tokens' => 12,
                    'completion_tokens' => 8,
                ]);
        });

        $response = $this->actingAs($user)->postJson(route('ai.teacher.quiz'), [
            'topik' => 'Ekosistem sawah',
            'jumlah' => 1,
            'jenis' => 'pg',
            'tingkat' => 'sedang',
            'jenjang' => 'Kelas 5 SD',
            'file' => new UploadedFile(
                $filePath,
                'scan-panjang-ekosistem.pdf',
                'application/pdf',
                null,
                true,
            ),
        ]);

        $response->assertOk()->assertJsonPath('ok', true);
        $this->assertStringContainsString('Bab ekosistem sawah menjelaskan padi', $capturedPrompt);

        $document = AiDocument::where('user_uuid', $user->uuid)->firstOrFail();
        $this->assertStringEndsWith('.txt', $document->file_path);
        Storage::disk('local')->assertExists($document->file_path);
        $this->assertStringContainsString('padi sebagai produsen utama', $document->chunks()->firstOrFail()->content);
    }

    public function test_upload_file_kosong_mengembalikan_petunjuk_foto_buku(): void
    {
        $user = User::create([
            'username' => 'guru-ai-empty-file',
            'password' => 'password',
            'access' => 'guru',
            'gemini_account' => 'guru@belajar.id',
        ]);

        $filePath = tempnam(sys_get_temp_dir(), 'empty-docx');
        $this->makeDocx($filePath, '   ');

        $response = $this->actingAs($user)->postJson(route('ai.teacher.quiz'), [
            'topik' => 'Uji file kosong',
            'jumlah' => 1,
            'jenis' => 'pg',
            'tingkat' => 'sedang',
            'file' => new UploadedFile(
                $filePath,
                'kosong.docx',
                'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                null,
                true,
            ),
        ]);

        $response->assertUnprocessable()
            ->assertJsonPath('ok', false)
            ->assertJsonPath('error_code', 'material_extract_failed')
            ->assertJsonPath('suggest_camera', true);

        $this->assertStringContainsString('Foto buku', (string) $response->json('hint'));
    }

    public function test_generator_kisi_kisi_memakai_prompt_dan_history_sendiri(): void
    {
        $user = User::create([
            'username' => 'guru-blueprint',
            'password' => 'password',
            'access' => 'guru',
            'gemini_account' => 'guru@belajar.id',
        ]);

        $capturedPrompt = '';
        $capturedOptions = [];
        $this->mock(GeminiService::class, function (MockInterface $mock) use (&$capturedPrompt, &$capturedOptions) {
            $mock->shouldReceive('generate')
                ->once()
                ->withArgs(function (string $prompt, array $options) use (&$capturedPrompt, &$capturedOptions) {
                    $capturedPrompt = $prompt;
                    $capturedOptions = $options;

                    return str_contains($prompt, 'KISI-KISI PENILAIAN')
                        && str_contains($prompt, 'Persamaan Linear')
                        && str_contains($prompt, 'TABEL KISI-KISI')
                        && str_contains($prompt, 'KUNCI JAWABAN')
                        && str_contains($prompt, 'REKAP PENILAIAN')
                        && str_contains((string) ($options['system'] ?? ''), 'penyusun kisi-kisi asesmen sekolah')
                        && ($options['thinking_level'] ?? null) === 'low';
                })
                ->andReturn([
                    'text' => $this->strukturKisiKisi(),
                    'model' => 'gemini-test',
                    'prompt_tokens' => 20,
                    'completion_tokens' => 12,
                ]);
        });

        $response = $this->actingAs($user)->postJson(route('ai.teacher.blueprint'), [
            'topik' => 'Persamaan Linear',
            'mapel' => 'Matematika',
            'jenjang' => 'Kelas 7 / Semester 1',
            'jumlah' => 20,
            'bentuk_penilaian' => 'Ulangan Harian',
            'kompetensi' => 'Menyelesaikan persamaan linear satu variabel.',
            'catatan' => 'Sertakan 2 soal HOTS.',
        ]);

        $response->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('history.type', 'blueprint')
            ->assertJsonPath('history.type_label', 'Kisi-kisi')
            ->assertJsonPath('history.metadata.jumlah', 20)
            ->assertJsonPath('history.metadata.bentuk_penilaian', 'Ulangan Harian');

        $this->assertStringContainsString('Jumlah Soal : 20', $capturedPrompt);
        $this->assertStringContainsString('Tabel WAJIB memakai delimiter pipe', (string) ($capturedOptions['answer_style'] ?? ''));
        $this->assertSame('low', $capturedOptions['thinking_level']);
        $this->assertDatabaseHas('ai_usage_logs', [
            'user_uuid' => $user->uuid,
            'feature' => 'teacher_blueprint',
            'status' => 'success',
        ]);
    }

    public function test_generator_kisi_kisi_bisa_dikunci_dari_hasil_generator_soal(): void
    {
        $user = User::create([
            'username' => 'guru-blueprint-from-quiz',
            'password' => 'password',
            'access' => 'guru',
            'gemini_account' => 'guru@belajar.id',
        ]);

        $source = "SOAL EVALUASI IPA\n1. Proses perubahan air menjadi uap disebut ...\nA. Evaporasi\nB. Kondensasi\nKunci Jawaban: 1. A";
        $capturedPrompt = '';
        $this->mock(GeminiService::class, function (MockInterface $mock) use (&$capturedPrompt, $source) {
            $mock->shouldReceive('generate')
                ->once()
                ->withArgs(function (string $prompt) use (&$capturedPrompt, $source) {
                    $capturedPrompt = $prompt;

                    return str_contains($prompt, 'SUMBER SOAL WAJIB DIIKUTI')
                        && str_contains($prompt, $source)
                        && str_contains($prompt, 'jangan mengarang soal/kunci baru di luar sumber');
                })
                ->andReturn([
                    'text' => $this->strukturKisiKisi(),
                    'model' => 'gemini-test',
                    'prompt_tokens' => 20,
                    'completion_tokens' => 12,
                ]);
        });

        $response = $this->actingAs($user)->postJson(route('ai.teacher.blueprint'), [
            'topik' => 'Daur air',
            'mapel' => 'IPA',
            'jenjang' => 'Kelas 5',
            'jumlah' => 1,
            'bentuk_penilaian' => 'Ulangan Harian',
            'source_text' => $source,
        ]);

        $response->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('history.metadata.source', 'generated_quiz')
            ->assertJsonPath('history.metadata.source_file', 'Hasil Generator Soal')
            ->assertJsonPath('history.metadata.source_chars', mb_strlen($source));

        $this->assertStringContainsString('Nomor soal, bentuk soal, kunci jawaban, materi, dan indikator harus konsisten dengan sumber.', $capturedPrompt);
    }

    public function test_generator_kisi_kisi_auto_deteksi_mapel_jenjang_dan_jumlah_dari_sumber_generator_soal(): void
    {
        $user = User::create([
            'username' => 'guru-blueprint-autodetect',
            'password' => 'password',
            'access' => 'guru',
            'gemini_account' => 'guru@belajar.id',
        ]);

        $source = <<<'TXT'
KISI-KISI / SOAL PENILAIAN HARIAN
Mata Pelajaran : IPA
Kelas / Semester : 7 / Ganjil

1. Komponen biotik dalam ekosistem adalah ...
A. Tanah
B. Tumbuhan
C. Air
D. Udara

2. Interaksi saling menguntungkan disebut ...
A. Parasitisme
B. Mutualisme
C. Komensalisme
D. Netral

3. Konsumen tingkat pertama memakan ...
A. Produsen
B. Karnivor
C. Pengurai
D. Detritivor

KUNCI JAWABAN:
1. B
2. B
3. A
TXT;

        $capturedPrompt = '';
        $this->mock(GeminiService::class, function (MockInterface $mock) use (&$capturedPrompt) {
            $mock->shouldReceive('generate')
                ->once()
                ->withArgs(function (string $prompt) use (&$capturedPrompt) {
                    $capturedPrompt = $prompt;

                    return str_contains($prompt, 'MATA PELAJARAN IPA')
                        && str_contains($prompt, 'Kelas / Semester : 7 / Ganjil')
                        && str_contains($prompt, 'Jumlah Soal : 3 Soal')
                        && str_contains($prompt, 'Bentuk Soal : Pilihan Ganda');
                })
                ->andReturn([
                    'text' => $this->strukturKisiKisi(),
                    'model' => 'gemini-test',
                    'prompt_tokens' => 20,
                    'completion_tokens' => 12,
                ]);
        });

        $response = $this->actingAs($user)->postJson(route('ai.teacher.blueprint'), [
            'topik' => 'Ekosistem',
            // sengaja kosongkan mapel & jenjang, serta set jumlah default 20 untuk menguji auto-deteksi dari sumber
            'jumlah' => 20,
            'bentuk_penilaian' => 'Ulangan Harian',
            'source_text' => $source,
        ]);

        $response->assertOk()
            ->assertJsonPath('ok', true);

        $this->assertStringContainsString('Jumlah Soal : 3 Soal', $capturedPrompt);
        $this->assertStringContainsString('MATA PELAJARAN IPA', $capturedPrompt);
        $this->assertStringContainsString('Kelas / Semester : 7 / Ganjil', $capturedPrompt);
    }

    public function test_generator_kisi_kisi_bisa_memakai_upload_file_soal(): void
    {
        $user = User::create([
            'username' => 'guru-blueprint-file',
            'password' => 'password',
            'access' => 'guru',
            'gemini_account' => 'guru@belajar.id',
        ]);

        $filePath = tempnam(sys_get_temp_dir(), 'blueprint-source-docx');
        $this->makeDocx($filePath, "SOAL EVALUASI IPA\n1. Perubahan air menjadi uap disebut evaporasi.\nKunci Jawaban: 1. A");

        $capturedPrompt = '';
        $this->mock(GeminiService::class, function (MockInterface $mock) use (&$capturedPrompt) {
            $mock->shouldReceive('generate')
                ->once()
                ->withArgs(function (string $prompt) use (&$capturedPrompt) {
                    $capturedPrompt = $prompt;

                    return str_contains($prompt, 'SUMBER SOAL WAJIB DIIKUTI')
                        && str_contains($prompt, 'Perubahan air menjadi uap')
                        && str_contains($prompt, 'Jika sumber berisi kunci jawaban');
                })
                ->andReturn([
                    'text' => $this->strukturKisiKisi(),
                    'model' => 'gemini-test',
                    'prompt_tokens' => 20,
                    'completion_tokens' => 12,
                ]);
        });

        $response = $this->actingAs($user)->postJson(route('ai.teacher.blueprint'), [
            'topik' => 'Daur air',
            'mapel' => 'IPA',
            'jenjang' => 'Kelas 5',
            'jumlah' => 1,
            'bentuk_penilaian' => 'Ulangan Harian',
            'file' => new UploadedFile(
                $filePath,
                'soal-daur-air.docx',
                'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                null,
                true,
            ),
        ]);

        $response->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('history.metadata.source', 'file')
            ->assertJsonPath('history.metadata.source_file', 'soal-daur-air.docx');

        $this->assertStringContainsString('SOAL EVALUASI IPA', $capturedPrompt);
    }

    public function test_generator_soal_mandarin_menyertakan_instruksi_bahasa_dan_melewati_global_prompt(): void
    {
        $user = User::create([
            'username' => 'guru-ai-mandarin',
            'password' => 'password',
            'access' => 'guru',
            'gemini_account' => 'guru@belajar.id',
        ]);

        $capturedPrompt = '';
        $capturedOptions = [];
        $this->mock(GeminiService::class, function (MockInterface $mock) use (&$capturedPrompt, &$capturedOptions) {
            $mock->shouldReceive('generate')
                ->once()
                ->withArgs(function (string $prompt, array $options) use (&$capturedPrompt, &$capturedOptions) {
                    $capturedPrompt = $prompt;
                    $capturedOptions = $options;

                    return str_contains($prompt, '简体中文')
                        && str_contains((string) ($options['system'] ?? ''), '简体中文')
                        && ($options['include_global_system_prompt'] ?? true) === false;
                })
                ->andReturn([
                    'text' => "1. 你好\n\nKUNCI JAWABAN: A",
                    'model' => 'gemini-test',
                    'prompt_tokens' => 12,
                    'completion_tokens' => 8,
                ]);
        });

        $response = $this->actingAs($user)->postJson(route('ai.teacher.quiz'), [
            'topik' => '打招呼',
            'jumlah' => 1,
            'jenis' => 'pg',
            'tingkat' => 'sedang',
            'output_language' => 'zh-CN',
        ]);

        $response->assertOk()->assertJsonPath('ok', true);
        $this->assertStringContainsString('简体中文', $capturedPrompt);
        $this->assertFalse($capturedOptions['include_global_system_prompt'] ?? true);
    }

    public function test_generator_soal_mandarin_dari_docx_hanzi_memuat_materi(): void
    {
        $user = User::create([
            'username' => 'guru-ai-mandarin-docx',
            'password' => 'password',
            'access' => 'guru',
            'gemini_account' => 'guru@belajar.id',
        ]);

        $filePath = tempnam(sys_get_temp_dir(), 'mandarin-quiz-docx');
        $this->makeDocx($filePath, '第三课 打招呼：你好，我叫小明。');

        $capturedPrompt = '';
        $this->mock(GeminiService::class, function (MockInterface $mock) use (&$capturedPrompt) {
            $mock->shouldReceive('generate')
                ->once()
                ->withArgs(function (string $prompt) use (&$capturedPrompt) {
                    $capturedPrompt = $prompt;

                    return str_contains($prompt, 'MATERI FILE:')
                        && str_contains($prompt, '你好')
                        && str_contains($prompt, '小明');
                })
                ->andReturn([
                    'text' => "1. 你好\n\nKUNCI JAWABAN: A",
                    'model' => 'gemini-test',
                    'prompt_tokens' => 12,
                    'completion_tokens' => 8,
                ]);
        });

        $response = $this->actingAs($user)->postJson(route('ai.teacher.quiz'), [
            'topik' => '第三课 打招呼',
            'jumlah' => 1,
            'jenis' => 'pg',
            'tingkat' => 'sedang',
            'output_language' => 'zh-CN',
            'file' => new UploadedFile(
                $filePath,
                'materi-mandarin.docx',
                'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                null,
                true,
            ),
        ]);

        $response->assertOk()->assertJsonPath('ok', true);
        $this->assertStringContainsString('你好', $capturedPrompt);
    }

    public function test_generator_soal_mandarin_dengan_pinyin_menyertakan_instruksi(): void
    {
        $user = User::create([
            'username' => 'guru-ai-pinyin',
            'password' => 'password',
            'access' => 'guru',
            'gemini_account' => 'guru@belajar.id',
        ]);

        $capturedPrompt = '';
        $this->mock(GeminiService::class, function (MockInterface $mock) use (&$capturedPrompt) {
            $mock->shouldReceive('generate')
                ->once()
                ->withArgs(function (string $prompt) use (&$capturedPrompt) {
                    $capturedPrompt = $prompt;

                    return str_contains($prompt, 'Hanyu Pinyin');
                })
                ->andReturn([
                    'text' => "1. 你好\nnǐ hǎo",
                    'model' => 'gemini-test',
                    'prompt_tokens' => 12,
                    'completion_tokens' => 8,
                ]);
        });

        $response = $this->actingAs($user)->postJson(route('ai.teacher.quiz'), [
            'topik' => '打招呼',
            'jumlah' => 1,
            'jenis' => 'pg',
            'tingkat' => 'sedang',
            'output_language' => 'zh-CN',
            'include_pinyin' => true,
        ]);

        $response->assertOk()->assertJsonPath('ok', true);
        $this->assertStringContainsString('Hanyu Pinyin', $capturedPrompt);
    }

    public function test_generator_rpm_english_menyertakan_instruksi_bahasa(): void
    {
        $user = User::create([
            'username' => 'guru-ai-english-rpm',
            'password' => 'password',
            'access' => 'guru',
            'gemini_account' => 'guru@belajar.id',
        ]);

        $capturedPrompt = '';
        $this->mock(GeminiService::class, function (MockInterface $mock) use (&$capturedPrompt) {
            $mock->shouldReceive('generate')
                ->once()
                ->withArgs(function (string $prompt, array $options) use (&$capturedPrompt) {
                    $capturedPrompt = $prompt;

                    return str_contains($prompt, 'Write the entire document content in English')
                        && str_contains((string) ($options['system'] ?? ''), 'English')
                        && ($options['include_global_system_prompt'] ?? true) === false;
                })
                ->andReturn([
                    'text' => 'RPM English sample.',
                    'model' => 'gemini-test',
                    'prompt_tokens' => 20,
                    'completion_tokens' => 30,
                ]);
        });

        $response = $this->actingAs($user)->postJson(route('ai.teacher.learning'), [
            'tool' => 'rpp',
            'topik' => 'Linear Equations',
            'mapel' => 'Mathematics',
            'output_language' => 'en',
        ]);

        $response->assertOk()->assertJsonPath('ok', true);
        $this->assertStringContainsString('Write the entire document content in English', $capturedPrompt);
    }

    public function test_generator_rpm_mandarin_menyertakan_instruksi_bahasa_dan_hints_km2026(): void
    {
        $user = User::create([
            'username' => 'guru-ai-mandarin-rpm',
            'password' => 'password',
            'access' => 'guru',
            'gemini_account' => 'guru@belajar.id',
        ]);

        $capturedPrompt = '';
        $this->mock(GeminiService::class, function (MockInterface $mock) use (&$capturedPrompt) {
            $mock->shouldReceive('generate')
                ->once()
                ->withArgs(function (string $prompt, array $options) use (&$capturedPrompt) {
                    $capturedPrompt = $prompt;

                    return str_contains($prompt, '简体中文')
                        && str_contains($prompt, 'Petunjuk RPM Bahasa Mandarin')
                        && str_contains($prompt, '听/说/读/写')
                        && str_contains((string) ($options['system'] ?? ''), '简体中文')
                        && ($options['include_global_system_prompt'] ?? true) === false;
                })
                ->andReturn([
                    'text' => 'RPM Mandarin sample.',
                    'model' => 'gemini-test',
                    'prompt_tokens' => 20,
                    'completion_tokens' => 30,
                ]);
        });

        $response = $this->actingAs($user)->postJson(route('ai.teacher.learning'), [
            'tool' => 'rpp',
            'topik' => '第三课 打招呼',
            'mapel' => 'Bahasa Mandarin',
            'jenjang' => 'Kelas 1 SD',
            'output_language' => 'zh-CN',
        ]);

        $response->assertOk()->assertJsonPath('ok', true);
        $this->assertStringContainsString('Petunjuk RPM Bahasa Mandarin', $capturedPrompt);
        $this->assertStringContainsString('第三课 打招呼', $capturedPrompt);
    }

    public function test_generator_soal_bisa_memilih_beberapa_jenis_soal(): void
    {
        $user = User::create([
            'username' => 'guru-ai-checkbox',
            'password' => 'password',
            'access' => 'guru',
            'gemini_account' => 'guru@belajar.id',
        ]);

        $capturedPrompt = '';
        $this->mock(GeminiService::class, function (MockInterface $mock) use (&$capturedPrompt) {
            $mock->shouldReceive('generate')
                ->once()
                ->withArgs(function (string $prompt, array $options) use (&$capturedPrompt) {
                    $capturedPrompt = $prompt;

                    return str_contains($prompt, 'Pilihan Ganda Kompleks')
                        && str_contains($prompt, 'Benar/Salah')
                        && str_contains($prompt, 'Bagian A - Pilihan Ganda Kompleks')
                        && str_contains($prompt, 'Bagian B - Benar/Salah')
                        && str_contains($prompt, 'Jenis soal yang dibuat hanya: Pilihan Ganda Kompleks, Benar/Salah')
                        && ! str_contains($prompt, 'Bagian C - Mencocokkan')
                        && ($options['max_output_tokens'] ?? null) === 4096
                        && ($options['thinking_level'] ?? null) === 'low';
                })
                ->andReturn([
                    'text' => 'Soal campuran baru.',
                    'model' => 'gemini-test',
                    'prompt_tokens' => 12,
                    'completion_tokens' => 8,
                ]);
        });

        $response = $this->actingAs($user)->postJson(route('ai.teacher.quiz'), [
            'topik' => 'Ekosistem',
            'jumlah' => 4,
            'jenis_soal' => ['pg_kompleks', 'benar_salah'],
            'tingkat' => 'sedang',
            'jenjang' => 'Kelas 7 SMP',
        ]);

        $response->assertOk()
            ->assertJsonPath('history.metadata.jenis_soal', ['pg_kompleks', 'benar_salah']);

        $this->assertStringContainsString('Buat 4 soal (Pilihan Ganda Kompleks, Benar/Salah)', $capturedPrompt);
    }

    public function test_generator_soal_tingkat_sulit_memakai_jatah_token_lebih_besar(): void
    {
        $user = User::create([
            'username' => 'guru-ai-sulit',
            'password' => 'password',
            'access' => 'guru',
            'gemini_account' => 'guru@belajar.id',
        ]);

        $this->mock(GeminiService::class, function (MockInterface $mock) {
            $mock->shouldReceive('generate')
                ->once()
                ->withArgs(function (string $prompt, array $options) {
                    // 10 soal sulit: (10 * 480) + 1600 = 6400, thinking ditekan.
                    return ($options['max_output_tokens'] ?? null) === 6400
                        && ($options['thinking_level'] ?? null) === 'low'
                        && str_contains($prompt, 'sulit');
                })
                ->andReturn([
                    'text' => 'Soal sulit siap.',
                    'model' => 'gemini-test',
                    'prompt_tokens' => 20,
                    'completion_tokens' => 40,
                ]);
        });

        $this->actingAs($user)->postJson(route('ai.teacher.quiz'), [
            'topik' => 'Fotosintesis tingkat tinggi',
            'jumlah' => 10,
            'jenis_soal' => ['pg'],
            'tingkat' => 'sulit',
        ])->assertOk()->assertJsonPath('ok', true);
    }

    public function test_generator_soal_wajib_memilih_minimal_satu_jenis_soal(): void
    {
        $user = User::create([
            'username' => 'guru-ai-no-type',
            'password' => 'password',
            'access' => 'guru',
            'gemini_account' => 'guru@belajar.id',
        ]);

        $response = $this->actingAs($user)->postJson(route('ai.teacher.quiz'), [
            'topik' => 'Ekosistem',
            'jumlah' => 4,
            'jenis_soal' => [],
            'tingkat' => 'sedang',
        ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors('jenis_soal');
    }

    public function test_halaman_asisten_guru_hanya_menampilkan_generate_kuota_untuk_guru(): void
    {
        config()->set('ai.provider', 'gemini');
        config()->set('ai.model', 'gemini-3.5-flash');
        config()->set('ai.fallback_models', ['gemini-2.5-flash']);
        config()->set('ai.free_tier_daily_limits', [
            'gemini-3.5-flash' => 20,
            'gemini-2.5-flash' => 250,
        ]);

        $user = User::create([
            'username' => 'guru-quota-page',
            'password' => 'password',
            'access' => 'guru',
            'gemini_account' => 'guru@belajar.id',
        ]);

        AiUsageLog::create([
            'user_uuid' => $user->uuid,
            'feature' => 'teacher_quiz',
            'model' => 'gemini-3.5-flash',
            'prompt_tokens' => 10,
            'completion_tokens' => 5,
            'status' => 'success',
        ]);
        AiUsageLog::create([
            'user_uuid' => $user->uuid,
            'feature' => 'teacher_summary',
            'model' => 'gemini-2.5-flash',
            'prompt_tokens' => 7,
            'completion_tokens' => 3,
            'status' => 'success',
        ]);

        $response = $this->actingAs($user)->get(route('ai.teacher.index'));

        $response->assertOk()
            ->assertSee('Kuota tersisa')
            ->assertSee('AI Studio')
            ->assertSee('AI Sekolah')
            ->assertDontSee('Keterangan Kuota Tersisa')
            ->assertDontSee('Angka resmi dihitung Google')
            ->assertDontSee('gemini-3.5-flash', false)
            ->assertViewHas('canViewQuotaUsage', false)
            ->assertViewHas('quotaUsage', function (array $quota) {
                return $quota['can_view_usage'] === false
                    && $quota['models'] === []
                    && isset($quota['studio'], $quota['school'])
                    && $quota['remaining'] === 268
                    && $quota['remaining_percent'] === 99
                    && str_contains((string) ($quota['remaining_label'] ?? ''), 'Studio')
                    && $quota['total']['remaining'] === 268
                    && $quota['total']['limit'] === 270;
            });
    }

    public function test_admin_tidak_melihat_detail_model_pada_generate_kuota(): void
    {
        config()->set('ai.provider', 'gemini');
        config()->set('ai.model', 'gemini-3.5-flash');
        config()->set('ai.fallback_models', ['gemini-2.5-flash']);
        config()->set('ai.free_tier_daily_limits', [
            'gemini-3.5-flash' => 20,
            'gemini-2.5-flash' => 250,
        ]);

        $user = User::create([
            'username' => 'admin-quota-page',
            'password' => 'password',
            'access' => 'superadmin',
            'gemini_account' => 'admin@belajar.id',
        ]);

        AiUsageLog::create([
            'user_uuid' => $user->uuid,
            'feature' => 'teacher_quiz',
            'model' => 'gemini-3.5-flash',
            'prompt_tokens' => 10,
            'completion_tokens' => 5,
            'status' => 'success',
        ]);
        AiUsageLog::create([
            'user_uuid' => $user->uuid,
            'feature' => 'teacher_summary',
            'model' => 'gemini-2.5-flash',
            'prompt_tokens' => 7,
            'completion_tokens' => 3,
            'status' => 'success',
        ]);

        $response = $this->actingAs($user)->get(route('ai.teacher.index'));

        $response->assertOk()
            ->assertSee('Kuota tersisa')
            ->assertSee('AI Studio')
            ->assertSee('AI Sekolah')
            ->assertDontSee('Keterangan Kuota Tersisa')
            ->assertDontSee('gemini-3.5-flash', false)
            ->assertDontSee('gemini-2.5-flash', false)
            ->assertViewHas('canViewQuotaUsage', false)
            ->assertViewHas('quotaUsage', function (array $quota) {
                return $quota['can_view_usage'] === false
                    && $quota['models'] === []
                    && isset($quota['studio'], $quota['school'])
                    && $quota['remaining'] === 268
                    && $quota['remaining_percent'] === 99
                    && $quota['total']['limit'] === 270
                    && $quota['total']['remaining'] === 268;
            });
    }

    public function test_respons_generate_guru_hanya_membawa_keterangan_kuota(): void
    {
        config()->set('ai.provider', 'gemini');
        config()->set('ai.model', 'gemini-test');
        config()->set('ai.fallback_models', []);
        config()->set('ai.free_tier_daily_limits', ['gemini-test' => 5]);

        $user = User::create([
            'username' => 'guru-quota-json',
            'password' => 'password',
            'access' => 'guru',
            'gemini_account' => 'guru@belajar.id',
        ]);

        $this->mock(GeminiService::class, function (MockInterface $mock) {
            $mock->shouldReceive('generate')
                ->once()
                ->andReturn([
                    'text' => 'Ringkasan materi',
                    'model' => 'gemini-test',
                    'prompt_tokens' => 12,
                    'completion_tokens' => 8,
                ]);
        });

        $response = $this->actingAs($user)->postJson(route('ai.teacher.summary'), [
            'materi' => 'Materi ekosistem',
        ]);

        $response->assertOk()
            ->assertJsonPath('quota.can_view_usage', false)
            ->assertJsonPath('quota.models', [])
            ->assertJsonPath('quota.status', 'ok')
            ->assertJsonPath('quota.remaining', 4)
            ->assertJsonPath('quota.remaining_percent', 80)
            ->assertJsonPath('quota.school.remaining', 4)
            ->assertJsonPath('quota.total.remaining', 4)
            ->assertJsonPath('quota.total.limit', 5)
            ->assertJson(fn (\Illuminate\Testing\Fluent\AssertableJson $json) => $json
                ->where('quota.remaining_label', fn (string $label) => str_contains($label, 'Studio')
                    && str_contains($label, 'Sekolah')
                    && str_contains($label, '4 tersisa'))
                ->etc());
    }

    public function test_respons_generate_admin_tidak_membawa_detail_model(): void
    {
        config()->set('ai.provider', 'gemini');
        config()->set('ai.model', 'gemini-test');
        config()->set('ai.fallback_models', []);
        config()->set('ai.free_tier_daily_limits', ['gemini-test' => 5]);

        $user = User::create([
            'username' => 'admin-quota-json',
            'password' => 'password',
            'access' => 'superadmin',
            'gemini_account' => 'admin@belajar.id',
        ]);

        $this->mock(GeminiService::class, function (MockInterface $mock) {
            $mock->shouldReceive('generate')
                ->once()
                ->andReturn([
                    'text' => 'Ringkasan materi',
                    'model' => 'gemini-test',
                    'prompt_tokens' => 12,
                    'completion_tokens' => 8,
                ]);
        });

        $response = $this->actingAs($user)->postJson(route('ai.teacher.summary'), [
            'materi' => 'Materi ekosistem',
        ]);

        $response->assertOk()
            ->assertJsonPath('quota.can_view_usage', false)
            ->assertJsonPath('quota.models', [])
            ->assertJsonPath('quota.remaining', 4)
            ->assertJsonPath('quota.remaining_percent', 80)
            ->assertJsonPath('quota.total.limit', 5)
            ->assertJsonPath('quota.total.remaining', 4)
            ->assertJsonMissingPath('quota.models.0.model')
            ->assertJsonMissingPath('quota.models.0.prompt_tokens')
            ->assertJsonMissingPath('quota.models.0.completion_tokens');
    }

    public function test_endpoint_kuota_openrouter_live_dan_key_aktif(): void
    {
        config()->set('ai.provider', 'openrouter');
        config()->set('ai.openrouter.api_key', 'sk-or-test-live');
        config()->set('ai.openrouter.base_url', 'https://openrouter.ai/api/v1');
        config()->set('ai.openrouter.model', 'openrouter/free');
        config()->set('ai.openrouter.fallback_models', []);
        config()->set('ai.openrouter.free_only', true);
        config()->set('ai.openrouter.free_daily_limit', 50);
        config()->set('ai.openrouter.quota_cache_seconds', 1);

        \Illuminate\Support\Facades\Http::fake([
            'https://openrouter.ai/api/v1/key' => \Illuminate\Support\Facades\Http::response([
                'data' => [
                    'label' => 'sk-or-v1-test',
                    'limit' => null,
                    'limit_remaining' => null,
                    'limit_reset' => null,
                    'usage' => 0,
                    'usage_daily' => 0,
                    'usage_weekly' => 0,
                    'usage_monthly' => 0,
                    'is_free_tier' => true,
                ],
            ], 200),
        ]);

        $user = User::create([
            'username' => 'guru-quota-live',
            'password' => 'password',
            'access' => 'guru',
            'gemini_account' => 'guru@belajar.id',
        ]);

        AiUsageLog::create([
            'user_uuid' => $user->uuid,
            'feature' => 'teacher_quiz',
            'model' => 'openrouter/free',
            'prompt_tokens' => 10,
            'completion_tokens' => 5,
            'status' => 'success',
        ]);

        $this->actingAs($user)
            ->getJson(route('ai.teacher.quota', ['fresh' => 1]))
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('quota.live', true)
            ->assertJsonPath('quota.provider', 'openrouter')
            ->assertJsonPath('quota.key_alive', true)
            ->assertJsonPath('quota.total.used', 1)
            ->assertJsonPath('quota.total.limit', 50)
            ->assertJsonPath('quota.remaining', 49)
            ->assertJson(fn (\Illuminate\Testing\Fluent\AssertableJson $json) => $json
                ->where('quota.remaining_label', fn (string $label) => str_contains($label, 'Studio')
                    && str_contains($label, '49 tersisa'))
                ->etc());
    }

    public function test_hasil_generator_soal_bisa_dieksport_ke_word(): void
    {
        $user = User::create([
            'username' => 'guru-word',
            'password' => 'password',
            'access' => 'guru',
            'gemini_account' => 'guru@belajar.id',
        ]);

        $content = implode("\n", [
            'YAYASAN BUMI MAITRI',
            'SMP MAITREYAWIRA TANJUNGPINANG',
            'TERAKREDITASI A',
            'Jl. Prof. Ir. Sutami No. 38  Telp (0771) 4505723  Email smpmai.tpi@gmail.com',
            'SOAL EVALUASI IPA',
            'Kelas 5 SD - Tingkat Kesulitan Sedang',
            'Mata Pelajaran : IPA',
            'Kelas / Semester : Kelas 5 SD',
            'Nama : ...............................................................',
            'Nilai : ...............................................................',
            'Petunjuk Pengerjaan',
            'Kerjakan soal pilihan ganda dengan memberi tanda silang (X) pada jawaban yang benar.',
            'Bagian A - Pilihan Ganda',
            '1. Apa itu evaporasi?',
            'A. Penguapan air',
            'B. Pembekuan air',
            'C. Pengendapan air',
            'D. Peresapan air',
            'Kunci Jawaban & Pedoman Penilaian',
            '(Untuk Guru)',
            'Pilihan Ganda',
            '1. A',
        ]);

        $response = $this->actingAs($user)->postJson(route('ai.teacher.quiz.export-word'), [
            'title' => 'Soal IPA Air',
            'content' => $content,
        ]);

        $response->assertOk();
        $response->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document');

        $tempPath = tempnam(sys_get_temp_dir(), 'exported-quiz-docx');
        file_put_contents($tempPath, $response->streamedContent());

        $zip = new ZipArchive;
        $this->assertTrue($zip->open($tempPath));
        $xml = $zip->getFromName('word/document.xml');
        $zip->close();

        $this->assertIsString($xml);
        $this->assertStringContainsString(SchoolLetterhead::schoolName(), $xml);
        $this->assertStringNotContainsString('YAYASAN BUMI MAITRI', $xml);
        $this->assertStringContainsString('SOAL EVALUASI IPA', $xml);
        $this->assertStringContainsString('Petunjuk Pengerjaan', $xml);
        $this->assertStringContainsString('Apa itu evaporasi?', $xml);
        $this->assertStringContainsString('Kunci Jawaban &amp; Pedoman Penilaian', $xml);
        $this->assertStringNotContainsString('Dibuat dari Asisten Guru', $xml);
    }

    public function test_perangkum_materi_tetap_memakai_prompt_summary(): void
    {
        $user = User::create([
            'username' => 'guru-summary',
            'password' => 'password',
            'access' => 'guru',
            'gemini_account' => 'guru@belajar.id',
        ]);

        $this->mock(GeminiService::class, function (MockInterface $mock) {
            $mock->shouldReceive('generate')
                ->once()
                ->withArgs(fn (string $prompt, array $options) => str_contains($prompt, 'Rangkum materi berikut')
                    && str_contains($prompt, 'Materi ekosistem')
                    && str_contains($prompt, 'KOP SURAT WAJIB')
                    && str_contains((string) ($options['answer_style'] ?? ''), 'KOP SURAT WAJIB')
                    && ($options['thinking_level'] ?? null) === 'low'
                    && ! str_contains($prompt, 'PERENCANAAN PEMBELAJARAN MENDALAM'))
                ->andReturn([
                    'text' => 'Ringkasan materi.',
                    'model' => 'gemini-test',
                    'prompt_tokens' => 10,
                    'completion_tokens' => 5,
                ]);
        });

        $response = $this->actingAs($user)->postJson(route('ai.teacher.summary'), [
            'materi' => 'Materi ekosistem',
        ]);

        $response->assertOk()->assertJsonPath('ok', true);
        $this->assertStringStartsWith(SchoolLetterhead::schoolName(), (string) $response->json('answer'));
        $this->assertStringContainsString('Ringkasan materi.', (string) $response->json('answer'));
    }

    public function test_catatan_siswa_tetap_memakai_prompt_feedback(): void
    {
        $user = User::create([
            'username' => 'guru-feedback',
            'password' => 'password',
            'access' => 'guru',
            'gemini_account' => 'guru@belajar.id',
        ]);

        $this->mock(GeminiService::class, function (MockInterface $mock) {
            $mock->shouldReceive('generate')
                ->once()
                ->withArgs(fn (string $prompt, array $options) => str_contains($prompt, 'Susun Catatan Siswa')
                    && str_contains($prompt, '[NAMA_SISWA]')
                    && ! str_contains($prompt, 'Budi')
                    && str_contains($prompt, 'Perlu lebih aktif berdiskusi')
                    && str_contains($prompt, 'KOP SURAT WAJIB')
                    && str_contains((string) ($options['answer_style'] ?? ''), 'KOP SURAT WAJIB')
                    && ($options['thinking_level'] ?? null) === 'low'
                    && ! str_contains($prompt, 'PERENCANAAN PEMBELAJARAN MENDALAM'))
                ->andReturn([
                    'text' => 'Catatan siswa untuk [NAMA_SISWA].',
                    'model' => 'gemini-test',
                    'prompt_tokens' => 12,
                    'completion_tokens' => 6,
                ]);
        });

        $response = $this->actingAs($user)->postJson(route('ai.teacher.feedback'), [
            'nama' => 'Budi',
            'konteks' => 'Perlu lebih aktif berdiskusi',
        ]);

        $response->assertOk()->assertJsonPath('ok', true);
        $this->assertStringStartsWith(SchoolLetterhead::schoolName(), (string) $response->json('answer'));
        $this->assertStringContainsString('Catatan siswa untuk [NAMA_SISWA].', (string) $response->json('answer'));
        $response->assertJsonPath('history.title', 'Catatan Siswa')->assertJsonMissingPath('history.metadata.nama');
    }

    public function test_generator_rpm_learning_memakai_8_komponen_wajib(): void
    {
        Setting::set('nama_sekolah', 'SMP Uji Kop');
        Setting::set('alamat_sekolah', 'Jl. Uji No. 1');
        Setting::set('telp_sekolah', '0771-123');
        Setting::set('npsn', '12345678');

        $user = User::create([
            'username' => 'guru-learning',
            'password' => 'password',
            'access' => 'guru',
            'gemini_account' => 'guru@belajar.id',
        ]);

        $capturedPrompt = '';
        $this->mock(GeminiService::class, function (MockInterface $mock) use (&$capturedPrompt) {
            $mock->shouldReceive('generate')
                ->once()
                ->withArgs(function (string $prompt, array $options) use (&$capturedPrompt) {
                    $capturedPrompt = $prompt;

                    return str_contains($prompt, 'Buat RPM Learning')
                        && str_contains($prompt, 'Ekosistem')
                        && str_contains($prompt, 'PERENCANAAN PEMBELAJARAN MENDALAM')
                        && str_contains($prompt, 'IDENTIFIKASI')
                        && str_contains($prompt, 'DESAIN PEMBELAJARAN')
                        && str_contains($prompt, 'PENGALAMAN BELAJAR')
                        && str_contains($prompt, 'ASESMEN PEMBELAJARAN')
                        && str_contains($prompt, 'LAMPIRAN 1')
                        && str_contains($prompt, 'Berkesadaran, Bermakna, dan Menggembirakan')
                        && str_contains($prompt, 'KOP WAJIB')
                        && str_contains($prompt, 'SMP Uji Kop')
                        && str_contains($prompt, 'Jl. Uji No. 1')
                        && ! str_contains($prompt, 'YAYASAN BUMI MAITRI')
                        && str_contains($prompt, 'Kompetensi | Baru Mulai | Berkembang | Cakap | Mahir')
                        // Dokumen RPM utuh butuh jatah token besar + porsi berpikir ditekan,
                        // kalau tidak keluaran terpotong di tengah (finishReason MAX_TOKENS).
                        && ($options['max_output_tokens'] ?? null) === 8192
                        && ($options['thinking_level'] ?? null) === 'low';
                })
                ->andReturn([
                    'text' => "# RPM Learning\n\n1. Identitas Pembelajaran\n2. DPL\n3. Tujuan Pembelajaran\n4. 4 Pilar PM\n5. Kegiatan Pembelajaran\n6. Asesmen\n7. Refleksi\n8. Lampiran dan Sumber Belajar",
                    'model' => 'gemini-test',
                    'prompt_tokens' => 18,
                    'completion_tokens' => 24,
                ]);
        });

        $response = $this->actingAs($user)->postJson(route('ai.teacher.learning'), [
            'tool' => 'rpp',
            'topik' => 'Ekosistem',
            'mapel' => 'IPAS',
            'jenjang' => 'Kelas 5 SD',
            'durasi' => '2 x 40 menit',
        ]);

        $response->assertOk()
            ->assertJson([
                'ok' => true,
            ]);

        $this->assertStringStartsWith('SMP Uji Kop', (string) $response->json('answer'));
        $this->assertStringContainsString('Mata pelajaran: IPAS', $capturedPrompt);
        $this->assertDatabaseHas('ai_usage_logs', [
            'user_uuid' => $user->uuid,
            'feature' => 'teacher_learning_rpp',
            'status' => 'success',
        ]);
    }

    public function test_generator_rpm_learning_bisa_memakai_materi_dari_file_docx(): void
    {
        $user = User::create([
            'username' => 'guru-learning-file',
            'password' => 'password',
            'access' => 'guru',
            'gemini_account' => 'guru@belajar.id',
        ]);

        $filePath = tempnam(sys_get_temp_dir(), 'learning-docx');
        $this->makeDocx($filePath, 'Materi energi terbarukan membahas panel surya, turbin angin, biomassa, dan penghematan listrik.');

        $capturedPrompt = '';
        $this->mock(GeminiService::class, function (MockInterface $mock) use (&$capturedPrompt) {
            $mock->shouldReceive('generate')
                ->once()
                ->withArgs(function (string $prompt, array $options) use (&$capturedPrompt) {
                    $capturedPrompt = $prompt;

                    return str_contains($prompt, 'Buat RPM Learning siap pakai untuk guru berdasarkan materi dari file berikut')
                        && str_contains($prompt, 'Fokus/topik RPM: "Energi Terbarukan"')
                        && str_contains($prompt, 'MATERI FILE:')
                        && str_contains($prompt, 'panel surya, turbin angin, biomassa')
                        && str_contains($prompt, 'JANGAN keluar dari cakupan MATERI FILE')
                        && ($options['max_output_tokens'] ?? null) === 8192
                        && ($options['thinking_level'] ?? null) === 'low';
                })
                ->andReturn([
                    'text' => 'Dokumen RPM energi terbarukan.',
                    'model' => 'gemini-test',
                    'prompt_tokens' => 20,
                    'completion_tokens' => 30,
                ]);
        });

        $response = $this->actingAs($user)->postJson(route('ai.teacher.learning'), [
            'tool' => 'rpp',
            'topik' => 'Energi Terbarukan',
            'mapel' => 'IPAS',
            'jenjang' => 'Kelas 6 SD',
            'durasi' => '2 x 35 menit',
            'file' => new UploadedFile(
                $filePath,
                'materi-energi-terbarukan.docx',
                'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                null,
                true,
            ),
        ]);

        $response->assertOk()
            ->assertJsonPath('history.type', 'rpp')
            ->assertJsonPath('history.metadata.file', 'materi-energi-terbarukan.docx');

        $this->assertStringContainsString('MATERI FILE:', $capturedPrompt);
        $this->assertDatabaseHas('ai_usage_logs', [
            'user_uuid' => $user->uuid,
            'feature' => 'teacher_learning_rpp',
            'status' => 'success',
        ]);
    }

    public function test_lkpd_dan_modul_ajar_learning_ditolak(): void
    {
        $user = User::create([
            'username' => 'guru-learning-disabled',
            'password' => 'password',
            'access' => 'guru',
            'gemini_account' => 'guru@belajar.id',
        ]);

        foreach (['lkpd', 'modul_ajar'] as $tool) {
            $this->actingAs($user)->postJson(route('ai.teacher.learning'), [
                'tool' => $tool,
                'topik' => 'Ekosistem',
                'mapel' => 'IPAS',
            ])->assertUnprocessable();
        }
    }

    public function test_hasil_rpm_learning_bisa_dieksport_ke_word(): void
    {
        $user = User::create([
            'username' => 'guru-learning-word',
            'password' => 'password',
            'access' => 'guru',
            'gemini_account' => 'guru@belajar.id',
        ]);

        $response = $this->actingAs($user)->postJson(route('ai.teacher.learning.export-word'), [
            'tool' => 'rpp',
            'title' => 'RPM Ekosistem',
            'content' => "YAYASAN BUMI MAITRI\nSMP MAITREYAWIRA TANJUNGPINANG\nPERENCANAAN PEMBELAJARAN MENDALAM\n\"EKOSISTEM\"\nSEKOLAH : [NAMA SEKOLAH]\nIDENTIFIKASI\nDESAIN PEMBELAJARAN\nPENGALAMAN BELAJAR\nASESMEN PEMBELAJARAN\nLAMPIRAN 1: ASESMEN AWAL PEMBELAJARAN",
        ]);

        $response->assertOk();
        $response->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document');

        $tempPath = tempnam(sys_get_temp_dir(), 'exported-learning-docx');
        file_put_contents($tempPath, $response->streamedContent());

        $zip = new ZipArchive;
        $this->assertTrue($zip->open($tempPath));
        $xml = $zip->getFromName('word/document.xml');
        $zip->close();

        $this->assertIsString($xml);
        $this->assertStringNotContainsString('Dibuat dari Asisten Guru', $xml);
        $this->assertStringContainsString('PERENCANAAN PEMBELAJARAN MENDALAM', $xml);
        $this->assertStringContainsString('IDENTIFIKASI', $xml);
        $this->assertStringContainsString('LAMPIRAN 1', $xml);
    }

    public function test_hasil_rpm_learning_bisa_dieksport_ke_pdf(): void
    {
        $user = User::create([
            'username' => 'guru-learning-pdf',
            'password' => 'password',
            'access' => 'guru',
            'gemini_account' => 'guru@belajar.id',
        ]);

        $response = $this->actingAs($user)->postJson(route('ai.teacher.learning.export-pdf'), [
            'tool' => 'rpp',
            'title' => 'RPM Ekosistem',
            'content' => "YAYASAN BUMI MAITRI\nSMP MAITREYAWIRA TANJUNGPINANG\nPERENCANAAN PEMBELAJARAN MENDALAM\nSEKOLAH : [NAMA SEKOLAH]\nIDENTIFIKASI\nDESAIN PEMBELAJARAN\nPENGALAMAN BELAJAR\nASESMEN PEMBELAJARAN\nLAMPIRAN 1: ASESMEN AWAL PEMBELAJARAN",
        ]);

        $response->assertOk();
        $response->assertHeader('content-type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $response->getContent());
    }

    public function test_export_word_konten_rpm_terstruktur_dirender_sebagai_tabel(): void
    {
        $user = User::create([
            'username' => 'guru-learning-tabel',
            'password' => 'password',
            'access' => 'guru',
            'gemini_account' => 'guru@belajar.id',
        ]);

        $response = $this->actingAs($user)->postJson(route('ai.teacher.learning.export-word'), [
            'tool' => 'rpp',
            'title' => 'RPM Ekosistem',
            'content' => $this->strukturRpm(),
        ]);

        $response->assertOk();

        $tempPath = tempnam(sys_get_temp_dir(), 'exported-learning-tabel');
        file_put_contents($tempPath, $response->streamedContent());

        $zip = new ZipArchive;
        $this->assertTrue($zip->open($tempPath));
        $xml = $zip->getFromName('word/document.xml');
        $zip->close();

        $this->assertIsString($xml);
        // Format RPM formal: tabel asli dengan merge kolom label + checkbox DPL.
        $this->assertStringContainsString('<w:tbl>', $xml);
        $this->assertStringContainsString('vMerge', $xml);
        $this->assertStringContainsString('IDENTIFIKASI', $xml);
        $this->assertStringContainsString("\u{2611}", $xml);
        $this->assertStringContainsString("\u{2610}", $xml);
        $this->assertStringContainsString('PENGALAMAN BELAJAR', $xml);
        $this->assertStringContainsString('LAMPIRAN 1', $xml);
        $this->assertStringContainsString('Kriteria', $xml);
        $this->assertStringContainsString('FCE4B6', $xml);
        $this->assertStringContainsString('F2F2F2', $xml);
        $this->assertStringNotContainsString('Dibuat dari Asisten Guru', $xml);
    }

    public function test_pratinjau_learning_merender_dokumen_rpm_sebagai_tabel(): void
    {
        $user = User::create([
            'username' => 'guru-learning-preview',
            'password' => 'password',
            'access' => 'guru',
            'gemini_account' => 'guru@belajar.id',
        ]);

        $response = $this->actingAs($user)->postJson(route('ai.teacher.learning.preview'), [
            'tool' => 'rpp',
            'content' => $this->strukturRpm(),
        ]);

        $response->assertOk()->assertJson(['ok' => true, 'parsed' => true]);

        $html = $response->json('html');
        $this->assertStringContainsString('rpm-doc', $html);
        $this->assertStringContainsString('<table class="tbl">', $html);
        $this->assertStringContainsString('IDENTIFIKASI', $html);
        $this->assertStringContainsString('PENGALAMAN BELAJAR', $html);
        $this->assertStringContainsString("\u{2611}", $html);
        $this->assertStringContainsString('LAMPIRAN 1', $html);
    }

    public function test_pratinjau_learning_lolos_untuk_konten_non_rpm_tanpa_error(): void
    {
        $user = User::create([
            'username' => 'guru-preview-bebas',
            'password' => 'password',
            'access' => 'guru',
            'gemini_account' => 'guru@belajar.id',
        ]);

        $response = $this->actingAs($user)->postJson(route('ai.teacher.learning.preview'), [
            'tool' => 'rpp',
            'content' => "Catatan bebas guru.\nBukan format RPM.",
        ]);

        $response->assertOk()->assertJson(['ok' => true, 'parsed' => false]);
        $this->assertStringContainsString('Catatan bebas guru.', $response->json('html'));
    }

    public function test_setiap_generate_asisten_guru_disimpan_ke_history(): void
    {
        $user = User::create([
            'username' => 'guru-history',
            'password' => 'password',
            'access' => 'guru',
            'gemini_account' => 'guru@belajar.id',
        ]);

        $responses = collect([
            'Soal ekosistem dan kunci jawaban.',
            'Dokumen RPM ekosistem.',
            'Ringkasan materi ekosistem.',
            'Draf feedback untuk Budi.',
        ])->map(fn (string $text, int $index) => [
            'text' => $text,
            'model' => 'gemini-test',
            'prompt_tokens' => 10 + $index,
            'completion_tokens' => 5 + $index,
        ])->all();

        $this->mock(GeminiService::class, function (MockInterface $mock) use ($responses) {
            $mock->shouldReceive('generate')
                ->times(4)
                ->andReturn(...$responses);
        });

        $this->actingAs($user)
            ->postJson(route('ai.teacher.quiz'), [
                'topik' => 'Ekosistem',
                'jumlah' => 5,
                'jenis' => 'pg',
                'tingkat' => 'sedang',
            ])
            ->assertOk()
            ->assertJsonPath('history.type_label', 'Generator Soal');

        $this->actingAs($user)
            ->postJson(route('ai.teacher.learning'), [
                'tool' => 'rpp',
                'topik' => 'Ekosistem',
                'mapel' => 'IPAS',
            ])
            ->assertOk()
            ->assertJsonPath('history.type', 'rpp');

        $this->actingAs($user)
            ->postJson(route('ai.teacher.summary'), [
                'materi' => 'Materi panjang tentang ekosistem.',
            ])
            ->assertOk()
            ->assertJsonPath('history.type_label', 'Perangkum Materi');

        $this->actingAs($user)
            ->postJson(route('ai.teacher.feedback'), [
                'nama' => 'Budi',
                'konteks' => 'Budi perlu lebih aktif berdiskusi.',
            ])
            ->assertOk()
            ->assertJsonPath('history.type_label', 'Catatan Siswa');

        $this->assertSame(4, AiTeacherHistory::where('user_uuid', $user->uuid)->count());
        foreach (['quiz', 'rpp', 'summary', 'feedback'] as $type) {
            $this->assertDatabaseHas('ai_teacher_histories', [
                'user_uuid' => $user->uuid,
                'type' => $type,
            ]);
        }
    }

    /** Isi dokumen dirender lewat Blade escaping +?G?G? HTML dari guru tak boleh dieksekusi. */
    public function test_pratinjau_learning_meng_escape_html_berbahaya(): void
    {
        $user = User::create([
            'username' => 'guru-preview-xss',
            'password' => 'password',
            'access' => 'guru',
            'gemini_account' => 'guru@belajar.id',
        ]);

        $response = $this->actingAs($user)->postJson(route('ai.teacher.learning.preview'), [
            'tool' => 'rpp',
            'content' => "Catatan <script>alert('xss')</script> guru.",
        ]);

        $response->assertOk();
        $this->assertStringNotContainsString('<script>alert', $response->json('html'));
        $this->assertStringContainsString('&lt;script&gt;', $response->json('html'));
    }

    public function test_export_pdf_konten_rpm_terstruktur_tetap_valid(): void
    {
        $user = User::create([
            'username' => 'guru-learning-pdf-tabel',
            'password' => 'password',
            'access' => 'guru',
            'gemini_account' => 'guru@belajar.id',
        ]);

        $response = $this->actingAs($user)->postJson(route('ai.teacher.learning.export-pdf'), [
            'tool' => 'rpp',
            'title' => 'RPM Ekosistem',
            'content' => $this->strukturRpm(),
        ]);

        $response->assertOk();
        $response->assertHeader('content-type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $response->getContent());
    }

    public function test_hasil_generator_soal_bisa_dieksport_ke_pdf(): void
    {
        $user = User::create([
            'username' => 'guru-quiz-pdf',
            'password' => 'password',
            'access' => 'guru',
            'gemini_account' => 'guru@belajar.id',
        ]);

        $response = $this->actingAs($user)->postJson(route('ai.teacher.quiz.export-pdf'), [
            'title' => 'Soal IPA Air',
            'content' => $this->strukturSoal(),
        ]);

        $response->assertOk();
        $response->assertHeader('content-type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $response->getContent());
    }

    public function test_preview_dan_export_pdf_kisi_kisi_memakai_model_acuan(): void
    {
        $user = User::create([
            'username' => 'guru-blueprint-export',
            'password' => 'password',
            'access' => 'guru',
            'gemini_account' => 'guru@belajar.id',
        ]);

        $preview = $this->actingAs($user)->postJson(route('ai.teacher.quiz.preview'), [
            'content' => $this->strukturKisiKisi(),
        ]);

        $preview->assertOk()
            ->assertJsonPath('parsed', true);
        $this->assertStringContainsString('KISI-KISI PENILAIAN AKHIR TAHUN', $preview->json('html'));
        $this->assertStringContainsString('KUNCI JAWABAN PAT', $preview->json('html'));
        $this->assertStringContainsString('REKAP PENILAIAN', $preview->json('html'));
        $this->assertStringContainsString('#5b2d91', $preview->json('html'));

        $response = $this->actingAs($user)->postJson(route('ai.teacher.quiz.export-pdf'), [
            'title' => 'Kisi-kisi PAT Agama Buddha',
            'content' => $this->strukturKisiKisi(),
        ]);

        $response->assertOk();
        $response->assertHeader('content-type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $response->getContent());
    }

    public function test_export_word_kisi_kisi_memakai_model_acuan(): void
    {
        $user = User::create([
            'username' => 'guru-blueprint-word',
            'password' => 'password',
            'access' => 'guru',
            'gemini_account' => 'guru@belajar.id',
        ]);

        $response = $this->actingAs($user)->postJson(route('ai.teacher.quiz.export-word'), [
            'title' => 'Kisi-kisi PAT Agama Buddha',
            'content' => $this->strukturKisiKisi(),
        ]);

        $response->assertOk();
        $response->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document');

        $tempPath = tempnam(sys_get_temp_dir(), 'exported-blueprint-docx');
        file_put_contents($tempPath, $response->streamedContent());

        $zip = new ZipArchive;
        $this->assertTrue($zip->open($tempPath));
        $xml = $zip->getFromName('word/document.xml');
        $zip->close();

        $this->assertIsString($xml);
        $this->assertStringContainsString('w:orient="landscape"', $xml);
        $this->assertStringContainsString('w:fill="5B2D91"', $xml);
        $this->assertStringContainsString('w:fill="2E7D32"', $xml);
        $this->assertStringContainsString('KISI-KISI PENILAIAN AKHIR TAHUN', $xml);
        $this->assertStringContainsString('Elemen / Capaian Pembelajaran', $xml);
        $this->assertStringContainsString('KUNCI JAWABAN PAT', $xml);
        $this->assertStringContainsString('REKAP PENILAIAN', $xml);
    }

    public function test_preview_dan_export_kisi_kisi_dengan_kop_dan_tujuan_pembelajaran(): void
    {
        $user = User::create([
            'username' => 'guru-blueprint-full',
            'password' => 'password',
            'access' => 'guru',
            'gemini_account' => 'guru@belajar.id',
        ]);

        $rawBlueprint = <<<'TXT'
YAYASAN BUMI MAITRI
SMP MAITREYAWIRA TANJUNGPINANG
Komp. Gedung Pendidikan Jl. Sutami No. 38 Telp (0771) 4505723
KISI-KISI PENILAIAN ULANGAN HARIAN IPA - EKOSISTEM
Satuan Pendidikan : SMP Maitreyawira Tanjungpinang
Mata Pelajaran : IPA
Kelas / Semester : 7 / Ganjil
Tahun Pelajaran : 2025/2026
Jumlah Soal : 20
Alokasi Waktu : 2 x 40 Menit
Kurikulum : Kurikulum Merdeka
Tujuan Pembelajaran / Kompetensi:
1. Menganalisis komponen pembentuk ekosistem (biotik dan abiotik) serta interaksi di antaranya.
2. Menganalisis hubungan antar komponen penyusun ekosistem dalam rantai makanan.
Catatan guru: Asesmen dirancang untuk mengukur pemahaman konsep dasar ekologi.

TABEL KISI-KISI
No | Elemen / Capaian Pembelajaran | Materi Pokok | Indikator Soal | Level Kognitif (Taksonomi Bloom) | Bentuk Soal | No. Soal
---|---|---|---|---|---|---
1 | Pemahaman IPA | Komponen Ekosistem | Disajikan daftar komponen, siswa dapat mengelompokkan komponen | C2 Memahami | PG | 1
2 | Pemahaman IPA | Interaksi Antarorganisme | Disajikan ilustrasi hubungan dua spesies, siswa menentukan simbiosis | C3 Mengaplikasikan | PG | 2

LEGENDA LEVEL KOGNITIF: C1 = Mengingat, C2 = Memahami, C3 = Mengaplikasikan, C4 = Menganalisis.

KUNCI JAWABAN & PEDOMAN PENILAIAN
A. PILIHAN GANDA
No | Kunci | Jawaban
---|---|---
1 | A | Biotik dan abiotik
2 | B | Mutualisme

REKAP PENILAIAN
Bagian | Bentuk Soal | Jumlah Soal | Skor per Soal | Total Skor
---|---|---|---|---
A | Pilihan Ganda | 20 | 5 | 100
TOTAL | | 20 | | 100
TXT;

        // 1. Preview
        $previewResponse = $this->actingAs($user)->postJson(route('ai.teacher.quiz.preview'), [
            'content' => $rawBlueprint,
        ]);
        $previewResponse->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('parsed', true);
        $html = $previewResponse->json('html');
        $this->assertStringContainsString(SchoolLetterhead::schoolName(), $html);
        $this->assertStringContainsString('KISI-KISI PENILAIAN ULANGAN HARIAN IPA', $html);
        $this->assertStringContainsString('Tujuan Pembelajaran / Capaian Pembelajaran', $html);
        $this->assertStringContainsString('Menganalisis komponen pembentuk ekosistem', $html);
        $this->assertStringContainsString('<table class="blueprint">', $html);
        $this->assertStringContainsString('Komponen Ekosistem', $html);
        $this->assertStringContainsString('KUNCI JAWABAN &amp; PEDOMAN PENILAIAN', $html);

        // 2. Export Word
        $wordResponse = $this->actingAs($user)->postJson(route('ai.teacher.quiz.export-word'), [
            'title' => 'Kisi-kisi IPA Ekosistem',
            'content' => $rawBlueprint,
        ]);
        $wordResponse->assertOk();
        $tempPath = tempnam(sys_get_temp_dir(), 'exported-blueprint-full-docx');
        file_put_contents($tempPath, $wordResponse->streamedContent());
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($tempPath));
        $xml = $zip->getFromName('word/document.xml');
        $zip->close();
        unlink($tempPath);

        $this->assertStringContainsString(SchoolLetterhead::schoolName(), $xml);
        $this->assertStringContainsString('KISI-KISI PENILAIAN ULANGAN HARIAN IPA', $xml);
        $this->assertStringContainsString('Tujuan Pembelajaran / Capaian Pembelajaran', $xml);
        $this->assertStringContainsString('Menganalisis komponen pembentuk ekosistem', $xml);
        $this->assertStringContainsString('tblHeader', $xml);

        // 3. Export PDF
        $pdfResponse = $this->actingAs($user)->postJson(route('ai.teacher.quiz.export-pdf'), [
            'title' => 'Kisi-kisi IPA Ekosistem',
            'content' => $rawBlueprint,
        ]);
        $pdfResponse->assertOk();
        $this->assertStringStartsWith('%PDF', $pdfResponse->getContent());
    }

    public function test_preview_dan_export_kisi_kisi_format_10_kolom_resmi(): void
    {
        $user = User::create([
            'username' => 'guru-blueprint-10col',
            'password' => 'password',
            'access' => 'guru',
            'gemini_account' => 'guru@belajar.id',
        ]);

        $rawBlueprint10Col = <<<'TXT'
KISI-KISI SOAL
MATA PELAJARAN BAHASA INGGRIS
TAHUN PELAJARAN 2025/2026

Jenjang Pendidikan : SMPS Maitreyawira Tanjungpinang
Mata Pelajaran : Bahasa Inggris
Kurikulum : Kurikulum Merdeka
Kelas/ Semester : IX/Ganjil
Jumlah Soal : 5 Soal
Bentuk Soal : Pilihan Ganda
Jenis Penilaian : Asesmen Sumatif
Alokasi Waktu : 60 Menit
Penyusun : Rizky Mutia, S.Pd. Gr

TABEL KISI-KISI
| NO | Capaian Pembelajaran | Lingkup Materi | Elemen | Tujuan Pembelajaran | Kelas | Indikator Soal | Level Kognitif | Nomor Soal | Bentuk Soal |
|---|---|---|---|---|---|---|---|---|---|
| 1 | Membaca dan merespon teks | Part of Speech & Noun Phrase | Membaca-Memirsa | Membedakan Part of Speech | IX | Disajikan sebuah kalimat, peserta didik mampu mengidentifikasi part of speech dengan tepat | Level 1 | 1 | PG |
| 2 | Membaca dan merespon teks | Part of Speech & Noun Phrase | Membaca-Memirsa | Membedakan Part of Speech | IX | Disajikan sebuah kata, peserta didik mampu mengidentifikasi part of speech dengan tepat | Level 1 | 2 | PG |
| 3 | Membaca dan merespon teks | Part of Speech & Noun Phrase | Membaca-Memirsa | Membedakan Part of Speech | IX | Disajikan sebuah kalimat, peserta didik mampu mengidentifikasi part of speech dengan tepat | Level 1 | 3 | PG |
| 4 | Membaca dan merespon teks | Part of Speech & Noun Phrase | Membaca-Memirsa | Menentukan Noun Phrase | IX | Disajikan sebuah frasa/beberapa kata, peserta didik mampu menentukan noun phrase | Level 2 | 4 | PG |
| 5 | Membaca dan merespon teks | Part of Speech & Noun Phrase | Membaca-Memirsa | Menentukan Noun Phrase | IX | Disajikan sebuah frasa/beberapa kata, peserta didik mampu menentukan noun phrase | Level 2 | 5 | PG |

TANDA TANGAN
Mengetahui,
Kepala Sekolah

(Dra. Megawati.)

Guru Mata Pelajaran

(Rizky Mutia, S.Pd. Gr)
TXT;

        // 1. Preview
        $previewResponse = $this->actingAs($user)->postJson(route('ai.teacher.quiz.preview'), [
            'content' => $rawBlueprint10Col,
        ]);
        $previewResponse->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('parsed', true);
        $html = $previewResponse->json('html');
        $this->assertStringContainsString('KISI-KISI SOAL', $html);
        $this->assertStringContainsString('MATA PELAJARAN BAHASA INGGRIS', $html);
        $this->assertStringContainsString('TAHUN PELAJARAN 2025/2026', $html);
        $this->assertStringContainsString('Jenjang Pendidikan', $html);
        $this->assertStringContainsString('SMPS Maitreyawira Tanjungpinang', $html);
        $this->assertStringContainsString('Penyusun', $html);
        $this->assertStringContainsString('Rizky Mutia, S.Pd. Gr', $html);
        $this->assertStringContainsString('Capaian Pembelajaran', $html);
        $this->assertStringContainsString('Lingkup Materi', $html);
        $this->assertStringContainsString('Tujuan Pembelajaran', $html);
        $this->assertStringContainsString('Part of Speech &amp; Noun Phrase', $html);
        $this->assertStringContainsString('Disajikan sebuah kalimat', $html);
        $this->assertStringContainsString('Level 1', $html);

        // 2. Export Word
        $wordResponse = $this->actingAs($user)->postJson(route('ai.teacher.quiz.export-word'), [
            'title' => 'Kisi-kisi Bahasa Inggris',
            'content' => $rawBlueprint10Col,
        ]);
        $wordResponse->assertOk();
        $tempPath = tempnam(sys_get_temp_dir(), 'exported-blueprint-10col-docx');
        file_put_contents($tempPath, $wordResponse->streamedContent());
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($tempPath));
        $xml = $zip->getFromName('word/document.xml');
        $zip->close();
        unlink($tempPath);

        $this->assertStringContainsString('KISI-KISI SOAL', $xml);
        $this->assertStringContainsString('MATA PELAJARAN BAHASA INGGRIS', $xml);
        $this->assertStringContainsString('Capaian Pembelajaran', $xml);
        $this->assertStringContainsString('Lingkup Materi', $xml);
        $this->assertStringContainsString('Tujuan Pembelajaran', $xml);
        $this->assertStringContainsString('Part of Speech &amp; Noun Phrase', $xml);
        $this->assertStringContainsString('w:fill="B8D8E8"', $xml);
        $this->assertStringContainsString('tblHeader', $xml);

        // 3. Export PDF
        $pdfResponse = $this->actingAs($user)->postJson(route('ai.teacher.quiz.export-pdf'), [
            'title' => 'Kisi-kisi Bahasa Inggris',
            'content' => $rawBlueprint10Col,
        ]);
        $pdfResponse->assertOk();
        $this->assertStringStartsWith('%PDF', $pdfResponse->getContent());
    }

    public function test_export_pdf_soal_tak_berformat_tetap_valid(): void
    {
        $user = User::create([
            'username' => 'guru-quiz-pdf-bebas',
            'password' => 'password',
            'access' => 'guru',
            'gemini_account' => 'guru@belajar.id',
        ]);

        $response = $this->actingAs($user)->postJson(route('ai.teacher.quiz.export-pdf'), [
            'content' => "Catatan bebas guru.\nBukan format soal evaluasi.",
        ]);

        $response->assertOk();
        $this->assertStringStartsWith('%PDF', $response->getContent());
    }

    public function test_guru_bisa_menghapus_history_generate_miliknya(): void
    {
        $user = User::create([
            'username' => 'guru-hapus-history',
            'password' => 'password',
            'access' => 'guru',
            'gemini_account' => 'guru@belajar.id',
        ]);

        $history = AiTeacherHistory::create([
            'user_uuid' => $user->uuid,
            'type' => 'quiz',
            'type_label' => 'Generator Soal',
            'title' => 'Soal Ekosistem',
            'excerpt' => 'Ringkasan soal',
            'metadata' => [],
            'answer' => 'Soal ekosistem.',
        ]);

        $this->actingAs($user)
            ->deleteJson(route('ai.teacher.history.destroy', $history))
            ->assertOk()
            ->assertJson(['ok' => true]);

        $this->assertDatabaseMissing('ai_teacher_histories', ['uuid' => $history->uuid]);
    }

    public function test_guru_tidak_bisa_menghapus_history_milik_guru_lain(): void
    {
        $pemilik = User::create([
            'username' => 'guru-pemilik-history',
            'password' => 'password',
            'access' => 'guru',
            'gemini_account' => 'guru@belajar.id',
        ]);
        $penyusup = User::create([
            'username' => 'guru-penyusup-history',
            'password' => 'password',
            'access' => 'guru',
            'gemini_account' => 'guru@belajar.id',
        ]);

        $history = AiTeacherHistory::create([
            'user_uuid' => $pemilik->uuid,
            'type' => 'quiz',
            'type_label' => 'Generator Soal',
            'title' => 'Soal Ekosistem',
            'excerpt' => 'Ringkasan soal',
            'metadata' => [],
            'answer' => 'Soal ekosistem.',
        ]);

        $this->actingAs($penyusup)
            ->deleteJson(route('ai.teacher.history.destroy', $history))
            ->assertForbidden();

        $this->assertDatabaseHas('ai_teacher_histories', ['uuid' => $history->uuid]);
    }

    public function test_pratinjau_generator_soal_merender_dokumen_berformat(): void
    {
        $user = User::create([
            'username' => 'guru-quiz-preview',
            'password' => 'password',
            'access' => 'guru',
            'gemini_account' => 'guru@belajar.id',
        ]);

        $response = $this->actingAs($user)->postJson(route('ai.teacher.quiz.preview'), [
            'content' => $this->strukturSoal(),
            'interactive_quality' => true,
        ]);

        $response->assertOk()->assertJson(['ok' => true, 'parsed' => true]);

        $html = $response->json('html');
        $this->assertStringContainsString('quiz-doc', $html);
        $this->assertStringContainsString(SchoolLetterhead::schoolName(), $html);
        $this->assertStringNotContainsString('YAYASAN BUMI MAITRI', $html);
        $this->assertStringContainsString('SOAL EVALUASI IPA', $html);
        $this->assertStringContainsString('<table class="identitas">', $html);
        $this->assertStringContainsString('Bagian A - Pilihan Ganda', $html);
        $this->assertStringContainsString('Apa itu evaporasi?', $html);
        $this->assertStringContainsString('<table class="kunci-pg">', $html);
        $this->assertStringContainsString('quiz-quality-question-data', $html);
        $this->assertStringNotContainsString('class="quiz-quality-trigger"', $html);
        $this->assertStringNotContainsString('Cek kualitas soal ini', $html);
        $this->assertSame('Apa itu evaporasi?', $response->json('quality_questions.0.question_text'));
        $this->assertSame('A', $response->json('quality_questions.0.answer_key'));
    }

    public function test_pratinjau_generator_soal_lolos_untuk_konten_tak_berformat(): void
    {
        $user = User::create([
            'username' => 'guru-quiz-preview-bebas',
            'password' => 'password',
            'access' => 'guru',
            'gemini_account' => 'guru@belajar.id',
        ]);

        $response = $this->actingAs($user)->postJson(route('ai.teacher.quiz.preview'), [
            'content' => "Catatan bebas guru.\nBukan format soal evaluasi.",
        ]);

        $response->assertOk()->assertJson(['ok' => true, 'parsed' => false]);
        $this->assertStringContainsString('Catatan bebas guru.', $response->json('html'));
    }

    public function test_pratinjau_generator_soal_menyediakan_payload_quality_dari_teks_importable(): void
    {
        $user = User::create([
            'username' => 'guru-quiz-preview-importable',
            'password' => 'password',
            'access' => 'guru',
            'gemini_account' => 'guru@belajar.id',
        ]);

        $response = $this->actingAs($user)->postJson(route('ai.teacher.quiz.preview'), [
            'content' => implode("\n", [
                '1. Dalam ekosistem sawah, organisme yang berperan sebagai produsen adalah ....',
                'A. Padi',
                'B. Belalang',
                'C. Katak',
                'D. Burung elang',
                '',
                'Kunci Jawaban',
                '1. A',
            ]),
            'interactive_quality' => true,
        ]);

        $response->assertOk()->assertJson(['ok' => true, 'parsed' => false]);
        $this->assertSame('Dalam ekosistem sawah, organisme yang berperan sebagai produsen adalah ....', $response->json('quality_questions.0.question_text'));
        $this->assertSame(['Padi', 'Belalang', 'Katak', 'Burung elang'], $response->json('quality_questions.0.options'));
        $this->assertSame('A', $response->json('quality_questions.0.answer_key'));
    }

    /** Konten soal ringkas berformat acuan (kop, identitas, petunjuk, bagian, kunci). */
    private function strukturSoal(): string
    {
        return implode("\n", [
            'YAYASAN BUMI MAITRI',
            'SMP MAITREYAWIRA TANJUNGPINANG',
            'TERAKREDITASI A',
            'Jl. Prof. Ir. Sutami No. 38  Telp (0771) 4505723  Email smpmai.tpi@gmail.com',
            'SOAL EVALUASI IPA',
            'Kelas 5 SD - Tingkat Kesulitan Sedang',
            'Mata Pelajaran : IPA',
            'Kelas / Semester : Kelas 5 SD',
            'Nama : ...............................................................',
            'Nilai : ...............................................................',
            'Petunjuk Pengerjaan',
            'Kerjakan soal pilihan ganda dengan memberi tanda silang (X) pada jawaban yang benar.',
            'Bagian A - Pilihan Ganda',
            '1. Apa itu evaporasi?',
            'A. Penguapan air',
            'B. Pembekuan air',
            'C. Pengendapan air',
            'D. Peresapan air',
            'Bagian B - Esai',
            'Jawablah setiap pertanyaan berikut dengan uraian singkat.',
            '2. Jelaskan siklus air secara singkat.',
            '_______________________________________________________________________',
            'Kunci Jawaban & Pedoman Penilaian',
            '(Untuk Guru)',
            'Pilihan Ganda',
            '1. A',
            'Esai - Poin Jawaban Ideal',
            'Soal 2',
            'Air menguap, mengembun, lalu turun sebagai hujan.',
            'Rubrik Penilaian Esai (masing-masing 4 poin)',
            'Pemahaman konsep (2 poin): memaparkan ide utama dengan benar.',
        ]);
    }

    /** Konten RPM ringkas berformat lengkap (kop, tabel, DPL, tanda tangan, lampiran). */
    private function strukturRpm(): string
    {
        return implode("\n", [
            'YAYASAN CONTOH',
            'SMP CONTOH',
            'PERENCANAAN PEMBELAJARAN MENDALAM',
            '"EKOSISTEM"',
            'SEKOLAH : SMP Contoh',
            'NAMA GURU : Guru Contoh',
            'IDENTIFIKASI',
            'Murid:',
            'Murid memahami materi sebelumnya.',
            'Materi:',
            'Ekosistem',
            'Dimensi Profil Lulusan (DPL):',
            'Dimensi profil lulusan yang akan dicapai dalam pembelajaran:',
            "\u{2611} DPL 1 Keimanan dan ketakwaan terhadap Tuhan Yang Maha Esa",
            "\u{2610} DPL 4 Kreativitas",
            'DESAIN PEMBELAJARAN',
            'Capaian Pembelajaran:',
            'Peserta didik memahami ekosistem.',
            'Tujuan Pembelajaran:',
            '1. Menjelaskan komponen ekosistem.',
            'PENGALAMAN BELAJAR',
            'AWAL (Berkesadaran, Bermakna, dan Menggembirakan)',
            "\u{2713} Guru membuka pelajaran dengan salam",
            '"Apa itu ekosistem?"',
            'PENUTUP (Berkesadaran)',
            "\u{2713} Doa penutup belajar",
            'ASESMEN PEMBELAJARAN',
            'Asesmen pada Awal Pembelajaran:',
            'Kuis singkat.',
            'Tanjungpinang, 11 Juni 2026',
            'Mengetahui, | Guru Mata Pelajaran',
            'Kepala Sekolah |',
            'Nama Kepsek | Nama Guru',
            'NIK. 123 | NIK. 456',
            'LAMPIRAN 1 : ASESMEN AWAL PEMBELAJARAN',
            "\u{2022} Materi : Ekosistem",
            '1. Apa itu ekosistem?',
            'a. lingkungan',
            'b. hewan',
            'LAMPIRAN 2 : ASESMEN PADA PROSES PEMBELAJARAN',
            'Kompetensi | Baru Mulai | Berkembang | Cakap | Mahir',
            'Menjelaskan ekosistem | 1 cara | 2 cara | 3 cara | Semua',
        ]);
    }


    public function test_asisten_guru_terbuka_untuk_kepala_dan_waka_bukan_siswa(): void
    {
        foreach (['kepala', 'kurikulum', 'kesiswaan', 'sapras', 'guru'] as $access) {
            $user = User::create([
                'username' => 'ai_ok_'.$access,
                'password' => 'password',
                'access' => $access,
                'gemini_account' => $access.'@belajar.id',
            ]);

            $this->actingAs($user)
                ->get(route('ai.teacher.index'))
                ->assertOk();
        }

        $siswa = User::create([
            'username' => 'ai_no_siswa',
            'password' => 'password',
            'access' => 'siswa',
        ]);

        $this->actingAs($siswa)
            ->get(route('ai.teacher.index'))
            ->assertForbidden();

        $ortu = User::create([
            'username' => 'ai_no_ortu',
            'password' => 'password',
            'access' => 'orangtua',
        ]);

        $this->actingAs($ortu)
            ->get(route('ai.teacher.index'))
            ->assertForbidden();
    }

    public function test_generator_soal_menyediakan_pemeriksaan_kualitas_kolektif_sebelum_kirim_ke_arena(): void
    {
        $user = User::create([
            'username' => 'guru-quality-batch-generator',
            'password' => 'password',
            'access' => 'guru',
            'gemini_account' => 'guru@belajar.id',
        ]);

        $this->actingAs($user)
            ->get(route('ai.teacher.index'))
            ->assertOk()
            ->assertSee('Pemeriksaan kualitas sebelum dikirim')
            ->assertSee('Cek kualitas semua soal')
            ->assertSee('Sedang memeriksa kualitas soal')
            ->assertSee('quality-progress')
            ->assertSee('qualityBatch')
            ->assertSee(route('ai.teacher.quiz.quality-batch'), false);
    }

    public function test_tombol_terapkan_semua_perbaikan_memakai_patch_blok_soal_dan_memberi_status_jelas(): void
    {
        $user = User::create([
            'username' => 'guru-quality-apply-all',
            'password' => 'password',
            'access' => 'guru',
            'gemini_account' => 'guru@belajar.id',
        ]);

        $this->actingAs($user)
            ->get(route('ai.teacher.index'))
            ->assertOk()
            ->assertSee('applyQualityPatchToQuestionBlock')
            ->assertSee('appliedCount')
            ->assertSee('Versi perbaikan siap diterapkan')
            ->assertSee('Perbaikan sudah diterapkan')
            ->assertSee('Soal sudah diperbaiki di hasil dan pratinjau.');
    }

    public function test_halaman_asisten_guru_menyediakan_alur_buat_kisi_kisi_dari_generator_soal(): void
    {
        $user = User::create([
            'username' => 'guru-view-quiz-to-blueprint',
            'password' => 'password',
            'access' => 'guru',
            'gemini_account' => 'guru@belajar.id',
        ]);

        $this->actingAs($user)
            ->get(route('ai.teacher.index'))
            ->assertOk()
            ->assertSee('sendQuizToBlueprint')
            ->assertSee('Sumber Soal Acuan Kisi-kisi')
            ->assertSee('Ambil dari Riwayat Generator Soal')
            ->assertSee('Pakai Soal Aktif')
            ->assertSee('Buat Kisi-kisi dari Soal Ini')
            ->assertSee('Sumber Soal Siap Digunakan');
    }

    public function test_generator_quiz_mencatat_log_per_panggilan_api_saat_auto_lanjut(): void
    {
        $user = User::create([
            'username' => 'guru-quota-log',
            'password' => 'password',
            'access' => 'guru',
            'gemini_account' => 'guru@belajar.id',
        ]);

        $this->mock(GeminiService::class, function (MockInterface $mock) {
            $mock->shouldReceive('generate')
                ->once()
                ->andReturn([
                    'text' => "SOAL EVALUASI\n1. Contoh soal\nKUNCI JAWABAN\n1. A",
                    'model' => 'gemini-test',
                    'prompt_tokens' => 100,
                    'completion_tokens' => 200,
                    'api_calls' => 2,
                    'chunks' => [
                        [
                            'model' => 'gemini-test',
                            'prompt_tokens' => 60,
                            'completion_tokens' => 120,
                            'finish_reason' => 'MAX_TOKENS',
                        ],
                        [
                            'model' => 'gemini-test',
                            'prompt_tokens' => 40,
                            'completion_tokens' => 80,
                            'finish_reason' => 'STOP',
                        ],
                    ],
                ]);
        });

        $before = AiUsageLog::query()->count();
        $rateKey = 'ai:teacher_quiz:'.$user->uuid;
        \Illuminate\Support\Facades\RateLimiter::clear($rateKey);

        $this->actingAs($user)->postJson(route('ai.teacher.quiz'), [
            'topik' => 'Pecahan',
            'jenjang' => 'Kelas 5 SD',
            'jenis' => 'pg',
            'jumlah' => 5,
            'tingkat' => 'sedang',
        ])->assertOk();

        $this->assertSame($before + 2, AiUsageLog::query()->count());
        $this->assertSame(2, AiUsageLog::query()->where('feature', 'teacher_quiz')->count());
        // 1 hit di aiRateLimited + 1 extra untuk api_calls=2 (auto-continue).
        $this->assertSame(2, \Illuminate\Support\Facades\RateLimiter::attempts($rateKey));
    }

    public function test_auto_lanjut_dua_hop_men_charge_rate_limit_dua_kali(): void
    {
        config()->set('ai.rate_limit', 3);

        $user = User::create([
            'username' => 'guru-rate-multi',
            'password' => 'password',
            'access' => 'guru',
            'gemini_account' => 'guru@belajar.id',
        ]);

        $rateKey = 'ai:teacher_quiz:'.$user->uuid;
        \Illuminate\Support\Facades\RateLimiter::clear($rateKey);

        $this->mock(GeminiService::class, function (MockInterface $mock) {
            $mock->shouldReceive('generate')
                ->twice()
                ->andReturn([
                    'text' => "SOAL EVALUASI\n1. Contoh\nKUNCI JAWABAN\n1. A",
                    'model' => 'gemini-test',
                    'prompt_tokens' => 50,
                    'completion_tokens' => 80,
                    'api_calls' => 2,
                    'chunks' => [
                        ['model' => 'gemini-test', 'prompt_tokens' => 30, 'completion_tokens' => 40],
                        ['model' => 'gemini-test', 'prompt_tokens' => 20, 'completion_tokens' => 40],
                    ],
                ]);
        });

        $payload = [
            'topik' => 'Pecahan',
            'jenjang' => 'Kelas 5 SD',
            'jenis' => 'pg',
            'jumlah' => 5,
            'tingkat' => 'sedang',
        ];

        // 2 generate × 2 api_calls = 4 hits, limit 3 → request kedua lolos (charge setelah sukses),
        // request ketiga harus 429. Charge post-sukses: after first ok attempts=2; after second ok attempts=4.
        $this->actingAs($user)->postJson(route('ai.teacher.quiz'), $payload)->assertOk();
        $this->assertSame(2, \Illuminate\Support\Facades\RateLimiter::attempts($rateKey));

        $this->actingAs($user)->postJson(route('ai.teacher.quiz'), $payload)->assertOk();
        $this->assertSame(4, \Illuminate\Support\Facades\RateLimiter::attempts($rateKey));

        $this->actingAs($user)->postJson(route('ai.teacher.quiz'), $payload)
            ->assertStatus(429)
            ->assertJsonPath('ok', false);
    }

    private function makeDocx(string $path, string $body): void
    {
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE));
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="xml" ContentType="application/xml"/><Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/></Types>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/></Relationships>');
        $zip->addFromString('word/document.xml', '<?xml version="1.0" encoding="UTF-8"?><w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body><w:p><w:r><w:t>'.htmlspecialchars($body, ENT_XML1).'</w:t></w:r></w:p></w:body></w:document>');
        $zip->close();
    }

    private function strukturKisiKisi(): string
    {
        return <<<'TXT'
KISI-KISI PENILAIAN AKHIR TAHUN (PAT)
PENDIDIKAN AGAMA BUDDHA DAN BUDI PEKERTI
Satuan Pendidikan : SMP Maitreyawira Tanjungpinang
Mata Pelajaran : Pendidikan Agama Buddha dan Budi Pekerti (PAT002)
Kelas / Semester : VIII / Genap
Tahun Pelajaran : 2025/2026
Jumlah Soal : 58 Soal (PG: 30 | B/S: 10 | PG Kompleks: 15 | Menjodohkan: 3)
Alokasi Waktu : 60 Menit
Kurikulum : Kurikulum Merdeka (Fase D)

TABEL KISI-KISI
No | Elemen / Capaian Pembelajaran | Materi Pokok | Indikator Soal | Level Kognitif (Taksonomi Bloom) | Bentuk Soal | No. Soal
1 | Sejarah (Kitab Suci & Sutta) | Sutta-Sutta dalam Tipitaka: Sigalovadha Sutta; Mangala Sutta; Parabhava Sutta | Peserta didik dapat mengidentifikasi sutta yang mengatur tata cara kehidupan bermasyarakat Buddhis | C1 Mengingat | PG | 3
2 | Akhlak Mulia (Sila & Moralitas) | Lima Sila (Pancasila Buddhis) & Kesehatan Mental | Peserta didik dapat menganalisis hubungan antara pelaksanaan lima sila dengan kesehatan mental | C4 Menganalisis | PG | 24
3 | Akhlak Mulia (Pergaulan & Persahabatan) | Kalyanamitta & Akalyanamitta | Peserta didik dapat menjodohkan istilah kalyanamitta, akalyanamitta, dan sila dengan pengertiannya | C1 Mengingat | Menjodohkan | 57
LEGENDA LEVEL KOGNITIF
C1 - Mengingat    C2 - Memahami    C4 - Menganalisis
CATATAN: Kisi-kisi ini disusun mengacu pada Kurikulum Merdeka.
TANDA TANGAN

KUNCI JAWABAN PAT - PENDIDIKAN AGAMA BUDDHA DAN BUDI PEKERTI
Kelas VIII | Semester Genap | TP 2025/2026
A. PILIHAN GANDA (Soal No. 1 - 30)
No | Kunci | Jawaban
1 | A | mendengarkan Dharma Desana dengan baik
2 | D | semua pernyataan benar
B. BENAR / SALAH (Soal No. 31 - 40)
No | Kunci | Penjelasan / Alasan
31 | BENAR | Masa pubertas adalah masa perubahan fisik, psikis, dan kematangan fungsi tubuh
32 | SALAH | Remaja malas yang mengandalkan orang tua tidak akan otomatis sukses
C. PILIHAN GANDA KOMPLEKS (Soal No. 41 - 55)
No | Kunci (Jawaban Benar) | Uraian Jawaban yang Benar
41 | C, D | Sila menjadi dasar bertindak dalam agama Buddha
D. MENJODOHKAN (Soal No. 56 - 58)
Soal | Istilah / Konsep | Pasangan yang Tepat
56 | Masa pubertas | Masa seorang anak mengalami perubahan fisik, psikis, dan kematangan fungsi tubuh
REKAP PENILAIAN
Bagian | Bentuk Soal | Jumlah Soal | Skor per Soal | Total Skor
A | Pilihan Ganda | 30 | 2 | 60
B | Benar / Salah | 10 | 1 | 10
C | PG Kompleks | 15 | 2 | 30
D | Menjodohkan | 3 | per pasangan | -
TOTAL |  | 58 |  | 100
Keterangan: Skor PG Kompleks diberikan penuh jika semua pilihan benar dipilih.
TXT;
    }
}
