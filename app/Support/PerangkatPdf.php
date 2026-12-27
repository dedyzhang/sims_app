<?php

namespace App\Support;

use Barryvdh\DomPDF\Facade\Pdf;
use Dompdf\FontMetrics;

/**
 * Lembar PerangkatCetak => satu berkas PDF (DomPDF).
 * DomPDF memotong sel rowspan yang melewati batas halaman, jadi sel gabungan ditulis sebagai baris biasa
 * tanpa garis dalam, dan teks panjang (CP) dialirkan per baris ke baris-baris itu.
 */
final class PerangkatPdf
{
    private const TEPI = 34; // pt

    private FontMetrics $ukur;

    private string $biasa;

    private string $tebal;

    private float $isi; // lebar isi halaman

    private float $huruf;

    private float $lh;

    private float $pad = 3;

    private bool $belah = false; // tabel panjang seperti RPM: tiap baris diberi jarak bawah penuh

    private function __construct(private bool $mendatar)
    {
        $this->isi = ($mendatar ? 841.89 : 595.28) - 2 * self::TEPI;
    }

    /** Huruf yang tidak bisa dicetak benar oleh font PDF bawaan. */
    public static function adaHurufKhusus(array $lembar): bool
    {
        $ada = false;
        array_walk_recursive($lembar, function ($v, $k) use (&$ada) {
            // Isi berkas gambar dilewati: byte acaknya bisa terbaca seperti huruf Han.
            $ada = $ada || ($k !== 'data' && is_string($v) && preg_match('/[\p{Han}\p{Hiragana}\p{Katakana}\p{Hangul}\p{Arabic}\p{Thai}\p{Devanagari}]/u', $v) === 1);
        });

        return $ada;
    }

    public static function buat(array $lembar): string
    {
        $kop = self::kop();

        return GabungPdf::gabung(array_map(fn ($l) => $l['pdf']['data'] ?? (new self($l['mendatar']))->render($l, $kop), $lembar));
    }

    private static function kop(): string
    {
        $logo = function (?string $path) {
            $g = self::latarPutih(IsiHtml::berkas($path, 260));
            $s = $g ? min(66 / $g['w'], 66 / $g['h']) : 0;

            return $g ? '<img src="'.self::uri($g).'" style="width:'.round($g['w'] * $s, 1).'pt;height:'.round($g['h'] * $s, 1).'pt">' : '';
        };

        return '<table class="kop"><tr><td style="width:72pt">'.$logo(SchoolLetterhead::logoKiriPath()).'</td><td>'.SchoolLetterhead::kopTeksHtml().'</td><td style="width:72pt">'.$logo(SchoolLetterhead::logoKananPath()).'</td></tr></table><div class="garis"></div>';
    }

    /** Kertasnya putih, jadi logo tidak perlu transparan: DomPDF mengolah transparansi per piksel, 0,3 detik di tiap lembar. */
    private static function latarPutih(?array $g): ?array
    {
        $asal = $g ? @imagecreatefromstring($g['data']) : false;
        if (! $asal) {
            return $g;
        }
        $putih = imagecreatetruecolor(imagesx($asal), imagesy($asal));
        imagefill($putih, 0, 0, 0xFFFFFF);
        imagecopy($putih, $asal, 0, 0, 0, 0, imagesx($asal), imagesy($asal));
        ob_start();
        imagepng($putih, null, 7);

        return ['data' => (string) ob_get_clean(), 'mime' => 'image/png'] + $g;
    }

    private static function uri(array $g): string
    {
        return 'data:'.$g['mime'].';base64,'.base64_encode($g['data']);
    }

