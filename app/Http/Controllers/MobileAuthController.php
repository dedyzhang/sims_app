<?php

namespace App\Http\Controllers;

use App\Http\Requests\MobileLoginRequest;
use App\Models\MobileBiometricToken;
use App\Models\MobileLoginCode;
use App\Models\User;
use App\Models\UserFcmToken;
use App\Support\LoginPengguna;
use App\Support\ModeUjian;
use App\Support\PollingWidget;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;

/**
 * Pintu login aplikasi Android SIMS (kontrak APK, FL 07-12-2026).
 *
 * Alur: APK POST /api/mobile/auth/login (atau /biometric) → dapat {"code"} sekali pakai → APK membuka
 * /mobile/auth/continue#<code> di Custom Tab / browser ujian → halaman itu menukar kode (1x POST)
 * jadi sesi web di browser yg sama. Aturan login (P.<NIS>, profil siswa di sesi, tujuan setelah
 * login) dipakai BERSAMA login web lewat App\Support\LoginPengguna.
 *
 * Keamanan: password/PIN/kode/token TIDAK pernah ditulis ke log (catch hanya mencatat kode error
 * DB, bukan pesan exception yg memuat SQL + nilai). Kode & token disimpan sbg hash sha256.
 */
class MobileAuthController extends Controller
{
    /**
     * Hash bcrypt dari string acak (bukan password siapa pun). Dicek saat akun/PIN tidak ada supaya
     * lama jawaban 401 setara dgn akun yg ada — jawaban tak membocorkan akun terdaftar atau tidak.
     */
    private const HASH_PURA_PURA = '$2y$12$2cCa7nfy0.WWEaKkayirTufrRsaKlOMichwDE9CJ6vW6rm7T9JyRC';

    private const POLA_KODE = '/^[A-Za-z0-9]{64}$/';

    public function __construct(private LoginPengguna $loginPengguna) {}

    // ─── API (routes/api.php — tanpa sesi, selalu JSON) ─────────────────────────────

    /** POST /api/mobile/auth/login */
    public function login(MobileLoginRequest $request): JsonResponse
    {
        $data = $request->validated();
        $pakaiPin = $data['method'] === 'pin';

        try {
            $user = $this->loginPengguna->cariAkunTahanSibuk(trim($data['credential']));
        } catch (QueryException $e) {
            $this->catatGagalDb('cari akun', $e);

            return $this->sibuk();
        }

        $rahasia = $pakaiPin ? $data['pin'] : $data['password'];
        $hash = $pakaiPin ? $user?->pin : $user?->password;
        // Selalu dicek (juga saat akun tak ada → hash pura-pura) supaya lama jawaban setara.
        $cocok = $this->cocok($rahasia, $hash);

        if (! $user || ! $cocok) {
            // Penanda limiter 'login' (per kredensial+IP) & 'mobile-login-ip': hanya yg SALAH dihitung.
            $this->tandaiGagal('login_kredensial_salah');

            return response()->json([
                'message' => $pakaiPin ? 'Kredensial atau PIN salah.' : 'Username / NIK / NIS atau password salah.',
            ], 401);
        }

        // "Ingat saya" hanya berlaku utk login password (kontrak APK).
        $remember = ! $pakaiPin && $request->boolean('remember');

        try {
            $hasil = DB::transaction(function () use ($user, $remember, $request) {
                $hasil = ['code' => MobileLoginCode::terbitkan($user, $remember)];
                if ($request->boolean('enroll_biometric')) {
                    $hasil['biometric_token'] = MobileBiometricToken::terbitkan($user, $remember);
                }

                return $hasil;
            });
        } catch (QueryException $e) {
            $this->catatGagalDb('terbitkan kode', $e);

            return $this->sibuk();
        }

        // Token FCM baru didaftarkan SETELAH kredensial terverifikasi.
        $this->daftarkanFcm($user, $data['fcm_token'] ?? null);

        return response()->json($hasil);
    }

    /** POST /api/mobile/auth/biometric (Authorization: Bearer <token 64 karakter>) */
    public function biometric(Request $request): JsonResponse
    {
        $tokenAsli = $this->bearer($request);
        if ($tokenAsli === null) {
            return $this->biometrikDitolak();
        }

        $data = $request->validate(['fcm_token' => ['nullable', 'string', 'max:512']]);

        try {
            $token = MobileBiometricToken::cariAktif($tokenAsli);
            if (! $token || ! $token->user) {
                return $this->biometrikDitolak();
            }

            $user = $token->user;
            $kode = DB::transaction(function () use ($token, $user) {
                $token->forceFill(['last_used_at' => now()])->save();

                return MobileLoginCode::terbitkan($user, $token->remember);
            });
        } catch (QueryException $e) {
            $this->catatGagalDb('login biometrik', $e);

            return $this->sibuk();
        }

        $this->daftarkanFcm($user, $data['fcm_token'] ?? null);

        return response()->json(['code' => $kode]);
    }

    /** DELETE /api/mobile/auth/biometric — cabut token HP ini. Idempoten: selalu 204 utk token berformat benar. */
    public function cabutBiometric(Request $request): JsonResponse|Response
    {
        $tokenAsli = $this->bearer($request);
        if ($tokenAsli === null) {
            return $this->biometrikDitolak();
        }

        try {
            MobileBiometricToken::cabut($tokenAsli);
        } catch (QueryException $e) {
            $this->catatGagalDb('cabut biometrik', $e);

            return $this->sibuk();
        }

        return response()->noContent();
    }

