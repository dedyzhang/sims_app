<?php

namespace App\Support;

use ZipArchive;

/** Lembar PerangkatCetak => satu berkas Word: tiap lembar satu bagian (tegak/mendatar), lengkap dengan logo dan tanda tangan. */
final class PerangkatDocx
{
    use DocxXml;

    private const TEPI = 850; // dxa, 15 mm

    /** @var array<string, string> nama berkas media => isi */
    private array $media = [];

    private int $noGambar = 0;

    private int $isi;

    private int $huruf;

    private int $tepi;

    private string $garis = '000000';

    public static function buat(array $lembar): string
    {
        $ini = new self;
        $body = '';
        foreach ($lembar as $i => $l) {
            $body .= $ini->lembar($l, $i === count($lembar) - 1);
        }

        return $ini->paket($body);
    }

    private function lembar(array $l, bool $akhir): string
    {
        [$w, $h] = $l['mendatar'] ? [16838, 11906] : [11906, 16838];
        $this->tepi = $l['mendatar'] ? 600 : 650;
        $this->isi = $w - 2 * self::TEPI;
        $xml = $l['kop'] ? $this->kop() : '';
        foreach ($l['blok'] as $b) {
            $xml .= $this->{'blok'.ucfirst($b['jenis'])}($b);
        }
        $garis = '';
        if ($l['bingkai']) {
            $sisi = fn ($s) => '<w:'.$s.' w:val="single" w:sz="18" w:space="24" w:color="000000"/>';
            $garis = '<w:pgBorders w:offsetFrom="page">'.$sisi('top').$sisi('left').$sisi('bottom').$sisi('right').'</w:pgBorders>';
        }
        $sect = '<w:sectPr><w:type w:val="nextPage"/><w:pgSz w:w="'.$w.'" w:h="'.$h.'"'.($l['mendatar'] ? ' w:orient="landscape"' : '').'/>'
            .'<w:pgMar w:top="'.$this->tepi.'" w:right="'.self::TEPI.'" w:bottom="500" w:left="'.self::TEPI.'" w:header="400" w:footer="400" w:gutter="0"/>'.$garis.'</w:sectPr>';

        // Bagian terakhir ditutup sectPr di badan dokumen, bagian lain di paragraf penutupnya.
        return $xml.($akhir ? $sect : '<w:p><w:pPr><w:spacing w:before="0" w:after="0" w:line="20" w:lineRule="exact"/>'.$sect.'</w:pPr></w:p>');
    }

    // ---------- Unsur dasar ----------

    /** Satu paragraf; urutan unsur mengikuti skema Word. */
    private function par(string $isi, array $o = []): string
    {
        return '<w:p><w:pPr>'.(empty($o['lanjut']) ? '' : '<w:keepNext/>')
            .(empty($o['garis']) ? '' : '<w:pBdr><w:bottom w:val="thickThinSmallGap" w:sz="18" w:space="1" w:color="000000"/></w:pBdr>')
            .'<w:spacing w:before="'.(int) round(($o['atas'] ?? 0) * 20).'" w:after="'.(int) round(($o['bawah'] ?? 0) * 20).'"/>'
            .(empty($o['masuk']) ? '' : '<w:ind w:left="'.$o['masuk'].'"'.(empty($o['gantung']) ? '' : ' w:hanging="'.(is_int($o['gantung']) ? $o['gantung'] : $o['masuk']).'"').'/>')
            .(isset($o['a']) ? '<w:jc w:val="'.$o['a'].'"/>' : '').($isi === '' ? '<w:rPr><w:sz w:val="8"/></w:rPr>' : '').'</w:pPr>'.$isi.'</w:p>';
    }

