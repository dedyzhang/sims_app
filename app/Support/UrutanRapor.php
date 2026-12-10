<?php

namespace App\Support;

use App\Models\Setting;

/**
 * Urutan bagian rapor SETELAH tabel nilai mata pelajaran (permintaan FL 10-12-2026).
 * Tabel nilai selalu pertama; Keputusan (semester 2) & tanda tangan selalu paling akhir.
 * Disimpan di setting `urutan_blok_rapor` sebagai teks dipisah koma, mis. "kokurikuler,ekskul,ketidakhadiran".
 */
class UrutanRapor
{
    public const KEY = 'urutan_blok_rapor';

    /** Urutan bawaan = susunan rapor sebelum fitur ini ada. */
    public const BLOK = [
        'ekskul' => 'Ekstrakurikuler',
        'ketidakhadiran' => 'Ketidakhadiran',
        'kokurikuler' => 'Kokurikuler',
    ];

    /**
     * Urutan yang berlaku. Nilai setting dibersihkan: kunci asing/kembar dibuang, bagian yang
     * belum tercantum ditambahkan di belakang sesuai urutan bawaan — rapor tak pernah kehilangan bagian.
     *
     * @return list<string>
     */
    public static function urutan(): array
    {
        $tersimpan = array_map('trim', explode(',', (string) Setting::get(self::KEY, '')));
        $urutan = array_values(array_unique(array_intersect($tersimpan, array_keys(self::BLOK))));

        foreach (array_keys(self::BLOK) as $blok) {
            if (! in_array($blok, $urutan, true)) {
                $urutan[] = $blok;
            }
        }

        return $urutan;
    }

    /** @param list<string> $urutan sudah tervalidasi (tepat 3 kunci BLOK, tanpa kembar) */
    public static function simpan(array $urutan): void
    {
        Setting::set(self::KEY, implode(',', $urutan));
    }
}
