<?php

use App\Http\Controllers\AbsensiController;
use App\Http\Controllers\Admin\ChatbotAdminController;
use App\Http\Controllers\AgendaController;
use App\Http\Controllers\AiController;
use App\Http\Controllers\AiAnalyzeController;
use App\Http\Controllers\AiChatController;
use App\Http\Controllers\AiRagController;
use App\Http\Controllers\AiTeacherController;
use App\Http\Controllers\CanvaConnectController;
use App\Http\Controllers\PresentationStudioController;
use App\Http\Controllers\PiketController;
use App\Http\Controllers\GuruTidakHadirController;
use App\Http\Controllers\PenugasanPenggantiController;
use App\Http\Controllers\TugasKelasController;
use App\Http\Controllers\AlumniController;
use App\Http\Controllers\AppDownloadController;
use App\Http\Controllers\AppUpdateController;
use App\Http\Controllers\KartuPelajarController;
use App\Http\Controllers\KalenderController;
use App\Http\Controllers\KalenderPendidikanController;
use App\Http\Controllers\PoinController;
use App\Http\Controllers\P3Controller;
use App\Http\Controllers\PantauLokasiController;
use App\Http\Controllers\PemanggilanController;
use App\Http\Controllers\ChatbotController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\EkskulController;
use App\Http\Controllers\FaceController;
use App\Http\Controllers\FeedbackController;
use App\Http\Controllers\GuruController;
use App\Http\Controllers\JadwalController;
use App\Http\Controllers\KaihController;
use App\Http\Controllers\KelasController;
use App\Http\Controllers\LoginController;
use App\Http\Controllers\MobileAuthController;
use App\Http\Controllers\NilaiController;
use App\Http\Controllers\PelajaranController;
use App\Http\Controllers\PanduanController;
use App\Http\Controllers\PerangkatAjarController;
use App\Http\Controllers\PerangkatCetakController;
use App\Http\Controllers\PerangkatKisiController;
use App\Http\Controllers\PerangkatOnlineAiController;
use App\Http\Controllers\PerangkatOnlineController;
use App\Http\Controllers\PerangkatPengesahanController;
use App\Http\Controllers\PresensiGuruController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\QrAbsensiController;
use App\Http\Controllers\RapatController;
use App\Http\Controllers\RekapController;
use App\Http\Controllers\SettingController;
use App\Http\Controllers\SiswaController;
use App\Http\Controllers\WalikelasController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\CetakController;
use App\Http\Controllers\CetakRaporController;
use App\Http\Controllers\ClassroomAssignmentController;
use App\Http\Controllers\ClassroomCommentController;
use App\Http\Controllers\ClassroomController;
use App\Http\Controllers\ClassroomMaterialController;
use App\Http\Controllers\ClassroomSubmissionController;
use App\Http\Controllers\ForumAccessController;
use App\Http\Controllers\ForumCommentController;
use App\Http\Controllers\ForumController;
use App\Http\Controllers\ForumReactionController;
use App\Http\Controllers\GameAttemptController;
use App\Http\Controllers\GameLiveController;
use App\Http\Controllers\GamePracticeController;
use App\Http\Controllers\GamePracticeJoinController;
use App\Http\Controllers\GameQuizController;
use App\Http\Controllers\GameTemplateController;
use App\Http\Controllers\QuestionQualityCheckerController;
use App\Http\Controllers\GrupChatController;
use App\Http\Controllers\PrivateChatController;
use App\Http\Controllers\MissionAnalyticsController;
use App\Http\Controllers\MissionBuilderController;
use App\Http\Controllers\MissionClassroomController;
use App\Http\Controllers\MissionDebriefController;
use App\Http\Controllers\MissionNalarController;
use App\Http\Controllers\MissionPlayerController;
use App\Http\Controllers\MissionProgressController;
use App\Http\Controllers\PengumumanController;
use App\Http\Controllers\Keuangan\BendaharaAiController;
use App\Http\Controllers\Keuangan\KeuanganController;
use App\Http\Controllers\Keuangan\RkasController;
use App\Http\Controllers\Keuangan\TagihanController;
use App\Http\Controllers\Osis\OsisDashboardController;
use App\Http\Controllers\Osis\OsisPaslonController;
use App\Http\Controllers\Osis\OsisPemilihanController;
use App\Http\Controllers\Osis\OsisPemilihController;
use App\Http\Controllers\Osis\OsisVoteController;
use App\Http\Controllers\LanggananController;
use App\Http\Controllers\RpmDigitalController;
use App\Http\Controllers\RpmLampiranController;
use App\Http\Controllers\RpmPerangkatController;
use App\Http\Controllers\BankSoalController;
use App\Http\Controllers\UjianAnalisisController;
use App\Http\Controllers\UjianController;
use App\Http\Controllers\UjianGradingController;
use App\Http\Controllers\UjianJadwalController;
use App\Http\Controllers\UjianMonitorController;
use App\Http\Controllers\UjianPaketController;
use App\Http\Controllers\UjianRuanganController;
use App\Http\Controllers\UjianRuanganMonitorController;
use App\Http\Controllers\UjianRuanganScanController;
use App\Http\Controllers\UjianSiswaController;
use App\Http\Controllers\UjianSoalController;
use App\Http\Middleware\EnsureFaceRegistered;
use App\Http\Middleware\NonaktifSaatModeUjian;
use App\Http\Middleware\EnsureKioskOrPermission;
use App\Support\TickerStats;
use Illuminate\Support\Facades\Route;
use Laragear\WebAuthn\Http\Routes as WebAuthnRoutes;

// Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬ Publik Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬
Route::get('/', fn() => redirect()->route('login'));

// Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬ Auth Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬
Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'showLogin'])->name('login');
    // Throttle: cegah brute force kredensial.
    Route::post('/login', [LoginController::class, 'login'])->middleware('throttle:login')->name('login.post');
});
// Throttle: PIN cuma 6 digit, tanpa throttle gampang di-brute force.
Route::post('/login/pin', [LoginController::class, 'loginPin'])->middleware('throttle:login')->name('login.pin');
// Login aplikasi Android (FL 07-12-2026): halaman jembatan yg menukar kode sekali pakai dari
// POST /api/mobile/auth/login (kode di #fragment, tak terkirim ke server) jadi sesi web.
// Sengaja DI LUAR grup 'guest': HP yg dipakai bergantian tetap bisa pindah akun.
Route::get('/mobile/auth/continue', [MobileAuthController::class, 'lanjut'])->name('mobile.auth.continue');
Route::post('/mobile/auth/continue', [MobileAuthController::class, 'tukarKode'])->middleware('throttle:mobile-tukar-kode')->name('mobile.auth.confirm');
// Fallback untuk stale/direct link dari browser lama. Route resmi bernama `logout`
// tetap POST agar tombol UI memakai CSRF dan tidak menghasilkan GET 405.
Route::get('/logout', [LoginController::class, 'logoutFallback']);
Route::post('/logout', [LoginController::class, 'logout'])->name('logout');
Route::post('/password/request', [LoginController::class, 'requestResetPassword'])->middleware('throttle:6,1')->name('password.request');

// Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬ Unduh Aplikasi dari halaman login Ã¢â‚¬â€ SEBELUM login, jadi tanpa 'auth'. Controller
//     yang sama dgn menu sidebar (app.download.*) Ã¢â‚¬â€ download()/page() di sana murni baca
//     Setting/Storage, tak pernah menyentuh auth()->user(), aman diekspos publik juga. Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬
Route::controller(AppDownloadController::class)->group(function () {
    Route::get('/unduh-aplikasi-tamu/{platform}', 'download')->name('guest.app.download.file');
});

// WebAuthn (Fingerprint / Face ID)
WebAuthnRoutes::register('webauthn');

// Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬ Kiosk Absensi: link rahasia PUBLIK (tanpa login) Ã¢â‚¬â€ dipasang sbg shortcut di komputer
//     meja piket supaya guru bisa langsung scan tanpa minta admin buka/login-kan dulu.
//     Token di URL didapat dari Pengaturan Ã¢â€ â€™ Absensi (admin-only, lihat setting.kioskToken.regenerate).
//     PENTING: tidak ada Auth::login()/session di sini sama sekali (lihat EnsureKioskOrPermission) Ã¢â‚¬â€
//     supaya membuka link ini di browser yang sama dgn tab lain yg sudah login tidak pernah
//     menimpa/mengeluarkan sesi login orang itu. Token divalidasi ulang tiap request lewat URL. Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬
Route::get('/kiosk-absensi/{token}', [AbsensiController::class, 'kioskEnter'])->name('absensi.kioskEnter');

Route::middleware([EnsureKioskOrPermission::class, 'modul:absensi'])->group(function () {
        Route::get('/absensi/scan', [AbsensiController::class, 'scan'])->name('absensi.scan');
        Route::post('/absensi/match-face', [AbsensiController::class, 'matchFace'])->name('absensi.matchFace');
        Route::post('/absensi/mark', [AbsensiController::class, 'mark'])->name('absensi.mark');
        Route::post('/absensi/mark-barcode', [AbsensiController::class, 'markByBarcode'])->middleware('throttle:60,1')->name('absensi.markBarcode');
        Route::post('/absensi/face-telemetry', [AbsensiController::class, 'faceTelemetry'])->middleware('throttle:30,1')->name('absensi.faceTelemetry');
        Route::post('/absensi/cancel', [AbsensiController::class, 'cancel'])->name('absensi.cancel');
        Route::get('/presensi-guru/scan', [AbsensiController::class, 'scan'])->name('presensi-guru.scan');
    Route::post('/presensi-guru/mark', [PresensiGuruController::class, 'mark'])->name('presensi-guru.mark');
    Route::post('/presensi-guru/cancel', [PresensiGuruController::class, 'cancel'])->name('presensi-guru.cancel');
    Route::get('/qr-absensi', [QrAbsensiController::class, 'show'])->name('qr.absensi');
});

// ABSENSI KEGIATAN
// Route Publik (Tanpa Login)
Route::get('/kegiatan/{kegiatan}/daftar', [App\Http\Controllers\EventPesertaController::class, 'create'])->name('kegiatan.daftar');
Route::post('/kegiatan/{kegiatan}/daftar', [App\Http\Controllers\EventPesertaController::class, 'store'])->name('kegiatan.daftar.store');
Route::get('/kegiatan/hadir/{qr_token}', [App\Http\Controllers\EventAbsensiController::class, 'show'])->name('kegiatan.hadir');
Route::post('/kegiatan/hadir/{qr_token}', [App\Http\Controllers\EventAbsensiController::class, 'mark'])->name('kegiatan.hadir.mark');

// Route Admin (Dengan Login)
Route::middleware(['auth'])->prefix('admin/kegiatan')->name('kegiatan.')->group(function () {
    Route::get('/', [App\Http\Controllers\EventKegiatanController::class, 'index'])->name('index');
    Route::get('/create', [App\Http\Controllers\EventKegiatanController::class, 'create'])->name('create');
    Route::post('/', [App\Http\Controllers\EventKegiatanController::class, 'store'])->name('store');
    Route::get('/{kegiatan}', [App\Http\Controllers\EventKegiatanController::class, 'show'])->name('show');
    Route::get('/{kegiatan}/edit', [App\Http\Controllers\EventKegiatanController::class, 'edit'])->name('edit');
    Route::put('/{kegiatan}', [App\Http\Controllers\EventKegiatanController::class, 'update'])->name('update');
    Route::delete('/{kegiatan}', [App\Http\Controllers\EventKegiatanController::class, 'destroy'])->name('destroy');
    Route::get('/{kegiatan}/qr', [App\Http\Controllers\EventKegiatanController::class, 'printQr'])->name('qr');
    Route::get('/{kegiatan}/pdf', [App\Http\Controllers\EventKegiatanController::class, 'printPdf'])->name('pdf');

    // Kelola Peserta
    Route::get('/peserta/{peserta}/edit', [App\Http\Controllers\EventPesertaController::class, 'edit'])->name('peserta.edit');
    Route::put('/peserta/{peserta}', [App\Http\Controllers\EventPesertaController::class, 'update'])->name('peserta.update');
    Route::delete('/peserta/{peserta}', [App\Http\Controllers\EventPesertaController::class, 'destroy'])->name('peserta.destroy');
    Route::put('/peserta/{peserta}/reset', [App\Http\Controllers\EventPesertaController::class, 'resetAbsensi'])->name('peserta.reset');
});

// Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬ Pemilihan OSIS: link publik via QR Ã¢â‚¬â€ TANPA login sama sekali. Token per-ORANG
//     (beda dgn kiosk_token yg satu token dipakai bersama semua orang), jadi tidak
//     lewat EnsureKioskOrPermission Ã¢â‚¬â€ validasi murni lookup token di controller,
//     dibungkus DB::transaction()+lockForUpdate() saat submit (cegah race condition
//     double-tap/2-tab, lihat OsisVoteController::store()). Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬
Route::middleware(['modul:osis'])->prefix('pemilihan-osis')->name('osis.publik.')->group(function () {
    // Throttle DIGENEROSIKAN (bukan diketatkan) Ã¢â‚¬â€ banyak siswa scan nyaris bersamaan
    // dari WiFi sekolah yg sama (berbagi 1 IP publik lewat NAT); guard anti-vote-ganda
    // yg SESUNGGUHNYA ada di DB transaction+lock, BUKAN di throttle ini.
    Route::get('/pilih/{token}', [OsisVoteController::class, 'show'])->name('show')->middleware('throttle:120,1');
    Route::post('/pilih/{token}', [OsisVoteController::class, 'store'])->name('store')->middleware('throttle:60,1');
});

// Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬ Arena Belajar "Latihan": link publik via QR/barcode Ã¢â‚¬â€ TANPA login, TANPA perlu jadi
//     anggota kelas. Identitas TAMU murni guest_token per-orang lewat query string (?g=...),
//     pola sama Pemilihan OSIS di atas (bukan cookie/session Laravel, tak pernah Auth::login()).
//     Sisi guru (host, login) ada di grup 'classroom.arena.latihan.*' yg ter-nest di dalam
//     grup auth (lihat GamePracticeController). Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬
Route::middleware(['modul:akademik', 'modul:arena_belajar'])
    ->prefix('arena-latihan')->name('latihan.publik.')
    ->where(['joinToken' => '[A-Za-z0-9]{6,8}'])
    ->group(function () {
        Route::get('/{joinToken}', [GamePracticeJoinController::class, 'show'])->name('show')->middleware('throttle:120,1');
        Route::post('/{joinToken}/gabung', [GamePracticeJoinController::class, 'join'])->name('join')->middleware('throttle:60,1');
        Route::get('/{joinToken}/state', [GamePracticeJoinController::class, 'state'])->name('state')->middleware('throttle:360,1');
        Route::get('/{joinToken}/podium', [GamePracticeJoinController::class, 'leaderboard'])->name('board')->middleware('throttle:360,1');
        Route::post('/{joinToken}/jawab', [GamePracticeJoinController::class, 'answer'])->name('answer')->middleware('throttle:60,1');
    });

// ─── Pre-Test Ujian: link publik via QR/barcode ─── TANPA login akun, siapa saja bisa coba pengerjaan
Route::middleware(['modul:ujian'])
    ->prefix('pretest')->name('pretest.public.')
    ->controller(\App\Http\Controllers\PretestPublicController::class)
    ->group(function () {
        Route::get('/{token}', 'show')->name('show')->middleware('throttle:120,1');
        Route::post('/{token}/mulai', 'mulai')->name('mulai')->middleware('throttle:30,1');
        Route::get('/{token}/kerjakan', 'kerjakan')->name('kerjakan');
        Route::post('/{token}/jawab', 'jawab')->name('jawab')->middleware('throttle:120,1');
        Route::post('/{token}/kumpul', 'kumpul')->name('kumpul')->middleware('throttle:15,1');
        Route::get('/{token}/selesai', 'selesai')->name('selesai');
    });

// Halaman "Langganan berakhir" Ã¢â‚¬â€ PUBLIK (tanpa auth) supaya siapa pun yang terkunci
// oleh middleware EnforceLangganan tetap bisa melihat penjelasannya.
Route::get('/langganan-berakhir', fn () => response()->view('langganan.berakhir'))->name('langganan.berakhir');

// Kebijakan privasi & permintaan hapus data — PUBLIK (tanpa login), wajib untuk Google Play
// (ditautkan dari layar login aplikasi Android dan diisi di Play Console).
Route::get('/kebijakan-privasi', fn () => view('legal.privasi', \App\Support\HalamanLegal::data()))->name('legal.privasi');
Route::get('/hapus-data', fn () => view('legal.hapus-data', \App\Support\HalamanLegal::data()))->name('legal.hapus-data');

// Panduan SIMS: sengaja hanya auth, tidak melewati gate wajah, agar user baru tetap bisa membaca tutorial awal.
Route::middleware('auth')->group(function () {
    Route::get('/panduan-sims', [PanduanController::class, 'visual'])->name('panduan.visual');
    Route::get('/panduan-sims/konten', [PanduanController::class, 'content'])->name('panduan.content');
    Route::redirect('/panduan-sims/visual', '/panduan-sims');
});

// Statistik real-time untuk ticker SIMS-NET (angka dari cache TickerStats).
// Ditempatkan di luar grup auth ketat agar saat sesi browser kadaluarsa di background,
// rute ini merespons sinyal berhenti (HTTP 200) tanpa melempar error 401 Unauthorized ke log server/proxy.
Route::get('/dashboard/ticker-stats', function () {
    if (! auth()->check()) {
        return response()->json(['auth' => false, 'stopped' => true]);
    }

    // Tab yang dibuka sebelum Mode Ujian aktif masih polling: beri sinyal berhenti tanpa query statistik.
    if (\App\Support\ModeUjian::aktif()) {
        return response()->json(['mode_ujian' => true]);
    }

    return response()->json(
        \App\Support\TickerStats::forRole(auth()->user()->access ?? '')
    );
})->name('dashboard.ticker-stats');

