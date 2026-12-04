<?php

return [
    // Versi minimum aplikasi ujian SIMS (versionCode) yang boleh memegang Exam Key.
    'versi_minimum' => (int) env('UJIAN_SHELL_VERSI_MINIMUM', 1),
    // Umur Exam Key melewati batas waktu attempt (detik) — toleransi jam/sinkron.
    'toleransi_detik' => 900,
    // Play Integrity: fitur-flag; DIMATIKAN sampai proyek Google Cloud + kredensial tersedia.
    'play_integrity' => (bool) env('UJIAN_PLAY_INTEGRITY', false),
];
