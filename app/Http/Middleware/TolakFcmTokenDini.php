<?php

namespace App\Http\Middleware;

use App\Support\ModeUjian;
use App\Support\PollingWidget;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * "Penjaga gerbang" pendaftaran HP utk push notification (laporan FL 03-12-2026).
 *
 * Aplikasi Android (WebView) mengirim POST fcm-token di SETIAP halaman — log produksi SMP:
 * 1.000–1.800 percobaan per pengguna — & APK tak bisa diperbarui lagi. Saat Mode Ujian aktif
 * permintaan itu toh ditolak (EnforceModeUjian), tapi baru di ujung: sesi dibuka, user dicari,
 * semua middleware web jalan (±26 ms/request terukur). Middleware GLOBAL ini menolaknya di
 * paling depan — sebelum sesi & cek login, TANPA query (status Mode Ujian/toggle dari cache
 * pengaturan) — dgn jawaban 403 yg SAMA PERSIS dgn EnforceModeUjian, jadi perilaku APK tak
 * berubah. Jumlah request tetap (ditentukan APK); yg turun beban server per request.
 *
 * Juga menolak bila toggle "Pendaftaran HP untuk Push Notification" (Pengaturan → Performa
 * Server, PollingWidget 'fcm_token') OFF — dulu toggle itu cuma menahan halaman web, bukan APK.
 *
 * Konsekuensi (disetujui FL): krn sesi tak dibuka, gerbang tak tahu peran pengguna — selama Mode
 * Ujian, HP guru yg BARU dipasang ikut tertolak & baru terdaftar setelah Mode Ujian dimatikan.
 * HP yg sudah terdaftar tetap menerima notifikasi. Hanya POST; hapus token (DELETE) tak disentuh.
 */
class TolakFcmTokenDini
{
    /** Alamat resmi + alamat lama APK Android (routes/web.php). */
    private const ALAMAT = ['notifications/fcm-token', 'fcm/token'];

    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->isMethod('POST') || ! in_array($request->path(), self::ALAMAT, true)) {
            return $next($request);
        }

        if (ModeUjian::aktif()) {
            // Sama persis dgn jawaban EnforceModeUjian.
            return response()->json([
                'ok' => false,
                'redirect' => route('ujian.siswa.index'),
                'message' => 'Mode Ujian sedang aktif. Akses terbatas hanya ke ruang ujian.',
            ], 403);
        }

        if (PollingWidget::nonaktif('fcm_token')) {
            return response()->json([
                'ok' => false,
                'message' => 'Pendaftaran HP untuk notifikasi sedang dinonaktifkan admin.',
            ], 403);
        }

        return $next($request);
    }
}
