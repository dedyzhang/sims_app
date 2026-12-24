<?php

namespace App\Support;

use App\Models\User;

/**
 * Panel dashboard apa saja yang boleh dilihat sebuah akun (FL 23-12-2026).
 *
 * - Panel pribadi (hari ini, jadwal, kehadiran) mengikuti data guru akun itu.
 * - Panel khusus peran mengikuti IZIN di Hak Akses & Fitur, bukan nama peran: siapa pun yang
 *   punya izinnya melihat panelnya.
 * - Modul yang dimatikan di Pengaturan ikut menghilangkan panel/bagiannya.
 */
class DashboardPanel
{
    /** Blok dashboard admin & kepala (urutan bawaan). */
    public const ADMIN = [
        'ringkasan_siswa', 'ringkasan_guru', 'ringkasan_kelas', 'ringkasan_tahun',
        'presensi_hadir', 'presensi_terlambat', 'presensi_tidak_hadir', 'presensi_belum',
        'sarpras_aset', 'sarpras_kerusakan', 'sarpras_peminjaman', 'sarpras_pengadaan',
        'recent_tingkat', 'recent_komposisi', 'sebaran',
    ];

    public const LABEL = [
        'guru_hari_ini' => 'Hari Ini Saya',
        'guru_jadwal' => 'Jadwal Mengajar',
        'guru_presensi' => 'Absensi Saya',
        'guru_kehadiran' => 'Kehadiran Saya',
        'guru_kelas' => 'Kelas Saya Hari Ini',
        'ringkasan_sekolah' => 'Ringkasan Sekolah',
        'tindak_lanjut' => 'Perlu Ditindaklanjuti',
        'kesiswaan_hari_ini' => 'Kesiswaan Hari Ini',
        'sarpras_panel' => 'Sarana & Prasarana',
        'siswa_hari_ini' => 'Hari Ini',
        'siswa_jadwal' => 'Jadwal Hari Ini',
        'siswa_absensi' => 'Kehadiran',
        'siswa_poin' => 'Kedisiplinan',
        'siswa_podium' => 'Papan Peringkat Sekolah',
    ];

    /** Panel baru => kartu lama yang digantikannya (agar pilihan "sembunyikan" lama tetap berlaku). */
    private const PENGGANTI = [
        'guru_hari_ini' => ['guru_presensi', 'guru_agenda'],
        'kesiswaan_hari_ini' => ['kesiswaan_pending', 'kesiswaan_absensi'],
        'tindak_lanjut' => ['kurikulum_agenda'],
        'sarpras_panel' => ['sarpras_aset', 'sarpras_kerusakan', 'sarpras_peminjaman', 'sarpras_pengadaan'],
    ];

    /** Panel yang berdampingan di laptop bila bersebelahan => lebar dari 12 kolom. */
    private const PASANGAN = [
        ['guru_hari_ini' => 5, 'guru_jadwal' => 7],
        ['guru_presensi' => 5, 'guru_kehadiran' => 7],
        ['guru_kehadiran' => 6, 'guru_kelas' => 6],
        ['ringkasan_sekolah' => 5, 'tindak_lanjut' => 7],
        ['siswa_hari_ini' => 5, 'siswa_jadwal' => 7],
        ['siswa_absensi' => 7, 'siswa_poin' => 5],
    ];

    private const PENGAJAR = ['guru', 'walikelas', 'kurikulum', 'kesiswaan', 'humas', 'sarpras'];

    /** Bagian absensi seluruh siswa. */
    public static function absensiSekolah(User $user): bool
    {
        return ModulAktif::aktif('absensi') && $user->canAccess('manage_absensi');
    }

    /** Bagian pengajuan poin/P3 seluruh siswa. */
    public static function pengajuanDisiplin(User $user): bool
    {
        return ModulAktif::aktif('disiplin') && $user->canAccess('manage_disiplin');
    }

    /** Bagian agenda menunggu validasi. */
    public static function validasiAgenda(User $user): bool
    {
        return ModulAktif::aktif('agenda') && $user->canAccess('manage_agenda');
    }

    /** Kalender Kehadiran Saya: semua akun staf yang terhubung ke data guru. */
    public static function kehadiranSaya(User $user): bool
    {
        return ModulAktif::aktif('absensi') && $user->guru !== null;
    }

