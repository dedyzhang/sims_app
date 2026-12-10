<?php

/*
 * Isi halaman publik /kebijakan-privasi dan /hapus-data. Diisi sekolah lewat .env;
 * nilai kosong memakai teks umum yang tetap benar (menunjuk Tata Usaha sekolah).
 */
return [
    'pengelola'      => env('PRIVASI_PENGELOLA'),          // mis. nama yayasan penyelenggara
    'alamat'         => env('PRIVASI_ALAMAT'),
    'email'          => env('PRIVASI_EMAIL'),
    'whatsapp'       => env('PRIVASI_WHATSAPP'),
    'berlaku_sejak'  => env('PRIVASI_BERLAKU_SEJAK', '9 Desember 2026'),
    'hari_proses'    => (int) env('PRIVASI_HARI_PROSES', 14),   // hari kerja memproses permintaan
    'hari_cadangan'  => (int) env('PRIVASI_HARI_CADANGAN', 30), // cadangan server terhapus otomatis
    'developer_play' => env('PRIVASI_DEVELOPER_PLAY'),     // nama akun developer di Google Play
    // Aplikasi Android sekolah ini (satu aplikasi per sekolah): nama di Play Store + ID paket.
    // Contoh SMPMW-TPI: "SMP Maitreyawira Tanjungpinang" / id.sch.maitreyawira.smp.
    'nama_aplikasi'  => env('PRIVASI_NAMA_APLIKASI'),
    'paket_android'  => env('PRIVASI_PAKET_ANDROID'),
];