    /** Teks biasa; baris baru menjadi ganti baris di paragraf yang sama. */
    private function teks(string|int $t, float $pt, bool $tebal = false, string $gaya = '', ?string $warna = null): string
    {
        // Karakter kendali tidak sah di XML dan membuat Word menolak berkasnya.
        $t = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u', '', str_replace("\r", '', (string) $t)) ?? '';
        $sz = (int) round($pt * 2);
        $rpr = '<w:rPr><w:rFonts w:ascii="Arial" w:hAnsi="Arial" w:cs="Arial"/>'.($tebal || str_contains($gaya, 'b') ? '<w:b/>' : '').(str_contains($gaya, 'i') ? '<w:i/>' : '')
            .($warna ? '<w:color w:val="'.$warna.'"/>' : '').'<w:sz w:val="'.$sz.'"/><w:szCs w:val="'.$sz.'"/>'.(str_contains($gaya, 'u') ? '<w:u w:val="single"/>' : '')
            .(str_contains($gaya, 'p') ? '<w:vertAlign w:val="superscript"/>' : (str_contains($gaya, 'n') ? '<w:vertAlign w:val="subscript"/>' : '')).'</w:rPr>';

        return '<w:r>'.$rpr.implode('<w:br/>', array_map(fn ($b) => '<w:t xml:space="preserve">'.htmlspecialchars($b, ENT_QUOTES | ENT_XML1 | ENT_SUBSTITUTE, 'UTF-8').'</w:t>', explode("\n", $t))).'</w:r>';
    }

    /** Gambar sebaris; ukuran dalam pt. */
    private function gambar(array $g, float $w, float $h, string $ket): string
    {
        $nama = md5($g['data']).($g['mime'] === 'image/jpeg' ? '.jpeg' : '.png');
        $this->media[$nama] = $g['data'];
        $id = ++$this->noGambar;
        [$cx, $cy] = [(int) round($w * 12700), (int) round($h * 12700)];
        $ket = htmlspecialchars($ket, ENT_QUOTES | ENT_XML1, 'UTF-8');

        return '<w:r><w:drawing><wp:inline distT="0" distB="0" distL="0" distR="0"><wp:extent cx="'.$cx.'" cy="'.$cy.'"/><wp:docPr id="'.$id.'" name="Gambar '.$id.'" descr="'.$ket.'"/>'
            .'<a:graphic><a:graphicData uri="http://schemas.openxmlformats.org/drawingml/2006/picture"><pic:pic><pic:nvPicPr><pic:cNvPr id="'.$id.'" name="'.$nama.'"/><pic:cNvPicPr/></pic:nvPicPr>'
            .'<pic:blipFill><a:blip r:embed="'.self::rid($nama).'"/><a:stretch><a:fillRect/></a:stretch></pic:blipFill>'
            .'<pic:spPr><a:xfrm><a:off x="0" y="0"/><a:ext cx="'.$cx.'" cy="'.$cy.'"/></a:xfrm><a:prstGeom prst="rect"><a:avLst/></a:prstGeom></pic:spPr></pic:pic></a:graphicData></a:graphic></wp:inline></w:drawing></w:r>';
    }

    private static function rid(string $nama): string
    {
        return 'rG'.substr($nama, 0, 32);
    }

    private function pas(?array $g, float $maksW, float $maksH, string $ket): string
    {
        if (! $g) {
            return '';
        }
        $s = min($maksW / $g['w'], $maksH / $g['h']);

        return $this->gambar($g, $g['w'] * $s, $g['h'] * $s, $ket);
    }

    /** Sel tanpa garis memakai "nil"; "none" dianggap Word mengikuti garis tabelnya. */
    private function sel(array $isi, array $o): string
    {
        return str_replace('w:val="none"', 'w:val="nil"', self::tc($isi, $o));
    }

