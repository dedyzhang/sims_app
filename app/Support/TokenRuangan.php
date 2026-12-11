<?php

namespace App\Support;

use App\Models\UjianJadwal;
use App\Models\UjianRuanganPeserta;

/**
 * Token masuk ujian PER RUANGAN PER SESI (anti-curang #5) — TANPA kolom/migration baru:
 * token diturunkan HMAC dari (uuid ruangan + tanggal + uuid sesi) dgn APP_KEY, jadi otomatis
 * berganti tiap hari & tiap sesi, dan token ruangan A tak berlaku di ruangan B. Siswa yg
 * terdaftar sbg peserta ruangan paket ujian itu WAJIB pakai token ini (token kelas lama
 * ditolak); siswa tanpa ruangan tetap memakai token kelas (UjianKelas::token_masuk).
 */
final class TokenRuangan
{
    /** 32 karakter tanpa yg ambigu (I, O, 0, 1) — 256 habis dibagi 32, jadi tak bias. */
    public const ALFABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    public const PANJANG = 6;

    public static function untuk(string $idRuangan, string $tanggal, ?string $idSesi): string
    {
        $raw = hash_hmac('sha256', 'token-ruangan|' . $idRuangan . '|' . $tanggal . '|' . ($idSesi ?? '-'), self::kunci(), true);

        $token = '';
        for ($i = 0; $i < self::PANJANG; $i++) {
            $token .= self::ALFABET[ord($raw[$i]) % 32];
        }

        return $token;
    }

    /**
     * Semua token ruangan yg SAH utk satu ujian hari ini: satu per sesi terjadwal yg memuat
     * ujian ini; kalau ujian ini tak punya sesi hari ini → token "umum" ruangan (sesi null).
     *
     * @return list<string>
     */
    public static function tokenSahUntukUjian(string $idRuangan, string $idUjian, ?string $tanggal = null): array
    {
        $tanggal ??= now()->toDateString();
        $idSesiList = self::sesiUjianPada($idUjian, $tanggal);

        if (empty($idSesiList)) {
            return [self::untuk($idRuangan, $tanggal, null)];
        }

        return array_values(array_map(fn ($idSesi) => self::untuk($idRuangan, $tanggal, $idSesi), $idSesiList));
    }

    public static function cocok(string $input, array $tokenSah): bool
    {
        $input = strtoupper(trim($input));
        $cocok = false;
        foreach ($tokenSah as $token) {
            // Tak berhenti di kecocokan pertama — waktu proses sama utk semua token.
            $cocok = hash_equals($token, $input) || $cocok;
        }

        return $cocok;
    }

    /**
     * uuid ruangan tempat siswa (Siswa.uuid) terdaftar sbg peserta di paket ini, atau null.
     * Satu query kecil per kali mulai ujian (bukan per heartbeat), jadi tanpa cache: roster
     * yg baru diubah langsung berlaku.
     */
    public static function ruanganSiswa(string $idPaket, string $idSiswa): ?string
    {
        $idRuangan = UjianRuanganPeserta::query()
            ->join('ujian_ruangan', 'ujian_ruangan.uuid', '=', 'ujian_ruangan_peserta.id_ruangan')
            ->where('ujian_ruangan.id_ujian_paket', $idPaket)
            ->where('ujian_ruangan_peserta.id_siswa', $idSiswa)
            ->value('ujian_ruangan_peserta.id_ruangan');

        return $idRuangan ? (string) $idRuangan : null;
    }

    /** @return list<string> uuid sesi yg jadwalnya memuat ujian ini pada tanggal tsb. */
    public static function sesiUjianPada(string $idUjian, string $tanggal): array
    {
        return UjianJadwal::where('id_ujian', $idUjian)
            ->whereDate('tanggal', $tanggal)
            ->whereNotNull('id_sesi')
            ->pluck('id_sesi')->unique()->values()->all();
    }

    private static function kunci(): string
    {
        $key = (string) config('app.key');
        if (str_starts_with($key, 'base64:')) {
            $key = (string) base64_decode(substr($key, 7));
        }

        return $key;
    }
}
