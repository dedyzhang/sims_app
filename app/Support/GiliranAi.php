<?php

namespace App\Support;

use Illuminate\Contracts\Cache\Lock;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;

/**
 * Giliran memakai AI: satu permintaan per guru dan paling banyak `ai.max_concurrent` sekaligus,
 * karena setiap permintaan menahan satu proses server sampai AI menjawab.
 *
 * Simpan hasil ambil() di variabel: gilirannya dilepas sendiri saat fungsi pemanggil selesai.
 * Bila prosesnya mati di tengah jalan, kuncinya kedaluwarsa sendiri.
 */
final class GiliranAi
{
    /** @param  list<Lock>  $kunci */
    private function __construct(private array $kunci) {}

    public static function ambil(string $userUuid): self|JsonResponse
    {
        $umur = self::batasDetik() + 30;

        $milikGuru = Cache::lock('ai-giliran:guru:'.$userUuid, $umur);
        if (! $milikGuru->get()) {
            return self::penuh('Permintaan AI Anda sebelumnya masih berjalan. Tunggu sampai selesai, lalu coba lagi.');
        }

        for ($i = 1, $n = max(1, (int) config('ai.max_concurrent', 15)); $i <= $n; $i++) {
            $tempat = Cache::lock('ai-giliran:tempat:'.$i, $umur);
            if ($tempat->get()) {
                return new self([$tempat, $milikGuru]);
            }
        }
        $milikGuru->release();

        return self::penuh('AI sedang dipakai banyak guru. Tunggu sebentar, lalu coba lagi.');
    }

    /** Detik paling lama satu permintaan AI, termasuk semua model cadangan. */
    public static function batasDetik(): int
    {
        return max(10, (int) config('ai.total_timeout', 120));
    }

    /** Untuk opsi `deadline` GeminiService. */
    public static function tenggat(): int
    {
        return now()->getTimestamp() + self::batasDetik();
    }

    public function __destruct()
    {
        foreach ($this->kunci as $k) {
            $k->release();
        }
    }

    /** `penuh` dibaca spAi() di halaman. Tidak ada antrean: guru yang memulai lagi. */
    private static function penuh(string $pesan): JsonResponse
    {
        return response()->json(['ok' => false, 'penuh' => true, 'message' => $pesan], 429);
    }
}
