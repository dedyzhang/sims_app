<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Laporan tim Android 13-12-2026: halaman soal bisa dibuka lewat /index.php/ujian/{ujian}/kerjakan/...
 * Laravel membuang awalan "/index.php" sebelum routing, jadi controller tetap jalan — tetapi aplikasi
 * Android mengenali halaman ujian dari alamat /ujian/... lalu memindahkannya ke browser ujian yg
 * terkunci. Dengan awalan itu alamatnya lolos dari pengenalan aplikasi & terbuka di WebView portal
 * biasa (tanpa pin layar / Jangan Ganggu). Begitu masuk lewat awalan itu, SEMUA tautan berikutnya
 * (route()/url()) ikut berawalan /index.php, jadi siswa tetap di jalur itu.
 *
 * Middleware GLOBAL ini (paling depan, tanpa sesi/query) membuat setiap alamat punya SATU bentuk:
 * GET/HEAD → 301 ke alamat yg sama tanpa "/index.php"; metode lain (kirim form/JSON) → 404.
 * Hanya awalan script "/index.php" yg disentuh — instalasi di subfolder (mis. /sims/ujian/...)
 * tetap jalan, dan /sims/index.php/ujian/... diarahkan ke /sims/ujian/...
 */
class TolakAwalanIndexPhp
{
    private const SCRIPT = '/index.php';

    public function handle(Request $request, Closure $next): Response
    {
        $baseUrl = $request->getBaseUrl();
        if (! str_ends_with($baseUrl, self::SCRIPT)) {
            return $next($request);
        }

        if (! $request->isMethod('GET') && ! $request->isMethod('HEAD')) {
            abort(404);
        }

        // Alamat RELATIF (tanpa skema/host): tak bergantung deteksi https di balik proxy. url()/redirect()
        // Laravel tak bisa dipakai — keduanya memakai baseUrl request ini (masih berawalan /index.php).
        // Garis miring/backslash di depan path dirapikan jadi satu: "/index.php//situs-lain.com" tak
        // boleh menjadi Location "//situs-lain.com" (dibaca browser sbg alamat situs lain).
        $tujuan = substr($baseUrl, 0, -strlen(self::SCRIPT))
            . '/' . ltrim($request->getPathInfo(), '/\\');
        $query = $request->getQueryString();

        return new RedirectResponse($query !== null && $query !== '' ? $tujuan . '?' . $query : $tujuan, 301);
    }
}
