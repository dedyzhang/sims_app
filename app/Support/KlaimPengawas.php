<?php

namespace App\Support;

use App\Models\UjianRuangan;
use App\Models\User;

/**
 * Bukti hadir pengawas (anti-curang #5): diterbitkan HANYA saat guru scan QR ruangan
 * (UjianRuanganScanController::scan). Disimpan di SESSION guru tsb (tak bisa dibagikan ke
 * akun lain), ditandatangani HMAC APP_KEY & terikat (user, ruangan, batas waktu) — berlaku
 * s/d akhir hari scan. UjianRuanganPolicy::awasi() mensyaratkan klaim ini utk guru non-pengelola.
 */
final class KlaimPengawas
{
    private const SESSION_PREFIX = 'klaim_pengawas.';

    /**
     * URL scan yg dicetak di QR fisik ruangan: bertanda tangan (tanpa kedaluwarsa, krn QR
     * ditempel berhari-hari) & terikat ruangan. Tanda tangan RELATIF (path + query saja) supaya
     * tetap sah di balik proxy/HTTPS-terminator yg mengubah skema/host. Hanya URL ini yg
     * menerbitkan klaim pengawas; URL tanpa tanda tangan (QR lama) tetap jalan utk siswa.
     */
    public static function urlScan(UjianRuangan $ruangan): string
    {
        return url(\Illuminate\Support\Facades\URL::signedRoute('ujian.ruangan.scan', $ruangan, null, false));
    }

    public static function urlScanSah(\Illuminate\Http\Request $request): bool
    {
        return $request->hasValidRelativeSignature();
    }

    public static function terbitkan(User $user, UjianRuangan $ruangan): void
    {
        $session = self::session();
        if (! $session) {
            return;
        }

        $berlakuSampai = now()->endOfDay()->getTimestamp();
        $session->put(self::SESSION_PREFIX . $ruangan->uuid, $berlakuSampai . '.' . self::tanda($user, $ruangan, $berlakuSampai));
    }

    public static function sah(User $user, UjianRuangan $ruangan): bool
    {
        $session = self::session();
        if (! $session) {
            return false;
        }

        $nilai = (string) $session->get(self::SESSION_PREFIX . $ruangan->uuid, '');
        if (! str_contains($nilai, '.')) {
            return false;
        }

        [$berlakuSampai, $tanda] = explode('.', $nilai, 2);
        if (! ctype_digit($berlakuSampai) || (int) $berlakuSampai < now()->getTimestamp()) {
            return false;
        }

        return hash_equals(self::tanda($user, $ruangan, (int) $berlakuSampai), $tanda);
    }

    private static function tanda(User $user, UjianRuangan $ruangan, int $berlakuSampai): string
    {
        $key = (string) config('app.key');
        if (str_starts_with($key, 'base64:')) {
            $key = (string) base64_decode(substr($key, 7));
        }

        return hash_hmac('sha256', 'klaim-pengawas|' . $user->uuid . '|' . $ruangan->uuid . '|' . $berlakuSampai, $key);
    }

    private static function session(): ?\Illuminate\Contracts\Session\Session
    {
        $request = request();

        return $request && $request->hasSession() ? $request->session() : null;
    }
}
