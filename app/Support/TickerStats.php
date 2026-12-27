<?php

namespace App\Support;

use App\Models\Guru;
use App\Models\Kelas;
use App\Models\Pelajaran;
use App\Models\Semester;
use App\Models\Siswa;
use App\Models\User;
use Illuminate\Support\Facades\Cache;

/**
 * Sumber data tunggal untuk ticker "SIMS-NET" di layout & endpoint polling.
 *
 * Angka mentahnya di-cache singkat agar tidak menjalankan query agregat
 * di SETIAP load halaman (ticker ada di layout, jadi kena semua halaman).
 * SIMS single-tenant (lihat SarprasModel) → satu cache key global aman.
 *
 * Pemformatan & penyaringan per-role murni operasi array (tanpa query),
 * sehingga aman dipanggil per-request setelah cache terisi.
 */
class TickerStats
{
    public const CACHE_KEY = 'sims_ticker_stats';
    public const TTL       = 60; // detik — angka ticker tak perlu real-time presisi

    public static function clear(): void
    {
        Cache::forget(self::CACHE_KEY);
        request()->attributes->remove(self::CACHE_KEY.'.request');
    }

    /** Angka mentah ter-cache. */
    public static function raw(): array
    {
        $memoKey = self::CACHE_KEY.'.request';
        if (request()->attributes->has($memoKey)) {
            return request()->attributes->get($memoKey);
        }

        $stats = Cache::remember(self::CACHE_KEY, self::TTL, function () {
            $nowSub3 = now()->subMinutes(3);

            $aset = class_exists(\App\Sarpras\Models\Aset::class)
                ? \App\Sarpras\Models\Aset::count() : 0;
            $kerusakan = class_exists(\App\Sarpras\Models\LaporanKerusakan::class)
                ? \App\Sarpras\Models\LaporanKerusakan::whereIn('status', ['dilaporkan', 'diterima'])->count() : 0;
            $peminjaman = class_exists(\App\Sarpras\Models\Peminjaman::class)
                ? \App\Sarpras\Models\Peminjaman::whereIn('status', ['dipinjam', 'terlambat'])->count() : 0;

            $semester = Semester::aktif();
            // Alumni/pindah/keluar tetap tersimpan di tabel siswa (tanpa kelas) — jangan ikut terhitung.
            $students = Siswa::query()->where('status', 'aktif')->selectRaw(
                'COUNT(*) AS total, COUNT(CASE WHEN jk = ? THEN 1 END) AS laki, COUNT(CASE WHEN jk = ? THEN 1 END) AS perempuan',
                ['L', 'P']
            )->toBase()->first();
            $online = User::query()->where('last_seen_at', '>=', $nowSub3)
                ->selectRaw('access, COUNT(*) AS jumlah')->groupBy('access')->toBase()->pluck('jumlah', 'access');
            $teacherRoles = ['guru', 'walikelas', 'kurikulum', 'kesiswaan', 'humas', 'sekretaris', 'kepala', 'sarpras', 'sapras', 'bendahara', 'tendik'];

            return [
                'siswa'          => (int) $students->total,
                'siswaL'         => (int) $students->laki,
                'siswaP'         => (int) $students->perempuan,
                'guru'           => Guru::count(),
                'kelas'          => Kelas::count(),
                'mapel'          => Pelajaran::count(),
                'aset'           => $aset,
                'kerusakan'      => $kerusakan,
                'peminjaman'     => $peminjaman,
                'semesterLabel'  => $semester ? 'SEMESTER ' . $semester->semester . ' (' . $semester->tahun . ')' : 'TIDAK AKTIF',
                'onlineSiswa'    => (int) $online->get('siswa', 0),
                'onlineGuru'     => (int) $online->only($teacherRoles)->sum(),
                'onlineOrangTua' => (int) $online->get('orangtua', 0),
                'onlineAdmin'    => (int) $online->only(['superadmin', 'admin'])->sum(),
            ];
        });
        request()->attributes->set($memoKey, $stats);

        return $stats;
    }

    /** Flag bagian mana yang tampil untuk sebuah role. */
    public static function flags(?string $role): array
    {
        $management = UserRole::matches((string) $role, 'superadmin', 'admin', 'kepala', 'kurikulum', 'kesiswaan', 'sarpras', 'sekretaris');
        $teacher    = UserRole::matches((string) $role, 'superadmin', 'admin', 'kepala', 'kurikulum', 'kesiswaan', 'humas', 'sarpras', 'sekretaris', 'walikelas', 'guru', 'tendik', 'bendahara');

        return [
            'management' => $management,
            'teacher'    => $teacher,
            'student'    => $teacher,
            'online'     => $role !== 'siswa',
        ];
    }

    /** Teks daftar user online dari angka mentah. */
    public static function onlineText(array $r): string
    {
        $list = [];
        if ($r['onlineSiswa'] > 0)    $list[] = $r['onlineSiswa'] . ' SISWA';
        if ($r['onlineGuru'] > 0)     $list[] = $r['onlineGuru'] . ' GURU';
        if ($r['onlineOrangTua'] > 0) $list[] = $r['onlineOrangTua'] . ' ORANG TUA';
        if ($r['onlineAdmin'] > 0)    $list[] = $r['onlineAdmin'] . ' ADMIN';

        return empty($list) ? 'TIDAK ADA USER ONLINE' : implode(' • ', $list);
    }

    /** Versi siap-tampil (string) per-role untuk endpoint JSON. */
    public static function forRole(?string $role): array
    {
        $r = self::raw();
        $f = self::flags($role);

        return [
            'semester'   => $r['semesterLabel'],
            'siswa'      => $f['student'] ? number_format($r['siswa']) . ' (' . number_format($r['siswaL']) . ' L • ' . number_format($r['siswaP']) . ' P)' : '',
            'guru'       => $f['teacher'] ? number_format($r['guru']) . ' GURU' : '',
            'kelas'      => $f['teacher'] ? number_format($r['kelas']) . ' KELAS' : '',
            'mapel'      => number_format($r['mapel']) . ' MAPEL',
            'aset'       => $f['management'] ? number_format($r['aset']) . ' UNIT' : '',
            'kerusakan'  => $f['management'] ? number_format($r['kerusakan']) . ' LAPORAN' : '',
            'peminjaman' => $f['management'] ? number_format($r['peminjaman']) . ' TRANSAKSI' : '',
            'online'     => $f['online'] ? self::onlineText($r) : '',
        ];
    }
}