    private function render(array $l, string $kop): string
    {
        $pdf = Pdf::setPaper('a4', $this->mendatar ? 'landscape' : 'portrait')->setOption(['isRemoteEnabled' => false, 'isPhpEnabled' => false, 'defaultFont' => 'Helvetica']);
        $this->ukur = $pdf->getDomPDF()->getFontMetrics();
        $this->biasa = $this->ukur->getFont('Helvetica', 'normal');
        $this->tebal = $this->ukur->getFont('Helvetica', 'bold');

        $html = $l['bingkai'] ? '<div class="bingkai"></div>' : '';
        $html .= $l['kop'] ? $kop : '';
        foreach ($l['blok'] as $b) {
            $html .= $this->{'blok'.ucfirst($b['jenis'])}($b);
        }

        return $pdf->loadHTML('<!DOCTYPE html><html><head><meta charset="utf-8"><style>'.self::css().'</style></head><body>'.$html.'</body></html>', 'UTF-8')->output();
    }

    private static function css(): string
    {
        return '@page{margin:'.self::TEPI.'pt '.self::TEPI.'pt 24pt}
            body{margin:0;font:10pt/12.5pt Helvetica,"DejaVu Sans";color:#000}
            p{margin:0}
            .bingkai{position:fixed;top:-8pt;left:-8pt;right:-8pt;bottom:2pt;border:2.5pt solid #000}
            .kop{width:100%;border-collapse:collapse}.kop td{text-align:center;vertical-align:middle;padding:0;line-height:1.2}.kop p,.kop h2{margin:0!important}.kop a{color:#000;text-decoration:none}
            .garis{border-top:2pt solid #000;border-bottom:.6pt solid #000;height:1.6pt;margin:3pt 0 5pt}
            .judul{text-align:center;font-weight:bold;font-size:11.5pt;line-height:13.5pt;margin-bottom:6pt}
            .sub{font-weight:bold;margin:8pt 0 4pt;page-break-after:avoid}
            .ident{border-collapse:collapse;margin-bottom:8pt}.ident td{padding:1pt 6pt 1pt 0;vertical-align:top}
            .t{width:100%;border-collapse:collapse;table-layout:fixed;margin-bottom:5pt}
            .t td,.t th{border:.6pt solid #000;vertical-align:top;text-align:left;font-weight:normal;word-wrap:break-word}
            .t th{vertical-align:middle}
            .t tr.u td{border:none;padding:0;height:0;line-height:0;font-size:0}
            .ttd{width:100%;border-collapse:collapse;margin-top:6pt;page-break-inside:avoid}.ttd td{width:50%;text-align:center;vertical-align:top;padding:0}
            .ttd .g{text-align:center}
            .dlm td{border:.6pt solid #000;padding:2pt}';
    }

    private static function e(string|int $t): string
    {
        return nl2br(e((string) $t), false);
    }

    // ---------- Blok ----------

    private function blokJudul(array $b): string
    {
        return '<div class="judul">'.implode('<br>', array_map(self::e(...), $b['baris'])).'</div>';
    }

    private function blokSubjudul(array $b): string
    {
        return '<p class="sub">'.self::e($b['teks']).'</p>';
    }

    private function blokTeks(array $b): string
    {
        return '<p>'.self::e($b['teks']).'</p>';
    }

    /** Naskah soal: tiap baris punya tanda (nomor atau huruf) yang menggantung sesuai tingkatnya. */
    private function blokNaskah(array $b): string
    {
        return implode('', array_map(function ($x) {
            $gantung = $x['tingkat'] === 2 ? 16 : 20;
            $gaya = 'position:relative;margin:'.$x['atas'].'pt 0 2pt '.[0, 20, 36][$x['tingkat']].'pt;'.(empty($x['b']) ? '' : 'font-weight:bold;').(empty($x['tahan']) ? '' : 'page-break-after:avoid;');

            return '<div style="'.$gaya.'">'.($x['tanda'] === '' ? '' : '<span style="position:absolute;left:-'.$gantung.'pt;top:0">'.self::e($x['tanda']).'</span>').self::e($x['t']).'</div>';
        }, $b['baris']));
    }

    private function blokTengah(array $b): string
    {
        return '<div style="text-align:center;margin-top:'.$b['atas'].'pt;font-size:'.$b['huruf'].'pt;line-height:'.($b['huruf'] * 1.4).'pt;'.(empty($b['tebal']) ? '' : 'font-weight:bold').'">'.implode('<br>', array_map(self::e(...), $b['baris'])).'</div>';
    }

    private function blokGambar(array $b): string
    {
        $g = $b['gambar'];
        $s = $g ? min($b['tinggi'] / $g['h'], ($b['lebar'] ?? 300) / $g['w']) : 0;

        return '<div style="text-align:center;margin-top:'.$b['atas'].'pt;height:'.$b['tinggi'].'pt">'.($g ? '<img src="'.self::uri($g).'" style="width:'.round($g['w'] * $s, 1).'pt;height:'.round($g['h'] * $s, 1).'pt">' : '').'</div>';
    }

    private function blokIdentitas(array $b): string
    {
        $h = '';
        foreach ($b['isi'] as $k => $v) {
            $h .= '<tr><td>'.self::e($k).'</td><td>: '.self::e((string) $v).'</td></tr>';
        }

        return '<table class="ident">'.$h.'</table>';
    }

    private function blokTtd(array $b): string
    {
        $kotak = $this->mendatar ? 36 : (empty($b['kepala']['cap']) ? 56 : 74);
        $sisi = function (?array $o, string $atas) use ($kotak) {
            if (! $o) {
                return '';
            }
            $g = $o['gambar'];
            // Di lembar mendatar cap lebih tinggi daripada tempatnya, jadi menimpa sedikit teks di atas dan bawahnya seperti cap asli.
            $tinggi = $this->mendatar && ! empty($o['cap']) ? 60 : $kotak - 2;
            $s = $g ? min($tinggi / $g['h'], 140 / $g['w']) : 0;

            return self::e($atas).'<br>'.self::e($o['jabatan']).'<div class="g" style="height:'.$kotak.'pt">'.($g ? '<img src="'.self::uri($g).'" style="'.($tinggi > $kotak ? 'margin-top:'.(($kotak - $tinggi) / 2).'pt;' : '').'width:'.round($g['w'] * $s, 1).'pt;height:'.round($g['h'] * $s, 1).'pt">' : '').'</div><b><u>'.self::e($o['nama']).'</u></b><br>'.self::e($o['nomor']);
        };

        return '<table class="ttd"'.($this->mendatar ? ' style="font-size:9pt;line-height:11pt"' : '').'><tr><td>'.$sisi($b['kepala'], 'Mengetahui,').'</td><td>'.$sisi($b['guru'], $b['tanggal']).'</td></tr></table>';
    }

    // ---------- Tabel ----------

    private function blokTabel(array $b): string
    {
        $this->huruf = $b['huruf'] ?? ($this->mendatar ? 8.5 : 9.5);
        $this->lh = round($this->huruf * 1.25, 2);
        $this->pad = empty($b['rapat']) ? 3 : 1.8;
        $this->belah = ! empty($b['belah']);
        $lebar = array_map(fn ($w) => $w / array_sum($b['lebar']) * $this->isi, $b['lebar']);

        // Lebar kolom di DomPDF hanya patuh pada baris pertama, jadi baris pertama khusus untuk ukuran.
        $html = '<table class="t'.(isset($b['garis']) ? ' g'.$b['garis'] : '').'" style="font-size:'.$this->huruf.'pt;line-height:'.$this->lh.'pt"><thead><tr class="u">'.implode('', array_map(fn ($w) => '<td style="width:'.round($w / $this->isi * 100, 3).'%"></td>', $lebar)).'</tr>';
        if ($b['kepala']) {
            foreach ($b['kepala'] as $baris) {
                $html .= '<tr>'.implode('', array_map(fn ($s) => '<th'.(($s['r'] ?? 1) > 1 ? ' rowspan="'.$s['r'].'"' : '').(($s['c'] ?? 1) > 1 ? ' colspan="'.$s['c'].'"' : '').' style="padding:'.$this->pad.'pt;'.self::gaya($s).'">'.self::e($s['t']).'</th>', $baris)).'</tr>';
            }
        }

        $html = (isset($b['garis']) ? '<style>.g'.$b['garis'].' td,.g'.$b['garis'].' th{border-color:#'.$b['garis'].'}</style>' : '').$html;

        return $html.'</thead><tbody>'.$this->barisTabel($b['baris'], $lebar).'</tbody></table>';
    }

    private static function gaya(array $s): string
    {
        return (isset($s['a']) ? 'text-align:'.$s['a'].';' : '').(empty($s['b']) ? '' : 'font-weight:bold;').(isset($s['z']) ? 'font-size:'.$s['z'].'pt;' : '').(isset($s['f']) ? 'background:#'.$s['f'].';' : '').(isset($s['w']) ? 'color:#'.$s['w'].';' : '').(empty($s['tanpa']) ? '' : 'border:none;vertical-align:middle;');
    }

    private function barisTabel(array $baris, array $lebar): string
    {
        [$petak, $n] = PerangkatCetak::petak($baris);

        // Tiap baris asli bisa menjadi beberapa subbaris; nilainya = perkiraan jumlah baris teks.
        $sub = array_fill(0, $n, [1]);
        foreach ($petak as $i => $x) {
            $petak[$i]['w'] = $w = array_sum(array_slice($lebar, $x['k'], $x['c'])) - 2 * $this->pad;
            $s = $x['sel'];
            if (isset($s['soal'])) {
                $sub[$x['b']] = array_map(fn ($q) => $this->tinggiBalok($q, $w), $s['soal']) ?: [1];
            } elseif (empty($s['alir']) && empty($s['putar'])) {
                $sub[$x['b']][0] = max($sub[$x['b']][0], count($this->bungkus((string) ($s['t'] ?? ''), $w, ! empty($s['b']))));
            }
        }
        foreach ($petak as $i => $x) {
            if (empty($x['sel']['alir'])) {
                continue;
            }
            $teks = $this->bungkus((string) $x['sel']['t'], $x['w'], false);
            $akhir = $x['b'] + $x['r'] - 1;
            $aliran = [];
            for ($b = $x['b']; $b <= $akhir; $b++) {
                foreach ($sub[$b] as $q => $tinggi) {
                    $muat = (int) ceil(($tinggi * $this->lh + 2 * $this->pad) / $this->lh);
                    $aliran["$b|$q"] = array_splice($teks, 0, $muat);
                }
            }
            while ($teks) {
                $sub[$akhir][] = 5;
                $aliran[$akhir.'|'.array_key_last($sub[$akhir])] = array_splice($teks, 0, 6);
            }
            $petak[$i]['aliran'] = $aliran;
        }
        $tinggi = array_sum(array_map(fn ($s) => array_sum($s) * $this->lh + count($s) * 2 * $this->pad, $sub));

        $html = '';
        for ($b = 0; $b < $n; $b++) {
            $sel = array_filter($petak, fn ($x) => $x['b'] <= $b && $b < $x['b'] + $x['r']);
            usort($sel, fn ($x, $y) => $x['k'] <=> $y['k']);
            // Baris judul ("tahan") tidak boleh tertinggal sendirian di bawah halaman.
            $tahan = array_filter($sel, fn ($x) => ! empty($x['sel']['tahan'])) ? ' style="page-break-after:avoid"' : '';
            // Baris berisi teks tegak dilukis paling akhir; kalau tidak, latar baris di bawahnya menutupi teks itu.
            $tahan = array_filter($sel, fn ($x) => ! empty($x['sel']['putar']) && $x['b'] === $b) ? ' style="z-index:5"' : $tahan;
            foreach (array_keys($sub[$b]) as $q) {
                $html .= '<tr'.$tahan.'>';
                foreach ($sel as $x) {
                    $s = $x['sel'];
                    $awal = $b === $x['b'] && $q === 0;
                    $akhir = $b === $x['b'] + $x['r'] - 1 && $q === array_key_last($sub[$b]);
                    $gaya = 'padding:'.$this->pad.'pt;'.self::gaya($s).($awal ? '' : 'border-top:none;').($akhir ? '' : 'border-bottom:none;');
                    $isi = '';
                    if (isset($x['aliran'])) {
                        $isi = implode('<br>', array_map(e(...), $x['aliran']["$b|$q"] ?? []));
                        $gaya .= 'white-space:nowrap;'.($this->belah && $akhir ? '' : 'padding-bottom:0;').($awal ? '' : 'padding-top:0;');
                    } elseif (isset($s['soal'])) {
                        $isi = isset($s['soal'][$q]) ? $this->balok($s['soal'][$q], $x['w']) : '';
                        $gaya .= ($awal ? '' : 'padding-top:0;');
                    } elseif (! empty($s['putar'])) {
                        $isi = $awal ? $this->tegak((string) $s['t'], $x['w'] + 2 * $this->pad, min($tinggi, 300)) : '';
                        $gaya .= 'padding:0;';
                    } elseif ($awal) {
                        $isi = self::e($s['t'] ?? '');
                    }
                    $html .= '<td'.($x['c'] > 1 ? ' colspan="'.$x['c'].'"' : '').' style="'.$gaya.'">'.$isi.'</td>';
                }
                $html .= '</tr>';
            }
        }

        return $html;
    }

    /** Teks diputar 90 derajat; tidak memengaruhi tinggi baris. */
    private function tegak(string $t, float $lebar, float $tinggi): string
    {
        foreach ([7, 6, 5] as $sz) {
            $lh = $sz * 1.15;
            $baris = $this->bungkus($t, $tinggi - 8, true, $sz);
            if (count($baris) * $lh <= $lebar) {
                break;
            }
        }
        $kiri = max(0, ($lebar - count($baris) * $lh) / 2);

        return '<div style="position:relative;height:0"><div style="position:absolute;left:'.round($kiri, 1).'pt;top:'.round($tinggi, 1).'pt;width:'.round($tinggi, 1).'pt;font-size:'.$sz.'pt;line-height:'.$lh.'pt;font-weight:bold;text-align:center;white-space:nowrap;transform-origin:0 0;transform:rotate(-90deg)">'.implode('<br>', array_map(e(...), $baris)).'</div></div>';
    }

    /** Pecah teks menjadi baris sesuai lebar sebenarnya di font PDF. @return list<string> */
    private function bungkus(string $t, float $lebar, bool $tebal, ?float $sz = null): array
    {
        $font = $tebal ? $this->tebal : $this->biasa;
        $sz ??= $this->huruf;
        $panjang = fn (string $x) => $this->ukur->getTextWidth($x, $font, $sz);
        $out = [];
        foreach (explode("\n", str_replace("\r", '', $t)) as $alinea) {
            $kini = '';
            foreach (preg_split('/\s+/u', trim($alinea)) ?: [] as $kata) {
                $coba = $kini === '' ? $kata : "$kini $kata";
                if ($panjang($coba) <= $lebar) {
                    $kini = $coba;

                    continue;
                }
                if ($kini !== '') {
                    $out[] = $kini;
                }
                while ($panjang($kata) > $lebar && mb_strlen($kata) > 1) {
                    for ($i = mb_strlen($kata) - 1; $i > 1 && $panjang(mb_substr($kata, 0, $i)) > $lebar; $i--);
                    $out[] = mb_substr($kata, 0, $i);
                    $kata = mb_substr($kata, $i);
                }
                $kini = $kata;
            }
            $out[] = $kini;
        }

        return $out;
    }

    // ---------- Isi soal ----------

    /** Ukuran gambar soal dalam pt. @return array{float, float} */
    private static function ukuran(array $g, float $lebar): array
    {
        $s = min(0.75, $lebar / $g['w'], 230 / $g['h']);

        return [round($g['w'] * $s, 1), round($g['h'] * $s, 1)];
    }

    private function tinggiBalok(array $q, float $w): float
    {
        return match (true) {
            isset($q['gambar']) => ceil(self::ukuran($q['gambar'], $w - 14)[1] / $this->lh),
            isset($q['tabel']) => count($q['tabel']) * 1.5,
            default => count($this->bungkus(IsiHtml::polos($q['run']), $w - (empty($q['masuk']) ? 0 : 14), false)),
        };
    }

    private function balok(array $q, float $w): string
    {
        $dalam = empty($q['masuk']) ? '' : 'position:relative;margin-left:14pt';
        $tanda = empty($q['tanda']) ? '' : '<span style="position:absolute;left:-13pt;top:-1.5pt;font-family:DejaVu Sans">'.e($q['tanda']).'</span>';
        if (isset($q['gambar'])) {
            [$l, $t] = self::ukuran($q['gambar'], $w - 14);

            return '<div style="'.$dalam.'"><img src="'.self::uri($q['gambar']).'" style="width:'.$l.'pt;height:'.$t.'pt"></div>';
        }
        if (isset($q['tabel'])) {
            return '<table class="dlm" style="border-collapse:collapse;width:100%">'.implode('', array_map(fn ($b) => '<tr>'.implode('', array_map(fn ($r) => '<td>'.$this->run($r).'</td>', $b)).'</tr>', $q['tabel'])).'</table>';
        }

        return '<div style="'.$dalam.'">'.$tanda.$this->run($q['run']).'</div>';
    }

    private function run(array $run): string
    {
        $h = '';
        foreach ($run as $r) {
            $isi = self::e($r[0]);
            if (str_contains($r[1], 'r') && ! empty($r[2])) {
                $isi = $this->rumus($r[2]) ?? $isi;
            }
            foreach (['b' => 'b', 'i' => 'i', 'u' => 'u', 'p' => 'sup', 'n' => 'sub'] as $k => $tag) {
                $isi = str_contains($r[1], $k) ? "<$tag>$isi</$tag>" : $isi;
            }
            $h .= $isi;
        }

        return $h;
    }

    /** Rumus MathJax; ukurannya memakai satuan ex (kira-kira setengah tinggi huruf). */
    private function rumus(string $svg): ?string
    {
        if (! preg_match('/viewBox=["\']([-\d.eE\s,]+)["\']/', $svg, $m) || count($v = preg_split('/[\s,]+/', trim($m[1]))) !== 4 || $v[2] <= 0 || $v[3] <= 0) {
            return null;
        }
        $ex = $this->huruf * 0.0011; // 1000 satuan MathJax = 1 em, dibesarkan sedikit supaya terbaca
        [$w, $h] = [round($v[2] * $ex, 1), round($v[3] * $ex, 1)];
        // Dompdf tidak menghitung viewBox: ukurannya dijadikan ukuran gambar, titik awalnya digeser lewat grup.
        $svg = str_ireplace('currentColor', '#000', substr($svg, (int) strpos($svg, '<svg')));
        $svg = preg_replace('~^<svg\b[^>]*>(.*)</svg>\s*$~s', '<svg xmlns="http://www.w3.org/2000/svg" width="'.$v[2].'" height="'.$v[3].'"><g transform="translate('.(-1 * (float) $v[0]).','.(-1 * (float) $v[1]).')">$1</g></svg>', $svg);

        return '<img src="data:image/svg+xml;base64,'.base64_encode((string) $svg).'" style="width:'.$w.'pt;height:'.$h.'pt;vertical-align:middle">';
    }
}
