<?php

use App\Http\Controllers\MobileAuthController;
use Illuminate\Support\Facades\Route;

/*
| Pintu login aplikasi Android SIMS (FL 07-12-2026). Prefix "api" ditambahkan otomatis
| (bootstrap/app.php) → /api/mobile/auth/*. Grup "api": tanpa sesi & tanpa CSRF; jawaban selalu
| JSON & tak pernah redirect (PaksaJsonApiMobile). Kontrak dipakai APK yg sudah dirilis — jangan
| ubah bentuk request/response tanpa menyesuaikan APK.
|
| Rate limit (AppServiceProvider), hanya percobaan GAGAL yg dihitung:
| - 'login'            : 5x/menit per kredensial+IP — counter SAMA dgn login web.
| - 'mobile-login-ip'  : 60x/menit per IP (WiFi sekolah = 1 IP utk ratusan siswa).
| - 'mobile-biometric' : 30x/menit per IP.
*/
Route::prefix('mobile/auth')->name('api.mobile.auth.')->group(function () {
    Route::post('/login', [MobileAuthController::class, 'login'])
        ->middleware(['throttle:login', 'throttle:mobile-login-ip'])
        ->name('login');
    Route::post('/biometric', [MobileAuthController::class, 'biometric'])
        ->middleware('throttle:mobile-biometric')
        ->name('biometric');
    Route::delete('/biometric', [MobileAuthController::class, 'cabutBiometric'])
        ->middleware('throttle:mobile-biometric')
        ->name('biometric.cabut');
});
