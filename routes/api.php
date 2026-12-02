<?php

use App\Http\Controllers\LoginController;
use Illuminate\Support\Facades\Route;

Route::post('/mobile/auth/login', [LoginController::class, 'mobileLogin'])
    ->middleware('throttle:login')
    ->name('mobile.auth.login');
