<?php

namespace App\Http\Controllers;

use App\Models\Guru;
use App\Models\User;
use App\Support\LoginPengguna;
use App\Survei\Periode;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class LoginController extends Controller
{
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

        if (!$user || !Hash::check($request->password, $user->password)) {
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

        if (!$user || !$user->pin || !Hash::check($request->pin, $user->pin)) {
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

    public function logout(Request $request)
    {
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
     * Cari user dari username / NIK / NIP / NIS / "P.<NIS>" orang tua. Aturannya kini di
     * App\Support\LoginPengguna (dipakai bersama login aplikasi Android) — perilaku tak berubah.
     */
    private function resolveUserByCredential(string $credential): ?User
    {
        return app(LoginPengguna::class)->cariAkun($credential);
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

    /** Cari user + coba lagi sekali bila DB sibuk sesaat (lihat LoginPengguna::cariAkunTahanSibuk). */
    private function resolveUserByCredentialResilient(string $credential): ?User
    {
        return app(LoginPengguna::class)->cariAkunTahanSibuk($credential);
    }

    /** Auth::login + simpan profil siswa di sesi (lihat LoginPengguna::masukkan). */
    private function loginResilient(User $user, bool $remember = false): void
    {
        app(LoginPengguna::class)->masukkan($user, $remember);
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

    /** Tujuan setelah login: Mode Ujian → /ujian/saya, tautan survei, atau dashboard (lihat LoginPengguna). */
    private function getRedirectUrl(User $user): string
    {
        return app(LoginPengguna::class)->tujuanSetelahLogin($user);
    }
}

