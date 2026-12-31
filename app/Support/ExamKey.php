<?php

namespace App\Support;

use App\Models\UjianAttempt;

/**
 * Exam Key (exam hardening, fase 3): token bertanda tangan server yang mengikat
 * attempt + perangkat (install-id shell) + versi app + flavor + kedaluwarsa.
 * Diterbitkan lewat handshake dari shell; DIKIRIM balik di header X-Sims-Exam-Key pada
 * endpoint isi ujian. CATATAN KEAMANAN: shell/UA bisa dipalsukan oleh pihak yg memodifikasi
 * klien — Exam Key menaikkan biaya & membuktikan handshake, BUKAN bukti mutlak. Penegakan
 * tetap di server (attempt.dikunci, navigasi satu arah). Play Integrity = lapisan tambahan opsional.
 */
final class ExamKey
{
    /** play/kiosk = shell Android, ios = shell iPhone (handshake); seb = Safe Exam Browser (BEK terverifikasi). */
    public const FLAVOR = ['play', 'kiosk', 'ios', 'seb'];
    public const FLAVOR_ANDROID = ['play', 'kiosk'];

    /** Sakelar aplikasi ujian iPhone (config ujian_shell.ios_aktif, bawaan mati). */
    public static function iosAktif(): bool
    {
        return (bool) config('ujian_shell.ios_aktif', false);
    }

    /** Nomor versi aplikasi Android dan iPhone berjalan sendiri-sendiri. */
    public static function versiMinimum(string $flavor): int
    {
        return (int) config($flavor === 'ios' ? 'ujian_shell.versi_minimum_ios' : 'ujian_shell.versi_minimum', 1);
    }

    public static function terbitkan(UjianAttempt $attempt, string $idPerangkat, int $versiApp, string $flavor): string
    {
        $exp = ($attempt->batas_waktu_pada?->getTimestamp() ?? now()->addHours(4)->getTimestamp())
            + (int) config('ujian_shell.toleransi_detik', 900);
        $payload = implode('|', [$attempt->uuid, $idPerangkat, $versiApp, $flavor, $exp]);

        return rtrim(strtr(base64_encode($payload), '+/', '-_'), '=') . '.' . self::tanda($payload);
    }

    /** @return array{perangkat: string, versi: int, flavor: string}|null null bila tak sah. */
    public static function periksa(?string $key, UjianAttempt $attempt): ?array
    {
        if (! is_string($key) || ! str_contains($key, '.')) {
            return null;
        }
        [$b64, $tanda] = explode('.', $key, 2);
        $payload = base64_decode(str_pad(strtr($b64, '-_', '+/'), (int) (ceil(strlen($b64) / 4) * 4), '='), true);
        if ($payload === false || ! hash_equals(self::tanda($payload), $tanda)) {
            return null;
        }
        $bagian = explode('|', $payload);
        if (count($bagian) !== 5) {
            return null;
        }
        [$idAttempt, $perangkat, $versi, $flavor, $exp] = $bagian;
        if ($idAttempt !== $attempt->uuid || (int) $exp < now()->getTimestamp()) {
            return null;
        }
        if (! in_array($flavor, self::FLAVOR, true)
            || ($flavor === 'ios' && ! self::iosAktif())
            || ($flavor !== 'seb' && (int) $versi < self::versiMinimum($flavor))) {
            return null;
        }

        return ['perangkat' => $perangkat, 'versi' => (int) $versi, 'flavor' => $flavor];
    }

    private static function tanda(string $payload): string
    {
        $key = (string) config('app.key');
        if (str_starts_with($key, 'base64:')) {
            $key = (string) base64_decode(substr($key, 7));
        }

        return hash_hmac('sha256', 'exam-key|' . $payload, $key);
    }
}
