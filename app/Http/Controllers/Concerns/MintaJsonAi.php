<?php

namespace App\Http\Controllers\Concerns;

use App\Support\GiliranAi;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

/** Satu permintaan ke AI yang jawabannya harus JSON. Dipakai bersama InteractsWithAi; butuh $this->gemini. */
trait MintaJsonAi
{
    /** @return array<string, mixed>|JsonResponse */
    private function tanya(Request $request, string $fitur, string $prompt): array|JsonResponse
    {
        $user = $request->user();
        if (! $user->hasGeminiApiKey() || $user->plainGeminiApiKey() === null) {
            return response()->json(['ok' => false, 'butuh_kunci' => true, 'message' => 'Bantuan AI memakai API key Gemini milik Anda. Simpan dulu di menu Asisten Guru.'], 422);
        }
        // Sebelum hitungan batas per menit, supaya mencoba lagi saat AI penuh tidak menghabiskan jatah guru.
        $giliran = GiliranAi::ambil($user->uuid);
        if ($giliran instanceof JsonResponse) {
            return $giliran;
        }
        if ($batas = $this->aiRateLimited($fitur, $user->uuid)) {
            return $batas;
        }
        try {
            $r = $this->gemini->generate($prompt, [
                'system' => 'Kamu membantu guru di Indonesia menyusun perangkat ajar. Tulis dalam bahasa Indonesia yang baku dan singkat. Balas hanya satu objek JSON valid, tanpa markdown.',
                'answer_style' => '',
                'temperature' => 0.4,
                'max_output_tokens' => 8192,
                'thinking_level' => 'low',
                'timeout' => (int) config('ai.switch_timeout', 60),
                'switch_on_timeout' => true,
                'deadline' => GiliranAi::tenggat(),
                'retries' => 1,
                'api_key' => $user->plainGeminiApiKey(),
            ]);
        } catch (RuntimeException $e) {
            $this->logAiUsage($user->uuid, $fitur, config('ai.model'), 0, 0, 'error');

            return response()->json(['ok' => false, 'message' => $e->getMessage()], 502);
        }
        $this->logAiGenerationUsage($user->uuid, $fitur, $r, 'success');

        $teks = (string) ($r['text'] ?? '');
        $a = strpos($teks, '{');
        $b = strrpos($teks, '}');
        $json = $a !== false && $b > $a ? json_decode(substr($teks, $a, $b - $a + 1), true) : null;

        return is_array($json) ? $json : $this->gagalBaca();
    }

    private function gagalBaca(): JsonResponse
    {
        return response()->json(['ok' => false, 'message' => 'Jawaban AI tidak bisa dibaca. Coba sekali lagi.'], 502);
    }
}