    private function tabel(array $lebar, string $baris, bool $garis = true, int $pad = 40): string
    {
        $g = fn ($s) => '<w:'.$s.' w:val="'.($garis ? 'single' : 'none').'" w:sz="'.($garis ? 4 : 0).'" w:space="0" w:color="'.$this->garis.'"/>';

        return '<w:tbl><w:tblPr><w:tblW w:w="'.array_sum($lebar).'" w:type="dxa"/><w:tblBorders>'.implode('', array_map($g, ['top', 'left', 'bottom', 'right', 'insideH', 'insideV'])).'</w:tblBorders><w:tblLayout w:type="fixed"/>'
            .'<w:tblCellMar><w:top w:w="'.$pad.'" w:type="dxa"/><w:left w:w="60" w:type="dxa"/><w:bottom w:w="'.$pad.'" w:type="dxa"/><w:right w:w="60" w:type="dxa"/></w:tblCellMar></w:tblPr>'
            .'<w:tblGrid>'.implode('', array_map(fn ($w) => '<w:gridCol w:w="'.$w.'"/>', $lebar)).'</w:tblGrid>'.$baris.'</w:tbl>';
    }

    // ---------- Blok ----------

    private function kop(): string
    {
        $teks = '';
        $baris = SchoolLetterhead::lines() ?: [SchoolLetterhead::schoolName()];
        foreach ($baris as $i => $b) {
            $besar = $i < 4 && mb_strtoupper($b) === $b && ! preg_match('/\d{4}/', $b);
            $teks .= $this->par($this->teks($b, $besar ? ($i === 1 ? 14 : 11) : 8.5, $besar), ['a' => 'center']);
        }
        $sisi = 1450;
        $sel = fn ($isi, $w) => self::tc([$isi], ['w' => $w, 'borders' => false, 'valign' => 'center']);

        return $this->tabel([$sisi, $this->isi - 2 * $sisi, $sisi], self::tr(
            $sel($this->par($this->pas(IsiHtml::berkas(SchoolLetterhead::logoKiriPath(), 260), 62, 62, 'Logo'), ['a' => 'center']), $sisi)
            .$sel($teks, $this->isi - 2 * $sisi)
            .$sel($this->par($this->pas(IsiHtml::berkas(SchoolLetterhead::logoKananPath(), 260), 62, 62, 'Logo sekolah'), ['a' => 'center']), $sisi)
        ), false).$this->par($this->teks('', 2), ['garis' => true, 'bawah' => 6]);
    }

    private function blokJudul(array $b): string
    {
        return $this->par($this->teks(implode("\n", $b['baris']), 11.5, true), ['a' => 'center', 'bawah' => 8]);
    }

    private function blokSubjudul(array $b): string
    {
        return $this->par($this->teks($b['teks'], 10, true), ['atas' => 8, 'bawah' => 4, 'lanjut' => true]);
    }

    private function blokTeks(array $b): string
    {
        return $this->par($this->teks($b['teks'], 10), ['bawah' => 2]);
    }

    private function blokNaskah(array $b): string
    {
        return implode('', array_map(fn ($x) => $this->par(
            ($x['tanda'] === '' ? '' : $this->teks($x['tanda'], 10).'<w:r><w:tab/></w:r>').$this->teks($x['t'], 10, ! empty($x['b'])),
            ['atas' => $x['atas'], 'bawah' => 2, 'masuk' => [0, 400, 720][$x['tingkat']], 'gantung' => [0, 400, 320][$x['tingkat']], 'lanjut' => ! empty($x['tahan'])],
        ), $b['baris']));
    }

    private function blokTengah(array $b): string
    {
        return $b['baris'] ? $this->par($this->teks(implode("\n", $b['baris']), $b['huruf'], ! empty($b['tebal'])), ['a' => 'center', 'atas' => $b['atas']]) : '';
    }

    private function blokGambar(array $b): string
    {
        return $b['gambar'] ? $this->par($this->pas($b['gambar'], $b['lebar'] ?? 300, $b['tinggi'], 'Gambar'), ['a' => 'center', 'atas' => $b['atas']]) : $this->par('', ['atas' => $b['atas'] + $b['tinggi'] - 12]);
    }

    private function blokIdentitas(array $b): string
    {
        $w = [2700, $this->isi - 2700];
        $baris = '';
        foreach ($b['isi'] as $k => $v) {
            $baris .= self::tr(self::tc([$this->par($this->teks($k, 10))], ['w' => $w[0], 'borders' => false]).self::tc([$this->par($this->teks(': '.$v, 10))], ['w' => $w[1], 'borders' => false]));
        }

        return $this->tabel($w, $baris, false).$this->par('', ['bawah' => 2]);
    }

