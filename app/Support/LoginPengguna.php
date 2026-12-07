<?php

namespace App\Support;

use App\Models\Siswa;
use App\Models\User;
use Illuminate\Support\Facades\Auth;

/**
 * Aturan login yang dipakai BERSAMA oleh login web (LoginController) & login aplikasi Android
 * (MobileAuthController). Isinya dipindah apa adanya dari LoginController (07-12-2026) supaya
 * kedua pintu login tak pernah beda aturan — mis. "P.<NIS>" orang tua, profil siswa di sesi,
 * atau tujuan setelah login saat Mode Ujian. Ubah di sini = berlaku utk web & aplikasi sekaligus.
 */
class LoginPengguna
{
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
    public function cariAkun(string $credential): ?User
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
     * Koneksi DB ditolak sesaat (Hostinger: maks 20 koneksi MySQL BARU per detik per akun) →
     * coba lagi SEKALI dgn jeda acak 0,3–0,8 dtk (cukup utk pindah ke "detik" jatah berikutnya),
     * lalu gagal cepat dgn pesan "coba lagi" (sama dgn RetriesOnDbBusy di controller ujian).
     * Query login SENGAJA dipisah dari cek password — password salah tak ikut diulang.
     *
     * Dulu koneksi juga DIPUTUS selama cek password (bcrypt) lalu dibuka lagi utk Auth::login
     * — menggandakan koneksi BARU per login tepat saat ratusan siswa login bersamaan; batas
     * hosting yg jebol ternyata laju koneksi baru, bukan jumlah koneksi terbuka. Dihapus.
     */
    public function cariAkunTahanSibuk(string $credential): ?User
    {
        return retry(2, fn () => $this->cariAkun($credential), fn () => random_int(300, 800));
    }

    public function masukkan(User $user, bool $remember = false): void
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
                    session()->put('profil_siswa_'.$user->uuid, $siswa);
                }
            } catch (\Throwable $e) {
                // Abaikan jika ada gangguan DB sesaat; siswaAtauGagal memiliki fallback mandiri
            }
        }
    }

    /**
     * Tujuan setelah login. Jika Mode Ujian aktif, siswa langsung diarahkan
     * ke halaman ujian (/ujian/saya) agar melewati dashboard dan menghemat ribuan query DB.
     */
    public function tujuanSetelahLogin(User $user): string
    {
        if ($user->access === 'siswa' && ModeUjian::aktif()) {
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
