<?php

namespace App\Support;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMText;
use Illuminate\Support\Facades\Storage;

/**
 * Isi soal (HTML editor) => balok sederhana untuk dicetak ke PDF, Word, dan Excel.
 * Hanya teks, tebal/miring/garis bawah/pangkat, gambar, dan tabel yang dibawa; sisanya dibuang,
 * jadi tidak ada HTML guru yang sampai mentah ke mesin cetak.
 *
 * Balok: ['run' => [[teks, gaya], ...]] | ['gambar' => array] | ['tabel' => list<list<run>>]
 * Gaya: string berisi huruf b, i, u, p (pangkat), n (indeks bawah), r (rumus; elemen ke-3 = SVG).
 */
final class IsiHtml
{
    private const MAKS_SISI = 900;

    private const MAKS_PIKSEL = 40_000_000;

    /** @var array<string, array|null> */
    private static array $gambar = [];

    /** @var list<array> */
    private array $balok = [];

    /** @var list<array> */
    private array $run = [];

    /** @return list<array> */
    public static function balok(?string $html): array
    {
        $html = trim((string) $html);
        if ($html === '') {
            return [];
        }
        $dom = new DOMDocument;
        $lama = libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="UTF-8"><body>'.$html.'</body>', LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($lama);
        $ini = new self;
        if ($body = $dom->getElementsByTagName('body')->item(0)) {
            $ini->anak($body, '');
        }
        $ini->tutup();

        return $ini->balok;
    }

    /** @param list<array> $run */
    public static function polos(array $run): string
    {
        return implode('', array_column($run, 0));
    }

    private function anak(DOMNode $n, string $gaya): void
    {
        $no = 0;
        foreach ($n->childNodes as $c) {
            if ($c instanceof DOMText) {
                $t = preg_replace('/[\s\x{00A0}\x{200B}]+/u', ' ', $c->data);
                if ($t !== '' && ! ($t === ' ' && $this->run === [])) {
                    $this->run[] = [$this->run === [] ? ltrim($t) : $t, $gaya];
                }

                continue;
            }
            if (! $c instanceof DOMElement) {
                continue;
            }
            $tag = strtolower($c->tagName);
            if (in_array($tag, ['script', 'style', 'iframe', 'object', 'svg', 'head', 'title'], true)) {
                continue;
            }
            if ($tag === 'br') {
                $this->tutup();
            } elseif ($tag === 'img') {
                $this->gambarSoal($c, $gaya);
            } elseif ($tag === 'table') {
                $this->tutup();
                $this->tabel($c);
            } elseif (in_array($tag, ['p', 'div', 'li', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'ul', 'ol', 'blockquote', 'figure', 'figcaption', 'pre', 'hr'], true)) {
                $this->tutup();
                if ($tag === 'li') {
                    $this->run[] = [strtolower($n->nodeName) === 'ol' ? (++$no).'. ' : '• ', $gaya];
                }
                $this->anak($c, $tag[0] === 'h' && $tag !== 'hr' ? $gaya.'b' : $gaya);
                $this->tutup();
            } else {
                $tambah = ['b' => 'b', 'strong' => 'b', 'i' => 'i', 'em' => 'i', 'u' => 'u', 'ins' => 'u', 'sup' => 'p', 'sub' => 'n'][$tag] ?? '';
                $css = strtolower($c->getAttribute('style'));
                $tambah .= str_contains($css, 'underline') ? 'u' : '';
                $tambah .= preg_match('/font-weight\s*:\s*(bold|[6-9]00)/', $css) ? 'b' : '';
                $tambah .= preg_match('/font-style\s*:\s*italic/', $css) ? 'i' : '';
                $this->anak($c, $gaya.$tambah);
            }
        }
    }

    private function tutup(): void
    {
        $akhir = array_key_last($this->run);
        if ($akhir !== null) {
            $this->run[$akhir][0] = rtrim($this->run[$akhir][0]);
        }
        if (trim(self::polos($this->run)) !== '') {
            $this->balok[] = ['run' => $this->run];
        }
        $this->run = [];
    }