// Cek ringan Mode Ujian untuk siswa (dipoll layout bila ticker tak berjalan). Saat Mode Ujian aktif,
// EnforceModeUjian sudah membalas 403 {redirect: /ujian/saya} SEBELUM sampai sini; di luar itu
// cukup balasan kecil tanpa query statistik.
Route::get('/mode-ujian/cek', fn () => response()->json(['aktif' => false]))
    ->middleware('auth')
    ->name('mode-ujian.cek');

// Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬ Authenticated Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬
// Gate EnsureFaceRegistered: siswa & guru wajib daftar wajah dulu sebelum lanjut
Route::middleware(['auth', EnsureFaceRegistered::class])->group(function () {

    Route::get('/home', [LoginController::class, 'home'])->name('auth.home');
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::post('/dashboard/tata-letak', [DashboardController::class, 'saveLayout'])->name('dashboard.layout');

    Route::controller(FeedbackController::class)->prefix('masukan')->name('feedback.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/buat', 'create')->name('create');
        Route::post('/', 'store')->middleware('throttle:10,1')->name('store');
        Route::get('/badge', 'badge')->middleware('permission:manage_feedback')->name('badge');
        Route::get('/{feedback}', 'show')->name('show');
        Route::post('/{feedback}/respon', 'respond')->middleware('permission:manage_feedback')->name('respond');
    });

    // Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬ Langganan (lisensi) Ã¢â‚¬â€ khusus superadmin Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬
    Route::middleware('role:superadmin')->prefix('langganan')->name('langganan.')
        ->controller(LanggananController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'store')->name('store');
            Route::post('/perpanjang', 'perpanjang')->name('perpanjang');
        });

    // Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬ AsistenAI (Gateway Gemini Ã¢â‚¬â€ Fase 1) Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬
    // Gateway generik; dibatasi superadmin. Fitur per-role menyusul di fase berikut.
    Route::middleware('role:superadmin')->prefix('ai')->name('ai.')->group(function () {
        Route::post('/generate', [AiController::class, 'generate'])->name('generate');
    });

    // Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬ AsistenAI Chatbot (Fase 2) Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬
    // Widget AI generatif hanya untuk staf/admin Ã¢â‚¬â€ siswa & orang tua memakai chatbot handoff.
    Route::middleware('role:admin,superadmin,guru,walikelas,kepala,kurikulum,kesiswaan,sapras,bendahara,sekretaris,tendik')
        ->prefix('ai/chat')->name('ai.chat.')->controller(AiChatController::class)->group(function () {
            Route::post('/', 'send')->name('send');
            Route::get('/history', 'history')->name('history');
            Route::get('/{conversation}', 'show')->name('show');
            Route::delete('/{conversation}', 'destroy')->name('destroy');
        });

    // Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬ Asisten Guru (Fase 3) Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬
    // Panel tool guru (soal/rangkum/feedback). Guru mapel, wali kelas, Kepala, semua Waka, admin.
    Route::middleware(['role:guru,walikelas,kepala,kurikulum,kesiswaan,humas,sarpras,admin', 'modul:asisten_guru'])->prefix('ai/teacher')->name('ai.teacher.')->group(function () {
        Route::controller(AiTeacherController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/quota', 'quota')->name('quota');
            Route::get('/materials', 'materials')->middleware('throttle:60,1')->name('materials');
            Route::delete('/materials/{uuid}', 'cancelMaterial')->middleware('throttle:30,1')->name('materials.cancel');
            Route::put('/gemini-key', 'updateGeminiKey')->middleware('throttle:20,1')->name('gemini-key');
            Route::post('/gemini-key', 'updateGeminiKey')->middleware('throttle:20,1');
            Route::delete('/gemini-key', 'destroyGeminiKey')->middleware('throttle:20,1')->name('gemini-key.destroy');
            Route::post('/external-prompt', 'externalPrompt')->middleware('throttle:30,1')->name('external-prompt');
            Route::post('/external-result', 'externalResult')->middleware('throttle:30,1')->name('external-result');
            Route::post('/chat', 'chat')->middleware('throttle:30,1')->name('chat');
            Route::post('/presentasi-from-chat', 'presentasiFromChat')->middleware('throttle:20,1')->name('presentasi-from-chat');
            Route::post('/ocr', 'ocr')->middleware('throttle:20,1')->name('ocr');
            Route::post('/quiz', 'quiz')->name('quiz');
            Route::post('/quiz/preview', 'previewQuiz')->name('quiz.preview');
            Route::post('/quiz/quality-batch', [QuestionQualityCheckerController::class, 'checkBatchForTeacher'])->middleware('throttle:10,1')->name('quiz.quality-batch');
            Route::post('/quiz/export-word', 'exportQuizWord')->name('quiz.export-word');
            Route::post('/quiz/export-pdf', 'exportQuizPdf')->name('quiz.export-pdf');
            Route::post('/quiz/send-arena', 'sendToArena')->middleware('throttle:20,1')->name('quiz.send-arena');
            Route::post('/blueprint', 'blueprint')->name('blueprint');
            Route::post('/tpatp', 'tpatp')->name('tpatp');
            Route::post('/tpatp/preview', 'previewTpAtp')->name('tpatp.preview');
            Route::post('/tpatp/export-word', 'exportTpAtpWord')->name('tpatp.export-word');
            Route::post('/tpatp/export-pdf', 'exportTpAtpPdf')->name('tpatp.export-pdf');
            Route::post('/prosem-prota/generate', 'generateProsemProta')->name('prosem-prota.generate');
            Route::post('/prosem-prota/preview', 'previewProsemProta')->name('prosem-prota.preview');
            Route::post('/prosem-prota/export-word', 'exportProsemProtaWord')->name('prosem-prota.export-word');
            Route::post('/prosem-prota/export-pdf', 'exportProsemProtaPdf')->name('prosem-prota.export-pdf');
            Route::post('/learning', 'learning')->name('learning');
            Route::post('/learning/preview', 'previewLearning')->name('learning.preview');
            Route::post('/learning/export-word', 'exportLearningWord')->name('learning.export-word');
            Route::post('/learning/export-pdf', 'exportLearningPdf')->name('learning.export-pdf');
            Route::post('/summary', 'summary')->name('summary');
            Route::post('/feedback', 'feedback')->name('feedback');
            Route::get('/history/{uuid}', 'showHistory')->whereUuid('uuid')->name('history.show');
            Route::delete('/history/{history}', 'destroyHistory')->name('history.destroy');
            Route::post('/audio', 'audioCreate')->middleware('throttle:10,1')->name('audio.create');
            Route::get('/audio-targets', 'audioTargets')->name('audio.targets');
            Route::get('/audio-history', 'audioHistory')->name('audio.history');
            Route::get('/audio/{audio}', 'audioShow')->name('audio.show');
            Route::get('/audio/{audio}/status', 'audioStatus')->name('audio.status');
            Route::get('/audio/{audio}/stream', 'audioStream')->name('audio.stream');
            Route::get('/audio/{audio}/download', 'audioDownload')->name('audio.download');
            Route::delete('/audio/{audio}', 'audioDelete')->middleware('throttle:20,1')->name('audio.destroy');
            Route::post('/audio/{audio}/attach', 'audioAttach')->middleware('throttle:20,1')->name('audio.attach');
            Route::delete('/audio/{audio}/attach/{link}', 'audioDetach')->middleware('throttle:20,1')->name('audio.detach');
        });

        Route::controller(PresentationStudioController::class)->prefix('presentasi')->name('presentasi.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'store')->name('store');
            Route::get('/{presentation}/pdf', 'exportPdf')->name('pdf');
            Route::get('/{presentation}', 'show')->name('show');
            Route::put('/{presentation}', 'update')->name('update');
            Route::delete('/{presentation}', 'destroy')->name('destroy');
        });

        Route::controller(CanvaConnectController::class)->prefix('canva')->name('canva.')->group(function () {
            Route::get('/status', 'status')->name('status');
            Route::put('/belajar-id', 'updateBelajarId')->middleware('throttle:20,1')->name('belajar-id');
            Route::get('/connect', 'connect')->middleware('throttle:10,1')->name('connect');
            Route::get('/callback', 'callback')->name('callback');
            Route::delete('/disconnect', 'disconnect')->middleware('throttle:20,1')->name('disconnect');
            Route::get('/designs', 'designs')->middleware('throttle:20,1')->name('designs');
        });

        Route::controller(CanvaConnectController::class)->prefix('presentasi')->name('presentasi.canva.')->group(function () {
            Route::post('/{presentation}/canva', 'createDesign')->middleware('throttle:20,1')->name('create');
            Route::post('/{presentation}/canva/refresh-url', 'refreshUrl')->middleware('throttle:20,1')->name('refresh');
            Route::post('/{presentation}/canva/export', 'exportPdf')->middleware('throttle:10,1')->name('export');
            Route::get('/{presentation}/canva/download', 'downloadExport')->name('download');
        });
    });

    // Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬ AsistenAI Narasi Data (Fase 4) Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬
    // Controller agregasi angka server-side Ã¢â€ â€™ AI narasikan. Pimpinan/staf sekolah.
    Route::middleware(['role:admin,kepala,kurikulum,kesiswaan', 'modul:analisis_ai'])->prefix('ai/analyze')->name('ai.analyze.')->controller(AiAnalyzeController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/nilai', 'nilai')->name('nilai');
        Route::post('/absensi', 'absensi')->name('absensi');
        Route::post('/keuangan', 'keuangan')->name('keuangan');
    });

    // Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬ AsistenAI RAG Dokumen (Fase 5) Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬
    // Unggah dokumen Ã¢â€ â€™ embed; tanya-jawab berbasis isi dokumen + sitasi.
    Route::middleware(['role:admin,kepala,kurikulum,kesiswaan', 'modul:analisis_ai'])->prefix('ai/rag')->name('ai.rag.')->controller(AiRagController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::post('/ask', 'ask')->name('ask');
        Route::delete('/{document}', 'destroy')->name('destroy');
    });

    // Wajib daftar wajah sendiri (dipakai gate di atas)
    Route::get('/wajah-saya', [FaceController::class, 'self'])->name('face.self');
    Route::post('/wajah-saya', [FaceController::class, 'selfStore'])->name('face.self.store');

    // Absen QR mandiri (siswa/guru) Ã¢â‚¬â€ scan QR harian + cek lokasi
    Route::middleware('modul:absensi')->get('/absen-qr', [QrAbsensiController::class, 'absen'])->name('absen.qr');
    Route::middleware('modul:absensi')->get('/absen-qr/geo-config', [QrAbsensiController::class, 'geoConfig'])->name('absen.qr.geoConfig');
    Route::middleware('modul:absensi')->post('/absen-qr', [QrAbsensiController::class, 'mark'])->name('absen.qr.mark');

    // Pantau Lokasi Ã¢â‚¬â€ titik absen QR di dalam area sekolah. Tanpa middleware peran:
    // orang tua juga berhak (lihat anaknya), dan cakupan per-peran (sekolah/kelas/anak)
    // beserta on-off fitur ditegakkan di PantauLokasi::canAccess() dalam controller.
    Route::middleware('modul:absensi')->get('/pantau-lokasi', [PantauLokasiController::class, 'index'])->name('pantau-lokasi.index');

    // Ganti password & PIN
    Route::get('/ganti-password', [LoginController::class, 'changePasswordPage'])->name('ganti.password');
    Route::post('/ganti-password', [LoginController::class, 'changePassword'])->name('ganti.password.post');
    Route::post('/ganti-username', [LoginController::class, 'changeUsername'])->name('ganti.username');
    Route::get('/ganti-pin', [LoginController::class, 'changePinPage'])->name('ganti.pin');
    Route::post('/ganti-pin', [LoginController::class, 'changePin'])->name('ganti.pin.post');

    // Profil & Preferensi Tampilan
    Route::controller(ProfileController::class)->group(function () {
        Route::get('/profile', 'index')->name('profile.index');
        Route::get('/profile/edit', 'edit')->name('profile.edit');
        Route::put('/profile/update', 'update')->name('profile.update');
        Route::get('/profile/tampilan', 'preferenceEdit')->name('profile.preference');
        Route::match(['put','post'], '/profile/tampilan', 'preferenceUpdate')->name('profile.preference.update');
        Route::patch('/profile/tampilan', 'updateDashboardTheme')->name('profile.preference.dashboard-theme');
        Route::patch('/profile/tampilan/menu', 'updateMenuTampilan')->name('profile.preference.menu-tampilan');
        Route::get('/profile/tampilan/reset', 'preferenceReset')->name('profile.preference.reset');
        Route::post('/profile/gaya', 'setStyle')->name('profile.style');
    });

    // Notifikasi
    Route::get('/notifications-json', [NotificationController::class, 'getNotifications'])->name('notifications.json');
    Route::post('/notifications/{id}/read', [NotificationController::class, 'markAsRead'])->name('notifications.read');
    Route::post('/notifications/read-all', [NotificationController::class, 'markAllAsRead'])->name('notifications.readAll');
    Route::post('/notifications/fcm-token', [NotificationController::class, 'storeFcmToken'])->name('notifications.fcmToken.store');
    Route::delete('/notifications/fcm-token', [NotificationController::class, 'destroyFcmToken'])->name('notifications.fcmToken.destroy');
    // Alias legacy APK Android yang masih POST/DELETE ke /fcm/token.
    Route::post('/fcm/token', [NotificationController::class, 'storeFcmToken'])->name('fcm.token.store');
    Route::delete('/fcm/token', [NotificationController::class, 'destroyFcmToken'])->name('fcm.token.destroy');

    // Pengumuman: riwayat untuk semua user; buat/ubah/hapus butuh izin manage_pengumuman.
    Route::middleware('modul:pengumuman')->controller(PengumumanController::class)->prefix('pengumuman')->name('pengumuman.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::middleware('permission:manage_pengumuman')->group(function () {
            Route::get('/buat', 'create')->name('create');
            Route::post('/', 'store')->middleware('throttle:20,1')->name('store');
            Route::get('/{pengumuman}/edit', 'edit')->name('edit');
            Route::put('/{pengumuman}', 'update')->name('update');
            Route::delete('/{pengumuman}', 'destroy')->name('destroy');
        });
        Route::get('/{pengumuman}', 'show')->name('show');
    });

    // Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬ Penilaian (guru menilai penugasan mengajarnya; admin akses semua) Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬
    Route::middleware('modul:akademik')->controller(NilaiController::class)->group(function () {
        Route::get('/nilai', 'index')->name('nilai.index');
        Route::get('/nilai/saya', 'selfShow')->name('nilai.self');
        // KKTP (dulu KKM) per penugasan
        Route::get('/nilai/kktp', 'kktp')->name('nilai.kktp');
        Route::post('/nilai/kktp', 'kktpSave')->name('nilai.kktp.save');
        // Materi & Tujuan Pembelajaran
        Route::put('/nilai/materi/{materi}', 'materiUpdate')->name('nilai.materi.update');
        Route::post('/nilai/materi/{materi}/toggle', 'materiToggle')->name('nilai.materi.toggle');
        Route::delete('/nilai/materi/{materi}', 'materiDestroy')->name('nilai.materi.destroy');
        Route::post('/nilai/materi/{materi}/tupe', 'tupeStore')->name('nilai.tupe.store');
        Route::put('/nilai/tupe/{tupe}', 'tupeUpdate')->name('nilai.tupe.update');
        Route::delete('/nilai/tupe/{tupe}', 'tupeDestroy')->name('nilai.tupe.destroy');
        // Per-penugasan (ngajar)
        Route::get('/nilai/{ngajar}/materi', 'materi')->name('nilai.materi');
        Route::post('/nilai/{ngajar}/materi', 'materiStore')->name('nilai.materi.store');
        Route::post('/nilai/{ngajar}/materi/duplicate', 'duplicateMateri')->name('nilai.materi.duplicate');
        Route::get('/nilai/{ngajar}/formatif', 'formatif')->name('nilai.formatif');
        Route::post('/nilai/{ngajar}/formatif/sel', 'formatifCell')->name('nilai.formatif.cell');
        Route::get('/nilai/{ngajar}/sumatif', 'sumatif')->name('nilai.sumatif');
        Route::post('/nilai/{ngajar}/sumatif/sel', 'sumatifCell')->name('nilai.sumatif.cell');
        Route::get('/nilai/{ngajar}/penjabaran', 'penjabaran')->name('nilai.penjabaran');
        Route::post('/nilai/{ngajar}/penjabaran/sel', 'penjabaranCell')->name('nilai.penjabaran.cell');
        Route::get('/nilai/{ngajar}/pts', 'pts')->name('nilai.pts');
        Route::post('/nilai/{ngajar}/pts/sel', 'ptsCell')->name('nilai.pts.cell');
        Route::get('/nilai/{ngajar}/pas', 'pas')->name('nilai.pas');
        Route::post('/nilai/{ngajar}/pas/sel', 'pasCell')->name('nilai.pas.cell');
        Route::get('/nilai/{ngajar}/rapor', 'rapor')->name('nilai.rapor');
        Route::post('/nilai/{ngajar}/rapor/nilai', 'raporNilai')->name('nilai.rapor.nilai');
        Route::post('/nilai/{ngajar}/rapor/desk', 'raporDesk')->name('nilai.rapor.desk');
        Route::post('/nilai/{ngajar}/rapor/konfirmasi', 'raporKonfirmasi')->name('nilai.rapor.konfirmasi');
        Route::post('/nilai/{ngajar}/rapor/batal', 'raporBatalKonfirmasi')->name('nilai.rapor.batal');
    });

    // Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬ Rekap nilai (admin/kurikulum/kepala = semua; walikelas = kelasnya) Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬
    Route::middleware('modul:akademik')->get('/rekap-nilai', [RekapController::class, 'nilai'])->name('rekap.nilai');

    // Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬ Cetak rapor (akses sama dgn rekap; walikelas = kelasnya) Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬
    Route::middleware('modul:cetak')->group(function () {
        Route::get('/cetak/absensi-siswa', [CetakController::class, 'absensiSiswa'])->name('cetak.absensiSiswa.index');
        Route::post('/cetak/absensi-siswa', [CetakController::class, 'cetakAbsensiSiswa'])->name('cetak.absensiSiswa');
        Route::get('/cetak/agenda', [CetakController::class, 'agenda'])->name('cetak.agenda.index');
    });
    Route::middleware('modul:akademik')->group(function () {
        Route::get('/cetak-rapor', [CetakRaporController::class, 'index'])->name('cetak.rapor.index');
        Route::get('/cetak-rapor/cetak', [CetakRaporController::class, 'cetak'])->name('cetak.rapor');
    });

    // Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬ Forum Diskusi Kelas (modul berdiri sendiri; izin via matriks forum) Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬
    Route::middleware('modul:forum')->prefix('forum')->name('forum.')->group(function () {
        Route::get('/', [ForumController::class, 'index'])->name('index');
        Route::get('/akses', [ForumAccessController::class, 'edit'])->name('access.edit');
        Route::post('/akses', [ForumAccessController::class, 'update'])->name('access.update');
        Route::get('/buat', [ForumController::class, 'create'])->name('create');
        Route::post('/', [ForumController::class, 'store'])->middleware('throttle:20,1')->name('store');
        Route::post('/reaksi', [ForumReactionController::class, 'toggle'])->name('reaction.toggle');
        Route::put('/komentar/{comment}', [ForumCommentController::class, 'update'])->name('comment.update');
        Route::delete('/komentar/{comment}', [ForumCommentController::class, 'destroy'])->name('comment.destroy');
        Route::post('/komentar/{comment}/terbaik', [ForumCommentController::class, 'best'])->name('comment.best');
        Route::get('/{topic}/comments-html', [ForumCommentController::class, 'commentsHtml'])->name('comment.html');
        Route::get('/{topic}', [ForumController::class, 'show'])->name('show');
        Route::get('/{topic}/edit', [ForumController::class, 'edit'])->name('edit');
        Route::put('/{topic}', [ForumController::class, 'update'])->name('update');
        Route::delete('/{topic}', [ForumController::class, 'destroy'])->name('destroy');
        Route::post('/{topic}/pin', [ForumController::class, 'togglePin'])->name('pin');
        Route::post('/{topic}/lock', [ForumController::class, 'toggleLock'])->name('lock');
        Route::get('/{topic}/presence', [ForumController::class, 'presence'])->name('presence');
        Route::post('/{topic}/komentar', [ForumCommentController::class, 'store'])->middleware('throttle:30,1')->name('comment.store');
    });

    // Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬ Grup Chat (Grup Kelas & Paguyuban Orang Tua) Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬
    // Keanggotaan diturunkan otomatis dari struktur sekolah (App\Services\GrupChatService);
    // tidak ada endpoint undang/keluarkan anggota secara manual.
    Route::middleware('modul:grup_chat')->prefix('grup')->name('grup.')
        ->controller(GrupChatController::class)->scopeBindings()->group(function () {
            Route::get('/', 'index')->name('index');
            // Badge sidebar (poll 30 detik) Ã¢â‚¬â€ murni aritmatika, tak menyentuh tabel pesan.
            Route::get('/badge', 'badge')->middleware('throttle:120,1')->name('badge');
            Route::get('/{grup}', 'show')->name('show');
            Route::get('/{grup}/members', 'members')->name('members');
            Route::get('/{grup}/private/{target}', [PrivateChatController::class, 'start'])->name('private.start');
            Route::get('/{grup}/pesan-lama', 'older')->middleware('throttle:120,1')->name('pesan.lama');
            // Poll 4 detik + burst saat tab kembali fokus; setara arena.live.state.
            Route::get('/{grup}/poll', 'poll')->middleware('throttle:360,1')->name('poll');
            // 1/detik: di atas kecepatan mengetik manusia, sekaligus membatasi
            // kontensi lockForUpdate pada counter seq.
            Route::post('/{grup}/pesan', 'store')->middleware('throttle:60,1')->name('pesan');
            Route::post('/{grup}/lampiran', 'lampiran')->middleware('throttle:20,1')->name('lampiran');
            Route::get('/{grup}/lampiran/{pesan}', 'unduhLampiran')->name('lampiran.unduh');
            Route::delete('/{grup}/pesan/{pesan}', 'hapus')->middleware('throttle:30,1')->name('pesan.hapus');
        });

        Route::prefix('private-chat')->name('private-chat.')->controller(PrivateChatController::class)->group(function () {
            Route::get('/{conversation}', 'show')->name('show');
            Route::get('/{conversation}/poll', 'poll')->middleware('throttle:360,1')->name('poll');
            Route::post('/{conversation}/pesan', 'send')->middleware('throttle:60,1')->name('send');
        });

    // Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬ Ruang Kelas (Classroom) Ã¢â‚¬â€ modul kelas digital B'tive Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬
    Route::middleware('modul:akademik')->prefix('ruang-kelas')->name('classroom.')->group(function () {
        Route::get('/', [ClassroomController::class, 'index'])->name('index');
        // Navigasi: kelas Ã¢â€ â€™ mapel (auto-provision ruang)
        Route::get('/kelas/{kelas}', [ClassroomController::class, 'kelas'])->name('kelas');
        Route::get('/kelas/{kelas}/mapel/{pelajaran}', [ClassroomController::class, 'subject'])->name('subject');

        // Materi (segmen literal Ã¢â‚¬â€ sebelum {classroom})
        Route::get('/materi/file/{file}', [ClassroomMaterialController::class, 'download'])->name('material.file');
        Route::get('/materi/file/{file}/lihat', [ClassroomMaterialController::class, 'preview'])->name('material.file.preview');
        Route::get('/materi/{material}/edit', [ClassroomMaterialController::class, 'edit'])->name('material.edit');
        Route::post('/materi/{material}/kunci', [ClassroomMaterialController::class, 'toggleLock'])->name('material.togglelock');
        Route::post('/materi/{material}/buka', [ClassroomMaterialController::class, 'unlock'])->middleware('throttle:20,1')->name('material.unlock');
        Route::post('/materi/{material}/keluar', [ClassroomMaterialController::class, 'lockExit'])->name('material.lockexit');
        Route::get('/materi/{material}/pemantauan', [ClassroomMaterialController::class, 'lockEvents'])->name('material.lockevents');
        Route::get('/materi/{material}', [ClassroomMaterialController::class, 'show'])->name('material.show');
        Route::post('/materi/{material}/update', [ClassroomMaterialController::class, 'update'])->name('material.update');
        Route::post('/materi/{material}/komentar', [ClassroomCommentController::class, 'storeMaterial'])->middleware('throttle:40,1')->name('material.comment');
        Route::post('/materi/{material}/terbit', [ClassroomMaterialController::class, 'publish'])->name('material.publish');
        Route::post('/materi/{material}/tutup-meet', [ClassroomMaterialController::class, 'closeMeet'])->name('material.closemeet');
        Route::delete('/materi/{material}', [ClassroomMaterialController::class, 'destroy'])->name('material.destroy');

        // Tugas
        Route::get('/tugas/file/{file}', [ClassroomAssignmentController::class, 'download'])->name('assignment.file');
        Route::get('/tugas/file/{file}/lihat', [ClassroomAssignmentController::class, 'preview'])->name('assignment.file.preview');
        Route::get('/tugas/{assignment}/penilaian', [ClassroomAssignmentController::class, 'submissions'])->name('assignment.grading');
        Route::get('/tugas/{assignment}/edit', [ClassroomAssignmentController::class, 'edit'])->name('assignment.edit');
        Route::post('/tugas/{assignment}/kunci', [ClassroomAssignmentController::class, 'toggleLock'])->name('assignment.togglelock');
        Route::post('/tugas/{assignment}/buka', [ClassroomAssignmentController::class, 'unlock'])->middleware('throttle:20,1')->name('assignment.unlock');
        Route::post('/tugas/{assignment}/keluar', [ClassroomAssignmentController::class, 'lockExit'])->name('assignment.lockexit');
        Route::get('/tugas/{assignment}/pemantauan', [ClassroomAssignmentController::class, 'lockEvents'])->name('assignment.lockevents');
        Route::get('/tugas/{assignment}', [ClassroomAssignmentController::class, 'show'])->name('assignment.show');
        Route::post('/tugas/{assignment}/update', [ClassroomAssignmentController::class, 'update'])->name('assignment.update');
        Route::post('/tugas/{assignment}/transfer-nilai', [ClassroomAssignmentController::class, 'transferGrades'])->name('assignment.transfer');
        Route::post('/tugas/{assignment}/komentar', [ClassroomCommentController::class, 'storeAssignment'])->middleware('throttle:40,1')->name('assignment.comment');
        Route::post('/tugas/{assignment}/terbit', [ClassroomAssignmentController::class, 'publish'])->name('assignment.publish');
        Route::delete('/tugas/{assignment}', [ClassroomAssignmentController::class, 'destroy'])->name('assignment.destroy');
        Route::post('/tugas/{assignment}/kumpul', [ClassroomSubmissionController::class, 'store'])->middleware('throttle:30,1')->name('submission.store');
        Route::delete('/submission/file/{file}/hapus', [ClassroomSubmissionController::class, 'deleteFile'])->name('submission.file.delete');
        Route::delete('/komentar/{comment}', [ClassroomCommentController::class, 'destroy'])->name('comment.destroy');
        Route::get('/comments-json/{type}/{uuid}', [ClassroomCommentController::class, 'fetch'])->name('comments.json');

        // Submission
        Route::post('/submission/{submission}/nilai', [ClassroomSubmissionController::class, 'grade'])->name('submission.grade');
        Route::post('/submission/{submission}/kembalikan', [ClassroomSubmissionController::class, 'returnSubmission'])->name('submission.return');
        Route::get('/submission/file/{file}', [ClassroomSubmissionController::class, 'download'])->name('submission.file');
        Route::get('/submission/file/{file}/lihat', [ClassroomSubmissionController::class, 'preview'])->name('submission.file.preview');

        // Arena Belajar Ã¢â‚¬â€ gate modul (hub + kuis + misi)
        Route::middleware('modul:arena_belajar')->group(function () {
            Route::get('/{classroom}/arena-belajar', [GameQuizController::class, 'index'])->name('arena.index');
            Route::get('/{classroom}/arena-belajar/buat', [GameQuizController::class, 'create'])->name('arena.create');
            Route::get('/{classroom}/arena-belajar/pemeriksa-soal', [QuestionQualityCheckerController::class, 'index'])->name('arena.quality-checker');
            Route::post('/{classroom}/arena-belajar/pemeriksa-soal', [QuestionQualityCheckerController::class, 'check'])->middleware('throttle:20,1')->name('arena.quality-checker.check');
            Route::post('/{classroom}/arena-belajar/pemeriksa-soal/kolektif', [QuestionQualityCheckerController::class, 'checkBatch'])->middleware('throttle:10,1')->name('arena.quality-checker.batch');
            Route::post('/{classroom}/arena-belajar', [GameQuizController::class, 'store'])->middleware('throttle:30,1')->name('arena.store');
            Route::post('/{classroom}/arena-belajar/impor-preview', [GameQuizController::class, 'importPreview'])->middleware('throttle:20,1')->name('arena.import');
            Route::get('/{classroom}/arena-belajar/{quiz}', [GameQuizController::class, 'show'])->name('arena.show');
            Route::get('/{classroom}/arena-belajar/{quiz}/pemeriksa-kualitas', [QuestionQualityCheckerController::class, 'page'])->name('arena.quality-page');
            Route::get('/{classroom}/arena-belajar/{quiz}/edit', [GameQuizController::class, 'edit'])->name('arena.edit');
            Route::post('/{classroom}/arena-belajar/{quiz}/update', [GameQuizController::class, 'update'])->middleware('throttle:30,1')->name('arena.update');
            Route::post('/{classroom}/arena-belajar/{quiz}/terbit', [GameQuizController::class, 'publish'])->name('arena.publish');
            Route::post('/{classroom}/arena-belajar/{quiz}/tutup', [GameQuizController::class, 'close'])->name('arena.close');
            Route::post('/{classroom}/arena-belajar/{quiz}/terbit-ulang', [GameQuizController::class, 'reopen'])->name('arena.reopen');
            Route::post('/{classroom}/arena-belajar/{quiz}/ke-draf', [GameQuizController::class, 'unpublishToDraft'])->name('arena.draft');
            Route::post('/{classroom}/arena-belajar/{quiz}/token-gabung', [GameQuizController::class, 'unlockJoinToken'])->middleware('throttle:30,1')->name('arena.join-token');
            Route::post('/{classroom}/arena-belajar/{quiz}/token-solo', [GameQuizController::class, 'regenerateSoloToken'])->name('arena.solo-token');
            Route::post('/{classroom}/arena-belajar/{quiz}/salin', [GameQuizController::class, 'copyToClassrooms'])->middleware('throttle:20,1')->name('arena.copy');
            Route::delete('/{classroom}/arena-belajar/{quiz}', [GameQuizController::class, 'destroy'])->name('arena.destroy');
            Route::get('/{classroom}/arena-belajar/{quiz}/hasil', [GameQuizController::class, 'results'])->name('arena.results');
            Route::post('/{classroom}/arena-belajar/{quiz}/transfer-nilai', [GameQuizController::class, 'transferGrades'])->name('arena.transfer');
            Route::post('/{classroom}/arena-belajar/{quiz}/mulai', [GameAttemptController::class, 'start'])->middleware('throttle:30,1')->name('arena.start');
            Route::post('/{classroom}/arena-belajar/{quiz}/fokus-keluar', [GameQuizController::class, 'focusExit'])->middleware('throttle:60,1')->name('arena.focus-exit');
            Route::get('/{classroom}/arena-belajar/{quiz}/main/{attempt}', [GameAttemptController::class, 'play'])->name('arena.play');
            Route::post('/{classroom}/arena-belajar/{quiz}/main/{attempt}/jawab', [GameAttemptController::class, 'saveAnswer'])->middleware('throttle:60,1')->name('arena.answer');
            Route::post('/{classroom}/arena-belajar/{quiz}/main/{attempt}/kumpul', [GameAttemptController::class, 'submit'])->middleware('throttle:20,1')->name('arena.submit');
            Route::get('/{classroom}/arena-belajar/{quiz}/hasil-saya/{attempt}', [GameAttemptController::class, 'result'])->name('arena.result');
            Route::get('/{classroom}/arena-belajar/{quiz}/live', [GameLiveController::class, 'show'])->name('arena.live');
            Route::post('/{classroom}/arena-belajar/{quiz}/live/mulai', [GameLiveController::class, 'start'])->middleware('throttle:20,1')->name('arena.live.start');
            Route::post('/{classroom}/arena-belajar/{quiz}/live/maju', [GameLiveController::class, 'advance'])->middleware('throttle:60,1')->name('arena.live.advance');
            Route::post('/{classroom}/arena-belajar/{quiz}/live/akhiri', [GameLiveController::class, 'end'])->name('arena.live.end');
            Route::get('/{classroom}/arena-belajar/{quiz}/live/state', [GameLiveController::class, 'state'])->middleware('throttle:360,1')->name('arena.live.state');
            Route::get('/{classroom}/arena-belajar/{quiz}/live/podium', [GameLiveController::class, 'leaderboard'])->middleware('throttle:360,1')->name('arena.live.leaderboard');
            Route::post('/{classroom}/arena-belajar/{quiz}/live/jawab', [GameLiveController::class, 'answer'])->middleware('throttle:60,1')->name('arena.live.answer');
            // Latihan: rehearsal sebelum live sungguhan Ã¢â‚¬â€ sisi GURU (login) di sini. Sisi TAMU
            // (scan QR/barcode, tanpa login, tanpa perlu jadi anggota kelas) ada di grup publik
            // terpisah dekat rute publik Pemilihan OSIS (lihat 'latihan.publik.*' di atas).
            Route::get('/{classroom}/arena-belajar/{quiz}/latihan', [GamePracticeController::class, 'show'])->name('arena.latihan.show');
            Route::post('/{classroom}/arena-belajar/{quiz}/latihan/mulai', [GamePracticeController::class, 'start'])->middleware('throttle:20,1')->name('arena.latihan.start');
            Route::post('/{classroom}/arena-belajar/{quiz}/latihan/maju', [GamePracticeController::class, 'advance'])->middleware('throttle:60,1')->name('arena.latihan.advance');
            Route::post('/{classroom}/arena-belajar/{quiz}/latihan/akhiri', [GamePracticeController::class, 'end'])->name('arena.latihan.end');
            Route::get('/{classroom}/arena-belajar/{quiz}/latihan/state', [GamePracticeController::class, 'state'])->middleware('throttle:360,1')->name('arena.latihan.state');
            Route::get('/{classroom}/arena-belajar/{quiz}/latihan/podium', [GamePracticeController::class, 'leaderboard'])->middleware('throttle:360,1')->name('arena.latihan.leaderboard');
            Route::post('/{classroom}/arena-belajar/{quiz}/template', [GameTemplateController::class, 'setTemplate'])->name('arena.template');
            Route::get('/{classroom}/arena-belajar/{quiz}/template/main', [GameTemplateController::class, 'playTemplate'])->name('arena.template.play');
            Route::get('/{classroom}/arena-belajar/{quiz}/tim', [GameTemplateController::class, 'teams'])->name('arena.teams');
            Route::post('/{classroom}/arena-belajar/{quiz}/tim', [GameTemplateController::class, 'saveTeams'])->name('arena.teams.save');
            Route::get('/{classroom}/arena-belajar/{quiz}/tim/podium', [GameTemplateController::class, 'teamLeaderboard'])->name('arena.teams.board');
            Route::get('/{classroom}/arena-belajar/{quiz}/pdf', [GameTemplateController::class, 'pdf'])->name('arena.pdf');
            Route::post('/{classroom}/arena-belajar/{quiz}/sync-offline', [GameTemplateController::class, 'syncOffline'])->middleware('throttle:30,1')->name('arena.sync');
        });

        // Misi edukatif (bagian Arena Belajar Ã¢â‚¬â€ path internal /jagat-misi tetap)
        Route::middleware('modul:arena_belajar')->group(function () {
            Route::get('/{classroom}/jagat-misi', [MissionClassroomController::class, 'index'])->name('jagat.index');
            Route::post('/{classroom}/jagat-misi/tugaskan', [MissionClassroomController::class, 'assign'])->middleware('throttle:30,1')->name('jagat.assign');
            Route::get('/{classroom}/jagat-misi/{mission}/hasil', [MissionClassroomController::class, 'results'])->name('jagat.results');
            Route::post('/{classroom}/jagat-misi/{mission}/transfer-nilai', [MissionClassroomController::class, 'transferGrades'])->middleware('throttle:20,1')->name('jagat.transfer');
            Route::get('/{classroom}/jagat-misi/{mission}/main', [MissionClassroomController::class, 'play'])->name('jagat.play');
            Route::get('/{classroom}/jagat-misi/{mission}', [MissionClassroomController::class, 'show'])->name('jagat.show');
        });

        // Ruang mapel (auto-provisioned) + halaman tambah konten terpisah
        Route::get('/{classroom}/materi/buat', [ClassroomMaterialController::class, 'create'])->name('material.create');
        Route::get('/{classroom}/tugas/buat', [ClassroomAssignmentController::class, 'create'])->name('assignment.create');
        Route::get('/{classroom}', [ClassroomController::class, 'show'])->name('show');
        Route::post('/{classroom}/materi', [ClassroomMaterialController::class, 'store'])->middleware('throttle:30,1')->name('material.store');
        Route::post('/{classroom}/tugas', [ClassroomAssignmentController::class, 'store'])->middleware('throttle:30,1')->name('assignment.store');
    });

    // Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬ Arena Belajar Ã¢â‚¬â€ misi (path internal /jagat-misi) Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬
    Route::middleware('modul:arena_belajar')->prefix('jagat-misi')->name('jagat-misi.')->group(function () {
        Route::get('/', [MissionNalarController::class, 'index'])->name('index');
        Route::get('/progres', [MissionProgressController::class, 'index'])->name('progress');

        // Fase 7: Builder
        Route::get('/builder', [MissionBuilderController::class, 'index'])->name('builder.index');
        Route::get('/builder/buat', [MissionBuilderController::class, 'create'])->name('builder.create');
        Route::post('/builder', [MissionBuilderController::class, 'store'])->middleware('throttle:30,1')->name('builder.store');
        Route::get('/builder/{mission:slug}/edit', [MissionBuilderController::class, 'edit'])->name('builder.edit');
        Route::post('/builder/{mission:slug}', [MissionBuilderController::class, 'update'])->middleware('throttle:30,1')->name('builder.update');
        Route::post('/builder/{mission:slug}/terbit', [MissionBuilderController::class, 'publish'])->name('builder.publish');
        Route::post('/builder/bank', [MissionBuilderController::class, 'storeBankItem'])->middleware('throttle:30,1')->name('builder.bank');

        // Fase 5: Analytics
        Route::get('/analitik', [MissionAnalyticsController::class, 'index'])->name('analytics');
        Route::get('/api/analitik', [MissionAnalyticsController::class, 'matrix'])->name('api.analytics');
        Route::get('/api/analitik/siswa/{user}', [MissionAnalyticsController::class, 'student'])->name('api.analytics.student');
        Route::get('/analitik/laporan/{user}', [MissionAnalyticsController::class, 'report'])->name('analytics.report');

        // Fase 4: Debrief
        Route::get('/debrief/{attempt}', [MissionDebriefController::class, 'show'])->name('debrief');
        Route::post('/api/debrief/{attempt}', [MissionDebriefController::class, 'store'])->middleware('throttle:30,1')->name('api.debrief');
        Route::get('/debrief-guru', [MissionDebriefController::class, 'teacherPanel'])->name('debrief.teacher');
        Route::post('/api/debrief-refleksi/{reflection}/review', [MissionDebriefController::class, 'markReviewed'])->name('api.debrief.review');

        // Fase 3: Nalar
        Route::get('/misi/{mission:slug}/main', [MissionNalarController::class, 'play'])->name('play');
        Route::get('/api/misi/{mission:slug}', [MissionNalarController::class, 'show'])->name('api.show');
        Route::post('/api/misi/{mission:slug}/attempts', [MissionNalarController::class, 'store'])->middleware('throttle:30,1')->name('api.attempts');

        // Fase 2: Player recall/quiz
        Route::get('/misi/{mission:slug}/player', [MissionPlayerController::class, 'play'])->name('player');
        Route::get('/api/misi/{mission:slug}/player', [MissionPlayerController::class, 'show'])->name('api.player.show');
        Route::post('/api/misi/{mission:slug}/player/attempts', [MissionPlayerController::class, 'store'])->middleware('throttle:30,1')->name('api.player.attempts');

        // Progres API
        Route::get('/api/progres', [MissionProgressController::class, 'show'])->name('api.progress');
        Route::get('/api/leaderboard', [MissionProgressController::class, 'leaderboard'])->name('api.leaderboard');
        Route::patch('/api/leaderboard/visibility', [MissionProgressController::class, 'updateVisibility'])->name('api.leaderboard.visibility');
    });

    // Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬ Ekskul (pembina/guru & admin; CRUD master admin-only di controller) Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬
    Route::middleware('modul:akademik')->controller(EkskulController::class)->group(function () {
        Route::get('/ekskul', 'index')->name('ekskul.index');
        Route::post('/ekskul', 'store')->name('ekskul.store');
        Route::put('/ekskul/{uuid}', 'update')->name('ekskul.update');
        Route::delete('/ekskul/{uuid}', 'destroy')->name('ekskul.destroy');
        Route::get('/ekskul/{uuid}/nilai', 'nilai')->name('ekskul.nilai');
        Route::post('/ekskul/{uuid}/nilai/sel', 'nilaiCell')->name('ekskul.nilai.cell');
    });

    // Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬ Perangkat Ajar (guru upload sendiri; monitoring via permission manage_perangkat, guard di controller) Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬
    Route::middleware('modul:akademik')->prefix('perangkat-ajar')->name('perangkat.')->controller(PerangkatAjarController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/saya', 'self')->name('self');
        Route::post('/jenis', 'store')->name('jenis.store');
        Route::put('/jenis/{list}', 'update')->name('jenis.update');
        Route::delete('/jenis/{list}', 'destroy')->name('jenis.destroy');
        Route::get('/file/{file}/unduh', 'download')->name('download');
        Route::get('/file/{file}/lihat', 'preview')->name('preview');
        Route::delete('/file/{file}', 'destroyFile')->name('file.destroy');
        Route::get('/{guru}/zip', 'zip')->name('zip');
        Route::post('/{guru}/{list}/upload', 'upload')->middleware('throttle:30,1')->name('upload');
        Route::get('/{guru}', 'show')->name('show');
    });

    // Kalender pendidikan: dasar minggu efektif perangkat ajar (izin dicek di controller)
    Route::middleware('modul:akademik')->prefix('kalender-pendidikan')->name('kalpen.')->controller(KalenderPendidikanController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::put('/{kegiatan}', 'update')->name('update');
        Route::delete('/{kegiatan}', 'destroy')->name('destroy');
    });

    // Daftar perangkat ajar untuk Kurikulum dan kepala sekolah (izin dicek di controller)
    Route::get('/pengesahan-perangkat', [PerangkatPengesahanController::class, 'index'])->middleware('modul:akademik')->name('pengesahan.index');

    // Perangkat ajar online: disusun guru di aplikasi (kepemilikan dicek di controller)
    Route::middleware('modul:akademik')->prefix('susun-perangkat')->name('susun.')->group(function () {
        Route::controller(PerangkatOnlineController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'store')->name('store');
            Route::get('/mulai/{pelajaran}/{tingkat}', 'mulai')->whereUuid('pelajaran')->whereNumber('tingkat')->name('mulai');
            Route::put('/{perangkat}/tujuan', 'simpanTujuan')->name('tujuan');
            Route::post('/{perangkat}/materi/{materi}/pindah', 'pindahMateri')->name('materi.pindah');
            Route::put('/{perangkat}/kriteria/{tp}', 'simpanKriteria')->name('kriteria');
            Route::put('/{perangkat}/identitas', 'simpanIdentitas')->name('identitas');
            Route::put('/{perangkat}/semester', 'simpanSel')->name('sel');
            Route::delete('/{perangkat}/semester', 'resetSemester')->name('semester.reset');
            Route::post('/{perangkat}/buku-guru', 'kirimBukuGuru')->name('buku-guru');
            Route::get('/{perangkat}/{bagian?}', 'edit')->whereUuid('perangkat')->whereAlpha('bagian')->name('edit');
        });
        Route::controller(PerangkatPengesahanController::class)->group(function () {
            Route::post('/{perangkat}/ajukan', 'ajukan')->name('ajukan');
            Route::post('/{perangkat}/tarik', 'tarik')->name('tarik');
            Route::post('/{perangkat}/sahkan', 'sahkan')->name('sahkan');
            Route::post('/{perangkat}/kembalikan', 'kembalikan')->name('kembalikan');
            // Soal dan kisi-kisi diajukan sendiri, dengan alur yang sama.
            Route::post('/{perangkat}/kisi/{kisi}/ajukan', 'ajukan')->name('kisi.ajukan');
            Route::post('/{perangkat}/kisi/{kisi}/tarik', 'tarik')->name('kisi.tarik');
            Route::post('/{perangkat}/kisi/{kisi}/sahkan', 'sahkan')->name('kisi.sahkan');
            Route::post('/{perangkat}/kisi/{kisi}/kembalikan', 'kembalikan')->name('kisi.kembalikan');
        });
        Route::get('/{perangkat}/cetak/{format}', PerangkatCetakController::class)->whereIn('format', ['pdf', 'docx', 'xlsx'])->middleware('throttle:20,1')->name('cetak');
        Route::controller(PerangkatKisiController::class)->name('kisi.')->group(function () {
            Route::get('/{perangkat}/kisi/sumber', 'sumber')->name('sumber');
            Route::post('/{perangkat}/kisi', 'store')->name('store');
            Route::put('/{perangkat}/kisi/{kisi}', 'update')->name('update');
            Route::delete('/{perangkat}/kisi/{kisi}', 'destroy')->name('destroy');
            Route::post('/{perangkat}/kisi/{kisi}/ambil', 'ambil')->name('ambil');
            Route::post('/{perangkat}/kisi/{kisi}/tulis', 'tulis')->name('tulis');
            Route::post('/{perangkat}/kisi/{kisi}/periksa', 'periksa')->name('periksa');
            Route::put('/{perangkat}/kisi/{kisi}/soal/{soal}', 'simpanSoal')->name('soal');
            Route::delete('/{perangkat}/kisi/{kisi}/soal/{soal}', 'hapusSoal')->name('soal.hapus');
        });
        Route::middleware(['modul:asisten_guru', 'throttle:20,1'])->controller(PerangkatOnlineAiController::class)->group(function () {
            Route::post('/{perangkat}/ai/tujuan', 'tujuan')->name('ai.tujuan');
            Route::post('/{perangkat}/ai/usul', 'usul')->name('ai.usul');
            Route::post('/{perangkat}/ai/kriteria', 'kriteria')->name('ai.kriteria');
            Route::post('/{perangkat}/ai/kisi/{kisi}', 'kisi')->name('ai.kisi');
        });
    });

    // ─── RPM Digital (Rencana Pembelajaran Mendalam) ───
    Route::middleware(['role:guru,walikelas,kepala,kurikulum,kesiswaan,humas,sarpras,sapras,admin', 'modul:akademik'])
        ->prefix('akademik/rpm-digital')
        ->name('rpm.')
        ->controller(RpmDigitalController::class)
        ->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/buat', 'create')->name('create');
            Route::post('/', 'store')->name('store');
            Route::post('/generate', 'generate')->middleware('throttle:30,1')->name('generate');
            Route::post('/generate-pdf', 'generateFromPdf')->middleware('throttle:20,1')->name('generate-pdf');
            Route::post('/preview', 'preview')->name('preview');
            Route::get('/{rpm}', 'show')->name('show');
            Route::get('/{rpm}/edit', 'edit')->name('edit');
            Route::put('/{rpm}', 'update')->name('update');
            Route::delete('/{rpm}', 'destroy')->name('destroy');
            Route::post('/{rpm}/state', 'saveInteractiveState')->name('save-state');
            Route::get('/{rpm}/export-pdf', 'exportPdf')->name('export-pdf');
            Route::get('/{rpm}/export-word', 'exportWord')->name('export-word');
        });
    // RPM per materi dari Perangkat Ajar (kepemilikan dicek di controller)
    Route::middleware(['role:guru,walikelas,kepala,kurikulum,kesiswaan,humas,sarpras,sapras,admin', 'modul:akademik'])
        ->prefix('akademik/rpm-digital')
        ->name('rpm.')
        ->controller(RpmPerangkatController::class)
        ->group(function () {
            Route::post('/materi', 'store')->name('materi.store');
            Route::put('/{rpm}/atur', 'atur')->name('materi.atur');
            Route::put('/{rpm}/isi', 'isi')->name('materi.isi');
            Route::post('/{rpm}/ai', 'ai')->middleware(['modul:asisten_guru', 'throttle:20,1'])->name('materi.ai');
            Route::post('/{rpm}/ai-soal', 'soal')->middleware(['modul:asisten_guru', 'throttle:20,1'])->name('materi.soal');
        });
    // Berkas unggahan guru yang dilampirkan ke RPM (izin dicek di controller)
    Route::middleware(['role:guru,walikelas,kepala,kurikulum,kesiswaan,humas,sarpras,sapras,admin', 'modul:akademik'])
        ->prefix('akademik/rpm-digital/{rpm}/lampiran')
        ->name('rpm.lampiran.')
        ->controller(RpmLampiranController::class)
        ->group(function () {
            Route::post('/', 'store')->middleware('throttle:30,1')->name('store');
            Route::get('/{berkas}', 'show')->name('show');
            Route::delete('/{berkas}', 'destroy')->name('destroy');
        });

    // Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬ Kalender Absensi & Agenda (admin & kurikulum; guard di controller) Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬
    Route::middleware('modul:absensi')->prefix('kalender-absensi')->name('kalender.')->controller(KalenderController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/toggle', 'toggle')->name('toggle');
        Route::post('/bulk', 'bulk')->name('bulk');
        Route::post('/mode', 'mode')->name('mode');
    });

    // Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬ Absensi (guru): riwayat sendiri + form keterlambatan + izin pulang awal (guard di controller) Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬
    Route::middleware('modul:absensi')->prefix('presensi-guru')->name('presensi-guru.')->controller(PresensiGuruController::class)->group(function () {
        Route::get('/saya', 'self')->name('self');
        Route::post('/saya/keterlambatan', 'keterlambatanStore')->middleware('throttle:10,1')->name('keterlambatan.store');
        Route::post('/saya/izin-pulang', 'izinPulangStore')->middleware('throttle:10,1')->name('izinPulang.store');
        Route::post('/saya/izin-pulang-qr', [QrAbsensiController::class, 'izinPulangMark'])->middleware('throttle:10,1')->name('izinPulang.qrStore');
    });

    // Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬ 7 KAIH (siswa isi harian sebelum absen; rekap walikelas/admin; soal admin/kurikulum) Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬
    Route::middleware('modul:absensi')->prefix('kaih')->name('kaih.')->controller(KaihController::class)->group(function () {
        Route::get('/isi', 'isi')->name('isi');
        Route::post('/isi', 'simpan')->name('simpan');
        Route::get('/rekap', 'rekap')->name('rekap');
        Route::get('/rekap/{siswa}/override', 'overrideForm')->name('override.form');
        Route::post('/rekap/{siswa}/override', 'overrideStore')->name('override.store');
        Route::get('/soal', 'soal')->name('soal');
        Route::post('/toggle-aktif', 'toggleAktif')->name('toggle-aktif');
        Route::post('/soal', 'soalStore')->name('soal.store');
        Route::put('/soal/{pertanyaan}', 'soalUpdate')->name('soal.update');
        Route::delete('/soal/{pertanyaan}', 'soalDestroy')->name('soal.destroy');
        Route::post('/soal/{pertanyaan}/opsi', 'opsiStore')->name('opsi.store');
        Route::put('/opsi/{opsi}', 'opsiUpdate')->name('opsi.update');
        Route::delete('/opsi/{opsi}', 'opsiDestroy')->name('opsi.destroy');
    });

    // Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬ Agenda Guru (guru mengisi; rekap utk admin/kepala/kurikulum) Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬
    Route::middleware('modul:agenda')->prefix('agenda')->name('agenda.')->controller(AgendaController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/slots', 'slots')->name('slots');           // AJAX: jadwal per tanggal
        Route::get('/siswa', 'siswa')->name('siswa');           // AJAX: siswa per jadwal
        Route::get('/buat', 'create')->name('create');
        Route::post('/', 'store')->middleware('throttle:60,1')->name('store');
        Route::get('/rekap', 'rekap')->name('rekap');
        Route::get('/batas', 'batas')->name('batas');
        Route::get('/batas/unduh', 'cetakBatas')->name('batas.excel');
        Route::get('/{agenda}/edit', 'edit')->name('edit');
        Route::put('/{agenda}', 'update')->name('update');
        Route::delete('/{agenda}', 'destroy')->name('destroy');
        Route::post('/{agenda}/validasi', 'validasi')->name('validasi');
    });

    // Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬ Piket Guru & Substitusi Kelas (Fase 1: kalender rotasi, data tiruan) Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬
    Route::middleware('modul:piket')->prefix('piket')->name('piket.')->controller(PiketController::class)->group(function () {
        Route::get('/', 'index')->name('jadwal');
        Route::post('/', 'simpanJadwal')->name('jadwal.simpan');
    });
    Route::middleware('modul:piket')->prefix('piket/tidak-hadir')->name('piket.')->controller(GuruTidakHadirController::class)->group(function () {
        Route::get('/', 'index')->name('tidak-hadir');
        Route::post('/', 'store')->name('tidak-hadir.store');
    });
    Route::middleware('modul:piket')->prefix('piket/penugasan')->name('piket.penugasan')->controller(PenugasanPenggantiController::class)->group(function () {
        Route::get('/', 'index')->name('');
        Route::post('/{penugasanPengganti}/assign', 'assign')->name('.assign');
        Route::post('/{penugasanPengganti}/ambil-alih', 'ambilAlih')->name('.ambil-alih');
        Route::post('/{penugasanPengganti}/selesai', 'selesai')->name('.selesai');
    });
    Route::middleware('modul:piket')->prefix('piket/tugas')->name('piket.tugas')->controller(TugasKelasController::class)->group(function () {
        Route::get('/', 'index')->name('');
        Route::get('/saya', 'formSaya')->name('-saya');
        Route::post('/saya/lapor', [GuruTidakHadirController::class, 'laporMandiri'])->name('.laporMandiri');
        Route::post('/{penugasanPengganti}/upload', 'upload')->name('.upload');
        Route::post('/{penugasanPengganti}/titip', 'titip')->name('.titip');
        Route::post('/{penugasanPengganti}/konfirmasi', 'konfirmasi')->name('.konfirmasi');
        Route::get('/{tugasKelas}/unduh', 'download')->name('.unduh');
        Route::delete('/{tugasKelas}', 'destroy')->name('.destroy');
    });
    // Fase 5 dihapus dari navigasi (keputusan FL) Ã¢â‚¬â€ redirect bookmark lama ke dashboard utama
    Route::middleware('modul:piket')->group(function () {
        Route::redirect('/piket/dashboard', '/dashboard')->name('piket.dashboard');
        Route::redirect('/piket/rekap', '/dashboard')->name('piket.rekap');
        Route::redirect('/piket/rekap/export', '/dashboard')->name('piket.rekap.export');
    });

    // Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬ Agenda Rapat / Notulen Rapat Ã¢â‚¬â€ admin/kurikulum/kepala atau guru sekretaris Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬
    Route::middleware('modul:agenda')->prefix('rapat')->name('rapat.')->controller(RapatController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/buat', 'create')->name('create');
        Route::post('/', 'store')->name('store');
        Route::get('/sekretaris', 'sekretaris')->name('sekretaris');
        Route::post('/sekretaris/{guru}/toggle', 'sekretarisToggle')->name('sekretaris.toggle');
        Route::get('/{rapat}', 'show')->name('show');
        Route::get('/{rapat}/edit', 'edit')->name('edit');
        Route::put('/{rapat}', 'update')->name('update');
        Route::delete('/{rapat}', 'destroy')->name('destroy');
        Route::get('/{rapat}/hadir', 'hadir')->name('hadir');
        Route::post('/{rapat}/hadir', 'hadirStore')->name('hadir.store');
        Route::get('/{rapat}/dokumentasi', 'dokumentasi')->name('dokumentasi');
        Route::post('/{rapat}/dokumentasi', 'dokumentasiStore')->name('dokumentasi.store');
        Route::delete('/{rapat}/dokumentasi/{dokumentasi}', 'dokumentasiDestroy')->name('dokumentasi.destroy');
        Route::get('/{rapat}/cetak', 'cetak')->name('cetak');
    });

    // Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬ Poin/Aturan (lama, ledger basis 100) Ã¢â‚¬â€ dua sistem, dipilih di Pengaturan Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬
    Route::middleware('modul:disiplin')->prefix('poin')->name('poin.')->group(function () {
        // Guard peran kini ditangani langsung di PoinController (RBAC)
        Route::group([], function () {
            Route::get('/', [PoinController::class, 'index'])->name('index');
            Route::get('/buat', [PoinController::class, 'create'])->name('create');
            Route::post('/', [PoinController::class, 'store'])->name('store');
            Route::get('/{aturan}/edit', [PoinController::class, 'edit'])->name('edit');
            Route::put('/{aturan}', [PoinController::class, 'update'])->name('update');
            Route::delete('/{aturan}', [PoinController::class, 'destroy'])->name('destroy');
            Route::get('/export', [PoinController::class, 'exportAturan'])->name('export');
            Route::get('/import', [PoinController::class, 'importForm'])->name('importForm');
            Route::post('/import', [PoinController::class, 'importAturan'])->name('import');

            Route::get('/siswa/{siswa}/buat', [PoinController::class, 'poinCreate'])->name('siswa.create');
            Route::post('/siswa/{siswa}', [PoinController::class, 'poinStore'])->name('siswa.store');
            Route::delete('/entri/{poin}', [PoinController::class, 'poinDelete'])->name('entri.delete');
            Route::get('/aturan-json', [PoinController::class, 'poinGetAturan'])->name('aturan.json');

            Route::get('/temp', [PoinController::class, 'tempIndex'])->name('temp.index');
            Route::get('/temp/riwayat', [PoinController::class, 'tempHistory'])->name('temp.history');
            Route::post('/temp/bulk', [PoinController::class, 'tempBulkUpdate'])->name('temp.bulkUpdate');
            Route::post('/temp/{temp}', [PoinController::class, 'tempUpdate'])->name('temp.update');

            Route::get('/dashboard', [PoinController::class, 'dashboard'])->name('dashboard');
        });

        // Lihat ringkasan poin siswa: admin/kesiswaan (semua kelas) + walikelas (kelasnya saja, disaring di controller)
        // Guard peran ditangani langsung di PoinController
        Route::group([], function () {
            Route::get('/siswa', [PoinController::class, 'poinIndex'])->name('siswa.index');
            Route::get('/siswa/{siswa}', [PoinController::class, 'poinShow'])->name('siswa.show');
            Route::get('/siswa/{siswa}/print', [PoinController::class, 'poinPrint'])->name('siswa.print');
        });

        // Pengajuan guru/walikelas/sekretaris Ã¢â‚¬â€ guard peran dilakukan di controller
        Route::get('/guru', [PoinController::class, 'guruIndex'])->name('guru.index');
        Route::get('/guru/{siswa}/buat', [PoinController::class, 'guruCreate'])->name('guru.create');
        Route::post('/guru/{siswa}', [PoinController::class, 'guruStore'])->name('guru.store');
        Route::get('/guru/riwayat', [PoinController::class, 'guruRiwayat'])->name('guru.riwayat');

        // Lihat sendiri (siswa/orangtua)
        Route::get('/saya', [PoinController::class, 'selfShow'])->name('self');
    });

    // Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬ P3: Pelanggaran, Prestasi, Partisipasi (baru, akumulatif per semester) Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬
    Route::middleware('modul:disiplin')->prefix('p3')->name('p3.')->group(function () {
        // Guard peran kini ditangani langsung di P3Controller (RBAC)
        Route::group([], function () {
            Route::get('/', [P3Controller::class, 'index'])->name('index');
            Route::get('/buat', [P3Controller::class, 'create'])->name('create');
            Route::post('/', [P3Controller::class, 'store'])->name('store');
            Route::get('/{kategori}/edit', [P3Controller::class, 'edit'])->name('edit');
            Route::put('/{kategori}', [P3Controller::class, 'update'])->name('update');
            Route::delete('/{kategori}', [P3Controller::class, 'destroy'])->name('destroy');
            Route::get('/kategori-json', [P3Controller::class, 'kategoriGet'])->name('kategori.json');

            Route::get('/siswa/{siswa}/buat', [P3Controller::class, 'createPoin'])->name('siswa.create');
            Route::post('/siswa/{siswa}', [P3Controller::class, 'storePoin'])->name('siswa.store');
            Route::get('/siswa/{siswa}/print', [P3Controller::class, 'printPoin'])->name('siswa.print');
            Route::get('/entri/{poin}/edit', [P3Controller::class, 'editPoin'])->name('entri.edit');
            Route::put('/entri/{poin}', [P3Controller::class, 'updatePoin'])->name('entri.update');
            Route::delete('/entri/{poin}', [P3Controller::class, 'deletePoin'])->name('entri.delete');

            Route::get('/temp', [P3Controller::class, 'tempIndex'])->name('temp.index');
            Route::get('/temp/riwayat', [P3Controller::class, 'tempHistory'])->name('temp.history');
            Route::put('/temp/{temp}/approve', [P3Controller::class, 'tempApprove'])->name('temp.approve');
            Route::put('/temp/{temp}/disapprove', [P3Controller::class, 'tempDisapprove'])->name('temp.disapprove');
        });

        // Lihat ringkasan P3 siswa: admin/kesiswaan (semua kelas) + walikelas (kelasnya saja, disaring di controller)
        // Guard peran ditangani langsung di P3Controller
        Route::group([], function () {
            Route::get('/siswa', [P3Controller::class, 'siswaIndex'])->name('siswa.index');
            Route::get('/siswa/{siswa}', [P3Controller::class, 'siswaShow'])->name('siswa.show');
        });

        Route::get('/guru', [P3Controller::class, 'guruIndex'])->name('guru.index');
        Route::get('/guru/{siswa}/buat', [P3Controller::class, 'guruCreate'])->name('guru.create');
        Route::post('/guru/{siswa}', [P3Controller::class, 'guruStore'])->name('guru.store');
        Route::get('/guru/riwayat', [P3Controller::class, 'guruRiwayat'])->name('guru.riwayat');

        Route::get('/saya', [P3Controller::class, 'selfShow'])->name('self');
    });

    // Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬ Rekapan Pemanggilan Orang Tua/Siswa: dicatat guru/kesiswaan, tanpa alur approval Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬
    Route::prefix('pemanggilan')->name('pemanggilan.')->controller(PemanggilanController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/buat', 'create')->name('create');
        Route::post('/', 'store')->name('store');
        Route::get('/cari-siswa', 'cariSiswa')->name('cari-siswa');
        Route::get('/riwayat-saya', 'guruRiwayat')->name('riwayat');
        Route::get('/saya', 'self')->name('self');
        Route::get('/{panggilan}', 'show')->name('show');
        Route::get('/{panggilan}/edit', 'edit')->name('edit');
        Route::put('/{panggilan}', 'update')->name('update');
        Route::delete('/{panggilan}', 'destroy')->name('destroy');
        Route::delete('/{panggilan}/dokumentasi/{dokumentasi}', 'dokumentasiDestroy')->name('dokumentasi.destroy');
    });

    // Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬ Absensi Siswa: admin (semua kelas) + wali kelas (kelasnya saja) Ã¢â‚¬â€ guard peran
    //     ditangani langsung di AbsensiController (canAccess('manage_absensi') || walikelas),
    //     JANGAN pasang middleware permission: di sini, nanti wali kelas dgn access role lain
    //     (mis. kesiswaan/guru) yg belum diberi izin manage_absensi malah keblokir duluan. Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬
    Route::middleware('modul:absensi')->group(function () {
        Route::get('/absensi', [AbsensiController::class, 'index'])->name('absensi.index');
        Route::post('/absensi', [AbsensiController::class, 'store'])->name('absensi.store');
        Route::get('/absensi/rekap', [AbsensiController::class, 'rekap'])->name('absensi.rekap');
        Route::get('/absensi/rekap/cetak', [AbsensiController::class, 'cetakRekap'])->name('absensi.rekap.cetak');

        // Registrasi wajah siswa: admin (semua kelas) + wali kelas (kelasnya saja) Ã¢â‚¬â€ guard
        // peran ditangani langsung di AbsensiController::wajah()/SiswaController::bisaKelolaWajah(),
        // sama pola dgn absensi.index di atas. JANGAN pasang middleware permission: di sini.
        Route::get('/absensi/wajah', [AbsensiController::class, 'wajah'])->name('absensi.wajah');
        Route::post('/siswa/{uuid}/wajah', [SiswaController::class, 'storeFace'])->name('siswa.face.store');
        Route::delete('/siswa/{uuid}/wajah', [SiswaController::class, 'destroyFace'])->name('siswa.face.destroy');

        // Validasi Wajah: admin (semua data) + wali kelas (kelasnya saja) Ã¢â‚¬â€ guard & scoping
        // ditangani di FaceController::accessScope(), sama pola dgn di atas. JANGAN pasang
        // middleware permission: di sini.
        Route::get('/wajah-galeri', [FaceController::class, 'gallery'])->name('wajah.galeri');
        Route::get('/wajah-ganda', [FaceController::class, 'duplicates'])->name('wajah.ganda');
        Route::get('/wajah-tak-terbaca', [FaceController::class, 'unreadable'])->name('wajah.takTerbaca');
    });

    // Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬ Wali Kelas: data siswa kelasnya, reset password, set sekretaris Ã¢â‚¬â€ guard peran
    //     ditangani langsung di WalikelasController/NilaiController (cek relasi guru->walikelas,
    //     bukan access role), sama seperti Absensi di atas. JANGAN pasang role: di sini. Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬
    Route::prefix('walikelas')->name('walikelas.')->group(function () {
        Route::get('/siswa', [WalikelasController::class, 'siswaIndex'])->name('siswa.index');
        Route::get('/siswa/{siswa}', [WalikelasController::class, 'siswaShow'])->name('siswa.show');
        Route::post('/siswa/{siswa}/reset', [WalikelasController::class, 'resetSiswa'])->name('siswa.reset');
        Route::post('/siswa/{siswa}/reset-ortu', [WalikelasController::class, 'resetOrangtua'])->name('siswa.resetOrtu');
        Route::get('/sekretaris', [WalikelasController::class, 'sekretarisForm'])->name('sekretaris.form');
        Route::post('/sekretaris', [WalikelasController::class, 'sekretarisStore'])->name('sekretaris.store');
        // Kokurikuler (FL 04-12-2026): deskripsi per siswa per semester aktif → tercetak di rapor.
        Route::middleware('modul:kokurikuler')->group(function () {
            Route::get('/kokurikuler', [WalikelasController::class, 'kokurikulerIndex'])->name('kokurikuler.index');
            Route::post('/kokurikuler', [WalikelasController::class, 'kokurikulerSimpan'])->name('kokurikuler.simpan');
        });
                Route::get('/nilai', [NilaiController::class, 'walikelasNilaiIndex'])->name('nilai.index');
        Route::get('/ruang-kelas', [WalikelasController::class, 'ruangKelasIndex'])->name('ruang_kelas.index');
        Route::get('/ruang-kelas/{classroom:class_code}', [WalikelasController::class, 'ruangKelasShow'])->name('ruang_kelas.show');
        Route::get('/ruang-kelas/{classroom:class_code}/tugas/{assignmentUuid}', [WalikelasController::class, 'ruangKelasAssignment'])->name('ruang_kelas.assignment');
    });
    // Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬ Admin Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬
    Route::middleware('permission:manage_users')->group(function () {
        // Guru
        Route::get('/guru/import/kredensial', [GuruController::class, 'importKredensial'])->name('guru.import.kredensial');
        Route::get('/guru/import/template', [GuruController::class, 'downloadTemplate'])->name('guru.import.template');


        // Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬ Alumni Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬
        Route::middleware('modul:alumni')->group(function () {
            Route::get('/alumni', [AlumniController::class, 'index'])->name('alumni.index');
            Route::post('/alumni/luluskan', [AlumniController::class, 'luluskan'])->name('alumni.luluskan');
        });

        Route::get('/guru/template', [GuruController::class, 'template'])->name('guru.template');
        Route::get('/guru/import', [GuruController::class, 'importForm'])->name('guru.import.form');
        Route::post('/guru/import', [GuruController::class, 'import'])->name('guru.import');
        Route::get('/guru/ngajar-tanpa-guru', [GuruController::class, 'ngajarTanpaGuru'])->name('guru.ngajar-tanpa-guru');
        Route::post('/guru/ngajar-tanpa-guru/bulk-ganti', [GuruController::class, 'bulkGantiGuruNgajar'])->name('guru.ngajar-tanpa-guru.bulk-ganti');
        Route::post('/guru/ngajar-tanpa-guru/{uuid}/ganti', [GuruController::class, 'gantiGuruNgajar'])->name('guru.ngajar-tanpa-guru.ganti');
        Route::delete('/guru/ngajar-tanpa-guru/{uuid}/hapus', [GuruController::class, 'hapusNgajarTanpaGuru'])->name('guru.ngajar-tanpa-guru.hapus');
        Route::resource('/guru', GuruController::class);
        Route::post('/guru/{uuid}/reset', [GuruController::class, 'reset'])->name('guru.reset');
        Route::get('/guru/{uuid}/pelajaran', [GuruController::class, 'pelajaran'])->name('guru.pelajaran');
        Route::post('/guru/{uuid}/pelajaran', [GuruController::class, 'ngajar'])->name('guru.ngajar');
        Route::delete('/guru/pelajaran/{uuid}/hapus', [GuruController::class, 'hapusNgajar'])->name('guru.hapusNgajar');
        Route::post('/guru/pelajaran/{uuid}/transfer', [GuruController::class, 'transferNgajar'])->name('guru.transferNgajar');

        // Kelas
        Route::resource('/kelas', KelasController::class)->except('show');
        Route::get('/kelas/{uuid}/walikelas', [KelasController::class, 'showWalikelas'])->name('kelas.showWalikelas');
        Route::post('/kelas/{uuid}/walikelas', [KelasController::class, 'walikelas'])->name('kelas.walikelas');
        Route::get('/kelas/setKelas', [KelasController::class, 'setKelasSiswa'])->name('kelas.setKelas');
        Route::post('/kelas/{uuid}/saveRombel', [KelasController::class, 'saveRombel'])->name('kelas.saveRombel');
        Route::get('/kelas/setKelas/histori', [KelasController::class, 'historiRombel'])->name('kelas.historiRombel');
        Route::post('/kelas/setKelas/histori/{uuid}/hapus', [KelasController::class, 'historiHapus'])->name('kelas.historiHapus');

        // Siswa
        Route::resource('/siswa', SiswaController::class);
        Route::post('/siswa/{uuid}/reset/siswa', [SiswaController::class, 'resetSiswa'])->name('siswa.reset');
        Route::post('/siswa/{uuid}/reset/ortu', [SiswaController::class, 'resetOrangtua'])->name('siswa.resetOrtu');
        Route::post('/siswa/{uuid}/username/ortu', [SiswaController::class, 'updateUsernameOrtu'])->name('siswa.usernameOrtu');
        Route::post('/siswa/reset-massal', [SiswaController::class, 'resetBulk'])->name('siswa.reset.bulk');
        Route::get('/siswa/reset-massal/kredensial', [SiswaController::class, 'resetBulkKredensial'])->name('siswa.reset.bulk.kredensial');

        // Pelajaran (semua AJAX, tanpa halaman create/edit terpisah)
        Route::get('/pelajaran', [PelajaranController::class, 'index'])->name('pelajaran.index');
        Route::post('/pelajaran', [PelajaranController::class, 'store'])->name('pelajaran.store');
        Route::put('/pelajaran/{uuid}', [PelajaranController::class, 'update'])->name('pelajaran.update');
        Route::delete('/pelajaran/{uuid}', [PelajaranController::class, 'destroy'])->name('pelajaran.destroy');
        Route::post('/pelajaran/sorting', [PelajaranController::class, 'sorting'])->name('pelajaran.sorting');
        Route::patch('/pelajaran/{uuid}/tampil-rapor', [PelajaranController::class, 'tampilRapor'])->name('pelajaran.tampilRapor');

        // Import Siswa
        Route::get('/siswa/import', [SiswaController::class, 'importForm'])->name('siswa.importForm');
        Route::post('/siswa/import', [SiswaController::class, 'import'])->name('siswa.import');
        Route::get('/siswa/import/template', [SiswaController::class, 'downloadTemplate'])->name('siswa.template');
        Route::get('/siswa/import/kredensial', [SiswaController::class, 'importKredensial'])->name('siswa.import.kredensial');

        // Kartu Pelajar Digital Ã¢â‚¬â€ kelola per siswa (admin)
        Route::middleware('modul:kartu_pelajar')->group(function () {
            Route::get('/kartu-pelajar/kelola', [KartuPelajarController::class, 'kelola'])->name('kartu-pelajar.kelola');
            Route::get('/kartu-pelajar/kelola/cetak', [KartuPelajarController::class, 'cetakTingkat'])->name('kartu-pelajar.cetak');
            Route::post('/kartu-pelajar/kelola/{siswa}', [KartuPelajarController::class, 'store'])->name('kartu-pelajar.store');
            Route::get('/kartu-pelajar/kelola/{siswa}/lihat', [KartuPelajarController::class, 'lihatAdmin'])->name('kartu-pelajar.kelola.lihat');
            Route::delete('/kartu-pelajar/kelola/{siswa}', [KartuPelajarController::class, 'destroy'])->name('kartu-pelajar.destroy');
        });

        // Kartu ID Guru Ã¢â‚¬â€ generate kartu identitas guru otomatis (admin)
        Route::get('/kartu-guru', [\App\Http\Controllers\KartuGuruController::class, 'kelola'])->name('kartu-guru.kelola');
        Route::get('/kartu-guru/cetak', [\App\Http\Controllers\KartuGuruController::class, 'cetakSemua'])->name('kartu-guru.cetak');
        Route::post('/kartu-guru/{guru}/foto', [\App\Http\Controllers\KartuGuruController::class, 'fotoStore'])->name('kartu-guru.foto');
        Route::delete('/kartu-guru/{guru}/foto', [\App\Http\Controllers\KartuGuruController::class, 'fotoHapus'])->name('kartu-guru.foto.hapus');
        Route::get('/kartu-guru/{guru}/lihat', [\App\Http\Controllers\KartuGuruController::class, 'lihat'])->name('kartu-guru.lihat');
    });

    // Kartu ID digital milik guru sendiri Ã¢â‚¬â€ akun guru mana pun (bukan hanya manage_users)
    Route::get('/kartu-saya', [\App\Http\Controllers\KartuGuruController::class, 'self'])->name('kartu-guru.self');
    // PDF kartu milik guru yg login (tombol "Unduh Kartu" di /kartu-saya). Dulu menautkan ke
    // kartu-guru.lihat yg khusus admin (manage_users) → guru dapat 403.
    Route::get('/kartu-saya/pdf', [\App\Http\Controllers\KartuGuruController::class, 'pdfSaya'])->name('kartu-guru.saya.pdf');

    // Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬ Cetak Data (admin only) Ã¢â‚¬â€ export Excel siswa/guru/kelas/absensi guru/agenda/nilai Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬
    Route::middleware(['role:admin', 'modul:cetak'])->prefix('cetak')->name('cetak.')->controller(CetakController::class)->group(function () {
        Route::get('/siswa', 'siswa')->name('siswa.index');
        Route::get('/siswa/{params}', 'cetakSiswa')->name('siswa.excel');
        Route::get('/guru', 'guru')->name('guru.index');
        Route::get('/guru/unduh', 'cetakGuru')->name('guru.excel');
        Route::get('/kelas', 'kelas')->name('kelas.index');
        Route::get('/kelas/unduh', 'cetakKelas')->name('kelas.excel');
        Route::get('/absensi-guru', 'absensiGuru')->name('absensiGuru.index');
        Route::get('/absensi-guru/unduh', 'cetakAbsensiGuru')->name('absensiGuru.excel');
        Route::get('/agenda', 'agenda')->name('agenda.index');
        Route::get('/agenda/unduh', 'cetakAgenda')->name('agenda.excel');
        Route::get('/buku-batas', 'bukuBatas')->name('bukuBatas.index');
        Route::get('/buku-batas/unduh', 'cetakBukuBatas')->name('bukuBatas.excel');
        Route::get('/formatif', 'formatif')->name('formatif.index');
        Route::get('/formatif/{params}', 'cetakFormatif')->name('formatif.excel');
        Route::get('/sumatif', 'sumatif')->name('sumatif.index');
        Route::get('/sumatif/{params}', 'cetakSumatif')->name('sumatif.excel');
        // nama route "nilaiRapor" (bukan "rapor") supaya tidak bentrok dgn cetak.rapor.index (Cetak Rapor/CetakRaporController)
        Route::get('/rapor', 'rapor')->name('nilaiRapor.index');
        Route::get('/rapor/{params}', 'cetakRapor')->name('nilaiRapor.excel');
        Route::get('/pas', 'pas')->name('pas.index');
        Route::get('/pas/{params}', 'cetakPas')->name('pas.excel');
        Route::get('/penjabaran', 'penjabaran')->name('penjabaran.index');
        Route::get('/penjabaran/{params}', 'cetakPenjabaran')->name('penjabaran.excel');
    });

    Route::middleware(['permission:manage_jadwal', 'modul:akademik'])->group(function () {
        // Jadwal Pelajaran Ã¢â‚¬â€ editor grid per hari + generate + master jam
        Route::get('/jadwal', [JadwalController::class, 'index'])->name('jadwal.index');
        Route::get('/jadwal/kelas', [JadwalController::class, 'kelasView'])->name('jadwal.kelas');
        Route::get('/jadwal/jp', [JadwalController::class, 'jpForm'])->name('jadwal.jp');
        Route::post('/jadwal/jp', [JadwalController::class, 'jpSave'])->name('jadwal.jp.save');
        Route::post('/jadwal/cell', [JadwalController::class, 'saveCell'])->name('jadwal.cell.save');
        Route::delete('/jadwal/cell', [JadwalController::class, 'clearCell'])->name('jadwal.cell.clear');
        Route::post('/jadwal/generate', [JadwalController::class, 'generate'])->name('jadwal.generate');
        Route::post('/jadwal/jam', [JadwalController::class, 'jamStore'])->name('jadwal.jam.store');
        Route::post('/jadwal/jam/copy', [JadwalController::class, 'jamCopy'])->name('jadwal.jam.copy');
        Route::delete('/jadwal/jam/{uuid}', [JadwalController::class, 'jamDestroy'])->name('jadwal.jam.destroy');

    });

    Route::middleware(['permission:manage_absensi', 'modul:absensi'])->group(function () {
        // Absensi wajah guru (registrasi wajah siswa dipindah ke grup modul:absensi di atas
        // supaya wali kelas juga bisa akses, scoped ke kelasnya)
        Route::get('/absensi/wajah-guru', [AbsensiController::class, 'wajahGuru'])->name('absensi.wajah-guru');

        // Presensi Guru (koreksi manual + rekap Ã¢â‚¬â€ TIDAK termasuk scan/mark, lihat grup kiosk publik di atas)
        Route::get('/presensi-guru', [PresensiGuruController::class, 'index'])->name('presensi-guru.index');
        Route::post('/presensi-guru', [PresensiGuruController::class, 'store'])->name('presensi-guru.store');
        Route::get('/presensi-guru/rekap', [PresensiGuruController::class, 'rekap'])->name('presensi-guru.rekap');
        Route::get('/presensi-guru/jam-pulang', [PresensiGuruController::class, 'jamPulang'])->name('presensi-guru.jamPulang.index');
        Route::post('/presensi-guru/jam-pulang', [PresensiGuruController::class, 'jamPulangUpdate'])->name('presensi-guru.jamPulang.update');
        Route::post('/guru/{uuid}/wajah', [GuruController::class, 'storeFace'])->name('guru.face.store');
        Route::delete('/guru/{uuid}/wajah', [GuruController::class, 'destroyFace'])->name('guru.face.destroy');
        Route::get('/qr-absensi/cetak', [QrAbsensiController::class, 'cetak'])->name('qr.cetak');

    });

    // Kedua sakelar Mode Ujian memakai otorisasi khusus di SettingController.
    Route::post('/settings/mode-ujian/toggle', [SettingController::class, 'toggleModeUjian'])->name('setting.mode-ujian.toggle');

    Route::middleware('permission:manage_settings')->group(function () {
        // Setting
        Route::controller(SettingController::class)->prefix('settings')->group(function () {
            Route::get('/', 'index')->name('setting.index');
            Route::post('/semester', 'updateSemester')->name('setting.semester');
            Route::post('/semester/store', 'storeSemester')->name('setting.semester.store');
            Route::post('/identitas', 'setIdentitasSekolah')->name('setting.identitas');
            Route::post('/login-background', 'setLoginBackground')->name('setting.loginBackground');
            Route::post('/jenjang-sekolah', 'setJenjangSekolah')->name('setting.jenjangSekolah');
            Route::post('/tampilan', 'setTampilan')->name('setting.tampilan');
            Route::post('/media-sosial', 'setMediaSosial')->name('setting.mediaSosial');
            Route::post('/poin-terlambat', 'setPoinTerlambat')->name('setting.poinTerlambat');
            Route::post('/waktu-terlambat', 'setWaktuTerlambat')->name('setting.waktuTerlambat');
            Route::post('/mapel-rapor', 'setMapelRapor')->name('setting.mapelRapor');
            Route::post('/tanggal-rapor', 'setTanggalRapor')->name('setting.tanggalRapor');
            Route::post('/urutan-rapor', 'setUrutanRapor')->name('setting.urutanRapor');
            Route::post('/cara-absensi', 'setCaraAbsensi')->name('setting.caraAbsensi');
            Route::post('/scan-kiosk-mode', 'setScanKioskMode')->name('setting.scanKioskMode');
            Route::post('/face-engine', 'setFaceEngine')->name('setting.faceEngine');
            Route::post('/wajib-daftar-wajah', 'setWajibDaftarWajah')->name('setting.wajibDaftarWajah');
            Route::post('/face-reset-all', 'resetAllFaceVerification')->name('setting.faceResetAll');
            Route::post('/kiosk-token/regenerate', 'regenerateKioskToken')->name('setting.kioskToken.regenerate');
            Route::post('/agenda-wajib-pulang', 'setAgendaWajibPulang')->name('setting.agendaWajibPulang');
            Route::post('/polling-nonaktif', 'setPollingNonaktif')->name('setting.pollingNonaktif');
            Route::post('/jenis-aturan', 'setJenisAturan')->name('setting.jenisAturan');
            Route::post('/poin-terlambat-aturan', 'setPoinTerlambatAturan')->name('setting.poinTerlambatAturan');
            Route::post('/lokasi-qr', 'setLokasiQr')->name('setting.lokasiQr');
            Route::post('/qr-token-tetap/regenerate', 'regenerateQrTokenTetap')->name('setting.qrTokenTetap.regenerate');
            Route::post('/rumus-rapor', 'setRumusRapor')->name('setting.rumusRapor');
            Route::post('/walikelas-lihat-nilai', 'setWalikelasLihatNilai')->name('setting.walikelasLihatNilai');
            Route::get('/penjabaran', 'penjabaran')->name('setting.penjabaran');
            Route::post('/penjabaran', 'penjabaranSave')->name('setting.penjabaran.save');
            Route::post('/tp-range', 'setTpRange')->name('setting.tpRange');
            Route::get('/kop-rapor', 'kopRapor')->name('setting.kopRapor');
            Route::post('/kop-rapor', 'kopRaporSave')->name('setting.kopRapor.save');

            // Unduh Aplikasi (upload APK + Installer Windows)
            Route::post('/app-download', 'setAppDownload')->name('setting.appDownload');
            Route::post('/fitur', 'updateFitur')->name('setting.fitur');
            Route::post('/integrasi', 'updateIntegrasi')->name('setting.integrasi');

            // Role Permissions
            Route::get('/roles', 'roles')->name('setting.roles');
            Route::post('/roles', 'rolesSave')->name('setting.roles.save');
        });
    });

    // Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬ Info Pembaruan Aplikasi (kelola konten) Ã¢â‚¬â€ admin saja, dicek juga di controller Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬
    Route::middleware('permission:manage_settings')->prefix('pembaruan')->name('pembaruan.')->controller(AppUpdateController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/buat', 'create')->name('create');
        Route::post('/', 'store')->name('store');
        Route::get('/{update}/edit', 'edit')->name('edit');
        Route::put('/{update}', 'update')->name('update');
        Route::delete('/{update}', 'destroy')->name('destroy');
    });

    // Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬ Unduh Aplikasi: halaman & unduhan untuk SEMUA pengguna login Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬
    Route::controller(AppDownloadController::class)->group(function () {
        Route::get('/unduh-aplikasi', 'page')->name('app.download');
        Route::get('/unduh-aplikasi/{platform}', 'download')->name('app.download.file');
    });

    // Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬ Popup "Apa yang Baru": lihat riwayat & dismiss untuk SEMUA pengguna login Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬
    Route::get('/pembaruan/riwayat', [AppUpdateController::class, 'riwayat'])->name('pembaruan.riwayat');
    Route::post('/pembaruan/dismiss', [AppUpdateController::class, 'dismiss'])->name('pembaruan.dismiss');

    // Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬ Kartu Pelajar Digital: milik siswa yang login Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬
    Route::middleware('modul:kartu_pelajar')->controller(KartuPelajarController::class)->group(function () {
        Route::get('/kartu-pelajar', 'self')->name('kartu-pelajar.self');
        Route::get('/kartu-pelajar/lihat', 'lihatSelf')->name('kartu-pelajar.lihat');
        Route::get('/kartu-pelajar/unduh', 'unduhSelf')->name('kartu-pelajar.unduh');
    });

    // Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬ Akses Jadwal per Guru (Admin + Ekstra Role) Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬
    Route::middleware(['role:admin,kurikulum,kepala,kesiswaan,sapras,guru,walikelas', 'modul:akademik'])->group(function () {
        Route::get('/jadwal/guru', [JadwalController::class, 'guruView'])->name('jadwal.guru');
    });

    // Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬ Ujian (formal: Harian/PTS/PAS/UAS) Ã¢â‚¬â€ modul terpisah dari Ruang Kelas/
    // Arena Belajar. Akses guru per-Ngajar ditegakkan di UjianPolicy, bukan di sini. Ã¢â€â‚¬Ã¢â€â‚¬
    Route::middleware('modul:ujian')->prefix('ujian')->name('ujian.')->group(function () {
        // Authoring (guru/admin/kurikulum)
        Route::get('/', function (\Illuminate\Http\Request $request, UjianController $controller) {
            return match ($request->user()->access) {
                'siswa' => redirect()->route('ujian.siswa.index'),
                'orangtua', 'ortu' => redirect()->route('dashboard'),
                default => $controller->index($request),
            };
        })->name('index');
        Route::post('/mode-ujian/toggle', [SettingController::class, 'toggleModeUjian'])->name('mode-ujian.toggle');
        Route::get('/buat', [UjianController::class, 'create'])->name('create');
        Route::post('/', [UjianController::class, 'store'])->middleware('throttle:30,1')->name('store');

        // Siswa (pengerjaan) Ã¢â‚¬â€ WAJIB didaftarkan SEBELUM '/{ujian}' di bawah: '/saya'
        // adalah path statis satu-segmen yg bentuknya sama dgn wildcard {ujian}, jadi
        // kalau didaftar SETELAHNYA, Laravel akan salah cocokkan "saya" sbg UUID ujian
        // (404 model-not-found) dan handler ini tak akan pernah tercapai.
        Route::get('/saya', [UjianSiswaController::class, 'index'])->name('siswa.index');
        Route::get('/{ujian}/mulai', [UjianSiswaController::class, 'gate'])->name('siswa.gate');
        Route::post('/{ujian}/mulai', [UjianSiswaController::class, 'start'])->middleware('throttle:10,1,ujian-mulai')->name('siswa.start');
        Route::get('/{ujian}/kerjakan/{attempt}', [UjianSiswaController::class, 'kerjakan'])->name('siswa.kerjakan');
        Route::post('/{ujian}/kerjakan/{attempt}/jawab', [UjianSiswaController::class, 'simpanJawaban'])->middleware('throttle:60,1')->name('siswa.jawab');
        Route::post('/{ujian}/kerjakan/{attempt}/shell', [UjianSiswaController::class, 'handshakeShell'])->middleware('throttle:30,1')->name('siswa.shell');
        Route::post('/{ujian}/kerjakan/{attempt}/seb', [UjianSiswaController::class, 'verifikasiSeb'])->middleware('throttle:30,1')->name('siswa.seb');
        Route::post('/{ujian}/kerjakan/{attempt}/lanjut', [UjianSiswaController::class, 'lanjut'])->middleware('throttle:120,1')->name('siswa.lanjut');
        Route::post('/{ujian}/kerjakan/{attempt}/sinkron-batch', [UjianSiswaController::class, 'sinkronBatch'])->middleware('throttle:120,1')->name('siswa.sinkronBatch');
        Route::get('/{ujian}/kerjakan/{attempt}/status', [UjianSiswaController::class, 'status'])->middleware('throttle:360,1')->name('siswa.status');
        Route::post('/{ujian}/kerjakan/{attempt}/keluar-fullscreen', [UjianSiswaController::class, 'laporKeluar'])->middleware('throttle:30,1')->name('siswa.keluar');
        Route::post('/{ujian}/kerjakan/{attempt}/kumpul', [UjianSiswaController::class, 'submit'])->middleware('throttle:10,1,ujian-kumpul')->name('siswa.submit');
        Route::get('/{ujian}/hasil-saya/{attempt}', [UjianSiswaController::class, 'hasil'])->name('siswa.hasil');

        // Paket (folder periode ujian: Ruangan/Jadwal/Pengawas) Ã¢â‚¬â€ SEMUA static-prefixed
        // segments di sini WAJIB didaftarkan sebelum '/{ujian}' wildcard di bawah, persis
        // alasan '/saya' di atas: '/paket', '/ruangan-saya', '/ruangan/{ruangan}' berbentuk
        // sama dgn {ujian} kalau didaftarkan belakangan, jadi salah tercocok & 404.
        Route::get('/paket', [UjianPaketController::class, 'index'])->name('paket.index');
        Route::get('/paket/buat', [UjianPaketController::class, 'create'])->name('paket.create');
        Route::post('/paket', [UjianPaketController::class, 'store'])->name('paket.store');
        Route::get('/paket/{paket}', [UjianPaketController::class, 'show'])->name('paket.show');
        Route::post('/paket/{paket}/update', [UjianPaketController::class, 'update'])->name('paket.update');
        Route::delete('/paket/{paket}', [UjianPaketController::class, 'destroy'])->name('paket.destroy');
        Route::post('/paket/{paket}/terbitkan-semua', [UjianPaketController::class, 'publishAll'])->name('paket.publishAll');
        Route::post('/paket/{paket}/tambah-ujian', [UjianPaketController::class, 'tambahUjian'])->name('paket.tambahUjian');
        Route::post('/paket/{paket}/lepas-ujian/{ujian}', [UjianPaketController::class, 'lepasUjian'])->name('paket.lepasUjian');

        // Rekap Harian Berita Acara (seluruh ruangan)
        Route::get('/rekap', [\App\Http\Controllers\UjianRekapController::class, 'index'])->name('rekap.index');
        Route::get('/rekap/cetak', [\App\Http\Controllers\UjianRekapController::class, 'cetak'])->name('rekap.cetak');
        Route::get('/rekap/cetak-bulk-ba', [\App\Http\Controllers\UjianRekapController::class, 'cetakBulkBa'])->name('rekap.cetakBulkBa');
        Route::get('/rekap/cetak-bulk-dh', [\App\Http\Controllers\UjianRekapController::class, 'cetakBulkDh'])->name('rekap.cetakBulkDh');
        // Admin/pengelola ujian mengoreksi/menghapus BA yg diisi guru (hak akses = halaman Rekap)
        Route::get('/rekap/berita-acara/{beritaAcara}/edit', [\App\Http\Controllers\UjianRekapController::class, 'editBa'])->name('rekap.ba.edit');
        Route::get('/rekap/berita-acara/{beritaAcara}/cetak', [\App\Http\Controllers\UjianRekapController::class, 'cetakRuangBa'])->name('rekap.ba.cetak');
        Route::put('/rekap/berita-acara/{beritaAcara}', [\App\Http\Controllers\UjianRekapController::class, 'updateBa'])->name('rekap.ba.update');
        Route::delete('/rekap/berita-acara/{beritaAcara}', [\App\Http\Controllers\UjianRekapController::class, 'destroyBa'])->name('rekap.ba.destroy');

        Route::post('/paket/{paket}/ruangan', [UjianRuanganController::class, 'store'])->name('paket.ruangan.store');
        Route::post('/paket/{paket}/ruangan/{ruangan}/update', [UjianRuanganController::class, 'update'])->name('paket.ruangan.update');
        Route::delete('/paket/{paket}/ruangan/{ruangan}', [UjianRuanganController::class, 'destroy'])->name('paket.ruangan.destroy');
        Route::get('/paket/{paket}/ruangan/{ruangan}', [UjianRuanganController::class, 'show'])->name('paket.ruangan.show');
        Route::get('/paket/{paket}/ruangan/{ruangan}/cetak', [UjianRuanganController::class, 'cetak'])->name('paket.ruangan.cetak');
        Route::post('/paket/{paket}/ruangan/{ruangan}/peserta', [UjianRuanganController::class, 'syncPeserta'])->name('paket.ruangan.peserta');
        Route::post('/paket/{paket}/ruangan/{ruangan}/pengawas', [UjianRuanganController::class, 'tambahPengawas'])->name('paket.ruangan.pengawas.store');
        Route::delete('/paket/{paket}/ruangan/{ruangan}/pengawas/{pengawas}', [UjianRuanganController::class, 'hapusPengawas'])->name('paket.ruangan.pengawas.destroy');
        Route::delete('/paket/{paket}/ruangan/{ruangan}/peserta/{peserta}', [UjianRuanganController::class, 'lepasPeserta'])->name('paket.ruangan.peserta.destroy');

        Route::post('/paket/{paket}/jadwal', [UjianJadwalController::class, 'store'])->name('paket.jadwal.store');
        Route::post('/paket/{paket}/jadwal/{jadwal}/update', [UjianJadwalController::class, 'update'])->name('paket.jadwal.update');
        Route::delete('/paket/{paket}/jadwal/{jadwal}', [UjianJadwalController::class, 'destroy'])->name('paket.jadwal.destroy');

        // Titik masuk scan QR ruangan (satu QR per ruangan, ditempel fisik) Ã¢â‚¬â€ siswa scan utk
        // catat hadir sendiri, guru scan utk masuk monitor (guru mana pun boleh, asal ruangan
        // ini py jadwal ujian hari itu; lihat UjianRuanganPolicy::awasi()).
        Route::get('/ruangan/{ruangan}/scan', [UjianRuanganScanController::class, 'scan'])->name('ruangan.scan');

        // Halaman pengawas ("1 halaman" reset-kunci + daftar hadir + berita acara) Ã¢â‚¬â€ bukan
        // nested di bawah /paket krn guru pengawas navigasi langsung ke sini, tak perlu tahu
        // struktur paketnya.
        Route::get('/ruangan-saya', [UjianRuanganMonitorController::class, 'daftarRuanganSaya'])->name('ruangan.saya');
        Route::get('/ruangan/{ruangan}', [UjianRuanganMonitorController::class, 'show'])->name('ruangan.monitor');
        Route::get('/ruangan/{ruangan}/data', [UjianRuanganMonitorController::class, 'poll'])->middleware('throttle:360,1')->name('ruangan.poll');
        Route::post('/ruangan/{ruangan}/buka-kunci/{attempt}', [UjianRuanganMonitorController::class, 'bukaKunci'])->name('ruangan.bukaKunci');
        // Berita Acara + Daftar Hadir digabung jadi satu modal per sesi (satu submit utk
        // keduanya sekaligus) Ã¢â‚¬â€ ganti dari 2 route terpisah (ruangan.hadir/ruangan.beritaAcara).
        Route::post('/ruangan/{ruangan}/sesi/{sesi}', [UjianRuanganMonitorController::class, 'simpanSesi'])->name('ruangan.sesi.simpan');
        Route::get('/ruangan/{ruangan}/sesi/{sesi}/hadir/cetak', [UjianRuanganMonitorController::class, 'cetakHadir'])->name('ruangan.sesi.hadir.cetak');
        Route::post('/ruangan/{ruangan}/berita-acara/adhoc/{beritaAcara?}', [UjianRuanganMonitorController::class, 'simpanAdhoc'])->name('ruangan.beritaAcara.adhoc');
        Route::get('/ruangan/{ruangan}/berita-acara/{beritaAcara}/hadir/cetak', [UjianRuanganMonitorController::class, 'cetakHadirAdhoc'])->name('ruangan.beritaAcara.hadir.cetak');
        Route::get('/ruangan/{ruangan}/berita-acara/{beritaAcara}/cetak', [UjianRuanganMonitorController::class, 'cetakBeritaAcara'])->name('ruangan.beritaAcara.cetak');

                Route::post('/restore', [\App\Http\Controllers\UjianBackupController::class, 'restore'])->name('restore');
        Route::post('/{ujian}/backup', [\App\Http\Controllers\UjianBackupController::class, 'backup'])->name('backup');
        Route::post('/{ujian}/reset-total', [UjianController::class, 'resetTotal'])->name('resetTotal');
        Route::get('/{ujian}', [UjianController::class, 'show'])->name('show');
        Route::get('/{ujian}/susulan', [\App\Http\Controllers\UjianSusulanController::class, 'index'])->name('susulan.index');
        Route::post('/{ujian}/susulan', [\App\Http\Controllers\UjianSusulanController::class, 'store'])->name('susulan.store');
        Route::delete('/susulan/{susulan}', [\App\Http\Controllers\UjianSusulanController::class, 'destroy'])->name('susulan.destroy');
        Route::get('/{ujian}/edit', [UjianController::class, 'edit'])->name('edit');
        Route::get('/{ujian}/pratinjau', [UjianController::class, 'pratinjau'])->name('pratinjau');
        Route::get('/{ujian}/pretest', [\App\Http\Controllers\UjianPretestController::class, 'index'])->name('pretest.index');
        Route::put('/{ujian}/pretest', [\App\Http\Controllers\UjianPretestController::class, 'update'])->name('pretest.update');
        Route::post('/{ujian}/pretest/toggle', [\App\Http\Controllers\UjianPretestController::class, 'toggle'])->name('pretest.toggle');
        Route::post('/{ujian}/pretest/regenerate', [\App\Http\Controllers\UjianPretestController::class, 'regenerateToken'])->name('pretest.regenerate');
        Route::get('/{ujian}/pretest/peserta/{peserta}', [\App\Http\Controllers\UjianPretestController::class, 'pesertaDetail'])->name('pretest.peserta.detail');
        Route::delete('/{ujian}/pretest/peserta/{peserta}', [\App\Http\Controllers\UjianPretestController::class, 'destroyPeserta'])->name('pretest.peserta.destroy');
        Route::post('/{ujian}/pretest/reset', [\App\Http\Controllers\UjianPretestController::class, 'resetSemuaPeserta'])->name('pretest.peserta.reset');
        Route::get('/{ujian}/pretest/cetak-analisis', [\App\Http\Controllers\UjianPretestController::class, 'cetakAnalisis'])->name('pretest.cetak-analisis');
        Route::get('/{ujian}/pretest/unduh-analisis', [\App\Http\Controllers\UjianPretestController::class, 'unduhAnalisis'])->name('pretest.unduh-analisis');
        Route::get('/{ujian}/pengaturan', [UjianController::class, 'editPengaturan'])->name('pengaturan.edit');
        Route::post('/{ujian}/update', [UjianController::class, 'update'])->name('update');
        Route::post('/{ujian}/kelas', [UjianController::class, 'syncKelas'])->name('kelas.sync');
        Route::post('/{ujian}/terbit', [UjianController::class, 'publish'])->name('publish');
        Route::post('/{ujian}/tutup', [UjianController::class, 'close'])->name('close');
        Route::post('/{ujian}/buka-kembali', [UjianController::class, 'reopen'])->name('reopen');
        Route::post('/{ujian}/kelas/{ujianKelas}/token-baru', [UjianController::class, 'regenerateToken'])->name('kelas.token');
        Route::post('/{ujian}/kelas/{ujianKelas}/pengampu', [UjianController::class, 'setPengampu'])->name('kelas.pengampu');
        Route::post('/{ujian}/kelas/pengampu', [UjianController::class, 'setPengampuBatch'])->name('kelas.pengampu.batch');
        Route::post('/{ujian}/token-baru', [UjianController::class, 'regenerateSemuaToken'])->name('token.reset');
        Route::delete('/{ujian}', [UjianController::class, 'destroy'])->name('destroy');

        Route::get('/soal/template', [UjianSoalController::class, 'template'])->name('soal.template');
        Route::post('/unggah-gambar', [UjianSoalController::class, 'uploadGambar'])->middleware('throttle:30,1')->name('soal.unggah-gambar');
        Route::get('/{ujian}/soal/export', [UjianSoalController::class, 'export'])->name('soal.export');
        Route::get('/{ujian}/soal/cetak', [UjianSoalController::class, 'cetak'])->name('soal.cetak');
        Route::post('/{ujian}/soal/import', [UjianSoalController::class, 'import'])->name('soal.import');
        Route::get('/{ujian}/soal/sumber', [UjianSoalController::class, 'daftarSumberUjian'])->name('soal.sumber');
        Route::post('/{ujian}/soal/salin', [UjianSoalController::class, 'salinDariUjian'])->name('soal.salin');
        Route::post('/{ujian}/soal', [UjianSoalController::class, 'store'])->name('soal.store');
        Route::post('/{ujian}/soal/{soal}/update', [UjianSoalController::class, 'update'])->name('soal.update');
        Route::delete('/{ujian}/soal/{soal}', [UjianSoalController::class, 'destroy'])->name('soal.destroy');
        Route::get('/{ujian}/soal/{soal}/data', [UjianSoalController::class, 'data'])->name('soal.data');
        Route::post('/{ujian}/soal/urutkan', [UjianSoalController::class, 'reorder'])->name('soal.reorder');
        Route::post('/{ujian}/soal/sisipkan-bank', [UjianSoalController::class, 'sisipkanDariBank'])->name('soal.sisipkanBank');
        Route::post('/{ujian}/soal/{soal}/simpan-bank', [UjianSoalController::class, 'simpanKeBank'])->name('soal.simpanBank');

        Route::get('/{ujian}/analisis', [UjianAnalisisController::class, 'index'])->name('analisis.index');
        Route::get('/{ujian}/analisis/{ujianKelas}/unduh', [UjianAnalisisController::class, 'unduh'])->name('analisis.unduh');

        Route::get('/{ujian}/penilaian', [UjianGradingController::class, 'index'])->name('grading.index');
        Route::get('/{ujian}/penilaian/{attempt}', [UjianGradingController::class, 'show'])->name('grading.show');
        Route::post('/{ujian}/penilaian/{attempt}', [UjianGradingController::class, 'store'])->name('grading.store');

        Route::get('/{ujian}/hasil', [UjianController::class, 'hasil'])->name('hasil.index');
        Route::get('/{ujian}/hasil/siswa/{siswa}', [UjianController::class, 'hasilDetail'])->name('hasil.detail');
        Route::post('/{ujian}/hasil/{attempt}/transfer-ulang', [UjianController::class, 'transferUlang'])->name('hasil.transferUlang');
        Route::post('/{ujian}/hasil/{attempt}/buka-akses', [UjianController::class, 'bukaAksesSelesai'])->name('hasil.bukaAkses');
        Route::post('/{ujian}/hasil/{attempt}/paksa-selesai', [UjianController::class, 'paksaSelesai'])->name('hasil.paksaSelesai');
        Route::post('/{ujian}/hasil/{attempt}/nilai-ulang', [UjianController::class, 'nilaiUlang'])->name('hasil.nilaiUlang');
        Route::post('/{ujian}/hasil/paksa-selesai-semua', [UjianController::class, 'paksaSelesaiSemua'])->name('hasil.paksaSelesaiSemua');
        Route::post('/{ujian}/hasil/reset-semua', [UjianController::class, 'resetSemua'])->name('hasil.resetSemua');
        Route::post('/{ujian}/hasil/transfer-semua', [UjianController::class, 'transferSemua'])->name('hasil.transferSemua');
        Route::post('/{ujian}/pembahasan/toggle', [UjianController::class, 'togglePembahasan'])->name('pembahasan.toggle');

        Route::get('/{ujian}/pemantauan', [UjianMonitorController::class, 'index'])->name('monitor.index');
        Route::get('/{ujian}/pemantauan/data', [UjianMonitorController::class, 'poll'])->middleware('throttle:360,1')->name('monitor.poll');
        Route::post('/{ujian}/pemantauan/{attempt}/buka-kunci', [UjianMonitorController::class, 'resetLock'])->name('monitor.unlock');
        Route::post('/{ujian}/pemantauan/{attempt}/reset-ulang', [UjianMonitorController::class, 'resetAttempt'])->name('monitor.resetAttempt');
    });

    // Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬ Bank Soal Ã¢â‚¬â€ kumpulan soal per-mapel yg bisa dipakai ulang & disisipkan
    // ke Ujian. Modul sama dgn Ujian (sub-fitur authoring-nya), akses diatur di
    // BankSoalPolicy (guru pengampu mapel via Ngajar, admin/manage_ujian semua). Ã¢â€â‚¬Ã¢â€â‚¬
    Route::middleware('modul:ujian')->prefix('bank-soal')->name('bank-soal.')->group(function () {
        Route::get('/', [BankSoalController::class, 'index'])->name('index');
        Route::get('/{pelajaran}', [BankSoalController::class, 'show'])->name('show');
        Route::get('/{pelajaran}/pilih', [BankSoalController::class, 'pilihJson'])->name('pilih');
        Route::post('/{pelajaran}/soal', [BankSoalController::class, 'store'])->name('soal.store');
        Route::post('/{pelajaran}/soal/{soal}/update', [BankSoalController::class, 'update'])->name('soal.update');
        Route::delete('/{pelajaran}/soal/{soal}', [BankSoalController::class, 'destroy'])->name('soal.destroy');
        Route::get('/{pelajaran}/soal/{soal}/data', [BankSoalController::class, 'data'])->name('soal.data');
    });

    // Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬ Pemilihan OSIS: admin/role yg diberi akses (manage_osis) Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬
    Route::middleware(['modul:osis', 'permission:manage_osis'])->prefix('osis')->name('osis.')->group(function () {
        Route::controller(OsisPemilihanController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'store')->name('store');
            Route::get('/{pemilihan}', 'show')->name('show');
            Route::patch('/{pemilihan}/aktifkan', 'aktifkan')->name('aktifkan');
            Route::patch('/{pemilihan}/status', 'updateStatus')->name('status');
            Route::patch('/{pemilihan}/jadwal', 'updateJadwal')->name('jadwal');
        });

        Route::controller(OsisPaslonController::class)->prefix('{pemilihan}/paslon')->name('paslon.')->group(function () {
            Route::post('/', 'store')->name('store');
            Route::put('/{paslon}', 'update')->name('update');
            Route::delete('/{paslon}', 'destroy')->name('destroy');
        });

        Route::controller(OsisPemilihController::class)->prefix('{pemilihan}/pemilih')->name('pemilih.')->group(function () {
            Route::post('/generate-siswa', 'generateTokenKelas')->name('generateSiswa');
            Route::post('/generate-guru', 'generateTokenGuru')->name('generateGuru');
            Route::get('/cetak/kelas/{kelas}', 'cetakKelas')->name('cetakKelas');
            Route::get('/cetak/guru', 'cetakGuru')->name('cetakGuru');
            Route::get('/cetak-absensi/kelas/{kelas}', 'cetakAbsensiKelas')->name('cetakAbsensiKelas');
            Route::get('/cetak-absensi/guru', 'cetakAbsensiGuru')->name('cetakAbsensiGuru');
            Route::get('/roster/kelas/{kelas}', 'rosterKelas')->name('rosterKelas');
        });

        Route::controller(OsisDashboardController::class)->prefix('{pemilihan}')->group(function () {
            Route::get('/dashboard', 'dashboard')->name('dashboard');
            Route::get('/dashboard/data', 'dashboardData')->middleware('throttle:60,1')->name('dashboard.data');
            Route::get('/hasil', 'hasil')->name('hasil');
            Route::get('/hasil/data', 'hasilData')->middleware('throttle:30,1')->name('hasil.data');
        });
    });

    // Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬ Keuangan: Bendahara (juga admin/superadmin) Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬
    Route::middleware(['permission:manage_keuangan', 'modul:keuangan'])->prefix('keuangan')->name('keuangan.')->group(function () {
        Route::get('/', [KeuanganController::class, 'index'])->name('index');
        Route::get('/verifikasi', [KeuanganController::class, 'verifikasi'])->name('verifikasi');
        Route::post('/verifikasi/verify', [KeuanganController::class, 'verifyBatch'])->name('verify-batch');
        Route::post('/verifikasi/validate', [KeuanganController::class, 'validateBatch'])->name('validate-batch');
        Route::post('/verifikasi/revise', [KeuanganController::class, 'reviseBatch'])->name('revise-batch');
        Route::post('/verifikasi/reject', [KeuanganController::class, 'rejectBatch'])->name('reject-batch');
        Route::post('/verifikasi/import-rekening-koran/preview', [KeuanganController::class, 'previewImportRekeningKoran'])->name('import-rekening-koran.preview');
        Route::post('/verifikasi/import-rekening-koran/apply', [KeuanganController::class, 'applyImportRekeningKoran'])->name('import-rekening-koran.apply');
        Route::get('/bank', [KeuanganController::class, 'bank'])->name('bank');
        Route::post('/bank', [KeuanganController::class, 'bankUpdate'])->name('bank.update');
        Route::get('/kelas/{kelas}', [KeuanganController::class, 'kelas'])->name('kelas');
        Route::get('/kelas/{kelas}/pengaturan', [KeuanganController::class, 'pengaturanKelas'])->name('kelas.pengaturan');
        Route::post('/kelas/{kelas}/pengaturan', [KeuanganController::class, 'simpanPengaturanKelas'])->name('kelas.pengaturan.simpan');
        Route::post('/pembayaran/{pembayaran}/cell', [KeuanganController::class, 'cell'])->name('cell');

        // Asisten Bendahara SPP (Fase A) Ã¢â‚¬â€ terpisah dari ai.analyze pimpinan
        Route::prefix('bendahara-ai')->name('bendahara-ai.')->controller(BendaharaAiController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/antrian', 'antrian')->name('antrian');
            Route::get('/dashboard', 'dashboard')->name('dashboard');
            Route::get('/rekonsiliasi', 'rekonsiliasi')->name('rekonsiliasi');
            Route::get('/anomali', 'anomali')->name('anomali');
            Route::get('/wawasan', 'wawasan')->name('wawasan');
            Route::post('/wawasan/narasi', 'wawasanNarasi')->name('wawasan.narasi')->middleware('throttle:10,1');
            Route::get('/export-paket', 'exportPaket')->name('export-paket');
            Route::get('/log', [BendaharaAiController::class, 'log'])->name('log');
            Route::post('/ocr/{pembayaran}', 'ocrSuggest')->name('ocr')->middleware('throttle:10,1');
        });
    });

    // Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬ RKAS / BOSP Companion Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬
    // Bendahara menyusun dan memvalidasi; kepala sekolah hanya review. Pengesahan
    // serta sinkronisasi resmi tetap dicatat manual setelah dilakukan di ARKAS/MARKAS.
    Route::middleware('modul:keuangan')->prefix('keuangan/rkas')->name('keuangan.rkas.')->controller(RkasController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/buat', 'create')->name('create');
        Route::post('/', 'store')->name('store');
        Route::get('/{plan}', 'show')->name('show');
        Route::get('/{plan}/edit', 'edit')->name('edit');
        Route::put('/{plan}', 'update')->name('update');
        Route::post('/{plan}/validasi', 'validatePlan')->name('validate');
        Route::get('/{plan}/export/excel', 'exportExcel')->name('export.excel');
        Route::get('/{plan}/export/pdf', 'exportPdf')->name('export.pdf');
        Route::post('/{plan}/status', 'syncStatus')->name('status');
        Route::get('/bukti/{syncLog}', 'downloadEvidence')->name('evidence');
        Route::post('/referensi', 'importReference')->name('reference.import');
        Route::post('/referensi/{referenceSet}/nonaktifkan', 'deactivateReference')->name('reference.deactivate');
    });

    // Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬ Keuangan: Tagihan SPP siswa & orang tua Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬
    Route::middleware('modul:keuangan')->prefix('tagihan-spp')->name('keuangan.tagihan.')->group(function () {
        Route::get('/', [TagihanController::class, 'index'])->name('index');
        // Streaming bukti dari disk privat (auth + cek role/kepemilikan). Sebelum {pembayaran}.
        Route::get('/{pembayaran}/bukti-file', [TagihanController::class, 'buktiFile'])->name('bukti');
        Route::get('/{pembayaran}', [TagihanController::class, 'show'])->name('show');
        Route::post('/{pembayaran}/bukti', [TagihanController::class, 'upload'])->name('upload');
    });

    // Endpoint token Custom Firebase (WebSockets)
    Route::post('/firebase/custom-token', [\App\Http\Controllers\FirebaseController::class, 'getToken'])->name('firebase.token');
});

// Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬ Chatbot Asisten Sekolah Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬
// Sengaja DI LUAR gate EnsureFaceRegistered agar widget chat selalu bisa diakses.

// Widget penanya (siswa & orang tua).
Route::middleware(['auth', 'chatbot.user', 'modul:chatbot'])->group(function () {
    Route::get('/chatbot', [ChatbotController::class, 'show'])->name('chatbot.show');
    Route::post('/chatbot/send', [ChatbotController::class, 'send'])->middleware('throttle:30,1')->name('chatbot.send');
    Route::post('/chatbot/upload', [ChatbotController::class, 'upload'])->middleware('throttle:30,1')->name('chatbot.upload');
    Route::post('/chatbot/upload-file', [ChatbotController::class, 'uploadFile'])->middleware('throttle:30,1')->name('chatbot.upload-file');
    Route::get('/chatbot/poll', [ChatbotController::class, 'poll'])->middleware('throttle:60,1')->name('chatbot.poll');
    Route::get('/chatbot/unread', [ChatbotController::class, 'unread'])->name('chatbot.unread');

    // Handoff sisi user.
    Route::post('/chatbot/{conversation}/request-human', [ChatbotController::class, 'requestHuman'])->name('chatbot.request-human');
    Route::post('/chatbot/{conversation}/back-to-bot', [ChatbotController::class, 'backToBot'])->name('chatbot.back-to-bot');
});

