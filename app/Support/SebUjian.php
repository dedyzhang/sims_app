<?php

namespace App\Support;

/**
 * Validasi Safe Exam Browser (SEB) utk ujian — pola sama dgn App\Survei\SafeExamBrowser.
 * SEB (iOS/macOS/Windows, JavaScript API "Prefer Modern") memberi
 * SafeExamBrowser.security.browserExamKey = SHA-256(URL halaman + Browser Exam Key).
 * Server membandingkannya dgn URL kanonik halaman kerjakan attempt tsb (mengikat bukti ke attempt)
 * utk setiap BEK yg disetujui (env UJIAN_SEB_BROWSER_EXAM_KEYS, dipisah koma/spasi).
 */
final class SebUjian
{
    /** @return list<string> */
    private function keys(): array
    {
        return preg_split('/[\s,]+/', trim((string) config('ujian_shell.seb_browser_exam_keys')), -1, PREG_SPLIT_NO_EMPTY) ?: [];
    }

    public function siap(): bool
    {
        $keys = $this->keys();

        return $keys !== [] && collect($keys)->every(fn (string $k) => preg_match('/\A[a-f0-9]{64}\z/', $k) === 1);
    }

    public function verifikasi(?string $hash, string $url): bool
    {
        if (! $this->siap() || ! is_string($hash) || ! preg_match('/\A[a-f0-9]{64}\z/', $hash)) {
            return false;
        }
        foreach ($this->keys() as $key) {
            if (hash_equals(hash('sha256', $url . $key), $hash)) {
                return true;
            }
        }

        return false;
    }
}
