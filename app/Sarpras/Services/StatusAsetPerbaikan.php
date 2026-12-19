<?php

namespace App\Sarpras\Services;

use App\Sarpras\Models\Aset;

final class StatusAsetPerbaikan
{
    /** Panggil dalam transaksi setelah mengunci aset dan memperbarui laporan/order. */
    public static function sinkronkan(Aset $aset, bool $selesai = false, bool $orderTerbuka = false): void
    {
        if (in_array($aset->status, ['dihapus', 'dimutasi'], true)) {
            return;
        }

        $masihRusak = $orderTerbuka
            || $aset->perbaikan()->whereIn('status', ['antri', 'dikerjakan'])->exists()
            || $aset->laporanKerusakan()->whereIn('status', ['dilaporkan', 'diterima'])->exists();
        $dipinjam = $aset->status === 'dipinjam' || $aset->peminjamanItem()
            ->whereHas('peminjaman', fn ($q) => $q->whereIn('status', ['dipinjam', 'terlambat']))->exists();

        $aset->status = $dipinjam ? 'dipinjam' : ($masihRusak ? 'perbaikan' : 'aktif');
        if ($selesai && ! $masihRusak) {
            $aset->kondisi = 'baik';
        }
        $aset->save();
    }
}
