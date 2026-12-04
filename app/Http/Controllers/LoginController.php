<?php

namespace App\Http\Controllers;

use App\Models\Guru;
use App\Models\Siswa;
use App\Models\User;
use App\Models\UserFcmToken;
use App\Support\MobileBiometricToken;
use App\Support\MobileLoginGrant;
use App\Survei\Periode;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class LoginController extends Controller
{
    /** Kunci sesi: token FCM HP yang membuka sesi ini lewat login aplikasi Android. */
    private const SESSION_MOBILE_FCM_TOKEN = 'mobile_fcm_token';

    public function showLogin()
    {
        return view('auth.login');
    }

    /**
     * Login dengan username / NIK / NIP / NIS
     * Superadmin login seperti biasa tapi tidak pernah ditampilkan di UI daftar user.
     */
    public function login(Request $request)
    {
        $request->validate([
            'credential' => 'required|string',
            'password'   => 'required|string',
        ], [
            'credential.required' => 'Username / NIK / NIS wajib diisi.',
            'password.required'   => 'Password wajib diisi.',
        ]);

        $credential = trim($request->credential);

        try {
            $user = $this->resolveUserByCredentialResilient($credential);
        } catch (QueryException $e) {
            report($e);

            return back()->withErrors(['credential' => $this->dbBusyMessage()])->withInput(['credential' => $credential]);
        }

        if (! $this->credentialMatches($user, $request->password)) {
            $this->tandaiGagalKredensial($request);

            return back()->withErrors(['credential' => 'Username / NIK / NIS atau password salah.'])->withInput(['credential' => $credential]);
        }

        try {
            $this->loginResilient($user, $request->boolean('remember'));
        } catch (QueryException $e) {
            report($e);

            return back()->withErrors(['credential' => $this->dbBusyMessage()])->withInput(['credential' => $credential]);
        }

        return $this->redirectAfterLogin($user);
    }

    /**
     * Login dengan PIN (untuk mobile)
     */
    public function loginPin(Request $request)
    {
        $request->validate([
            'credential' => 'required|string',
            'pin'        => 'required|digits:6',
        ]);

        try {
            $user = $this->resolveUserByCredentialResilient($request->credential);
        } catch (QueryException $e) {
            report($e);

            return response()->json(['message' => $this->dbBusyMessage()], 503);
        }

        if (! $this->credentialMatches($user, $request->pin, usingPin: true)) {
            $this->tandaiGagalKredensial($request);

            return response()->json(['message' => 'Kredensial atau PIN salah.'], 401);
        }

        try {
            $this->loginResilient($user);
        } catch (QueryException $e) {
            report($e);

            return response()->json(['message' => $this->dbBusyMessage()], 503);
        }

        return response()->json([
            'message'  => 'Login berhasil.',
            'redirect' => $this->getRedirectUrl($user),
        ]);
    }

    public function mobileLogin(Request $request): JsonResponse
    {
        if (! $request->isJson() || ! $request->expectsJson()) {
            return response()->json(['message' => 'Gunakan format JSON.'], 415);
        }

        $data = $request->validate([
            'credential' => ['required', 'string', 'max:255'],
            'method' => ['required', 'in:password,pin'],
            'password' => ['exclude_unless:method,password', 'required', 'string', 'max:4096'],
            'pin' => ['exclude_unless:method,pin', 'required', 'string', 'regex:/^[0-9]{6}$/'],
            'remember' => ['sometimes', 'boolean'],
            'enroll_biometric' => ['sometimes', 'boolean'],
            // Token FCM perangkat Android (opsional). Didaftarkan di sini, setelah kredensial
            // terverifikasi, karena sesi web hidup di Chrome dan tak bisa dipakai aplikasi.
            'fcm_token' => ['sometimes', 'nullable', 'string', 'max:512'],
        ]);

        $usingPin = $data['method'] === 'pin';
        $fcmToken = $this->normalizeFcmToken($data['fcm_token'] ?? null);

        try {
            $user = $this->resolveUserByCredentialResilient(trim($data['credential']));

            if (! $this->credentialMatches($user, $data[$data['method']], $usingPin)) {
                $this->tandaiGagalKredensial($request);

                return response()->json([
                    'message' => $usingPin ? 'Kredensial atau PIN salah.' : 'Username / NIK / NIS atau password salah.',
                ], 401);
            }

            $code = MobileLoginGrant::issue($user, ! $usingPin && $request->boolean('remember'), null, $fcmToken);
        } catch (QueryException $e) {
            return response()->json(['message' => $this->dbBusyMessage()], 503);
        }

        if ($code === null) {
            return response()->json(['message' => $this->dbBusyMessage()], 503);
        }

        $this->registerMobileFcmToken($user, $fcmToken);

        $response = ['code' => $code];
        if (($data['enroll_biometric'] ?? false) && ! $user->must_change_password) {
            $token = MobileBiometricToken::issue($user);
            if ($token !== null) {
                $response['biometric_token'] = $token;
            }
        }

        return response()->json($response)->header('Cache-Control', 'no-store');
    }

    public function mobileBiometricLogin(Request $request): JsonResponse
    {
        if (! $request->isJson() || ! $request->expectsJson()) {
            return response()->json(['message' => 'Gunakan format JSON.'], 415);
        }

        $data = $request->validate([
            'fcm_token' => ['sometimes', 'nullable', 'string', 'max:512'],
        ]);
        $digest = MobileBiometricToken::digest($request->bearerToken());
        $fcmToken = $this->normalizeFcmToken($data['fcm_token'] ?? null);

        try {
            $identifier = $digest === null ? null : MobileBiometricToken::userIdentifier($digest);
            $user = $identifier === null ? null : User::find($identifier);
            if ($user === null || ! MobileBiometricToken::isActive($digest, $user)) {
                return response()->json(['message' => 'Masuk dengan Password atau PIN untuk mengaktifkan sidik jari kembali.'], 401)
                    ->header('Cache-Control', 'no-store');
            }
            $code = MobileLoginGrant::issue($user, false, $digest, $fcmToken);
        } catch (QueryException $e) {
            return response()->json(['message' => $this->dbBusyMessage()], 503);
        }

        if ($code === null) {
            return response()->json(['message' => $this->dbBusyMessage()], 503);
        }

        $this->registerMobileFcmToken($user, $fcmToken);

        return response()->json(['code' => $code])->header('Cache-Control', 'no-store');
    }

    public function revokeMobileBiometric(Request $request): Response
    {
        $digest = MobileBiometricToken::digest($request->bearerToken());
        if ($digest !== null && ! MobileBiometricToken::revoke($digest)) {
            return response()->json(['message' => $this->dbBusyMessage()], 503)->header('Cache-Control', 'no-store');
        }

        return response()->noContent()->header('Cache-Control', 'no-store');
    }

    public function showMobileLogin(): Response
    {
        return $this->mobileLoginPage();
    }

    public function previewMobileLogin(Request $request): Response
    {
        $code = $request->input('code');
        try {
            $user = $this->mobileGrantUser(MobileLoginGrant::find($code));
        } catch (QueryException $e) {
            return $this->busyMobileLogin();
        }

        if (! $user) {
            return $this->expiredMobileLogin();
        }

        if ($this->mobileAccountConflicts($user)) {
            return $this->mobileAccountConflict();
        }

        $suffix = Str::substr($user->username, Str::length($user->username) > 4 ? -4 : -2);

        return $this->mobileLoginPage(['code' => $code, 'accountHint' => '••••'.$suffix]);
    }

    public function confirmMobileLogin(Request $request): Response
    {
        try {
            $grant = MobileLoginGrant::consume($request->input('code'));
            $user = $this->mobileGrantUser($grant);

            if (! $user) {
                return $this->expiredMobileLogin();
            }

            if ($this->mobileAccountConflicts($user)) {
                return $this->mobileAccountConflict();
            }

            $this->loginResilient($user, $grant['remember']);
            $request->session()->regenerateToken();
            // Sesi web di Chrome tak bisa bertanya token ke aplikasi (tak ada bridge seperti
            // WebView), jadi token dari login aplikasi diingat di sesi untuk dihapus saat logout.
            if (is_string($grant['fcm_token'] ?? null) && $grant['fcm_token'] !== '') {
                $request->session()->put(self::SESSION_MOBILE_FCM_TOKEN, $grant['fcm_token']);
            }

            return $this->redirectAfterLogin($user)->header('Cache-Control', 'no-store');
        } catch (QueryException $e) {
            return $this->busyMobileLogin();
        }
    }

    /**
     * Simpan token FCM perangkat untuk user yang kredensialnya sudah terverifikasi.
     * Upsert per token: bila HP yang sama dipakai login akun lain, token pindah ke akun itu.
     * Best-effort — kegagalan simpan token tidak boleh menggagalkan login.
     */
    private function registerMobileFcmToken(User $user, ?string $token): void
    {
        if ($token === null) {
            return;
        }

        try {
            UserFcmToken::updateOrCreate(
                ['token' => $token],
                ['user_uuid' => $user->uuid, 'device_type' => 'android'],
            );
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('FCM token mobile gagal disimpan.', [
                'exception_type' => $e::class,
            ]);
        }
    }

    private function normalizeFcmToken(?string $token): ?string
    {
        $token = trim((string) $token);

        return $token === '' ? null : $token;
    }

    /**
     * Hapus token FCM yang didaftarkan login aplikasi untuk sesi ini, agar HP berhenti menerima
     * notifikasi akun yang sudah logout. Hanya bila token masih milik user ini — bila HP sudah
     * dipakai login akun lain, token itu sudah pindah dan tidak boleh ikut terhapus.
     * Best-effort — kegagalan hapus token tidak boleh menggagalkan logout.
     */
    private function forgetMobileFcmToken(Request $request): void
    {
        $token = $request->session()->get(self::SESSION_MOBILE_FCM_TOKEN);
        $userUuid = Auth::user()?->uuid;
        if (! is_string($token) || $token === '' || ! $userUuid) {
            return;
        }

        try {
            UserFcmToken::where('token', $token)->where('user_uuid', $userUuid)->delete();
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('FCM token mobile gagal dihapus saat logout.', [
                'exception_type' => $e::class,
            ]);
        }
    }

    private function credentialMatches(?User $user, string $secret, bool $usingPin = false): bool
    {
        $hash = $usingPin ? $user?->pin : $user?->getAuthPassword();

        return is_string($hash) && $hash !== '' && Hash::check($secret, $hash);
    }

    private function mobileGrantUser(?array $grant): ?User
    {
        if ($grant === null) {
            return null;
        }

        $user = User::find($grant['user']);

        return $user && MobileLoginGrant::matchesUser($grant, $user) ? $user : null;
    }

    private function mobileAccountConflicts(User $user): bool
    {
        return Auth::check() && Auth::id() !== $user->getAuthIdentifier();
    }

    private function expiredMobileLogin(): Response
    {
        return $this->mobileLoginPage([
            'message' => 'Tautan masuk sudah digunakan atau kedaluwarsa. Buka aplikasi Android dan masuk lagi.',
        ], 410);
    }

    private function busyMobileLogin(): Response
    {
        return $this->mobileLoginPage([
            'message' => 'Server sedang sibuk. Buka aplikasi Android dan coba masuk lagi.',
        ], 503);
    }

    private function mobileAccountConflict(): Response
    {
        return $this->mobileLoginPage([
            'message' => 'Browser sudah masuk dengan akun lain. Keluar dari akun itu di portal, lalu masuk lagi dari aplikasi Android.',
        ], 409);
    }

    private function mobileLoginPage(array $data = [], int $status = 200): Response
    {
        $nonce = Str::random(24);

        return response()->view('auth.mobile-continue', $data + ['nonce' => $nonce], $status)
            ->header('Cache-Control', 'no-store')
            ->header('Content-Security-Policy', "default-src 'none'; script-src 'nonce-{$nonce}'; style-src 'nonce-{$nonce}'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'");
    }

    public function logout(Request $request)
    {
        $this->forgetMobileFcmToken($request);
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }

    public function logoutFallback(Request $request)
    {
        return $this->logout($request);
    }

    public function switchSurveyAccount(Request $request, Periode $periode, string $tujuan)
    {
        $response = $this->logout($request);

        $request->session()->put('url.intended', route(
            $tujuan === 'analisis' ? 'survei.analisis' : 'survei.masuk',
            $periode
        ));

        return $response;
    }

    public function home()
    {
        return $this->redirectAfterLogin(auth()->user());
    }

    public function changePasswordPage()
    {
        return view('auth.change-password');
    }

    public function changePassword(Request $request)
    {
        $user = auth()->user();

        if ($user->must_change_password && !$user->username_customized) {
            return redirect()->route('ganti.password')->with('error', 'Silakan kustomisasi username Anda terlebih dahulu.');
        }

        if ($user->must_change_password) {
            $request->validate([
                'new_password' => 'required|min:6|confirmed',
            ]);
        } else {
            $request->validate([
                'current_password' => 'required',
                'new_password'     => 'required|min:6|confirmed',
            ]);

            if (!Hash::check($request->current_password, $user->password)) {
                return back()->withErrors(['current_password' => 'Password lama salah.']);
            }
        }

        $user->update([
            'password'             => $request->new_password,
            'must_change_password' => false,
        ]);

        // Refresh session auth to update the password hash in the session
        Auth::login($user);

        return redirect($this->getRedirectUrl($user))->with('success', 'Password berhasil diperbarui.');
    }

    public function changeUsername(Request $request)
    {
        $user = auth()->user();

        $request->validate([
            'username' => [
                'required',
                'string',
                'min:4',
                'max:50',
                'unique:users,username,' . $user->uuid . ',uuid',
                'regex:/^[a-zA-Z0-9_.]+$/',
                function ($attribute, $value, $fail) use ($user) {
                    if (strtolower(trim($value)) === strtolower($user->username)) {
                        $fail('Anda wajib mengganti username bawaan sistem dengan username kustom Anda sendiri.');
                    }
                }
            ],
        ], [
            'username.required' => 'Username wajib diisi.',
            'username.unique' => 'Username sudah digunakan pengguna lain. Pilih username lain.',
            'username.regex' => 'Username hanya boleh berisi huruf, angka, titik (.), dan underscore (_).',
            'username.min' => 'Username minimal terdiri dari 4 karakter.',
        ]);

        $user->update([
            'username' => trim($request->username),
            'username_customized' => true,
        ]);

        return redirect()->route('ganti.password')->with('success', 'Username berhasil diperbarui. Silakan ubah password, set PIN, atau aktifkan biometrik Anda.');
    }

    public function changePinPage()
    {
        return view('auth.change-pin');
    }

    public function changePin(Request $request)
    {
        $user = auth()->user();

        if ($user->must_change_password && !$user->username_customized) {
            return redirect()->route('ganti.password')->with('error', 'Silakan kustomisasi username Anda terlebih dahulu.');
        }

        $request->validate([
            'password' => 'required',
            'pin'      => 'required|digits:6|confirmed',
        ]);

        if (!Hash::check($request->password, $user->password)) {
            return back()->withErrors(['password' => 'Password salah.']);
        }

        $user->update([
            'pin' => Hash::make($request->pin),
            'must_change_password' => false,
        ]);

        // Refresh session auth to update the session state
        Auth::login($user);

        return redirect()->route('dashboard')->with('success', 'PIN berhasil diset.');
    }

    public function requestResetPassword(Request $request)
    {
        $request->validate(['credential' => 'required']);

        $user = $this->resolveUserByCredential($request->credential);

        if (!$user) {
            return back()->withErrors(['credential' => 'Akun tidak ditemukan.']);
        }

        // Token disimpan ter-hash (selaras konvensi Laravel) agar bocoran DB
        // tidak mengekspos token yang bisa dipakai ulang.
        // CATATAN: saat ini token hanya penanda "ada permintaan reset" — belum
        // ada alur self-service yang memverifikasinya; reset password aktual
        // dilakukan admin (siswa.reset / guru.reset). Bila kelak dibuat alur
        // self-service, tambahkan kolom kedaluwarsa (reset_token_expires_at).
        $token = Str::random(40);
        $user->update(['reset_token' => Hash::make($token)]);

        return back()->with('success', 'Permintaan reset dikirim ke admin.');
    }

    // -------------------------------------------------------------------------
    // Helpers
    // -------------------------------------------------------------------------

    /**
     * Cari user login berdasarkan username ATAU identifier (NIK/NIP/NIS) — DITAMBAH pengecualian
     * khusus format "P.<NIS>" utk akun orang tua: dicoba dulu sbg username/identifier literal (jaga2
     * ada orang yg sungguhan pakai username itu), baru kalau tak ketemu, "P.<NIS>" ditafsir ULANG
     * lewat relasi Siswa->orangtua->user SAAT ITU JUGA. Ini penting krn saat registrasi, username
     * default ortu memang persis "P.<nis>" (lihat SiswaController::store()) — TAPI begitu orang tua
     * mengganti username-nya sendiri (wajib di login pertama) atau admin menggantinya (lihat
     * SiswaController::updateUsernameOrtu()), "P.<nis>" berhenti cocok krn bukan lagi username
     * literalnya. Dgn resolusi dinamis ini, "P.<NIS>" tetap jadi cara login yg PERMANEN & tak
     * pernah kadaluwarsa utk orang tua, terlepas dari username apa pun yg sedang mereka pakai.
     */
    private function resolveUserByCredential(string $credential): ?User
    {
        $user = User::where('username', $credential)
            ->orWhere('identifier', $credential)
            ->first();
        if ($user) {
            return $user;
        }

        if (preg_match('/^p\.(.+)$/i', $credential, $m)) {
            $siswa = Siswa::where('nis', $m[1])->first();
            return $siswa?->orangtua?->user;
        }

        return null;
    }

    /**
     * Penanda utk limiter 'login' (AppServiceProvider): HANYA kredensial/PIN salah yg dihitung
     * sbg percobaan. Dulu login SUKSES & klik berulang saat server lambat ikut terhitung, jadi
     * siswa yg menekan "Masuk" 6x krn tak sabar malah kena "Terlalu banyak percobaan".
     */
    private function tandaiGagalKredensial(Request $request): void
    {
        $request->attributes->set('login_kredensial_salah', true);
    }

    /**
     * Koneksi DB ditolak sesaat (Hostinger: maks 20 koneksi MySQL BARU per detik per akun) →
     * coba lagi SEKALI dgn jeda acak 0,3–0,8 dtk (cukup utk pindah ke "detik" jatah berikutnya),
     * lalu gagal cepat dgn pesan "coba lagi" (sama dgn RetriesOnDbBusy di controller ujian).
     * Query login SENGAJA dipisah dari cek password — password salah tak ikut diulang.
     *
     * Dulu koneksi juga DIPUTUS selama cek password (bcrypt) lalu dibuka lagi utk Auth::login
     * — menggandakan koneksi BARU per login tepat saat ratusan siswa login bersamaan; batas
     * hosting yg jebol ternyata laju koneksi baru, bukan jumlah koneksi terbuka. Dihapus.
     */
    private function resolveUserByCredentialResilient(string $credential): ?User
    {
        return retry(2, fn () => $this->resolveUserByCredential($credential), fn () => random_int(300, 800));
    }

    private function loginResilient(User $user, bool $remember = false): void
    {
        // Koneksi sudah terbuka dari query sebelumnya — tak perlu diulang.
        Auth::login($user, $remember);

        // Rencana 4: Pre-populate data profil siswa di session saat login
        // Menghilangkan puluhan ribu query redundant (SELECT * FROM siswas WHERE id_login = ...) saat ujian
        if ($user->access === 'siswa') {
            try {
                // Kolom minimal saja (lihat Siswa::KOLOM_PROFIL_SESI) — session ini dibaca &
                // ditulis ulang di SETIAP request siswa, jangan sampai membawa data wajah.
                $siswa = Siswa::profilUntukSesi($user->uuid);
                if ($siswa) {
                    session()->put('profil_siswa_' . $user->uuid, $siswa);
                }
            } catch (\Throwable $e) {
                // Abaikan jika ada gangguan DB sesaat; siswaAtauGagal memiliki fallback mandiri
            }
        }
    }

    private function dbBusyMessage(): string
    {
        return 'Server sedang sibuk, silakan coba masuk lagi dalam beberapa detik.';
    }

    private function redirectAfterLogin(User $user)
    {
        // Siswa/user yang belum ganti password atau baru direset WAJIB masuk ke halaman ganti password dulu
        if ($user->must_change_password) {
            return redirect()->route('ganti.password')->with('warning', 'Demi keamanan, silakan ubah password bawaan atau password yang baru saja direset.');
        }

        return redirect($this->getRedirectUrl($user));
    }

    /**
     * Tujuan setelah login. Jika Mode Ujian aktif, siswa langsung diarahkan
     * ke halaman ujian (/ujian/saya) agar melewati dashboard dan menghemat ribuan query DB.
     */
    private function getRedirectUrl(User $user): string
    {
        if ($user->access === 'siswa' && \App\Support\ModeUjian::aktif()) {
            return route('ujian.siswa.index');
        }

        $intended = session()->get('url.intended');
        $path = is_string($intended) ? parse_url($intended, PHP_URL_PATH) : null;
        if (is_string($path) && preg_match(
            '~(?:^|/)survei-pembelajaran/(?:(masuk)/([0-9a-f-]{36})|periode/([0-9a-f-]{36})/(isi|analisis))$~i',
            $path,
            $matches
        )) {
            session()->forget('url.intended');

            $periodeId = $matches[2] ?: $matches[3];
            $bagian = strtolower($matches[4] ?? 'masuk');
            // Surveyor/admin yang sempat membuka tautan siswa harus kembali ke pemantauan,
            // bukan diarahkan ulang ke halaman isi yang menolak akun mereka.
            if ($bagian !== 'analisis' && ($user->canFacilitateSurvei() || $user->isAdmin())) {
                return route('survei.periode', ['periode' => $periodeId]);
            }

            $route = match ($bagian) {
                'isi' => 'survei.form',
                'analisis' => 'survei.analisis',
                default => 'survei.masuk',
            };

            return route($route, ['periode' => $periodeId]);
        }
        return route('dashboard');
    }
}

