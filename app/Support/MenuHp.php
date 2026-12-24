<?php

namespace App\Support;

/**
 * Panel "Menu" di dashboard HP. Isi panel dibaca di browser dari daftar menu ☰ (navRegistry),
 * jadi kelas ini hanya memuat dua daftar tetap: menu yang tidak ditampilkan di panel, dan
 * urutan bawaan pengisi "7 Favorit" bila favorit ⭐ pengguna kurang dari 7.
 * Rute yang tidak ada di ☰ orang itu otomatis dilewati di browser. Poin dan P3 sama-sama
 * dicantumkan karena hanya satu sistem yang aktif (toggle di pengaturan).
 */
class MenuHp
{
    public const DIKECUALIKAN = [
        'dashboard', 'pembaruan.riwayat', 'panduan.visual', 'feedback.index', 'profile.preference', 'app.download',
    ];

    private const GURU = [
        'presensi-guru.self', 'jadwal.guru', 'agenda.index', 'nilai.index', 'walikelas.siswa.index',
        'classroom.index', 'poin.guru.index', 'p3.guru.index', 'pengumuman.index',
    ];

    private const ADMIN = [
        'siswa.index', 'guru.index', 'absensi.index', 'presensi-guru.index', 'jadwal.index', 'kalender.index', 'setting.index',
    ];

    private const TENDIK = [
        'presensi-guru.self', 'keuangan.index', 'sarpras.peminjaman.index', 'sarpras.kerusakan.index',
        'pengumuman.index', 'kartu-guru.self', 'forum.index',
    ];

    private const BAWAAN = [
        'siswa' => [
            'absen.qr', 'ujian.siswa.index', 'nilai.self', 'classroom.index', 'poin.self', 'p3.self',
            'jagat-misi.index', 'keuangan.tagihan.index', 'pengumuman.index',
        ],
        'orangtua' => [
            'nilai.self', 'poin.self', 'p3.self', 'keuangan.tagihan.index', 'pengumuman.index',
            'pemanggilan.self', 'pantau-lokasi.index', 'forum.index',
        ],
        'guru' => self::GURU,
        'walikelas' => self::GURU,
        'humas' => self::GURU,
        'kurikulum' => [
            'presensi-guru.self', 'agenda.index', 'jadwal.index', 'rekap.nilai', 'agenda.rekap', 'nilai.index', 'pengumuman.index',
        ],
        'kesiswaan' => [
            'presensi-guru.self', 'agenda.index', 'poin.siswa.index', 'p3.siswa.index', 'poin.temp.index',
            'p3.temp.index', 'pemanggilan.index', 'absensi.index', 'pengumuman.index',
        ],
        'sarpras' => [
            'presensi-guru.self', 'sarpras.aset.index', 'sarpras.peminjaman.index', 'sarpras.kerusakan.index',
            'sarpras.denah.index', 'agenda.index', 'pengumuman.index',
        ],
        'kepala' => [
            'siswa.index', 'guru.index', 'absensi.index', 'presensi-guru.index', 'agenda.rekap',
            'sarpras.laporan.index', 'rekap.nilai',
        ],
        'admin' => self::ADMIN,
        'superadmin' => self::ADMIN,
        'tendik' => self::TENDIK,
        'bendahara' => self::TENDIK,
    ];

    /** @return list<string> */
    public static function bawaanUntuk(string $access): array
    {
        return self::BAWAAN[$access] ?? [];
    }
}
