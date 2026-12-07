<?php

namespace App\Providers;

use App\Models\AiTeacherAudioAsset;
use App\Models\Mission;
use App\Models\Setting;
use App\Models\UjianAttempt;
use App\Models\UjianKelas;
use App\Models\User;
use App\Policies\AiTeacherAudioAssetPolicy;
use App\Policies\MissionPolicy;
use App\Policies\MissionProgressPolicy;
use App\Policies\UjianPolicy;
use App\Support\KoneksiPersisten;
use Illuminate\Auth\Events\Login;
use Illuminate\Database\Events\ConnectionEstablished;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Str;
use Illuminate\Support\ServiceProvider;
use Ludensa\Contracts\GeneratesAiJson;
use App\Integrations\Ludensa\SimsGeminiAiJsonGenerator;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        if (interface_exists(GeneratesAiJson::class)) {
            $this->app->singleton(GeneratesAiJson::class, SimsGeminiAiJsonGenerator::class);
        }
    }

    public function boot(): void
    {
        Gate::policy(AiTeacherAudioAsset::class, AiTeacherAudioAssetPolicy::class);
        Gate::policy(User::class, MissionProgressPolicy::class);
        Gate::policy(Mission::class, MissionPolicy::class);
        // UjianPolicy sudah auto-terpasang ke model Ujian lewat konvensi nama
        // ({Model}Policy). UjianKelas & UjianAttempt TIDAK match konvensi itu (tak ada
        // UjianKelasPolicy/UjianAttemptPolicy terpisah) jadi wajib didaftarkan manual di
        // sini, atau $this->authorize('take', $ujianKelas) di UjianSiswaController akan
        // selalu 403 walau siswa berhak — Gate tak menemukan policy sama sekali.
        Gate::policy(UjianKelas::class, UjianPolicy::class);
        Gate::policy(UjianAttempt::class, UjianPolicy::class);

        // DB_PERSISTENT=true: bersihkan sisa transaksi di sambungan pakai-ulang sebelum dipakai.
        Event::listen(ConnectionEstablished::class, fn (ConnectionEstablished $e) => KoneksiPersisten::pasangPembersih($e->connection));

        // Rate limiter login: cegah brute force password/PIN pada SATU akun.
        // Sengaja HANYA di-key per (kredensial + IP), TANPA batas per-IP terpisah —
        // sekolah ini bisa punya ~2000 user login serentak dari WiFi yang sama (1 IP
        // NAT), jadi batas per-IP akan memblokir massal orang yang kredensialnya benar.
        // Limiter per-akun ini aman dari skenario itu: tiap siswa pakai username
        // sendiri-sendiri, jadi tak pernah kena limit walau ribuan login bersamaan —
        // limiter baru nyala kalau ADA yang berulang kali salah password di SATU akun
        // yang sama (brute force), bukan soal banyaknya user serentak.
        RateLimiter::for('login', function (Request $request) {
            $credential = Str::lower((string) $request->input('credential'));

            // after(): HANYA percobaan dgn kredensial/PIN SALAH yg dihitung (penanda dipasang
            // LoginController::tandaiGagalKredensial). Login sukses & klik ulang saat server
            // lambat tak lagi menghabiskan jatah 5x/menit siswa yg passwordnya benar.
            return Limit::perMinute(5)->by($credential . '|' . $request->ip())
                ->after(fn () => (bool) request()->attributes->get('login_kredensial_salah'))
                ->response(
                fn (Request $request, array $headers) => $request->expectsJson()
                    ? response()->json(['message' => 'Terlalu banyak percobaan login untuk akun ini. Coba lagi sebentar lagi.'], 429, $headers)
                    : back()->withErrors(['credential' => 'Terlalu banyak percobaan login untuk akun ini. Coba lagi sebentar lagi.'])->withHeaders($headers)
            );
        });

        // Login aplikasi Android (/api/mobile/auth/*, FL 07-12-2026) — selain limiter 'login' di atas
        // (counter per kredensial+IP yg SAMA dgn web), ada batas per IP. Longgar & hanya menghitung
        // percobaan GAGAL: ratusan siswa satu WiFi (1 IP) yg login benar tak pernah kena.
        RateLimiter::for('mobile-login-ip', function (Request $request) {
            return Limit::perMinute(60)->by('mobile-login-ip|'.$request->ip())
                ->after(fn () => (bool) request()->attributes->get('login_kredensial_salah'))
                ->response(fn (Request $request, array $headers) => response()->json(
                    ['message' => 'Terlalu banyak percobaan login dari jaringan ini. Coba lagi sebentar lagi.'], 429, $headers
                ));
        });
        RateLimiter::for('mobile-biometric', function (Request $request) {
            return Limit::perMinute(30)->by('mobile-biometric|'.$request->ip())
                ->after(fn () => (bool) request()->attributes->get('biometrik_gagal'))
                ->response(fn (Request $request, array $headers) => response()->json(
                    ['message' => 'Terlalu banyak percobaan login biometrik. Coba lagi sebentar lagi.'], 429, $headers
                ));
        });
        // Penukaran kode di /mobile/auth/continue: kode 64 karakter acak mustahil ditebak; batas ini
        // cuma meredam iseng. Hanya kode SALAH/kedaluwarsa yg dihitung (1 IP sekolah tetap aman).
        RateLimiter::for('mobile-tukar-kode', function (Request $request) {
            return Limit::perMinute(30)->by('mobile-tukar-kode|'.$request->ip())
                ->after(fn () => (bool) request()->attributes->get('kode_login_gagal'))
                ->response(fn (Request $request, array $headers) => response()->json(
                    ['message' => 'Terlalu banyak percobaan. Silakan login ulang dari aplikasi sebentar lagi.'], 429, $headers
                ));
        });

        // WebAuthn: samakan Relying Party ID dengan host yang sedang diakses
        // (localhost saat dev, atau domain tunnel HTTPS saat uji dari HP). Tanpa ini
        // server memvalidasi RP ID = host APP_URL (localhost), sehingga pendaftaran
        // biometrik dari domain lain selalu gagal "origin not allowed".
        // Dilewati bila WEBAUTHN_ID sudah diset eksplisit (mis. domain produksi tetap).
        if (! $this->app->runningInConsole() && ! config('webauthn.relying_party.id')) {
            $host = request()->getHost();
            // RP ID harus berupa domain, bukan alamat IP (browser menolak IP sebagai RP ID).
            if ($host && ! filter_var($host, FILTER_VALIDATE_IP)) {
                config(['webauthn.relying_party.id' => $host]);
            }
        }

        // Bagikan nama & identitas sekolah ke layout, login, dan form kegiatan (dari Pengaturan)
        View::composer(['layouts.app', 'auth.login', 'kegiatan.daftar', 'kegiatan.hadir', 'survei.form', 'survei.token'], function ($view) {
            $nama = 'Edutive';
            $alamat = null;
            $logoUrl = null;
            $logoExt = null;
            // Latar panel login: 'default' (gradien bawaan) selalu jadi fallback aman kalau
            // tipe 'image' dipilih tapi filenya somehow hilang/belum diunggah.
            $loginBgType = 'default';
            $loginBgColor = '#1e3a8a';
            $loginBgImageUrl = null;
            $loginBgFocusX = 50.0;
            $loginBgFocusY = 50.0;
            $loginBgZoom = 100.0;
            try {
                $nama   = Setting::get('nama_sekolah', 'Edutive') ?: 'Edutive';
                $alamat = Setting::get('alamat_sekolah');
                $logoPath = Setting::get('sekolah_logo');
                if ($logoPath && file_exists(storage_path('app/public/' . $logoPath))) {
                    $logoUrl = asset('storage/' . $logoPath);
                    $logoExt = strtolower(pathinfo($logoPath, PATHINFO_EXTENSION));
                }

                $loginBgType = Setting::get('login_bg_type', 'default') ?: 'default';
                $loginBgColor = Setting::get('login_bg_color', '#1e3a8a') ?: '#1e3a8a';
                $bgPath = Setting::get('login_bg_image');
                if ($bgPath && file_exists(storage_path('app/public/' . $bgPath))) {
                    $loginBgImageUrl = asset('storage/' . $bgPath);
                }
                if ($loginBgType === 'image' && !$loginBgImageUrl) {
                    $loginBgType = 'default';
                }
                $loginBgFocusX = (float) (Setting::get('login_bg_focus_x', 50) ?: 50);
                $loginBgFocusY = (float) (Setting::get('login_bg_focus_y', 50) ?: 50);
                $loginBgZoom = (float) (Setting::get('login_bg_zoom', 100) ?: 100);
            } catch (\Throwable $e) {
                // tabel belum ada (mis. saat migrate) — pakai default
            }
            $view->with('namaSekolah', $nama)
                 ->with('alamatSekolah', $alamat)
                 ->with('sekolahLogoUrl', $logoUrl)
                 ->with('sekolahLogoExt', $logoExt)
                 ->with('loginBgType', $loginBgType)
                 ->with('loginBgColor', $loginBgColor)
                 ->with('loginBgImageUrl', $loginBgImageUrl)
                 ->with('loginBgFocusX', $loginBgFocusX)
                 ->with('loginBgFocusY', $loginBgFocusY)
                 ->with('loginBgZoom', $loginBgZoom);
        });

        // Popup "Apa yang Baru" kini dievaluasi langsung di view layout (via whats-new-modal)
        // memanfaatkan Cache yang jauh lebih ringan daripada mengandalkan flash session
        // yang sering "termakan" oleh middleware redirect.

        Event::listen(
            \Illuminate\Notifications\Events\NotificationSent::class,
            \App\Listeners\PushFirebaseNotificationListener::class
        );
    }
}
