<?php

namespace App\Support;

/**
 * Capaian Pembelajaran (CP) resmi SD, SMP, dan SMA (Fase A-F).
 *
 * Teksnya di resources/cp/fase-*.php, dimuat per fase saat dibutuhkan.
 * Sumber: Keputusan Kepala BSKAP No. 046/H/KR/2025; khusus Agama dan Budi Pekerti
 * Keputusan Kepala BKPDM No. 020 Tahun 2026. Catatan: docs/perbandingan-cp-fase-d.md.
 *
 * Mapel yang tidak ada di dokumen untuk fase itu (mis. muatan lokal) sengaja null: gurunya mengisi elemen sendiri.
 * `pola` dipakai bersama oleh PHP dan JavaScript (views/ai/teacher), jadi tulis regex yang sah di keduanya.
 */
final class StandardCurriculumCp
{
    /** Kelas tiap fase. */
    public const FASE = ['A' => 'I-II', 'B' => 'III-IV', 'C' => 'V-VI', 'D' => 'VII-IX', 'E' => 'X', 'F' => 'XI-XII'];

    /** kunci => [nama, kode, jp_default, pola] */
    private const MAPEL = [
        'ips' => ['Ilmu Pengetahuan Sosial', 'IPS', 27, '\\bips\\b|pengetahuan sosial'],
        'ipas' => ['Ilmu Pengetahuan Alam dan Sosial', 'IPAS', 27, '\\bipas\\b|pengetahuan alam (dan|&) sosial'],
        'ipa' => ['Ilmu Pengetahuan Alam', 'IPA', 30, '\\bipa\\b|pengetahuan alam(?! (dan|&) sosial)|\\bsains\\b'],
        'fis' => ['Fisika', 'FIS', 30, '\\bfisika\\b'],
        'kim' => ['Kimia', 'KIM', 30, '\\bkimia\\b'],
        'bio' => ['Biologi', 'BIO', 30, '\\bbiologi\\b'],
        'sejl' => ['Sejarah Tingkat Lanjut', 'SEJL', 30, 'sejarah.*lanjut'],
        'sej' => ['Sejarah', 'SEJ', 20, '^(?!.*(lanjut|islam|kebudayaan)).*\\bsejarah\\b'],
        'geo' => ['Geografi', 'GEO', 30, '\\bgeografi\\b'],
        'eko' => ['Ekonomi', 'EKO', 30, '\\bekonomi\\b'],
        'sos' => ['Sosiologi', 'SOS', 30, '\\bsosiologi\\b'],
        'ant' => ['Antropologi', 'ANT', 30, '\\bantropologi\\b'],
        'binl' => ['Bahasa Indonesia Tingkat Lanjut', 'BINL', 30, 'indonesia.*lanjut'],
        'bin' => ['Bahasa Indonesia', 'BIN', 30, '^(?!.*lanjut).*(\\bbin\\b|(bahasa|bhs\\.?|\\bb\\.?) ?indo)'],
        'mtkl' => ['Matematika Tingkat Lanjut', 'MTKL', 30, '(matematika|\\bmtk\\b).*lanjut'],
        'mtk' => ['Matematika', 'MTK', 30, '^(?!.*lanjut).*(\\bmtk\\b|matematika)'],
        'ingl' => ['Bahasa Inggris Tingkat Lanjut', 'INGL', 30, 'inggris.*lanjut'],
        'ing' => ['Bahasa Inggris', 'ING', 24, '^(?!.*lanjut).*(\\bing\\b|inggris|\\benglish\\b)'],
        'pp' => ['Pendidikan Pancasila', 'PP', 20, '\\bpp\\b|pancasila|\\bpp?kn\\b|kewarganegaraan'],
        'inf' => ['Informatika', 'INF', 20, '\\binf\\b|informatika|\\btik\\b'],
        'pjok' => ['Pendidikan Jasmani, Olahraga dan Kesehatan', 'PJOK', 20, '\\bpjok\\b|jasmani|olahraga|penjas'],
        'kka' => ['Koding dan Kecerdasan Artifisial', 'KKA', 20, '\\bkka\\b|koding|coding|kecerdasan (artifi|buatan)'],
        'arb' => ['Bahasa Arab', 'ARB', 30, '\\barab\\b'],
        'jpn' => ['Bahasa Jepang', 'JPN', 30, '\\bjepang\\b'],
        'jrm' => ['Bahasa Jerman', 'JRM', 30, '\\bjerman\\b'],
        'kor' => ['Bahasa Korea', 'KOR', 30, '\\bkorea\\b'],
        'mdr' => ['Bahasa Mandarin', 'MDR', 30, '\\bmandarin\\b'],
        'prc' => ['Bahasa Prancis', 'PRC', 30, '\\bpe?rancis\\b'],
        'sb' => ['Seni Budaya', 'SB', 20, '\\bsb\\b|\\bsbdp\\b|\\bseni\\b|musik|\\btari\\b|\\brupa\\b|teater'],
        'pra' => ['Prakarya', 'PRA', 20, 'prakarya|\\bpkwu\\b'],
        'agm' => ['Pendidikan Agama dan Budi Pekerti', 'AGM', 20, '\\bagm\\b|agama|\\bpai\\b'],
    ];

