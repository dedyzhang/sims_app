<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

final class MobileLoginGrant
{
    private const TTL_SECONDS = 120;

    /**
     * $fcmToken: token FCM perangkat yang login. Dibawa sampai konfirmasi di browser agar
     * sesi web tahu token mana yang harus dihapus saat pengguna logout.
     */
    public static function issue(User $user, bool $remember, ?string $biometricDigest = null, ?string $fcmToken = null): ?string
    {
        $code = Str::random(64);
        $saved = Cache::add(self::key($code), [
            'user' => $user->getAuthIdentifier(),
            'credential_version' => self::credentialVersion($user),
            'remember' => $remember,
            'biometric_digest' => $biometricDigest,
            'fcm_token' => $fcmToken,
        ], self::TTL_SECONDS);

        return $saved ? $code : null;
    }

    public static function find(mixed $code): ?array
    {
        return self::valid($code) ? Cache::get(self::key($code)) : null;
    }

    public static function consume(mixed $code): ?array
    {
        if (! self::valid($code)) {
            return null;
        }

        $key = self::key($code);

        // Cache::pull alone is not atomic across workers.
        return Cache::lock($key.':lock', 10)->get(function () use ($key): ?array {
            $grant = Cache::get($key);

            return $grant !== null && Cache::forget($key) ? $grant : null;
        }) ?: null;
    }

    public static function matchesUser(array $grant, User $user): bool
    {
        return hash_equals($grant['credential_version'], self::credentialVersion($user))
            && (! isset($grant['biometric_digest']) || MobileBiometricToken::isActive($grant['biometric_digest'], $user));
    }

    private static function key(string $code): string
    {
        return 'mobile-login:'.hash('sha256', $code);
    }

    private static function valid(mixed $code): bool
    {
        return is_string($code) && preg_match('/\A[A-Za-z0-9]{64}\z/', $code) === 1;
    }

    private static function credentialVersion(User $user): string
    {
        return hash_hmac('sha256', implode("\0", [
            (string) $user->getAuthPassword(),
            (string) $user->pin,
            (string) $user->getRememberToken(),
        ]), (string) config('app.key'));
    }
}