    // ─── Web (routes/web.php — halaman jembatan) ──────────────────────────────────────

    /** GET /mobile/auth/continue#<kode> — kode di fragment (tak terkirim ke server), dibaca JS. */
    public function lanjut(): Response
    {
        return response()
            ->view('auth.mobile-continue')
            ->header('Cache-Control', 'no-store, private')
            ->header('Referrer-Policy', 'no-referrer');
    }

    /** POST /mobile/auth/continue — tukar kode sekali pakai jadi sesi web di browser ini. */
    public function tukarKode(Request $request): JsonResponse
    {
        $kode = (string) $request->input('code', '');
        if (! preg_match(self::POLA_KODE, $kode)) {
            $this->tandaiGagal('kode_login_gagal');

            return response()->json(['message' => 'Kode login tidak valid. Silakan login ulang dari aplikasi.'], 422);
        }

        try {
            $baris = MobileLoginCode::tukar($kode);
            $user = $baris ? User::find($baris->user_uuid) : null;
        } catch (QueryException $e) {
            $this->catatGagalDb('tukar kode', $e);

            return $this->sibuk();
        }

        if (! $user) {
            $this->tandaiGagal('kode_login_gagal');

            return response()->json([
                'message' => 'Kode login sudah dipakai atau kedaluwarsa. Silakan login ulang dari aplikasi.',
            ], 401);
        }

        // Browser ini bisa saja masih login sbg akun lain (HP dipakai bergantian) → keluarkan dulu.
        if (Auth::check() && Auth::id() !== $user->uuid) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        try {
            $this->loginPengguna->masukkan($user, $baris->remember);
        } catch (QueryException $e) {
            $this->catatGagalDb('buka sesi', $e);

            return $this->sibuk();
        }

        // Sama dgn login web (LoginController::redirectAfterLogin): wajib ganti password dulu.
        if ($user->must_change_password) {
            session()->flash('warning', 'Demi keamanan, silakan ubah password bawaan atau password yang baru saja direset.');
            $tujuan = route('ganti.password');
        } else {
            $tujuan = $this->loginPengguna->tujuanSetelahLogin($user);
        }

        return response()->json(['ok' => true, 'redirect' => $tujuan]);
    }

    // ─── Pembantu ─────────────────────────────────────────────────────────────────────

    private function cocok(string $rahasia, ?string $hash): bool
    {
        if (! is_string($hash) || $hash === '') {
            password_verify($rahasia, self::HASH_PURA_PURA); // samakan lama jawaban

            return false;
        }

        try {
            return Hash::check($rahasia, $hash);
        } catch (\RuntimeException) {
            // Hash lama berformat bukan bcrypt → anggap salah (401), bukan error 500.
            return false;
        }
    }

    /**
     * Daftarkan token FCM HP ini. Dilewati (login tetap sukses) saat Mode Ujian aktif / toggle
     * "Pendaftaran HP" OFF — sama dgn gerbang TolakFcmTokenDini utk alamat fcm-token lama.
     * Upsert per token (unik global): login ulang dgn HP yg sama tak menambah baris.
     */
    private function daftarkanFcm(User $user, mixed $token): void
    {
        $token = is_string($token) ? trim($token) : '';
        if ($token === '' || ModeUjian::aktif() || PollingWidget::nonaktif('fcm_token')) {
            return;
        }

        try {
            UserFcmToken::updateOrCreate(
                ['token' => $token],
                ['user_uuid' => $user->uuid, 'device_type' => 'android'],
            );
        } catch (\Throwable $e) {
            // Best-effort: login tetap sukses. Pesan exception tak dicatat (memuat nilai token).
            Log::warning('Login mobile: token FCM gagal disimpan', [
                'user_uuid' => $user->uuid,
                'error' => $e instanceof QueryException ? ($e->errorInfo[1] ?? $e->getCode()) : class_basename($e),
            ]);
        }
    }

    private function bearer(Request $request): ?string
    {
        $token = $request->bearerToken();

        return is_string($token) && preg_match(self::POLA_KODE, $token) ? $token : null;
    }

    /**
     * Pasang penanda "percobaan gagal" utk limiter (AppServiceProvider: ->after()). WAJIB di request
     * ASLI (`request()`), bukan $request milik FormRequest — FormRequest adalah SALINAN, atribut yg
     * dipasang di sana tak terlihat oleh middleware throttle (percobaan gagal jadi tak terhitung).
     */
    private function tandaiGagal(string $penanda): void
    {
        request()->attributes->set($penanda, true);
    }

    private function biometrikDitolak(): JsonResponse
    {
        $this->tandaiGagal('biometrik_gagal');

        return response()->json([
            'message' => 'Login biometrik sudah kedaluwarsa atau dicabut. Silakan login dengan password atau PIN.',
        ], 401);
    }

    private function sibuk(): JsonResponse
    {
        return response()->json(
            ['message' => 'Server sedang sibuk, silakan coba masuk lagi dalam beberapa detik.'],
            503,
            ['Retry-After' => (string) random_int(3, 8)],
        );
    }

    /** Catat gangguan DB TANPA pesan exception (pesannya memuat SQL + nilai binding). */
    private function catatGagalDb(string $tahap, QueryException $e): void
    {
        Log::warning('Login mobile: gangguan database', [
            'tahap' => $tahap,
            'kode_error' => $e->errorInfo[1] ?? $e->getCode(),
        ]);
    }
}
