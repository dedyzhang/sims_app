<?php

return [
    // Versi minimum aplikasi ujian SIMS (versionCode) yang boleh memegang Exam Key.
    'versi_minimum' => (int) env('UJIAN_SHELL_VERSI_MINIMUM', 1),
    // Aplikasi ujian SIMS di iPhone (Akses Terpandu). MATI secara bawaan: selama false, server menolak
    // ujian dari iPhone persis seperti sebelumnya. Nyalakan setelah aplikasi iPhone dirilis & diuji.
    'ios_aktif' => (bool) env('UJIAN_SHELL_IOS_AKTIF', false),
    'versi_minimum_ios' => (int) env('UJIAN_SHELL_VERSI_MINIMUM_IOS', 1),
    // Umur Exam Key melewati batas waktu attempt (detik) — toleransi jam/sinkron.
    'toleransi_detik' => 900,
    // Play Integrity: fitur-flag; DIMATIKAN sampai proyek Google Cloud + kredensial tersedia.
    // Hasil cek lokal shell yg membuat handshake DITOLAK (developer = opsi developer aktif, hanya dicatat).
    'tolak_integritas' => array_values(array_filter(explode(',', (string) env('UJIAN_SHELL_TOLAK_INTEGRITAS', 'root,emulator,adb')))),
    // Browser Exam Key Safe Exam Browser yg disetujui (hex SHA-256, pisah koma/spasi) — satu per
    // platform/versi SEB. Kosong = jalur SEB nonaktif (iPhone/iPad tak bisa memulai ujian).
    'seb_browser_exam_keys' => env('UJIAN_SEB_BROWSER_EXAM_KEYS', ''),
    'play_integrity' => (bool) env('UJIAN_PLAY_INTEGRITY', false),
];
