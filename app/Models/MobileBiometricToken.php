<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * Token login sidik jari/wajah aplikasi Android (Bearer di /api/mobile/auth/biometric).
 *
 * - Disimpan HANYA sbg hash sha256; token asli cuma dikirim sekali ke HP saat enroll.
 * - Berlaku BERLAKU_HARI, bisa dicabut (DELETE /api/mobile/auth/biometric → revoked_at).
 * - Maks MAKS_AKTIF_PER_USER token aktif per user: enroll berulang (pasang ulang aplikasi,
 *   ganti HP) mencabut yg terlama, jadi baris tak menumpuk tanpa batas.
 */
class MobileBiometricToken extends Model
{
    use HasUuids, MassPrunable;

    public const BERLAKU_HARI = 90;

    public const MAKS_AKTIF_PER_USER = 5;

    protected $primaryKey = 'uuid';

    protected $keyType = 'string';

    public $incrementing = false;

    public $timestamps = false;

    protected $fillable = [
        'user_uuid',
        'token_hash',
        'remember',
        'expires_at',
    ];

    protected function casts(): array
    {
        return [
            'remember' => 'boolean',
            'expires_at' => 'datetime',
            'last_used_at' => 'datetime',
            'revoked_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $model) {
            $model->created_at ??= now();
        });
    }

    public static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    /** Terbitkan token baru; yg dikembalikan = token ASLI (64 karakter [A-Za-z0-9]). */
    public static function terbitkan(User $user, bool $remember): string
    {
        $token = Str::random(64);

        $baru = static::create([
            'user_uuid' => $user->uuid,
            'token_hash' => self::hashToken($token),
            'remember' => $remember,
            'expires_at' => now()->addDays(self::BERLAKU_HARI),
        ]);

        // Sisakan token baru + (MAKS-1) token aktif terbaru lainnya; sisanya dicabut.
        $kelebihan = static::where('user_uuid', $user->uuid)
            ->whereNull('revoked_at')
            ->where('uuid', '!=', $baru->uuid)
            ->orderByDesc('created_at')
            ->skip(self::MAKS_AKTIF_PER_USER - 1)
            ->take(100)
            ->pluck('uuid');

        if ($kelebihan->isNotEmpty()) {
            static::whereIn('uuid', $kelebihan)->update(['revoked_at' => now()]);
        }

        return $token;
    }

    /** Token aktif (belum dicabut & belum kedaluwarsa) yg cocok, beserta user-nya; null bila tidak. */
    public static function cariAktif(string $token): ?self
    {
        return static::with('user')
            ->where('token_hash', self::hashToken($token))
            ->whereNull('revoked_at')
            ->where('expires_at', '>', now())
            ->first();
    }

    /** Cabut token; idempoten (token tak dikenal / sudah dicabut → 0 baris, bukan error). */
    public static function cabut(string $token): int
    {
        return static::where('token_hash', self::hashToken($token))
            ->whereNull('revoked_at')
            ->update(['revoked_at' => now()]);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_uuid', 'uuid');
    }

    /** Bersihkan token yg kedaluwarsa/dicabut > 7 hari lalu (dipakai `php artisan model:prune`). */
    public function prunable(): Builder
    {
        return static::where('expires_at', '<', now()->subDays(7))
            ->orWhere('revoked_at', '<', now()->subDays(7));
    }
}