    /** Dokumen resmi membolehkan IPA dan IPS Fase E diajarkan sebagai mapel tersendiri dengan CP yang sama. */
    private const POLA_FASE_E = [
        'ipa' => '\\bfisika\\b|\\bkimia\\b|\\bbiologi\\b',
        'ips' => '\\bgeografi\\b|\\bekonomi\\b|\\bsosiologi\\b|\\bantropologi\\b|^(?!.*(lanjut|islam|kebudayaan)).*\\bsejarah\\b',
    ];

    /** Mapel bercabang: [label, [kunci => [nama, pola]]]. */
    private const CABANG = [
        'sb' => ['Cabang seni', ['musik' => ['Musik', 'musik'], 'rupa' => ['Rupa', '\\brupa\\b'], 'tari' => ['Tari', '\\btari\\b'], 'teater' => ['Teater', 'teater']]],
        'pra' => ['Jenis prakarya', ['budidaya' => ['Budi Daya', 'budi ?daya'], 'kerajinan' => ['Kerajinan', 'kerajinan'], 'pengolahan' => ['Pengolahan', 'pengolahan'], 'rekayasa' => ['Rekayasa', 'rekayasa']]],
        'agm' => ['Agama', [
            'islam' => ['Islam', 'islam|\\bpai\\b'], 'kristen' => ['Kristen', 'kristen|protestan'], 'katolik' => ['Katolik', 'katolik'],
            'hindu' => ['Hindu', 'hindu'], 'buddha' => ['Buddha', 'budd?ha'], 'khonghucu' => ['Khonghucu', 'k(h?)ong ?hu ?cu'],
        ]],
    ];

    /** @var array<string, array<string, array<string, mixed>>> */
    private static array $muat = [];

    /** Fase dari tingkat kelas 1-12. */
    public static function fase(int $tingkat): string
    {
        return match (true) {
            $tingkat >= 11 => 'F',
            $tingkat === 10 => 'E',
            $tingkat >= 7 => 'D',
            $tingkat >= 5 => 'C',
            $tingkat >= 3 => 'B',
            default => 'A',
        };
    }

    /** Fase yang dipakai sekolah ini menurut jenjangnya. @return list<string> */
    public static function faseSekolah(): array
    {
        return array_values(array_unique(array_map(self::fase(...), range(...JenjangSekolah::rentangTingkat()))));
    }

    /** Fase dari isian bebas seperti "D/VII-IX" atau "Fase D". Null bila tidak menyebut fase. */
    public static function faseDariTeks(string $teks): ?string
    {
        return preg_match('~^\s*(?:fase\s*)?([A-F])\b~i', $teks, $c) ? strtoupper($c[1]) : null;
    }