    /** @return list<string> Panel staf selain admin/kepala. */
    public static function staf(User $user): array
    {
        $peran = UserRole::canonicalize((string) $user->access);
        if (in_array($peran, ['siswa', 'orangtua'], true)) {
            return [];
        }

        $guru = $user->guru;
        $absensi = self::kehadiranSaya($user);
        $mengajar = $guru && in_array($peran, self::PENGAJAR, true);
        $wali = $guru?->walikelas?->kelas !== null;

        return array_keys(array_filter([
            'guru_hari_ini' => $mengajar && ($absensi || ModulAktif::aktif('agenda')),
            'guru_jadwal' => $mengajar && ModulAktif::aktif('akademik'),
            'guru_presensi' => ! $mengajar && $absensi,
            'guru_kehadiran' => $absensi,
            'guru_kelas' => $wali && (ModulAktif::aktif('absensi') || ModulAktif::aktif('disiplin')),
            'ringkasan_sekolah' => $peran === 'kurikulum',
            'tindak_lanjut' => self::validasiAgenda($user),
            'kesiswaan_hari_ini' => self::absensiSekolah($user) || self::pengajuanDisiplin($user),
            'sarpras_panel' => ModulAktif::aktif('sarpras') && ($peran === 'sarpras' || $user->canAccess('manage_sarpras')),
        ]));
    }

    /**
     * Panel tambahan di dashboard admin/kepala. Admin hanya mendapat absensi & kalender kehadirannya sendiri.
     *
     * @return list<string>
     */
    public static function pemantau(User $user): array
    {
        $kepala = $user->access === 'kepala';

        return array_keys(array_filter([
            'guru_presensi' => ! $kepala && self::kehadiranSaya($user),
            'guru_kehadiran' => self::kehadiranSaya($user),
            'kesiswaan_hari_ini' => $kepala && self::absensiSekolah($user),
            'tindak_lanjut' => $kepala && (self::validasiAgenda($user) || self::pengajuanDisiplin($user)),
        ]));
    }

    /** @return list<string> Panel siswa & orang tua. */
    public static function siswa(string $jenisAturan): array
    {
        $disiplin = ModulAktif::aktif('disiplin');

        return array_keys(array_filter([
            'siswa_hari_ini' => ModulAktif::aktif('absensi'),
            'siswa_jadwal' => ModulAktif::aktif('akademik'),
            'siswa_absensi' => ModulAktif::aktif('absensi'),
            'siswa_poin' => $disiplin,
            'siswa_podium' => $disiplin && $jenisAturan === 'poin',
        ]));
    }

    /**
     * Panel yang disembunyikan pengguna, termasuk pilihan lama atas kartu yang kini digabung.
     *
     * @param  list<string>  $panel
     * @return list<string>
     */
    public static function tersembunyi(mixed $simpanan, array $panel): array
    {
        $simpanan = is_array($simpanan) ? $simpanan : [];

        return array_values(array_filter($panel, function (string $blok) use ($simpanan): bool {
            $lama = self::PENGGANTI[$blok] ?? [];

            return in_array($blok, $simpanan, true) || ($lama && ! array_diff($lama, $simpanan));
        }));
    }

    /**
     * Urutan tersimpan milik pengguna. Panel yang belum tercatat (fitur baru) disisipkan setelah panel
     * yang mendahuluinya di urutan bawaan, bukan ditumpuk di paling bawah.
     *
     * @param  list<string>  $panel
     * @return list<string>
     */
    public static function urutkan(mixed $simpanan, array $panel): array
    {
        $urutan = array_values(array_unique(array_intersect(is_array($simpanan) ? $simpanan : [], $panel)));
        foreach (array_values($panel) as $i => $blok) {
            if (! in_array($blok, $urutan, true)) {
                $posisi = $i === 0 ? 0 : array_search($panel[$i - 1], $urutan, true) + 1;
                array_splice($urutan, $posisi, 0, [$blok]);
            }
        }

        return $urutan;
    }

    /**
     * Lebar tiap panel di laptop. Hanya pasangan yang bersebelahan yang berbagi baris;
     * selain itu panel melebar penuh supaya tak ada ruang kosong.
     *
     * @param  list<string>  $urutan  Sesuai urutan tampil.
     * @param  list<string>  $hidden
     * @return array<string, string>
     */
    public static function lebar(array $urutan, array $hidden = []): array
    {
        // Kelas ditulis utuh supaya terbaca Tailwind.
        $kelas = [5 => 'col-span-12 lg:col-span-5', 6 => 'col-span-12 lg:col-span-6', 7 => 'col-span-12 lg:col-span-7'];
        $lebar = array_fill_keys($urutan, 'col-span-12');
        $tampil = array_values(array_diff($urutan, $hidden));

        for ($i = 0; $i < count($tampil) - 1; $i++) {
            foreach (self::PASANGAN as $pasangan) {
                if (isset($pasangan[$tampil[$i]], $pasangan[$tampil[$i + 1]])) {
                    $lebar[$tampil[$i]] = $kelas[$pasangan[$tampil[$i]]];
                    $lebar[$tampil[$i + 1]] = $kelas[$pasangan[$tampil[$i + 1]]];
                    $i++;
                    break;
                }
            }
        }

        return $lebar;
    }
}