// Lampiran chat: TANPA middleware chatbot.user, karena admin (yg dikecualikan chatbot.user)
// juga wajib bisa buka foto/file yg dikirim user dari Inbox. Izin per-pesan sudah dicek
// di controller sendiri (ChatAttachments::userCanAccess Ã¢â‚¬â€ pemilik percakapan ATAU admin).
Route::middleware(['auth', 'modul:chatbot'])
    ->get('/chatbot/attachment/{message}', [ChatbotController::class, 'attachment'])
    ->name('chatbot.attachment');

// Inbox admin (hanya admin/superadmin).
Route::middleware(['auth', 'role:admin', 'modul:chatbot'])->prefix('chatbot/admin')->name('chatbot.admin.')->group(function () {
    Route::get('/inbox', [ChatbotAdminController::class, 'inbox'])->name('inbox');
    Route::get('/queue', [ChatbotAdminController::class, 'queue'])->name('queue');
    Route::get('/history', [ChatbotAdminController::class, 'history'])->name('history');
    Route::get('/{conversation}/messages', [ChatbotAdminController::class, 'messages'])->name('messages');
    Route::post('/{conversation}/assign', [ChatbotAdminController::class, 'assign'])->name('assign');
    Route::post('/{conversation}/reply', [ChatbotAdminController::class, 'reply'])->name('reply');
    Route::post('/{conversation}/reply-image', [ChatbotAdminController::class, 'replyImage'])->middleware('throttle:60,1')->name('reply-image');
    Route::post('/{conversation}/reply-file', [ChatbotAdminController::class, 'replyFile'])->middleware('throttle:60,1')->name('reply-file');
    Route::post('/{conversation}/back-to-bot', [ChatbotAdminController::class, 'backToBot'])->name('back-to-bot');
    Route::post('/{conversation}/close', [ChatbotAdminController::class, 'close'])->name('close');
    Route::delete('/{conversation}', [ChatbotAdminController::class, 'destroy'])->name('destroy');
    Route::post('/settings', [ChatbotAdminController::class, 'settings'])->name('settings');
    Route::post('/settings/avatar', [ChatbotAdminController::class, 'updateAvatar'])->name('settings.avatar');
    Route::post('/settings/quick-questions', [ChatbotAdminController::class, 'updateQuickQuestions'])->name('settings.quick-questions');
});

