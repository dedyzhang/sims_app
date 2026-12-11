<?php

namespace App\Policies;

use App\Models\UjianRuangan;
use App\Models\UjianRuanganPengawas;
use App\Models\User;
use App\Support\KlaimPengawas;

/**
 * Otorisasi Ruangan Ujian — SENGAJA terpisah dari UjianPolicy::manage() (yg
 * mengharuskan jadi guru pengampu mapel via Ngajar).
 *
 * Anti-curang (#5): guru non-pengelola HANYA boleh mengawasi bila (1) ruangan ini punya ujian
 * terjadwal hari ini, DAN (2) guru itu baru saja memindai QR ruangan ini (klaim hadir
 * bertanda tangan, lihat KlaimPengawas). Tanpa klaim, guru yg tahu URL monitor/bukaKunci
 * tak bisa membuka kunci siswa.
 */
class UjianRuanganPolicy
{
    /** Kelola ruangan (CRUD, atur peserta) — setara "admin/pengelola paket ujian", BUKAN per-mapel. */
    public function kelola(User $user, UjianRuangan $ruangan): bool
    {
        if ($user->isAdmin() || $user->canAccess('manage_ujian')) {
            return true;
        }

        return $ruangan->paket?->created_by === $user->uuid;
    }

    /**
     * Boleh MEMINDAI QR ruangan (bukti hadir fisik) — dipakai UjianRuanganScanController::scan().
     * Tidak mensyaratkan klaim (klaim justru diterbitkan dari sini).
     */
    public function pindai(User $user, UjianRuangan $ruangan): bool
    {
        if ($this->kelola($user, $ruangan)) {
            return true;
        }

        return (bool) $user->guru && $ruangan->adaJadwalPada()
            && $this->ditugaskanAtauTanpaPenugasan($user, $ruangan);
    }

    /**
     * Masuk halaman monitor ruangan & aksi pengawas (buka kunci, simpan BA/daftar hadir, cetak).
     * Pengelola SELALU boleh. Guru lain wajib pindai QR ruangan dulu (klaim sah hari ini).
     */
    public function awasi(User $user, UjianRuangan $ruangan): bool
    {
        if ($this->kelola($user, $ruangan)) {
            return true;
        }

        return (bool) $user->guru
            && $ruangan->adaJadwalPada()
            && KlaimPengawas::sah($user, $ruangan)
            && $this->ditugaskanAtauTanpaPenugasan($user, $ruangan);
    }

    /**
     * Temuan uji 06: bila ruangan punya penugasan pengawas (opsional), hanya guru yg ditugaskan
     * utk semua sesi (id_sesi null) atau utk sesi HARI INI yg boleh. Tanpa penugasan → perilaku lama.
     */
    private function ditugaskanAtauTanpaPenugasan(User $user, UjianRuangan $ruangan): bool
    {
        $penugasan = UjianRuanganPengawas::query()->where('id_ruangan', $ruangan->uuid);
        if (! (clone $penugasan)->exists()) {
            return true;
        }

        return $penugasan->where('id_guru', $user->guru->uuid)
            ->where(fn ($q) => $q->whereNull('id_sesi')
                ->orWhereHas('sesi', fn ($s) => $s->whereDate('tanggal', now()->toDateString())))
            ->exists();
    }
}
