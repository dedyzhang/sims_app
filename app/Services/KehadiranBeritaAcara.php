<?php

namespace App\Services;

use App\Models\UjianAttempt;
use App\Models\UjianBeritaAcara;
use App\Models\UjianDaftarHadir;
use App\Models\UjianKelas;

/**
 * Isian awal "Jumlah Hadir / Tidak Hadir" utk SATU Berita Acara, dibaca dari daftar hadir
 * ujian di ruangan itu — dipakai halaman Edit BA di Rekap (permintaan FL 01-12-2026: dulu
 * kosong utk BA yg terbentuk otomatis dari scan QR pengawas, krn angkanya belum pernah diisi).
 *
 * Aturannya SAMA dgn form BA di monitor ruangan (UjianRuanganMonitorController::sesiHariIni/
 * autoHadirData), tapi utk tanggal berapa pun:
 *  - peserta "seharusnya" = peserta ruangan yg kelasnya diujikan mapel BA ini;
 *  - hadir = tercatat 'hadir' di daftar hadir (scan QR / isian pengawas); bila paket TIDAK wajib
 *    scan QR & siswa belum tercatat sama sekali, sudah MULAI mengerjakan ujiannya = hadir;
 *  - tidak hadir = seharusnya − hadir.
 */
class KehadiranBeritaAcara
{
    /**
     * Baris daftar hadir milik BA ini. Sesi terjadwal → per id_sesi. Entri manual lama (sesi
     * tanpa jadwal) menyimpan daftar hadirnya TANPA id_sesi (lihat
     * UjianRuanganMonitorController::simpanAdhoc) → dibaca per tanggal BA.
     */
    public static function queryDaftarHadir(UjianBeritaAcara $ba)
    {
        $ba->loadMissing('sesi.jadwal');
        $sesiTerjadwal = $ba->sesi && $ba->sesi->jadwal->isNotEmpty();

        return UjianDaftarHadir::where('id_ruangan', $ba->id_ruangan)
            ->when($sesiTerjadwal,
                fn ($q) => $q->where('id_sesi', $ba->id_sesi),
                fn ($q) => $q->whereDate('tanggal', $ba->tanggal));
    }

    /** @return array{seharusnya: int, hadir: int, tidak_hadir: int} */
    public function hitung(UjianBeritaAcara $ba): array
    {
        $ba->loadMissing(['ruangan.paket', 'ruangan.peserta.siswa', 'sesi.jadwal', 'ujianList']);
        $ruangan = $ba->ruangan;
        $kosong = ['seharusnya' => 0, 'hadir' => 0, 'tidak_hadir' => 0];
        if (! $ruangan) {
            return $kosong;
        }

        $idUjian = ($ba->sesi && $ba->sesi->jadwal->isNotEmpty())
            ? $ba->sesi->jadwal->pluck('id_ujian')
            : $ba->ujianList->pluck('uuid');
        if ($idUjian->isEmpty()) {
            return $kosong;
        }

        $ujianKelas = UjianKelas::whereIn('id_ujian', $idUjian)->get(['uuid', 'id_kelas']);
        $idKelas = $ujianKelas->pluck('id_kelas')->unique();
        $eligible = $ruangan->peserta->filter(fn ($p) => $p->siswa && $idKelas->contains($p->siswa->id_kelas));

        $hadirMap = self::queryDaftarHadir($ba)->get()->keyBy('id_siswa');

        $idSudahMulai = collect();
        if (! $ruangan->paket?->wajib_scan_qr) {
            $kandidat = $eligible->flatMap(fn ($p) => array_filter([$p->siswa?->id_login, $p->siswa?->uuid]))->unique();
            $idUjianKelas = $ujianKelas->whereIn('id_kelas', $eligible->pluck('siswa.id_kelas')->unique())->pluck('uuid');
            $idSudahMulai = UjianAttempt::whereIn('id_ujian_kelas', $idUjianKelas)
                ->where('status', '!=', UjianAttempt::STATUS_DIBATALKAN)
                ->whereIn('id_siswa', $kandidat)
                ->pluck('id_siswa')->unique();
        }

        $hadir = $eligible->filter(function ($p) use ($hadirMap, $idSudahMulai) {
            $tercatat = $hadirMap->get($p->id_siswa);
            if ($tercatat) {
                return $tercatat->status === 'hadir';
            }

            return $idSudahMulai->contains($p->siswa?->id_login) || $idSudahMulai->contains($p->siswa?->uuid);
        })->count();

        $seharusnya = $eligible->count();

        return ['seharusnya' => $seharusnya, 'hadir' => $hadir, 'tidak_hadir' => max(0, $seharusnya - $hadir)];
    }
}
