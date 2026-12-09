<?php

namespace App\Support;

use Illuminate\Http\Request;

/**
 * Penanda WebView utama aplikasi Android SIMS: User-Agent memuat "SimsApp/<versi>".
 * Hanya untuk tampilan (menyembunyikan footer/menu unduh aplikasi) — BUKAN untuk otorisasi,
 * karena User-Agent bisa dipalsukan. Browser ujian memakai penanda lain (SIMS-XXX-Exam/1).
 */
class AplikasiAndroid
{
    public static function dari(Request $request): bool
    {
        return (bool) preg_match('#\bSimsApp/\d+#', (string) $request->userAgent());
    }
}