    private function blokTtd(array $b): string
    {
        $w = intdiv($this->isi, 2);
        $kotak = empty($b['kepala']['cap']) ? 52 : 70;
        $sisi = function (?array $o, string $atas) use ($w, $kotak) {
            $p = fn ($isi, $lanjut = true) => $this->par($isi, ['a' => 'center', 'lanjut' => $lanjut]);

            return self::tc($o ? [
                $p($this->teks($atas."\n".$o['jabatan'], 10)),
                $o['gambar'] ? $this->par($this->pas($o['gambar'], 140, $kotak, 'Tanda tangan'), ['a' => 'center', 'lanjut' => true]) : $this->par('', ['atas' => $kotak - 8, 'lanjut' => true]),
                $p($this->teks($o['nama'], 10, true, 'u')),
                $p($this->teks($o['nomor'], 10), false),
            ] : [], ['w' => $w, 'borders' => false]);
        };

        return $this->par('', ['atas' => 4, 'lanjut' => true]).$this->tabel([$w, $w], self::tr($sisi($b['kepala'], 'Mengetahui,').$sisi($b['guru'], $b['tanggal'])), false).$this->par('');
    }

    private function blokTabel(array $b): string
    {
        $this->huruf = (int) round(($b['huruf'] ?? 9) * 2);
        $this->garis = $b['garis'] ?? '000000';
        $lebar = array_map(fn ($w) => (int) floor($w / array_sum($b['lebar']) * $this->isi), $b['lebar']);

        $xml = $this->tabel($lebar, ($b['kepala'] ? $this->baris($b['kepala'], $lebar, true) : '').$this->baris($b['baris'], $lebar, false, ! empty($b['belah'])), true, empty($b['rapat']) ? 40 : 15).$this->par('', ['bawah' => 2, 'lanjut' => true]);
        $this->garis = '000000';

        return $xml;
    }

    private function baris(array $baris, array $lebar, bool $kepala, bool $belah = false): string
    {
        [$petak, $n] = PerangkatCetak::petak($baris);
        $per = array_fill(0, $n, []);
        foreach ($petak as $x) {
            for ($i = 0; $i < $x['r']; $i++) {
                $per[$x['b'] + $i][$x['k']] = $x + ['lanjutan' => $i > 0];
            }
        }
        $pt = $this->huruf / 2;
        $xml = '';
        foreach ($per as $no => $sel) {
            ksort($sel);
            // Baris terakhir ikut tanda tangan, supaya tanda tangan tidak sendirian di halaman baru.
            $ikut = ! $kepala && $no === $n - 1 ? ['lanjut' => true] : [];
            $tahan = (bool) array_filter($sel, fn ($x) => ! empty($x['sel']['tahan']) && ! $x['lanjutan']);
            $ikut = $tahan ? ['lanjut' => true] : $ikut;
            $isi = '';
            $soal = $belah;
            foreach ($sel as $x) {
                $s = $x['sel'];
                $o = ['w' => array_sum(array_slice($lebar, $x['k'], $x['c'])), 'span' => $x['c'], 'fill' => $s['f'] ?? null, 'borders' => empty($s['tanpa']), 'border_color' => $this->garis];
                if ($x['r'] > 1) {
                    $o['vmerge'] = $x['lanjutan'] ? 'continue' : 'restart';
                }
                if (! empty($s['putar'])) {
                    $o += ['textDirection' => 'btLr', 'valign' => 'center'];
                } elseif ($kepala || ! empty($s['tanpa'])) {
                    $o['valign'] = 'center';
                }
                if ($x['lanjutan']) {
                    $isi .= $this->sel([$this->par('', $ikut)], $o);
                } elseif (isset($s['soal'])) {
                    $soal = true;
                    $isi .= $this->sel(array_map(fn ($q) => $this->balok($q, $o['w'], $ikut), $s['soal']), $o);
                } else {
                    $t = (string) ($s['t'] ?? '');
                    $isi .= $this->sel([$this->par($t === '' ? '' : $this->teks($t, $s['z'] ?? (empty($s['putar']) ? $pt : 7), ! empty($s['b']), '', $s['w'] ?? null), $ikut + (isset($s['a']) ? ['a' => $s['a']] : []))], $o);
                }
            }
            // Soal panjang boleh terbelah di batas halaman; baris lain tetap utuh.
            $xml .= self::tr($isi, ['header' => $kepala, 'cantSplit' => ! $soal]);
        }

        return $xml;
    }

