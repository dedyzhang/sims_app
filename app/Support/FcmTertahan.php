<?php

namespace App\Support;

use App\Jobs\SendFcmNotificationJob;
use App\Models\UjianAttempt;
use App\Models\User;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/*
| Nol notifikasi selama ujian (sisi server): push FCM ke SISWA yang sedang mengerjakan
| ujian (attempt in_progress yg belum lewat batas waktu) DITAHAN, lalu dilepas sekali
| setelah ujian selesai — satu notifikasi apa adanya, lebih dari satu diringkas generik.
|
| Tanpa migration: antrean di cache (store default) + indeks user + Cache::lock.
| Pelepasan dipicu (1) perubahan status attempt (model event), (2) sweep per menit
| `ujian:lepas-notifikasi` (mis. attempt diubah lewat query builder / waktu habis),
| (3) push berikutnya ke user yang sudah tidak ujian. Penahanan maksimal
| config('services.firebase.tahan_ujian_maks_menit') agar attempt basi tak menahan selamanya.
| Hanya user access 'siswa' yang ditahan; guru/pengawas/admin/wali tidak pernah.
*/
class FcmTertahan
{
    private const PREFIX = 'fcm_tertahan:';
    private const INDEKS = 'fcm_tertahan:indeks';
    private const KUNCI = 'fcm_tertahan:lock';
    private const TTL_DETIK = 86400; // cache dibuang sehari; batas umur logis di bawahnya

    public const RINGKAS = [
        'title' => 'Notifikasi SIMS',
        'message' => 'Ada notifikasi baru selama ujian. Buka SIMS untuk melihatnya.',
        'url' => '/dashboard',
        'type' => 'ringkasan_ujian',
    ];

    public static function maksMenit(): int
    {
        return max(1, (int) config('services.firebase.tahan_ujian_maks_menit', 240));
    }

    /** Siswa sedang mengerjakan ujian (status in_progress dan belum lewat batas waktu). */
    public static function sedangUjian(string $userUuid): bool
    {
        $access = User::whereKey($userUuid)->value('access');
        if ($access !== 'siswa') {
            return false;
        }

        return UjianAttempt::where('id_siswa', $userUuid)
            ->where('status', UjianAttempt::STATUS_IN_PROGRESS)
            ->where(fn ($q) => $q->whereNull('batas_waktu_pada')->orWhere('batas_waktu_pada', '>', now()))
            ->exists();
    }

    /**
     * Tahan bila siswa sedang ujian (dan penahanan belum melewati batas umur).
     * true = ditahan, pemanggil TIDAK mengirim.
     */
    public static function tahanBilaUjian(string $userUuid, array $payload): bool
    {
        if (! self::sedangUjian($userUuid)) {
            return false;
        }

        try {
            return self::tahan($userUuid, $payload);
        } catch (LockTimeoutException) {
            // Tak bisa mencatat: jangan ganggu ujian — push dibuang (dicatat), bukan dikirim.
            Log::warning('FCM ditahan tanpa antrean (lock timeout)', ['user' => $userUuid]);

            return true;
        }
    }

    private static function tahan(string $userUuid, array $payload): bool
    {
        return (bool) Cache::lock(self::KUNCI, 10)->block(5, function () use ($userUuid, $payload) {
            $entri = Cache::get(self::PREFIX.$userUuid);
            if ($entri && now()->timestamp - $entri['sejak'] >= self::maksMenit() * 60) {
                return false; // sudah terlalu lama ditahan: kirim normal, sisa dilepas sweep
            }
            $entri = $entri
                ? ['sejak' => $entri['sejak'], 'jumlah' => $entri['jumlah'] + 1, 'payload' => null]
                : ['sejak' => now()->timestamp, 'jumlah' => 1, 'payload' => $payload];
            Cache::put(self::PREFIX.$userUuid, $entri, self::TTL_DETIK);
            $indeks = Cache::get(self::INDEKS, []);
            $indeks[$userUuid] = $entri['sejak'];
            Cache::put(self::INDEKS, $indeks, self::TTL_DETIK);

            return true;
        });
    }

    /**
     * Lepas antrean user bila ia tidak sedang ujian (atau penahanan melewati batas umur).
     * Idempoten: entri diambil & dihapus di bawah kunci, jadi dilepas tepat sekali.
     */
    public static function lepas(string $userUuid, bool $paksa = false): bool
    {
        try {
            $entri = self::ambil($userUuid, $paksa);
        } catch (LockTimeoutException) {
            return false; // dicoba lagi oleh sweep berikutnya
        }

        if (! $entri) {
            return false;
        }

        $payload = $entri['jumlah'] === 1 && is_array($entri['payload'])
            ? $entri['payload']
            : array_merge(self::RINGKAS, [
                'message' => "Ada {$entri['jumlah']} notifikasi baru selama ujian. Buka SIMS untuk melihatnya.",
            ]);

        SendFcmNotificationJob::dispatch($userUuid, $payload, true)
            ->onConnection(config('services.firebase.queue_connection', 'sync'));

        return true;
    }

    private static function ambil(string $userUuid, bool $paksa): ?array
    {
        return Cache::lock(self::KUNCI, 10)->block(5, function () use ($userUuid, $paksa) {
            $entri = Cache::get(self::PREFIX.$userUuid);
            if (! $entri) {
                return null;
            }
            $kedaluwarsa = now()->timestamp - $entri['sejak'] >= self::maksMenit() * 60;
            if (! $paksa && ! $kedaluwarsa && self::sedangUjian($userUuid)) {
                return null;
            }
            Cache::forget(self::PREFIX.$userUuid);
            $indeks = Cache::get(self::INDEKS, []);
            unset($indeks[$userUuid]);
            Cache::put(self::INDEKS, $indeks, self::TTL_DETIK);

            return $entri;
        });
    }

    /** Sweep: lepas semua antrean yang siswanya sudah tidak ujian / melewati batas umur. */
    public static function sapu(): int
    {
        $dilepas = 0;
        foreach (array_keys(Cache::get(self::INDEKS, [])) as $userUuid) {
            if (self::lepas((string) $userUuid)) {
                $dilepas++;
            }
        }

        return $dilepas;
    }

    public static function tertahan(string $userUuid): ?array
    {
        return Cache::get(self::PREFIX.$userUuid);
    }
}
