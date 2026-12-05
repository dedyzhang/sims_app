<?php

namespace App\Services;

use App\Models\UjianAttempt;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Status attempt ujian di CACHE utk heartbeat siswa (anti-curang #4/#8/#2) — heartbeat tiap
 * 8–11 dtk dari ratusan siswa TIDAK boleh menyentuh DB (batas 20 koneksi DB baru/dtk di
 * hosting). Tiga kunci per attempt:
 *
 *  - status  : {status, dikunci}. Ditulis ulang otomatis tiap kali kolom status/dikunci attempt
 *              berubah lewat Eloquent (UjianAttempt::booted → catat()), jadi SEMUA jalur
 *              (laporKeluar, buka kunci, kumpul, reset, paksa selesai, auto-submit) ikut. TTL
 *              pendek (≈5 mnt) sbg jaring pengaman: kalau terlewat, isi ulang sekali dari DB.
 *  - perangkat: {token, browser, sejak} perangkat AKTIF (satu perangkat per attempt, #4).
 *  - versi   : penanda versi jawaban di server — naik tiap jawaban tersimpan; klien yg
 *              tertinggal tahu harus menarik ulang jawaban dari server (#14).
 */
class UjianHeartbeat
{
    public const TTL_STATUS = 300;

    public const TTL_PANJANG = 43200; // 12 jam

    /** Perangkat lama dianggap MASIH HIDUP bila heartbeat terakhirnya ≤ ini (detik). */
    public const AMBANG_HIDUP_DETIK = 45;

    /**
     * "terlihat" ditulis ulang paling cepat tiap N detik (dulu tiap poll 8–11 dtk = 1 tulis cache
     * per poll). Umur maks saat perangkat hidup = N + jeda poll (≤11 dtk) = 31 dtk < ambang 45,
     * jadi deteksi dua perangkat bersamaan tetap sama, bahkan bila satu poll hilang di jalan.
     */
    public const INTERVAL_TERLIHAT_DETIK = 20;

    public static function catat(UjianAttempt $attempt): void
    {
        Cache::put(self::kunci($attempt->uuid, 'status'), [
            'status'     => $attempt->status,
            'dikunci'    => (bool) $attempt->dikunci,
            'siswa'      => (string) $attempt->id_siswa,
            'batas'      => $attempt->batas_waktu_pada?->toIso8601String(),
        ], self::TTL_STATUS + random_int(0, 60));
    }

    public static function lupakan(string $idAttempt): void
    {
        foreach (['status', 'perangkat', 'terlihat', 'versi', 'tanpa_fs'] as $bagian) {
            Cache::forget(self::kunci($idAttempt, $bagian));
        }
    }

    /**
     * {status, dikunci, siswa, batas} dari cache; kalau tak ada → SEKALI query DB lalu isi cache.
     * Null kalau attempt tak ada.
     */
    public static function status(string $idAttempt): ?array
    {
        $status = Cache::get(self::kunci($idAttempt, 'status'));
        if (is_array($status)) {
            return $status;
        }

        $attempt = UjianAttempt::query()->find($idAttempt);
        if (! $attempt) {
            return null;
        }
        self::catat($attempt);

        return Cache::get(self::kunci($idAttempt, 'status'));
    }

    /**
     * Semua yg dibutuhkan heartbeat dlm SATU baca cache (Cache::many: 1 query di store database,
     * 1 MGET di Redis) — dulu status, perangkat & versi dibaca terpisah tiap poll. Status yg tak
     * ada di cache diisi ulang sekali dari DB (lihat status()). Null kalau attempt tak ada.
     *
     * @return array{status: array, perangkat: ?array, versi: int, terlihat: int}|null
     */
    public static function bacaHeartbeat(string $idAttempt): ?array
    {
        $kunci = [];
        foreach (['status', 'perangkat', 'versi', 'terlihat'] as $bagian) {
            $kunci[$bagian] = self::kunci($idAttempt, $bagian);
        }
        $nilai = Cache::many(array_values($kunci));

        $status = $nilai[$kunci['status']] ?? null;
        if (! is_array($status)) {
            $status = self::status($idAttempt);
            if ($status === null) {
                return null;
            }
        }
        $perangkat = $nilai[$kunci['perangkat']] ?? null;

        return [
            'status'    => $status,
            'perangkat' => is_array($perangkat) ? $perangkat : null,
            'versi'     => (int) ($nilai[$kunci['versi']] ?? 0),
            'terlihat'  => (int) ($nilai[$kunci['terlihat']] ?? 0),
        ];
    }

    /**
     * Daftarkan perangkat yg baru membuka halaman kerjakan sbg perangkat AKTIF attempt ini.
     * $idBrowser = cookie per-browser (sama utk semua tab di browser yg sama).
     * `bentrok` = perangkat AKTIF sebelumnya ada di BROWSER LAIN dan masih mengirim heartbeat
     * (≤45 dtk) — tanda dua perangkat dipakai bersamaan. Tab lain di browser yg sama (atau
     * muat ulang halaman) bukan bentrok: tab lama cukup dialihkan lewat heartbeat.
     *
     * @return array{token: string, bentrok: bool}
     */
    public static function daftarkanPerangkat(UjianAttempt $attempt, string $idBrowser, ?string $idKlien = null): array
    {
        $lama = Cache::get(self::kunci($attempt->uuid, 'perangkat'));
        $terlihat = (int) Cache::get(self::kunci($attempt->uuid, 'terlihat'), 0);

        $bentrok = is_array($lama)
            && ! hash_equals((string) ($lama['browser'] ?? ''), $idBrowser)
            && $terlihat > 0
            && (now()->getTimestamp() - $terlihat) <= self::AMBANG_HIDUP_DETIK;

        $acak = Str::random(32);
        $token = $acak . '.' . self::tanda($attempt->uuid, $acak);

        Cache::put(self::kunci($attempt->uuid, 'perangkat'), [
            'token'   => $token,
            'browser' => $idBrowser,
            // ID perangkat Exam Key (shell Android/SEB) yg membuka halaman; null = browser biasa.
            'klien'   => $idKlien,
            'sejak'   => now()->getTimestamp(),
        ], self::TTL_PANJANG);
        Cache::put(self::kunci($attempt->uuid, 'terlihat'), now()->getTimestamp(), self::TTL_PANJANG);

        return ['token' => $token, 'bentrok' => $bentrok];
    }

    /** Token perangkat ini memang diterbitkan server utk attempt ini (tanpa perlu cache). */
    public static function tokenSah(string $idAttempt, ?string $token): bool
    {
        if (! is_string($token) || ! str_contains($token, '.')) {
            return false;
        }
        [$acak, $tanda] = explode('.', $token, 2);

        return $acak !== '' && hash_equals(self::tanda($idAttempt, $acak), $tanda);
    }

    /**
     * Apakah permintaan dari perangkat ini boleh menulis/menentukan status attempt?
     * Ya bila belum ada perangkat aktif tercatat (cache kosong/halaman lama sebelum fitur ini),
     * atau token sama dgn perangkat aktif.
     */
    public static function perangkatAktif(string $idAttempt, ?string $token): bool
    {
        return self::tokenCocok(Cache::get(self::kunci($idAttempt, 'perangkat')), $token);
    }

    /** Aturan perangkatAktif() atas entri perangkat yg sudah dibaca (mis. dari bacaHeartbeat()). */
    public static function tokenCocok(mixed $aktif, ?string $token): bool
    {
        if (! is_array($aktif) || empty($aktif['token'])) {
            return true;
        }

        return is_string($token) && hash_equals((string) $aktif['token'], $token);
    }

    /**
     * Exam Key milik perangkat $idKlien boleh dipakai utk attempt ini? Ya bila perangkat aktif
     * tercatat dgn klien yg sama, atau belum ada catatan klien (cache kosong / entri sebelum
     * fitur ini → kompatibel mundur).
     */
    public static function klienCocok(string $idAttempt, string $idKlien): bool
    {
        $aktif = Cache::get(self::kunci($idAttempt, 'perangkat'));
        if (! is_array($aktif) || ! array_key_exists('klien', $aktif)) {
            return true;
        }

        return is_string($aktif['klien']) && hash_equals($aktif['klien'], $idKlien);
    }

    /** Perangkat AKTIF pertama kali tercatat utk attempt ini (buat dedup pencatatan tanpa layar penuh). */
    public static function tandaiSekali(string $idAttempt, string $bagian): bool
    {
        $kunci = self::kunci($idAttempt, $bagian);
        if (Cache::has($kunci)) {
            return false;
        }
        Cache::put($kunci, 1, self::TTL_PANJANG);

        return true;
    }

    public static function tandaiTerlihat(string $idAttempt): void
    {
        Cache::put(self::kunci($idAttempt, 'terlihat'), now()->getTimestamp(), self::TTL_PANJANG);
    }

    /** Tulis "terlihat" hanya bila nilai terakhir ($terakhir, detik epoch) sudah ≥ INTERVAL_TERLIHAT_DETIK. */
    public static function tandaiTerlihatBilaPerlu(string $idAttempt, int $terakhir): void
    {
        if (now()->getTimestamp() - $terakhir >= self::INTERVAL_TERLIHAT_DETIK) {
            self::tandaiTerlihat($idAttempt);
        }
    }

    public static function versi(string $idAttempt): int
    {
        return (int) Cache::get(self::kunci($idAttempt, 'versi'), 0);
    }

    public static function naikkanVersi(string $idAttempt): int
    {
        $kunci = self::kunci($idAttempt, 'versi');
        Cache::add($kunci, 0, self::TTL_PANJANG);

        return (int) Cache::increment($kunci);
    }

    private static function kunci(string $idAttempt, string $bagian): string
    {
        return 'ujian_hb:' . $idAttempt . ':' . $bagian;
    }

    private static function tanda(string $idAttempt, string $acak): string
    {
        $key = (string) config('app.key');
        if (str_starts_with($key, 'base64:')) {
            $key = (string) base64_decode(substr($key, 7));
        }

        return substr(hash_hmac('sha256', 'perangkat-ujian|' . $idAttempt . '|' . $acak, $key), 0, 40);
    }
}