    private function balok(array $q, int $lebar, array $ikut = []): string
    {
        $pt = $this->huruf / 2;
        $o = $ikut + ['bawah' => 2, 'masuk' => empty($q['masuk']) ? 0 : 280, 'gantung' => ! empty($q['tanda'])];
        $tanda = empty($q['tanda']) ? '' : '<w:r><w:rPr><w:rFonts w:ascii="Segoe UI Symbol" w:hAnsi="Segoe UI Symbol" w:eastAsia="Segoe UI Symbol" w:cs="Segoe UI Symbol"/><w:sz w:val="'.$this->huruf.'"/></w:rPr><w:t>'.$q['tanda'].'</w:t><w:tab/></w:r>';
        if (isset($q['gambar'])) {
            $s = min(0.75, ($lebar / 20 - 22) / $q['gambar']['w'], 230 / $q['gambar']['h']);

            return $this->par($this->gambar($q['gambar'], $q['gambar']['w'] * $s, $q['gambar']['h'] * $s, 'Gambar soal'), $o);
        }
        if (isset($q['tabel'])) {
            $w = intdiv($lebar - 200, count($q['tabel'][0]));

            // Word menolak sel yang berakhir dengan tabel, jadi selalu ditutup paragraf.
            return $this->tabel(array_fill(0, count($q['tabel'][0]), $w), implode('', array_map(fn ($b) => self::tr(implode('', array_map(fn ($r) => self::tc([$this->par($this->run($r, $pt))], ['w' => $w, 'border_color' => $this->garis]), $b))), $q['tabel']))).$this->par('');
        }

        return $this->par($tanda.$this->run($q['run'], $pt), $o);
    }

    private function run(array $run, float $pt): string
    {
        return implode('', array_map(fn ($r) => $this->teks($r[0], $pt, false, $r[1]), $run));
    }

    // ---------- Paket ----------

    private function paket(string $body): string
    {
        $tmp = tempnam(sys_get_temp_dir(), 'pk');
        $zip = new ZipArchive;
        if ($zip->open($tmp, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException('Berkas Word tidak bisa dibuat.');
        }
        $kepala = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
        $rel = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
        $zip->addFromString('[Content_Types].xml', $kepala.'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Default Extension="png" ContentType="image/png"/><Default Extension="jpeg" ContentType="image/jpeg"/><Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/></Types>');
        $zip->addFromString('_rels/.rels', $kepala.'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="'.$rel.'/officeDocument" Target="word/document.xml"/></Relationships>');
        $zip->addFromString('word/_rels/document.xml.rels', $kepala.'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'.implode('', array_map(fn ($n) => '<Relationship Id="'.self::rid($n).'" Type="'.$rel.'/image" Target="media/'.$n.'"/>', array_keys($this->media))).'</Relationships>');
        $zip->addFromString('word/document.xml', $kepala.'<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main" xmlns:r="'.$rel.'" xmlns:wp="http://schemas.openxmlformats.org/drawingml/2006/wordprocessingDrawing" xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" xmlns:pic="http://schemas.openxmlformats.org/drawingml/2006/picture"><w:body>'.$body.'</w:body></w:document>');
        foreach ($this->media as $n => $isi) {
            $zip->addFromString('word/media/'.$n, $isi);
        }
        $zip->close();
        $hasil = (string) file_get_contents($tmp);
        @unlink($tmp);

        return $hasil;
    }
}
