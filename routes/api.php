<?php

use App\Http\Controllers\LoginController;
use Illuminate\Support\Facades\Route;

Route::post('/mobile/auth/login', [LoginController::class, 'mobileLogin'])
    ->middleware('throttle:login')
    ->name('mobile.auth.login');

Route::post('/mobile/auth/biometric', [LoginController::class, 'mobileBiometricLogin'])
    ->middleware('throttle:mobile-biometric')
    ->name('mobile.auth.biometric');

Route::delete('/mobile/auth/biometric', [LoginController::class, 'revokeMobileBiometric'])
    ->middleware('throttle:mobile-biometric')
    ->name('mobile.auth.biometric.revoke');
