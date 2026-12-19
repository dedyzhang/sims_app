<?php

namespace Tests\Feature;

use App\Models\AiTeacherHistory;
use App\Models\User;
use App\Services\GeminiService;
use App\Support\SchoolLetterhead;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Mockery\MockInterface;
use Tests\TestCase;

class AiTeacherExternalGeminiTest extends TestCase
{
    use RefreshDatabase;

    private function guru(array $extra = []): User
    {
        return User::create(array_merge([
            'username' => 'guru_ext_'.uniqid(),
            'password' => Hash::make('password'),
            'access' => 'guru',
            'gemini_account' => 'guru@belajar.id',
        ], $extra));
    }

    public function test_external_prompt_quiz_returns_formatted_prompt_without_calling_gemini(): void
    {
        $this->mock(GeminiService::class, function (MockInterface $mock) {
            $mock->shouldNotReceive('generate');
        });

        $guru = $this->guru();

        $response = $this->actingAs($guru)
            ->postJson(route('ai.teacher.external-prompt'), [
                'tool' => 'quiz',
                'topik' => 'Fotosintesis',
                'jumlah' => 5,
                'jenis_soal' => ['pg'],
                'tingkat' => 'sulit',
                'jenjang' => 'Kelas 7',
            ])
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('gemini_url', 'https://gemini.google.com/app')
            ->assertJsonPath('tool', 'quiz');

        $prompt = (string) $response->json('prompt');
        $this->assertStringContainsString('SOAL EVALUASI', $prompt);
        $this->assertStringContainsString('Kunci Jawaban', $prompt);
        $this->assertStringContainsString('Fotosintesis', $prompt);
        $this->assertStringContainsString('PERMINTAAN:', $prompt);
        $this->assertStringContainsString('PERAN / INSTRUKSI SISTEM:', $prompt);
    }

    public function test_external_prompt_learning_uses_learning_tool_field(): void
    {
        $guru = $this->guru();

        $response = $this->actingAs($guru)
            ->postJson(route('ai.teacher.external-prompt'), [
                'tool' => 'learning',
                'learning_tool' => 'rpp',
                'topik' => 'Ekosistem',
                'mapel' => 'IPA',
                'jenjang' => 'Kelas 7',
            ])
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('tool', 'learning');

        $prompt = (string) $response->json('prompt');
        $this->assertStringContainsString('PERENCANAAN PEMBELAJARAN MENDALAM', $prompt);
        $this->assertStringContainsString('Ekosistem', $prompt);
    }

    public function test_feedback_prompt_accepts_absent_null_or_empty_name(): void
    {
        $this->actingAs($this->guru());
        foreach ([[], ['nama' => null], ['nama' => '']] as $optional) {
            $this->postJson(route('ai.teacher.external-prompt'), ['tool' => 'feedback', 'konteks' => 'Perlu latihan.'] + $optional)
                ->assertOk()->assertJsonPath('title', 'Catatan Siswa');
        }
    }

    public function test_feedback_external_prompt_uses_placeholder_and_redacts_repeated_name(): void
    {
        $r = $this->actingAs($this->guru())->postJson(route('ai.teacher.external-prompt'), [
            'tool' => 'feedback', 'nama' => 'Nama Sintetis', 'konteks' => 'NAMA  SINTETIS perlu latihan.',
        ])->assertOk()->assertJsonPath('title', 'Catatan Siswa');

        $this->assertStringContainsString('[NAMA_SISWA] perlu latihan.', $r->json('prompt'));
        $this->assertDoesNotMatchRegularExpression('/nama\s+sintetis/i', $r->json('prompt'));
    }

    public function test_teacher_panel_keeps_ocr_scope_without_loading_details(): void
    {
        $guru = $this->guru();
        $scan = AiTeacherHistory::create([
            'user_uuid' => $guru->uuid, 'type' => 'ocr_scan', 'type_label' => 'Scan',
            'title' => 'Buku', 'answer' => 'ISI_SCAN_DUMMY', 'excerpt' => 'ISI_SCAN_DUMMY',
            'metadata' => ['scope' => 'learning', 'prompt' => 'PROMPT_SCAN_DUMMY'],
        ]);

        $queries = [];
        \Illuminate\Support\Facades\DB::listen(function ($query) use (&$queries) {
            if (str_contains($query->sql, 'ai_teacher_histories')) {
                $queries[] = $query->sql;
            }
        });
        $response = $this->actingAs($guru)->get(route('ai.teacher.index'))->assertOk()
            ->assertDontSee('ISI_SCAN_DUMMY')->assertDontSee('PROMPT_SCAN_DUMMY');
        $this->assertCount(2, $queries);
        $item = $response->viewData('histories')->firstWhere('uuid', $scan->uuid);
        $this->assertSame(['scope' => 'learning'], $item['metadata'] ?? null);
    }

