<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

final class MobileBiometricToken
{
    public static function issue(User $user): ?string
    {
        $token = Str::random(64);
        $saved = Cache::add(self::key(self::digest($token)), [
            'user' => $user->getAuthIdentifier(),
            'credential_version' => self::credentialVersion($user),
        ], now()->addDays(30));

        return $saved ? $token : null;
    }

    public static function digest(?string $token): ?string
    {
        return $token !== null && preg_match('/\A[A-Za-z0-9]{64}\z/', $token) === 1
            ? hash('sha256', $token)
            : null;
    }

    public static function userIdentifier(string $digest): ?string
    {
        return Cache::get(self::key($digest))['user'] ?? null;
    }

    public static function isActive(string $digest, User $user): bool
    {
        $registration = Cache::get(self::key($digest));

        return $registration !== null
            && $registration['user'] === $user->getAuthIdentifier()
            && ! $user->must_change_password
            && hash_equals($registration['credential_version'], self::credentialVersion($user));
    }

    public static function revoke(string $digest): bool
    {
        $key = self::key($digest);

        return Cache::forget($key) || Cache::missing($key);
    }

    private static function key(string $digest): string
    {
        return 'mobile-biometric:'.$digest;
    }

    private static function credentialVersion(User $user): string
    {
        // Browser remember tokens may rotate during ordinary sign-in or sign-out.
        return hash_hmac('sha256', implode("\0", [
            (string) $user->getAuthPassword(),
            (string) $user->pin,
        ]), (string) config('app.key'));
    }
}
