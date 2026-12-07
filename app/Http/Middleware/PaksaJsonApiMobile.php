<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Kontrak APK Android (FL 07-12-2026): /api/mobile/* SELALU dijawab JSON & TIDAK PERNAH redirect
 * 3xx — APK tidak mengikuti redirect dan menganggapnya gagal. Tanpa header Accept JSON, Laravel
 * menjawab validasi gagal / rate limit dgn redirect 302 ke halaman sebelumnya. Middleware GLOBAL
 * (dipasang paling depan di bootstrap/app.php) supaya 404/405/422/429 pun ikut JSON. Biaya utk
 * request lain hanya satu cek path, tanpa query.
 */
class PaksaJsonApiMobile
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->is('api/mobile/*')) {
            $request->headers->set('Accept', 'application/json');
        }

        return $next($request);
    }
}
