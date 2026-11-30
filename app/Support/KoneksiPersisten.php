<?php

namespace App\Support;

use Closure;
use Illuminate\Database\Connection;
use PDO;
use Throwable;

/**
 * Koneksi MySQL persisten (DB_PERSISTENT=true) — dipakai ulang antar-request oleh proses
 * PHP yg sama, bukan dibuka-tutup tiap request.
 *
 * Kenapa: Hostinger (paket non-VPS) membatasi 20 koneksi MySQL BARU per detik per akun.
 * Laravel biasa membuka koneksi baru di SETIAP request → ratusan siswa ujian menembus
 * batas itu → "SQLSTATE[HY000] [2002] Operation not permitted" (log ujian 30-11-2026:
 * 82 rb error, 500–1.300/menit). PHP Worker cuma 2–3, jadi dgn koneksi persisten yg
 * terbuka juga cuma ±3 (batas max_user_connections 165).
 *
 * Pengaman: sambungan bekas request lain bisa membawa sisa transaksi yg tak sempat
 * selesai (request mati di tengah: timeout/fatal error). Saat sambungan PERTAMA KALI
 * dipakai di sebuah request, sisa itu dibatalkan (ROLLBACK) supaya tiap request mulai
 * dari kondisi bersih. Tetap lazy — tak membuka koneksi lebih awal dari seharusnya,
 * dan kegagalan konek tetap muncul dari query pertama (jadi tetap ditangani DbBusy).
 */
class KoneksiPersisten
{
    public static function aktif(Connection $connection): bool
    {
        if (! in_array($connection->getDriverName(), ['mysql', 'mariadb'], true)) {
            return false;
        }

        return (bool) (($connection->getConfig('options') ?? [])[PDO::ATTR_PERSISTENT] ?? false);
    }

    /** Dipanggil lewat event ConnectionEstablished (dibuat baru ATAU reconnect). */
    public static function pasangPembersih(Connection $connection): void
    {
        if (! self::aktif($connection)) {
            return;
        }

        $mentah = $connection->getRawPdo();

        if ($mentah instanceof PDO) {
            // Sudah tersambung (jarang terjadi di sini) — bersihkan langsung.
            self::bersihkan($mentah);

            return;
        }

        if (! $mentah instanceof Closure) {
            return;
        }

        $connection->setPdo(function () use ($mentah) {
            $pdo = $mentah();
            self::bersihkan($pdo);

            return $pdo;
        });
    }

    private static function bersihkan(PDO $pdo): void
    {
        try {
            // Tanpa transaksi aktif, ROLLBACK tak berbuat apa-apa (aman, murah).
            $pdo->exec('ROLLBACK');
        } catch (Throwable) {
            // Sambungan bermasalah → biarkan query sesungguhnya yg menangani
            // (Laravel menyambung ulang otomatis bila koneksinya putus).
        }
    }
}