    /**
     * Semua mapel resmi pada satu fase. Mapel bercabang (Seni Budaya, Prakarya, Agama) memuat `label` + `pilihan`,
     * sedangkan yang lain langsung memuat elemen dan CP-nya.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function all(string $fase = 'D'): array
    {
        if (! isset(self::FASE[$fase])) {
            return [];
        }
        if (isset(self::$muat[$fase])) {
            return self::$muat[$fase];
        }
        $teks = require resource_path('cp/fase-'.strtolower($fase).'.php');
        $hasil = [];
        foreach (self::MAPEL as $k => [$nama, $kode, $jp, $pola]) {
            if (! isset($teks[$k])) {
                continue;
            }
            if ($fase === 'E' && isset(self::POLA_FASE_E[$k])) {
                $pola .= '|'.self::POLA_FASE_E[$k];
            }
            if ($fase === 'F' && $k === 'pra') {
                $nama = 'Prakarya dan Kewirausahaan';
            }
            $hasil[$k] = ['nama' => $nama, 'kode' => $kode, 'fase' => $fase.'/'.self::FASE[$fase], 'jp_default' => $jp, 'pola' => $pola];
            if (isset(self::CABANG[$k])) {
                [$label, $cabang] = self::CABANG[$k];
                $hasil[$k] += ['label' => $label, 'pilihan' => []];
                foreach ($cabang as $c => [$namaCabang, $polaCabang]) {
                    $hasil[$k]['pilihan'][$c] = ['nama' => $namaCabang, 'pola' => $polaCabang] + self::isi($teks[$k][$c], $fase);
                }
            } else {
                $hasil[$k] += self::isi($teks[$k], $fase);
            }
        }

        return self::$muat[$fase] = $hasil;
    }

    /** @return array{elemen_utama: string, cp_utama: string, elemen_list: list<array{nama: string, cp: string}>} */
    private static function isi(array $elemen, string $fase): array
    {
        return [
            'elemen_utama' => implode(', ', array_column($elemen, 0)),
            'cp_utama' => "Pada akhir Fase {$fase}, murid memiliki kemampuan sebagai berikut.\n".implode("\n", array_map(fn ($e) => "{$e[0]}: {$e[1]}", $elemen)),
            'elemen_list' => array_map(fn ($e) => ['nama' => $e[0], 'cp' => $e[1]], $elemen),
        ];
    }

    /**
     * CP satu mapel dari nama atau kodenya. Null bila mapel tidak ada di daftar resmi fase itu,
     * atau bila cabang seni / prakarya / agamanya belum jelas (lihat pilihan()).
     *
     * @return array<string, mixed>|null
     */
    public static function find(string $mapel, ?string $pilihan = null, string $fase = 'D'): ?array
    {
        $m = self::mapel($mapel, $fase);
        if (! isset($m['pilihan'])) {
            return $m;
        }
        $v = $m['pilihan'][$pilihan ?? self::terpilih($m, $mapel) ?? ''] ?? null;

        return $v ? ['nama' => "{$m['nama']} ({$v['nama']})"] + $v + $m : null;
    }

    /**
     * Pilihan cabang seni, jenis prakarya, atau agama untuk mapel ini. Null bila tidak bercabang.
     * `terpilih` terisi bila nama mapel sudah menyebutnya, mis. "Seni Musik".
     *
     * @return array{label: string, opsi: array<string, string>, terpilih: string|null}|null
     */
    public static function pilihan(string $mapel, string $fase = 'D'): ?array
    {
        $m = self::mapel($mapel, $fase);

        return isset($m['pilihan'])
            ? ['label' => $m['label'], 'opsi' => array_map(fn ($v) => $v['nama'], $m['pilihan']), 'terpilih' => self::terpilih($m, $mapel)]
            : null;
    }

    private static function mapel(string $nama, string $fase): ?array
    {
        foreach (self::all($fase) as $m) {
            if (preg_match("~{$m['pola']}~i", $nama)) {
                return $m;
            }
        }

        return null;
    }

    private static function terpilih(array $mapel, string $nama): ?string
    {
        $cocok = array_keys(array_filter($mapel['pilihan'], fn ($v) => preg_match("~{$v['pola']}~i", $nama) === 1));

        // "Seni Musik dan Tari" tetap ditanyakan.
        return count($cocok) === 1 ? $cocok[0] : null;
    }
}
