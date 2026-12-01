<?php

namespace App\Support;

/**
 * Teks pasangan soal MENCOCOKKAN (tipe 'match').
 *
 * Bug PAS019 (laporan FL 01-12-2026): browser siswa menerima pasangan versi RichText::clean()
 * (lihat Ujian::getCachedSoalTampil) — jawaban tersimpan dgn KUNCI teks versi itu — sedangkan
 * penilai membandingkan === dgn HTML mentah di DB. Utk HTML tempelan Word keduanya tak pernah
 * sama (class/style dibuang, `<span>&nbsp;</span>` pemisah kata ikut hilang → "olehorang"),
 * jadi 89 siswa × 3 soal bernilai 0 & tampil "(tak dijawab)". Semua pencocokan pasangan
 * (penilai, halaman detail hasil, export analisis) WAJIB lewat normalize() di sini.
 */
final class MatchText
{
    /** @var array<string,string> memo normalize() — teks pasangan yg sama dinormalisasi ribuan kali saat menilai satu kelas */
    private static array $memo = [];
    private const MEMO_MAKS = 2000;
    /** Teks lebih panjang (mis. rumus SVG data-URI puluhan KB) tak disimpan di memo — supaya memo tak membengkak di proses yg berjalan lama (queue worker). */
    private const MEMO_PANJANG_MAKS = 2048;

    /**
     * Bentuk pembanding: tag HTML & entitas dibuang, NBSP jadi spasi, SEMUA whitespace dibuang,
     * huruf kecil. Gambar (mis. rumus SVG) tak punya teks — src-nya dipakai sbg penanda supaya
     * pasangan yg isinya cuma gambar tak jadi '' semua (dan saling "cocok").
     */
    public static function normalize(mixed $teks): string
    {
        if (! is_string($teks) && ! is_numeric($teks)) {
            return '';
        }
        $teks = (string) $teks;
        if ($teks === '') {
            return '';
        }
        if (isset(self::$memo[$teks])) {
            return self::$memo[$teks];
        }

        $hasil = preg_replace_callback('#<img\b[^>]*>#i', function ($m) {
            return preg_match('#\ssrc\s*=\s*(["\'])(.*?)\1#is', $m[0], $src) ? ' [img:' . $src[2] . '] ' : ' ';
        }, $teks);
        $hasil = strip_tags($hasil);
        $hasil = html_entity_decode($hasil, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $hasil = str_replace("\u{00A0}", ' ', $hasil);
        $hasil = preg_replace('/[\s\p{Z}\x{200B}-\x{200D}\x{FEFF}]+/u', '', $hasil) ?? $hasil;
        $hasil = mb_strtolower($hasil, 'UTF-8');

        if (strlen($teks) > self::MEMO_PANJANG_MAKS) {
            return $hasil;
        }
        if (count(self::$memo) >= self::MEMO_MAKS) {
            self::$memo = [];
        }

        return self::$memo[$teks] = $hasil;
    }

    /**
     * Jawaban siswa ({kiri => kanan}) diindeks ulang dgn kiri TERNORMALISASI.
     * Nilai kanan dikembalikan MENTAH (utk ditampilkan apa adanya).
     *
     * @return array<string,string>
     */
    public static function petaJawaban(mixed $jawabanPasangan): array
    {
        $peta = [];
        foreach (is_array($jawabanPasangan) ? $jawabanPasangan : [] as $kiri => $kanan) {
            if (is_string($kanan) || is_numeric($kanan)) {
                $peta[self::normalize((string) $kiri)] = (string) $kanan;
            }
        }

        return $peta;
    }

    /** Jawaban kanan siswa (mentah) utk pasangan berkiri $kiri, atau null bila tak dijawab. */
    public static function jawabanUntuk(array $petaJawaban, string $kiri): ?string
    {
        return $petaJawaban[self::normalize($kiri)] ?? null;
    }

    public static function sama(?string $a, ?string $b): bool
    {
        return $a !== null && $b !== null && self::normalize($a) === self::normalize($b);
    }

    /**
     * Pembersih HTML Word utk teks pasangan SAAT DISIMPAN: buang komentar (termasuk komentar
     * kondisional `<!--[if ...]>`), penanda `<![if ...]>`, tag ber-namespace Office (`<o:p>`,
     * `<w:...>`), bungkus `<span>`, serta atribut style/class/lang. Isi teks — termasuk `&nbsp;`
     * pemisah kata di dalam span — DIPERTAHANKAN (beda dgn RichText::clean yg membuang span
     * berisi spasi). Hasil akhirnya lewat RichText::clean (sanitasi XSS) & sudah stabil di sana:
     * RichText::clean(hasil) === hasil, jadi kunci jawaban siswa = persis teks tersimpan.
     */
    public static function bersihkanHtml(?string $html): string
    {
        $html = (string) $html;
        if ($html === '') {
            return '';
        }

        $html = preg_replace('#<!--[\s\S]*?-->#', '', $html);
        $html = preg_replace('#<!\[(?:end)?if[^\]]*\]>#i', '', $html);
        $html = preg_replace('#</?[a-z0-9]+:[a-z0-9\-]+\b[^>]*>#i', '', $html);
        $html = preg_replace('#</?span\b[^>]*>#i', '', $html);
        // Atribut style/class/lang HANYA di dalam tag (bukan teks biasa yg kebetulan memuat "style=").
        $html = preg_replace_callback('#<[a-z][a-z0-9]*\b[^>]*>#i', function ($m) {
            return preg_replace('#\s(?:style|class|lang)\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+)#i', '', $m[0]);
        }, $html);

        return RichText::clean($html);
    }

    /**
     * meta soal match dgn semua pasangan dibersihkan (bentuk {left,right}; kunci lama kiri/kanan
     * ikut dibaca). Pasangan yg kiri & kanannya kosong dibuang. Kunci meta lain (poin_salah, …)
     * dipertahankan. Tipe lain / meta tanpa pairs: dikembalikan apa adanya.
     */
    public static function bersihkanMeta(?array $meta, string $tipe): ?array
    {
        if ($tipe !== 'match' || ! is_array($meta['pairs'] ?? null)) {
            return $meta;
        }

        $meta['pairs'] = collect($meta['pairs'])
            ->filter(fn ($p) => is_array($p))
            ->map(fn (array $p) => [
                'left'  => self::bersihkanHtml($p['left'] ?? $p['kiri'] ?? ''),
                'right' => self::bersihkanHtml($p['right'] ?? $p['kanan'] ?? ''),
            ])
            ->filter(fn ($p) => $p['left'] !== '' || $p['right'] !== '')
            ->values()
            ->all();

        return $meta;
    }
}
