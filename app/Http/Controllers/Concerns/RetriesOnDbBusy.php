<?php

namespace App\Http\Controllers\Concerns;

use App\Support\DbBusy;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Satu-satunya "coba lagi" di sisi server utk endpoint ujian: koneksi MySQL ditolak sesaat
 * (App\Support\DbBusy) → coba lagi SEKALI dgn jeda acak 0,3–0,8 dtk, lalu gagal cepat →
 * handler bootstrap/app.php membalas 503 + Retry-After acak 3–8 dtk dan BROWSER yg menunggu
 * (sinkron jawaban, gerbang token, Kumpulkan, halaman "Server Sedang Sibuk" — semua sudah
 * punya jeda acak/bertingkat sendiri).
 *
 * Konteks (log ujian 30-11-2026: 82 rb "Operation not permitted"): Hostinger membatasi
 * 20 koneksi MySQL BARU per detik per akun — bukan jumlah koneksi terbuka. Jeda 0,3–0,8 dtk
 * (dulu 0,15–0,4) supaya percobaan ulang jatuh di "detik" jatah berikutnya, bukan berebut
 * di detik yg sama; acak supaya yg gagal bersamaan tak serempak mengulang.
 *
 * Middleware RetryOnDatabaseException yg dulu "mengulang 5x" sudah dihapus: di Laravel,
 * exception dari controller sudah diubah jadi respons oleh pipeline router SEBELUM sampai
 * ke middleware, jadi middleware itu tak pernah benar-benar mengulang apa pun.
 */
trait RetriesOnDbBusy
{
    public const MAKS_PERCOBAAN_DB_SIBUK = 2;

    protected function retryOnDbBusy(callable $fn)
    {
        return retry(
            self::MAKS_PERCOBAAN_DB_SIBUK,
            function (int $attempt) use ($fn) {
                if ($attempt > 1) {
                    try {
                        DB::purge();
                    } catch (Throwable) {
                    }
                }

                return $fn($attempt);
            },
            fn () => random_int(300, 800),
            fn (Throwable $e) => DbBusy::terdeteksi($e)
        );
    }
}