// Modul Demo Eksternal (Hanya aktif jika DEMO_ENABLED=true di .env)
if (config('demo.enabled', false)) {
    require __DIR__ . '/demo.php';
}












// Survei memakai auth + gate ganti password; middleware mengecualikan survei hanya dari kewajiban daftar wajah.
// Mode Ujian adalah saklar induk: selama aktif, seluruh modul survei mati untuk semua peran.
Route::middleware(['auth', EnsureFaceRegistered::class, NonaktifSaatModeUjian::class.':Survei Pembelajaran'])->prefix('survei-pembelajaran')->name('survei.')->controller(\App\Http\Controllers\SurveiPembelajaranController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/', 'store')->middleware('throttle:10,1')->name('store');
    Route::post('/template-soal', 'simpanTemplate')->name('template.simpan');
    Route::post('/template-soal/reset', 'resetTemplate')->name('template.reset');
    Route::get('/periode/{periode}', 'periode')->name('periode');
    Route::put('/periode/{periode}/pertanyaan', 'updatePertanyaan')->name('pertanyaan.update');
    Route::get('/periode/{periode}/cetak-soal', 'cetakSoal')->name('pertanyaan.cetak');
    Route::delete('/periode/{periode}', 'destroy')->name('destroy');
    Route::post('/periode/{periode}/tutup', 'tutup')->name('tutup');
    Route::post('/periode/{periode}/wajib-seb', 'wajibkanSeb')->name('seb.wajib');
    Route::post('/periode/{periode}/wajib-kios', 'wajibkanKios')->name('kios.wajib');
    Route::post('/periode/{periode}/sesi', 'mulaiSesi')->middleware('throttle:15,1,survei-sesi')->name('sesi.mulai');
    Route::post('/periode/{periode}/sesi/{sesiId}/token', 'gantiToken')->whereUuid('sesiId')->middleware('throttle:15,1,survei-sesi')->name('sesi.token');
    Route::post('/periode/{periode}/sesi/{sesiId}/akhiri', 'akhiriSesi')->whereUuid('sesiId')->name('sesi.akhiri');
    Route::get('/periode/{periode}/export', 'export')->name('export');
    Route::get('/periode/{periode}/analisis', 'analisis')->name('analisis');
    Route::get('/periode/{periode}/laporan-guru', 'laporanGuru')->name('laporan-guru');
    Route::get('/periode/{periode}/responden', 'responden')->name('responden');
    Route::get('/periode/{periode}/laporan/{kelasId}', 'laporanKelas')->whereUuid('kelasId')->name('laporan-kelas');
    Route::get('/masuk/{periode}', 'masuk')->name('masuk');
    Route::get('/periode/{periode}/isi', 'form')->name('form');
    Route::post('/periode/{periode}/token', 'bukaDenganToken')->middleware('throttle:8,1,survei-token')->name('token');
    Route::post('/periode/{periode}/verifikasi-seb', 'verifikasiSeb')->middleware('throttle:10,1,survei-seb')->name('seb.verifikasi');
    Route::post('/periode/{periode}/verifikasi-kios', 'verifikasiKios')->middleware('throttle:10,1,survei-kios')->name('kios.verifikasi');
    Route::get('/periode/{periode}/selesai-kios', 'selesaiKios')->name('kios.selesai');
    Route::get('/selesai/{kode}', 'keluarSeb')->whereUuid('kode')->name('seb.keluar');
    Route::post('/periode/{periode}/isi', 'kirimBatch')->middleware('throttle:30,1')->name('kirim-batch');
    Route::get('/isi/{target}', 'isi')->name('isi');
    Route::post('/isi/{target}', 'kirim')->middleware('throttle:30,1')->name('kirim');
    Route::get('/hasil/{target}', 'hasil')->name('hasil');
});
Route::post('/survei-pembelajaran/periode/{periode}/ganti-akun/{tujuan}', [LoginController::class, 'switchSurveyAccount'])
    ->whereIn('tujuan', ['isi', 'analisis'])
    ->middleware(['auth', EnsureFaceRegistered::class, NonaktifSaatModeUjian::class.':Survei Pembelajaran'])
    ->name('survei.ganti-akun');
