<?php

use App\Http\Middleware\CanUseChatbot;
use App\Http\Middleware\CheckRole;
use App\Http\Middleware\EnsureModulAktif;
use App\Http\Middleware\EnforceLangganan;
use App\Http\Middleware\EnforceModeUjian;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\UpdateLastSeen;
use App\Support\DbBusy;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        // Pintu login aplikasi Android (/api/mobile/auth/*) — FL 07-12-2026.
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Percayai proxy (mis. tunnel cloudflared/ngrok) agar HTTPS terdeteksi benar
        // → URL form jadi https, tak ada peringatan "not secure".
        $middleware->trustProxies(at: '*');

        // Laporan tim Android 13-12-2026: /index.php/ujian/... lolos dari pengenalan alamat ujian di
        // aplikasi Android → GET/HEAD dialihkan 301 tanpa awalan /index.php, metode lain 404.
        // Didaftarkan SEBELUM dua prepend di bawah → urutan jalan: PaksaJsonApiMobile, TolakFcmTokenDini,
        // lalu ini (404 utk /index.php/api/mobile/* tetap dijawab JSON).
        $middleware->prepend(\App\Http\Middleware\TolakAwalanIndexPhp::class);

        // Gerbang fcm-token (FL 03-12-2026): APK Android mengirimnya di SETIAP halaman — saat Mode
        // Ujian / toggle "Pendaftaran HP" OFF ditolak di sini, SEBELUM sesi & cek login dibuka.
        $middleware->prepend(\App\Http\Middleware\TolakFcmTokenDini::class);

        // /api/mobile/* (APK Android) selalu dijawab JSON — tak pernah redirect 3xx, termasuk
        // validasi gagal, rate limit, 404/405. Cuma cek path utk request lain (tanpa query).
        $middleware->prepend(\App\Http\Middleware\PaksaJsonApiMobile::class);

        // Kiosk absensi: bebaskan CSRF untuk endpoint presensi live (karena diproteksi EnsureKioskOrPermission / token _kiosk dan agar kios berjalan nonstop tanpa terkena 419 Page Expired).
        $middleware->validateCsrfTokens(except: [
            'absensi/match-face',
            'absensi/mark',
            'absensi/mark-barcode',
            'absensi/face-telemetry',
            'absensi/cancel',
            'presensi-guru/mark',
            'presensi-guru/cancel',
        ]);

        // (RetryOnDatabaseException dihapus 30-11-2026: pipeline router mengubah exception jadi
        // respons sebelum sampai ke middleware, jadi "coba lagi"-nya tak pernah jalan. Percobaan
        // ulang server kini cuma di RetriesOnDbBusy (controller ujian) & login, maks 1x.)
        // Presence Forum: catat last_seen_at tiap request web (auth saja, dithrottle 60 dtk)
        // EnforceLangganan: kunci app (non-superadmin) saat lisensi langganan kadaluarsa.
        // EnforceModeUjian: kunci siswa ke halaman ujian saat mode ujian aktif.
        // DemoSessionGuard: kunci & proteksi sesi demo (logout seketika jika demo dinonaktifkan).
        $middleware->web(
            append: [UpdateLastSeen::class, SecurityHeaders::class, EnforceLangganan::class, EnforceModeUjian::class, \App\Demo\DemoSessionGuard::class]
        );

        // Alias middleware. Gating role memakai `role:a,b,c` (CheckRole) yang
        // parameterized — superadmin selalu diizinkan. Middleware IsX per-role
        // yang lama sudah dihapus karena otorisasi kini ada di controller/policy
        // (dan modul Sarpras memakai `can:`).
        $middleware->alias([
            'role'         => CheckRole::class,
            'permission'   => \App\Http\Middleware\CheckPermission::class,
            'chatbot.user' => CanUseChatbot::class,
            'modul'        => EnsureModulAktif::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Hosting shared (mis. Hostinger) sering membatasi jumlah koneksi MySQL bersamaan
        // — saat trafik ramai (siswa buka ujian/scan QR serentak), koneksi baru bisa
        // ditolak SESAAT. Ini gangguan sementara, bukan bug — tampilkan pesan "coba lagi"
        // yg ramah alih2 exception mentah. Titik ini menangkap SEMUA jalur, termasuk yg
        // gagal di route-model-binding (sebelum kode controller sempat jalan sama sekali,
        // jadi tak bisa ditangani lewat retry() di dalam controller).
        $exceptions->render(function (QueryException $e, Request $request) {
            if (! DbBusy::terdeteksi($e)) {
                return null; // biarkan Laravel tangani spt biasa — bukan gangguan koneksi ini.
            }

            // Retry-After acak (3–8 dtk): browser yg sopan (gate token, autosave ujian) menunggu
            // selama ini sebelum mencoba lagi — acak supaya ratusan siswa yg gagal bersamaan
            // tak serempak menembak ulang di detik yg sama.
            $headers = ['Retry-After' => (string) random_int(3, 8)];

            if ($request->expectsJson()) {
                return response()->json(['ok' => false, 'message' => DbBusy::pesan()], 503, $headers);
            }

            return response()->view('errors.db-busy', [], 503, $headers);
        });
    })->create();
