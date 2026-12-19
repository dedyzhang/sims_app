<?php

namespace App\Sarpras\Services;

use App\Sarpras\Models\Aset;
use App\Sarpras\Models\DenahRuangan;
use App\Sarpras\Models\Peminjaman;
use App\Sarpras\Models\PeminjamanItem;
use Illuminate\Support\Carbon;

/**
 * Pemeriksaan ketersediaan untuk transaksi peminjaman baru dan persetujuan lama.
 */
class RuanganJadwalService
{
    /** Kunci ruang sebelum membaca bentrok atau mengunci aset dalam transaksi yang sama. */
    public function kunciRuangan(string $id): ?DenahRuangan
    {
        return DenahRuangan::whereKey($id)->lockForUpdate()->first(['id', 'status']);
    }

    public function bentrok(string $ruanganId, Carbon $mulai, Carbon $selesai, ?string $kecualiPeminjamanId = null): bool
    {
        // SELECT biasa bisa membaca snapshot lama MySQL, meski sudah menunggu lock ruang.
        return Peminjaman::query()
            ->bentrok($ruanganId, $mulai, $selesai, $kecualiPeminjamanId)
            ->lockForUpdate()
            ->first(['id']) !== null;
    }

    /** @param list<string> $ids */
    public function cekAset(array $ids, Carbon $mulai, Carbon $selesai, ?string $kecualiPeminjamanId = null): ?string
    {
        if ($ids === []) {
            return null;
        }

        // Kunci semua aset terpilih dalam urutan yang sama, termasuk yang masih aktif.
        $aset = Aset::whereKey($ids)->orderBy('id')->lockForUpdate()->get(['id', 'kode', 'status'])->keyBy('id');
        foreach ($ids as $id) {
            if ($aset->get($id)?->status !== 'aktif') {
                $label = $aset->get($id)?->kode ?? $id;

                return "Aset {$label} sudah digunakan atau tidak tersedia.";
            }
        }

        $bentrok = PeminjamanItem::whereIn('aset_id', $ids)
            ->whereHas('peminjaman', function ($q) use ($mulai, $selesai, $kecualiPeminjamanId) {
                $q->whereIn('status', ['diajukan', 'dipinjam', 'terlambat'])
                    ->where(fn ($w) => $w->where('mulai', '<', $selesai)
                        ->orWhere(fn ($w) => $w->whereNull('mulai')->whereDate('tgl_pinjam', '<=', $selesai->copy()->subSecond()->toDateString())))
                    ->where(fn ($w) => $w->where('selesai', '>', $mulai)
                        ->orWhere(fn ($w) => $w->whereNull('selesai')->whereDate('tgl_kembali_rencana', '>=', $mulai->toDateString())))
                    ->when($kecualiPeminjamanId, fn ($q) => $q->where('id', '!=', $kecualiPeminjamanId))
                    ->lockForUpdate();
            })
            ->lockForUpdate()
            ->first(['aset_id']);

        if ($bentrok) {
            $label = $aset->get($bentrok->aset_id)?->kode ?? $bentrok->aset_id;

            return "Aset {$label} sudah diajukan atau dipinjam pada rentang waktu tersebut.";
        }

        return null;
    }
}