    public function test_teacher_panel_defers_history_answers_and_keeps_older_tp_atp_sources(): void
    {
        $guru = $this->guru();
        $document = AiTeacherHistory::create([
            'user_uuid' => $guru->uuid, 'type' => 'tpatp', 'type_label' => 'TP & ATP',
            'title' => 'Dokumen Kelas VIII', 'answer' => 'ISI_DOKUMEN_UNIK_DUMMY',
            'excerpt' => 'ISI_DOKUMEN_UNIK_DUMMY',
            'metadata' => ['fase_kelas' => 'VIII', 'jp' => 90], 'created_at' => now()->subDay(),
        ]);
        $this->actingAs($guru)->get(route('ai.teacher.index'))->assertOk()
            ->assertSee('Dokumen Kelas VIII')->assertDontSee('ISI_DOKUMEN_UNIK_DUMMY');

        $this->actingAs($guru)->getJson('/ai/teacher/history/'.$document->uuid)->assertOk()
            ->assertJsonPath('history.answer', 'ISI_DOKUMEN_UNIK_DUMMY')
            ->assertHeader('Cache-Control', 'no-store, private');
        $this->actingAs($this->guru())->getJson('/ai/teacher/history/'.$document->uuid)->assertNotFound();

        for ($i = 0; $i < 100; $i++) {
            AiTeacherHistory::create([
                'user_uuid' => $guru->uuid, 'type' => 'summary', 'type_label' => 'Ringkasan',
                'title' => 'Ringkasan '.$i, 'answer' => 'Dummy',
            ]);
        }
        $this->actingAs($guru)->get(route('ai.teacher.index'))->assertOk()
            ->assertViewHas('histories', fn ($items) => ! $items->contains('uuid', $document->uuid))
            ->assertViewHas('tpatpDocuments', fn ($items) => $items->contains('uuid', $document->uuid));
    }

    public function test_external_result_stores_history(): void
    {
        $guru = $this->guru();
        $answer = "YAYASAN BUMI MAITRI
SOAL EVALUASI
1. Contoh?
A. Satu

Kunci Jawaban & Pedoman Penilaian
1. A";

        $response = $this->actingAs($guru)
            ->postJson(route('ai.teacher.external-result'), [
                'tool' => 'quiz',
                'title' => 'Fotosintesis',
                'answer' => $answer,
            ])
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('history.type', 'quiz')
            ->assertJsonPath('history.type_label', 'Generator Soal');

        $fixed = (string) $response->json('answer');
        $this->assertStringStartsWith(SchoolLetterhead::schoolName(), $fixed);
        $this->assertStringContainsString('SOAL EVALUASI', $fixed);
        $this->assertStringNotContainsString('YAYASAN BUMI MAITRI', $fixed);

        $this->assertDatabaseHas('ai_teacher_histories', [
            'user_uuid' => $guru->uuid,
            'type' => 'quiz',
            'title' => 'Fotosintesis',
        ]);

        $history = AiTeacherHistory::where('user_uuid', $guru->uuid)->first();
        $this->assertSame('gemini_web', $history->metadata['via'] ?? null);
        $this->assertArrayNotHasKey('email', $history->metadata ?? []);
    }

    public function test_asisten_guru_page_keeps_external_prompt_as_backup_route(): void
    {
        $guru = $this->guru();
        $guru->setGeminiApiKey('AIzaSyTestPersonalKeyForFeatureTests01');

        $this->actingAs($guru)
            ->get(route('ai.teacher.index'))
            ->assertOk()
            ->assertSee('Cadangan: buka Gemini web', false)
            ->assertSee(route('ai.teacher.external-prompt'), false)
            ->assertSee(route('ai.teacher.external-result'), false)
            ->assertSee('aistudio.google.com/apikey', false);
    }
}