    private function gambarSoal(DOMElement $c, string $gaya): void
    {
        $src = $c->getAttribute('src');
        $rumus = trim($c->getAttribute('data-latex'));
        if ($rumus !== '') {
            $this->run[] = [$rumus, $gaya.'r', self::svgAman($src)];

            return;
        }
        $this->tutup();
        $g = self::gambar($src);
        if (! $g) {
            $this->balok[] = ['run' => [['[Gambar tidak ditemukan]', 'i']]];

            return;
        }
        // Ukuran yang diatur guru di editor dihormati selama masuk akal.
        $lebar = (int) $c->getAttribute('width');
        if ($lebar >= 20 && $lebar < $g['w']) {
            $g['h'] = max(1, (int) round($g['h'] * $lebar / $g['w']));
            $g['w'] = $lebar;
        }
        $this->balok[] = ['gambar' => $g];
    }

    private function tabel(DOMElement $t): void
    {
        $baris = [];
        foreach ($t->getElementsByTagName('tr') as $tr) {
            $sel = [];
            foreach ($tr->childNodes as $td) {
                if ($td instanceof DOMElement && in_array(strtolower($td->tagName), ['td', 'th'], true)) {
                    $isi = new self;
                    $isi->anak($td, strtolower($td->tagName) === 'th' ? 'b' : '');
                    $isi->tutup();
                    $run = [];
                    foreach ($isi->balok as $b) {
                        if (isset($b['run'])) {
                            $run = $run === [] ? $b['run'] : [...$run, [' ', ''], ...$b['run']];
                        } elseif (isset($b['gambar'])) {
                            $sisip[] = $b;
                        }
                    }
                    $sel[] = $run;
                }
            }
            if ($sel !== []) {
                $baris[] = $sel;
            }
        }
        if ($baris !== []) {
            $kolom = max(array_map('count', $baris));
            $this->balok[] = ['tabel' => array_map(fn ($b) => array_pad($b, $kolom, []), $baris)];
        }
        // Gambar di dalam tabel dicetak tepat di bawah tabelnya.
        array_push($this->balok, ...($sisip ?? []));
    }

    /** SVG rumus dari MathJax: hanya garis dan bentuk, tanpa rujukan ke berkas lain. */
    private static function svgAman(string $src): ?string
    {
        if (! preg_match('~^data:image/svg\+xml[^,]*,~i', $src, $m) || strlen($src) > 300_000) {
            return null;
        }
        $isi = substr($src, strlen($m[0]));
        $svg = stripos($m[0], ';base64') !== false ? (string) base64_decode($isi, true) : rawurldecode($isi);

        return str_contains($svg, '<svg') && ! preg_match('~<(?:image|script|style|foreignObject|use|a|!ENTITY|!DOCTYPE)\b|(?:href|url)\s*[=(]\s*["\']?(?!#)~i', $svg) ? $svg : null;
    }

    /**
     * Gambar milik sekolah (storage publik) atau data URI, dikecilkan supaya berkas cetak ringan.
     * Alamat luar tidak pernah diunduh. @return array{data: string, mime: string, w: int, h: int}|null
     */
    public static function gambar(?string $src): ?array
    {
        $src = trim((string) $src);
        if ($src === '') {
            return null;
        }
        $kunci = md5($src);
        if (! array_key_exists($kunci, self::$gambar)) {
            $bytes = null;
            if (preg_match('~^data:image/(?:png|jpe?g|gif|webp);base64,(.+)$~is', $src, $m)) {
                $bytes = strlen($m[1]) <= 12_000_000 ? (base64_decode($m[1], true) ?: null) : null;
            } elseif (preg_match('~(?:^|/)storage/(.+)$~i', (string) parse_url($src, PHP_URL_PATH), $m)) {
                $bytes = self::bacaPublik(rawurldecode($m[1]));
            }
            self::$gambar[$kunci] = $bytes === null ? null : self::kecilkan($bytes);
        }

        return self::$gambar[$kunci];
    }

    /** Gambar dari path berkas tepercaya (logo) atau path relatif di storage publik (tanda tangan). */
    public static function berkas(?string $path, int $maks = 500): ?array
    {
        if (! $path) {
            return null;
        }
        $bytes = is_file($path) ? (@file_get_contents($path) ?: null) : self::bacaPublik($path);

        return $bytes === null ? null : self::kecilkan($bytes, $maks);
    }

