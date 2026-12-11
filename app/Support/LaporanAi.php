<?php

namespace App\Support;

/**
 * Fitur AI generatif + pelaporan kontennya (kebijakan Google Play "AI-Generated Content":
 * pengguna harus bisa melaporkan konten AI yang menyinggung tanpa keluar dari aplikasi).
 * Laporan masuk ke modul Masukan (kategori konten_ai) untuk ditinjau admin.
 */
class LaporanAi
{
    /** Harus sama dengan middleware role pada route ai.chat.* di routes/web.php. */
    public const PERAN_WIDGET = [
        'admin', 'superadmin', 'guru', 'walikelas', 'kepala', 'kurikulum', 'kesiswaan',
        'sapras', 'bendahara', 'sekretaris', 'tendik',
    ];

    /** URL formulir laporan dengan kategori & judul terisi. */
    public static function url(string $fitur): string
    {
        return route('feedback.create', [
            'kategori' => 'konten_ai',
            'subjek' => 'Laporan jawaban AI: ' . $fitur,
            'from' => url()->current(),
        ]);
    }
}
