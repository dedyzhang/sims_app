<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * Kode login sekali pakai utk aplikasi Android: diterbitkan POST /api/mobile/auth/login (atau
 * login biometrik), lalu ditukar jadi sesi web di /mobile/auth/continue#<kode>.
 *
 * - Disimpan HANYA sbg hash sha256 (kode 64 karakter acak → hash cepat cukup, bukan bcrypt).
 * - Berlaku BERLAKU_DETIK; sekali pakai dijamin satu UPDATE atomik (whereNull used_at) — dua tab
 *   yg menukar kode yg sama bersamaan: hanya satu yg menang.
 * - Baris lama dibersihkan `model:prune` harian (routes/console.php), bukan per request.
 */
class MobileLoginCode extends Model
{
    use HasUuids, MassPrunable;

    /** Cukup utk HP lambat membuka Custom Tab, tetap pendek bila kode sempat bocor. */
    public const BERLAKU_DETIK = 120;

    protected $primaryKey = 'uuid';

    protected $keyType = 'string';

    public $incrementing = false;

    public $timestamps = false;

    protected $fillable = [
        'user_uuid',
        'code_hash',
        'remember',
        'expires_at',
    ];

    protected function casts(): array
    {
        return [
            'remember' => 'boolean',
            'expires_at' => 'datetime',
            'used_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $model) {
            $model->created_at ??= now();
        });
    }

    public static function hashKode(string $kode): string
    {
        return hash('sha256', $kode);
    }

    /** Terbitkan kode baru; yg dikembalikan = kode ASLI (64 karakter [A-Za-z0-9]), hanya dikirim sekali ke APK. */
    public static function terbitkan(User $user, bool $remember): string
    {
        $kode = Str::random(64);

        static::create([
            'user_uuid' => $user->uuid,
            'code_hash' => self::hashKode($kode),
            'remember' => $remember,
            'expires_at' => now()->addSeconds(self::BERLAKU_DETIK),
        ]);

        return $kode;
    }

    /**
     * Tukar kode → baris kode (user_uuid + remember). Null bila kode tak dikenal, kedaluwarsa,
     * atau SUDAH dipakai. Tandai terpakai lebih dulu (UPDATE atomik), baru baca — jadi tak ada
     * celah dua request sama-sama lolos.
     */
    public static function tukar(string $kode): ?self
    {
        $hash = self::hashKode($kode);
        $sekarang = now();

        $terpakai = static::where('code_hash', $hash)
            ->whereNull('used_at')
            ->where('expires_at', '>', $sekarang)
            ->update(['used_at' => $sekarang]);

        if ($terpakai !== 1) {
            return null;
        }

        return static::where('code_hash', $hash)->first(['uuid', 'user_uuid', 'remember']);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_uuid', 'uuid');
    }

    /** Bersihkan kode yg sudah lewat sehari (dipakai `php artisan model:prune`). */
    public function prunable(): Builder
    {
        return static::where('expires_at', '<', now()->subDay());
    }
}