    /** Cap menimpa sisi kiri tanda tangan seperti di rapor; latar putih keduanya dibuat tembus. */
    public static function capDanTtd(?array $cap, ?array $ttd): ?array
    {
        $c = $cap ? @imagecreatefromstring($cap['data']) : false;
        $t = $ttd ? @imagecreatefromstring($ttd['data']) : false;
        if (! $c) {
            return $ttd;
        }
        [$w, $h] = [$t ? 400 : 240, 240];
        $kertas = function ($im, int $x, int $y, int $mw, int $mh) use ($w, $h) {
            $s = min($mw / imagesx($im), $mh / imagesy($im));
            [$gw, $gh] = [max(1, (int) round(imagesx($im) * $s)), max(1, (int) round(imagesy($im) * $s))];
            $k = imagecreatetruecolor($w, $h);
            imagefill($k, 0, 0, 0xFFFFFF);
            imagecopyresampled($k, $im, $x + intdiv($mw - $gw, 2), $y + intdiv($mh - $gh, 2), 0, 0, $gw, $gh, imagesx($im), imagesy($im));

            return $k;
        };
        $a = $kertas($c, 0, 0, 240, 240);
        $b = $t ? $kertas($t, 110, 45, 290, 150) : null;
        $hasil = imagecreatetruecolor($w, $h);
        imagealphablending($hasil, false);
        imagesavealpha($hasil, true);
        for ($y = 0; $y < $h; $y++) {
            for ($x = 0; $x < $w; $x++) {
                $p = imagecolorat($a, $x, $y);
                $q = $b ? imagecolorat($b, $x, $y) : 0xFFFFFF;
                // Tinta dikalikan (dua lapis tinta tembus pandang), lalu putihnya diubah menjadi transparan.
                $rgb = [];
                foreach ([16, 8, 0] as $geser) {
                    $rgb[] = intdiv((($p >> $geser) & 255) * (($q >> $geser) & 255), 255);
                }
                $pekat = 255 - min($rgb);
                [$m, $g, $n] = $pekat < 12 ? [255, 255, 255] : array_map(fn ($v) => max(0, (int) round(255 - (255 - $v) * 255 / $pekat)), $rgb);
                imagesetpixel($hasil, $x, $y, (($pekat < 12 ? 127 : 127 - intdiv($pekat, 2)) << 24) | ($m << 16) | ($g << 8) | $n);
            }
        }
        ob_start();
        imagepng($hasil, null, 7);

        return ['data' => (string) ob_get_clean(), 'mime' => 'image/png', 'w' => $w, 'h' => $h];
    }

    private static function bacaPublik(string $relatif): ?string
    {
        $akar = realpath(Storage::disk('public')->path(''));
        $path = realpath(Storage::disk('public')->path($relatif));

        return $akar && $path && str_starts_with($path, rtrim($akar, '/\\').DIRECTORY_SEPARATOR) && is_file($path) && filesize($path) <= 12_000_000
            ? (@file_get_contents($path) ?: null) : null;
    }

    private static function kecilkan(string $bytes, int $maks = self::MAKS_SISI): ?array
    {
        $info = @getimagesizefromstring($bytes);
        if (! $info || ! in_array($info[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG, IMAGETYPE_GIF, IMAGETYPE_WEBP], true) || $info[0] * $info[1] > self::MAKS_PIKSEL) {
            return null;
        }
        $im = @imagecreatefromstring($bytes);
        if (! $im) {
            return null;
        }
        $jpeg = $info[2] === IMAGETYPE_JPEG;
        // Foto HP menyimpan arah putar terpisah; browser menerapkannya, GD tidak.
        if ($jpeg && function_exists('exif_read_data')) {
            $putar = [3 => 180, 6 => -90, 8 => 90][(int) ((@exif_read_data('data://image/jpeg;base64,'.base64_encode($bytes)) ?: [])['Orientation'] ?? 1)] ?? 0;
            $im = $putar ? (imagerotate($im, $putar, 0) ?: $im) : $im;
        }
        [$w, $h] = [imagesx($im), imagesy($im)];
        $skala = min(1, $maks / max($w, $h));
        $hasil = imagecreatetruecolor($wb = max(1, (int) round($w * $skala)), $hb = max(1, (int) round($h * $skala)));
        imagealphablending($hasil, false);
        imagesavealpha($hasil, true);
        imagefill($hasil, 0, 0, imagecolorallocatealpha($hasil, 255, 255, 255, 127));
        imagecopyresampled($hasil, $im, 0, 0, 0, 0, $wb, $hb, $w, $h);
        ob_start();
        $jpeg ? imagejpeg($hasil, null, 85) : imagepng($hasil, null, 7);

        return ['data' => (string) ob_get_clean(), 'mime' => $jpeg ? 'image/jpeg' : 'image/png', 'w' => $wb, 'h' => $hb];
    }
}
