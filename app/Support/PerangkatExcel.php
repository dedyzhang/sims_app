<?php

namespace App\Support;

use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\RichText\RichText;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\MemoryDrawing;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Lembar PerangkatCetak => satu buku kerja Excel, satu sheet per lembar.
 * Tinggi baris dihitung sendiri karena Excel tidak menyesuaikan tinggi sel gabungan.
 */
final class PerangkatExcel
{
    /** Batas tinggi satu baris Excel (pt), diberi jarak aman. */
    private const MAKS_BARIS = 380;

    private Worksheet $w;

    /** @var list<float> lebar kolom dalam satuan huruf */
    private array $kolom;

    private int $baris = 1;

    private string $ujung;

    private string $garis = '000000';

    public static function buat(array $lembar): string
    {
        $buku = new Spreadsheet;
        $buku->getDefaultStyle()->getFont()->setName('Arial')->setSize(10);
        $buku->removeSheetByIndex(0);
        foreach ($lembar as $l) {
            $judul = mb_substr((string) preg_replace('/[\[\]:*?\/\\\\]/', ' ', $l['nama']), 0, 31);
            (new self)->isi($buku->createSheet()->setTitle($judul), $l);
        }
        $buku->setActiveSheetIndex(0);
        $tmp = tempnam(sys_get_temp_dir(), 'pk');
        (new Xlsx($buku))->save($tmp);
        $buku->disconnectWorksheets();
        $hasil = (string) file_get_contents($tmp);
        @unlink($tmp);

        return $hasil;
    }

    private function isi(Worksheet $w, array $l): void
    {
        $this->w = $w;
        // Kolom mengikuti tabel terlebar di lembar itu; blok lain digabung selebar halaman.
        $total = $l['mendatar'] ? 140 : 95;
        $tabel = array_values(array_filter($l['blok'], fn ($b) => $b['jenis'] === 'tabel'));
        $lebar = $tabel ? collect($tabel)->sortByDesc(fn ($b) => count($b['lebar']))->first()['lebar'] : [20, 20, 20, 20, 20];
        $this->kolom = array_map(fn ($x) => $x / array_sum($lebar) * $total, array_values($lebar));
        if (count($this->kolom) < 5) {
            // Kolom yang sangat lebar dibelah supaya identitas dan tanda tangan punya tempat yang pas.
            $this->kolom = array_merge(...array_map(fn ($x) => array_fill(0, $n = max(1, (int) round($x / 14)), $x / $n), $this->kolom));
        }
        foreach ($this->kolom as $i => $x) {
            $w->getColumnDimensionByColumn($i + 1)->setWidth(round($x, 2));
        }
        $this->ujung = Coordinate::stringFromColumnIndex(count($this->kolom));
        $w->setShowGridlines(false);
        $w->getPageSetup()->setPaperSize(PageSetup::PAPERSIZE_A4)->setOrientation($l['mendatar'] ? PageSetup::ORIENTATION_LANDSCAPE : PageSetup::ORIENTATION_PORTRAIT)
            ->setFitToWidth(1)->setFitToHeight(0)->setHorizontalCentered(true);
        $w->getPageMargins()->setTop(0.5)->setBottom(0.5)->setLeft(0.5)->setRight(0.5);

        if ($l['kop']) {
            $this->kop();
        }
        foreach ($l['blok'] as $b) {
            $this->{'blok'.ucfirst($b['jenis'])}($b);
        }
        if ($l['bingkai']) {
            $this->jarak(20);
        }
        $akhir = $this->baris - 1;
        if ($l['bingkai']) {
            $w->getStyle("A1:{$this->ujung}{$akhir}")->getBorders()->getOutline()->setBorderStyle(Border::BORDER_THICK);
        }
        // Mepet atau lebih sedikit dari satu halaman: dimuat satu halaman. Selain supaya tanda tangan tidak pindah sendirian,
        // lembar yang mepet bisa salah dihitung Excel sehingga halaman terakhir buku kerja tidak ikut tercetak.
        $tinggi = array_sum(array_map(fn ($d) => max(0, $d->getRowHeight()), $w->getRowDimensions()));
        [$kertasW, $kertasH] = $l['mendatar'] ? [770, 523] : [523, 770];
        $rasio = $tinggi * min(1, $kertasW / $this->lebarPt()) / $kertasH;
        if ($rasio > 0.8 && $rasio <= 1.35) {
            $w->getPageSetup()->setFitToHeight(1);
        }
        $w->getPageSetup()->setPrintArea("A1:{$this->ujung}{$akhir}");
        $w->setSelectedCell('A1');
    }

    // ---------- Unsur dasar ----------

    /** Teks selalu ditulis sebagai teks, supaya isian yang diawali "=" tidak menjadi rumus. */
    private function tulis(string $sel, string|int|RichText $t): void
    {
        if (is_int($t)) {
            $this->w->setCellValueExplicit($sel, $t, DataType::TYPE_NUMERIC);
        } elseif ($t instanceof RichText) {
            $this->w->setCellValue($sel, $t);
        } elseif ($t !== '') {
            $this->w->setCellValueExplicit($sel, self::bersih($t), DataType::TYPE_STRING);
        }
    }

    private static function bersih(string $t): string
    {
        return mb_substr(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u', '', str_replace("\r", '', $t)) ?? '', 0, 32000);
    }

    /** Satu baris selebar halaman. */
    private function lebarPenuh(string $t, float $pt, bool $tebal = false, string $rata = 'center'): void
    {
        $r = $this->baris++;
        $this->w->mergeCells("A$r:{$this->ujung}$r");
        $this->tulis("A$r", $t);
        $this->w->getStyle("A$r")->applyFromArray(['font' => ['bold' => $tebal, 'size' => $pt], 'alignment' => ['horizontal' => $rata, 'vertical' => 'center', 'wrapText' => true]]);
        $this->w->getRowDimension($r)->setRowHeight(self::jumlahBaris($t, array_sum($this->kolom), $pt, $tebal) * $pt * 1.35 + 1);
    }

    private function jarak(float $pt): void
    {
        for (; $pt > 0; $pt -= self::MAKS_BARIS) {
            $this->w->getRowDimension($this->baris++)->setRowHeight(min($pt, self::MAKS_BARIS));
        }
    }

    /** Perkiraan jumlah baris teks; lebar kolom Excel = jumlah angka "0" ukuran 10. */
    private static function jumlahBaris(string $t, float $lebar, float $pt = 9, bool $tebal = false): int
    {
        $muat = max(1.0, ($lebar - 1) * 10 / $pt * ($tebal ? 0.98 : 1.08));
        $n = 0;
        foreach (explode("\n", $t) as $alinea) {
            $kini = 0;
            $n++;
            foreach (explode(' ', $alinea) as $kata) {
                // Huruf Han dan huruf besar lebih lebar daripada angka.
                $p = mb_strlen($kata) + 0.22 * preg_match_all('/\p{Lu}/u', $kata) + 0.9 * preg_match_all('/\p{Han}/u', $kata);
                if ($kini > 0 && $kini + 1 + $p > $muat) {
                    $n++;
                    $kini = 0;
                }
                $kini += ($kini > 0 ? 1 : 0) + $p;
                while ($kini > $muat) {
                    $n++;
                    $kini -= $muat;
                }
            }
        }

        return $n;
    }

    /** Gambar menempel di sel; ukuran dan geseran dalam pt. */
    private function gambar(?array $g, int $kolom, int $baris, float $maksW, float $maksH, string $ket, float $tengah = 0, float $atas = 2): void
    {
        if (! $g || ! ($im = @imagecreatefromstring($g['data']))) {
            return;
        }
        imagealphablending($im, false);
        imagesavealpha($im, true);
        $s = min($maksW / $g['w'], $maksH / $g['h']);
        [$w, $h] = [$g['w'] * $s, $g['h'] * $s];
        // Titik tengah bisa jatuh beberapa kolom ke kanan; geseran Excel hanya berlaku di dalam satu kolom.
        $x = max(0, $tengah ? $tengah - $w / 2 : 2);
        for (; $kolom < count($this->kolom) && $x > ($lebar = self::pt($this->kolom[$kolom - 1])); $kolom++) {
            $x -= $lebar;
        }
        $d = new MemoryDrawing;
        $d->setName($ket)->setDescription($ket)->setResizeProportional(false);
        $d->setImageResource($im);
        $d->setRenderingFunction($g['mime'] === 'image/jpeg' ? MemoryDrawing::RENDERING_JPEG : MemoryDrawing::RENDERING_PNG)->setMimeType($g['mime']);
        $d->setWidth((int) round($w / 0.75))->setHeight((int) round($h / 0.75));
        $d->setCoordinates(Coordinate::stringFromColumnIndex($kolom).$baris)->setOffsetX((int) round($x / 0.75))->setOffsetY((int) round($atas / 0.75));
        $d->setWorksheet($this->w);
    }

    /** Lebar kolom (satuan huruf Arial 10) ke pt. */
    private static function pt(float $lebar): float
    {
        return ($lebar * 7 + 5) * 0.75;
    }

    private function lebarPt(int $dari = 0, ?int $n = null): float
    {
        return array_sum(array_map(self::pt(...), array_slice($this->kolom, $dari, $n)));
    }

    // ---------- Blok ----------

    private function kop(): void
    {
        $lebar = $this->lebarPt();
        foreach ([[SchoolLetterhead::logoKiriPath(), 34], [SchoolLetterhead::logoKananPath(), $lebar - 34]] as [$path, $x]) {
            $this->gambar(IsiHtml::berkas($path, 260), 1, 1, 60, 60, 'Logo', $x, 14);
        }
        foreach (SchoolLetterhead::lines() ?: [SchoolLetterhead::schoolName()] as $i => $b) {
            $besar = $i < 4 && mb_strtoupper($b) === $b && ! preg_match('/\d{4}/', $b);
            $this->lebarPenuh($b, $besar ? ($i === 1 ? 14 : 11) : 8.5, $besar);
        }
        $r = $this->baris - 1;
        $this->w->getRowDimension($r)->setRowHeight($this->w->getRowDimension($r)->getRowHeight() + 5);
        $this->w->getStyle("A$r")->getAlignment()->setVertical('top');
        $this->w->getStyle("A$r:{$this->ujung}$r")->getBorders()->getBottom()->setBorderStyle(Border::BORDER_DOUBLE);
        $this->jarak(8);
    }

    private function blokJudul(array $b): void
    {
        array_map(fn ($t) => $this->lebarPenuh($t, 11.5, true), $b['baris']);
        $this->jarak(8);
    }

    private function blokSubjudul(array $b): void
    {
        $this->jarak(8);
        $this->lebarPenuh($b['teks'], 10, true, 'left');
    }

    private function blokTeks(array $b): void
    {
        $this->lebarPenuh($b['teks'], 10, false, 'left');
    }

    private function blokTengah(array $b): void
    {
        $this->jarak($b['atas']);
        array_map(fn ($t) => $this->lebarPenuh($t, $b['huruf'], ! empty($b['tebal'])), $b['baris']);
    }

    private function blokGambar(array $b): void
    {
        $this->jarak($b['atas']);
        $this->gambar($b['gambar'], 1, $this->baris, 300, $b['tinggi'], 'Gambar', $this->lebarPt() / 2, 0);
        $this->jarak($b['tinggi'] + 4);
    }

    private function blokIdentitas(array $b): void
    {
        // Label memakai kolom kiri secukupnya, isinya sisa kolom.
        $label = 0;
        for ($n = 0; $n < count($this->kolom) - 1 && ($n === 0 || abs($label + $this->kolom[$n] - 21) < abs($label - 21)); $n++) {
            $label += $this->kolom[$n];
        }
        [$a, $c] = [Coordinate::stringFromColumnIndex($n), Coordinate::stringFromColumnIndex($n + 1)];
        foreach ($b['isi'] as $k => $v) {
            $r = $this->baris++;
            $n > 1 && $this->w->mergeCells("A$r:$a$r");
            $c !== $this->ujung && $this->w->mergeCells("$c$r:{$this->ujung}$r");
            $this->tulis("A$r", $k);
            $this->tulis("$c$r", ': '.$v);
            $this->w->getStyle("A$r")->getAlignment()->setShrinkToFit(true)->setVertical('top');
            $this->w->getStyle("$c$r")->getAlignment()->setWrapText(true)->setVertical('top');
            $this->w->getRowDimension($r)->setRowHeight(self::jumlahBaris(': '.$v, array_sum(array_slice($this->kolom, $n)), 10) * 13.5);
        }
        $this->jarak(8);
    }

    private function blokTtd(array $b): void
    {
        $this->jarak(12);
        // Titik belah: kolom yang paling dekat dengan tengah halaman.
        $semua = $this->lebarPt();
        for ($n = 1; $n < count($this->kolom) - 1 && $this->lebarPt(0, $n) < $semua / 2 - 20; $n++);
        $sisi = [[1, $n, $b['kepala'], 'Mengetahui,'], [$n + 1, count($this->kolom), $b['guru'], $b['tanggal']]];
        $r = $this->baris;
        $kotak = empty($b['kepala']['cap']) ? 52 : 74;
        foreach ($sisi as [$dari, $sampai, $o, $atas]) {
            if (! $o) {
                continue;
            }
            [$x, $y] = [Coordinate::stringFromColumnIndex($dari), Coordinate::stringFromColumnIndex($sampai)];
            foreach ([$atas, $o['jabatan'], '', $o['nama'], $o['nomor']] as $i => $t) {
                $s = $r + $i;
                $x !== $y && $this->w->mergeCells("$x$s:$y$s");
                $this->tulis("$x$s", $t);
                $this->w->getStyle("$x$s")->applyFromArray(['alignment' => ['horizontal' => 'center'], 'font' => $i === 3 ? ['bold' => true, 'underline' => 'single'] : []]);
            }
            $this->gambar($o['gambar'], $dari, $r + 2, 140, empty($o['cap']) ? 52 : $kotak, 'Tanda tangan', $this->lebarPt($dari - 1, $sampai - $dari + 1) / 2, empty($o['cap']) ? $kotak - 50 : 2);
        }
        $this->w->getRowDimension($r + 2)->setRowHeight($kotak + 4);
        $this->baris = $r + 5;
    }

    private function blokTabel(array $b): void
    {
        $pt = $b['huruf'] ?? 9;
        $this->garis = $b['garis'] ?? '000000';
        // Tabel yang kolomnya lebih sedikit menumpang pada kolom lembar lewat penggabungan.
        $peta = $this->peta($b['lebar']);
        if ($b['kepala']) {
            $awal = $this->baris;
            $this->tabel($b['kepala'], $peta, $pt, true);
            $this->w->getPageSetup()->setRowsToRepeatAtTopByStartAndEnd($awal, $this->baris - 1);
        }
        $this->tabel($b['baris'], $peta, $pt, false);
        $this->jarak(6);
    }

    /** Kolom tabel => [kolom awal, kolom akhir] di lembar (1 = A). */
    private function peta(array $lebar): array
    {
        $n = count($this->kolom);
        if (count($lebar) === $n) {
            return array_map(fn ($i) => [$i, $i], range(1, $n));
        }
        $batas = [];
        $jml = 0;
        foreach ($this->kolom as $x) {
            $batas[] = $jml += $x;
        }
        $out = [];
        $awal = 1;
        $sampai = 0;
        foreach (array_values($lebar) as $i => $x) {
            $sampai += $x / array_sum($lebar) * $jml;
            $sisa = count($lebar) - $i - 1;
            $k = $awal;
            while ($k < $n - $sisa && abs($batas[$k] - $sampai) < abs($batas[$k - 1] - $sampai)) {
                $k++;
            }
            $out[] = [$awal, $sisa ? $k : $n];
            $awal = $k + 1;
        }

        return $out;
    }

    private function tabel(array $baris, array $peta, float $pt, bool $kepala): void
    {
        [$petak, $n] = PerangkatCetak::petak($baris);
        $lh = $pt * 1.32;
        $lebar = fn ($x) => array_sum(array_slice($this->kolom, $peta[$x['k']][0] - 1, $peta[$x['k'] + $x['c'] - 1][1] - $peta[$x['k']][0] + 1));

        // Kebutuhan tinggi tiap baris asli; soal dan CP panjang bisa memakai beberapa baris Excel.
        $sub = array_fill(0, $n, [$lh + 4]);
        foreach ($petak as $i => $x) {
            $s = $x['sel'];
            if (isset($s['soal'])) {
                $petak[$i]['potong'] = $potong = $this->potongSoal($s['soal'], $lebar($x), $pt);
                $sub[$x['b']] = array_column($potong, 'tinggi') ?: [$lh + 4];
            }
        }
        foreach ($petak as $x) {
            $s = $x['sel'];
            if (isset($s['soal']) || ! empty($s['putar'])) {
                continue;
            }
            $butuh = self::jumlahBaris((string) ($s['t'] ?? ''), $lebar($x), $pt, ! empty($s['b'])) * $lh + 4;
            $akhir = $x['b'] + $x['r'] - 1;
            $ada = 0;
            for ($b = $x['b']; $b <= $akhir; $b++) {
                $ada += array_sum($sub[$b]);
            }
            $kurang = $butuh - $ada;
            // Isi dulu baris yang ada sampai batas Excel, lalu tambah baris kosong yang ikut digabung.
            $bagi = $x['r'];
            for ($b = $x['b']; $b <= $akhir && $kurang > 0; $b++, $bagi--) {
                $q = array_key_last($sub[$b]);
                $tambah = min($kurang / $bagi, max(0, self::MAKS_BARIS - $sub[$b][$q]));
                $sub[$b][$q] += $tambah;
                $kurang -= $tambah;
            }
            for (; $kurang > 0; $kurang -= self::MAKS_BARIS) {
                $sub[$akhir][] = max($lh, min($kurang, self::MAKS_BARIS));
            }
        }

        $mulai = [];
        $r = $this->baris;
        foreach ($sub as $b => $tinggi) {
            $mulai[$b] = $r;
            foreach ($tinggi as $t) {
                $this->w->getRowDimension($r++)->setRowHeight(round($t, 1));
            }
        }
        $mulai[$n] = $r;

        foreach ($petak as $x) {
            $s = $x['sel'];
            $a = Coordinate::stringFromColumnIndex($peta[$x['k']][0]);
            $z = Coordinate::stringFromColumnIndex($peta[$x['k'] + $x['c'] - 1][1]);
            [$r1, $r2] = [$mulai[$x['b']], $mulai[$x['b'] + $x['r']] - 1];
            $gaya = [
                'font' => ['size' => empty($s['putar']) ? $pt : 7, 'bold' => ! empty($s['b'])] + (isset($s['w']) ? ['color' => ['rgb' => $s['w']]] : []),
                'alignment' => ['horizontal' => $s['a'] ?? 'left', 'vertical' => $kepala || ! empty($s['putar']) || ! empty($s['tanpa']) ? 'center' : 'top', 'wrapText' => true, 'textRotation' => empty($s['putar']) ? 0 : 90],
            ];
            if (isset($s['f'])) {
                $gaya['fill'] = ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => $s['f']]];
            }
            if (empty($s['tanpa'])) {
                $gaya['borders'] = [isset($s['soal']) ? 'outline' : 'allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => $this->garis]]];
            }
            $this->w->getStyle("$a$r1:$z$r2")->applyFromArray($gaya);
            if (isset($s['soal'])) {
                foreach ($x['potong'] as $i => $p) {
                    $q = $r1 + $i;
                    $a !== $z && $this->w->mergeCells("$a$q:$z$q");
                    isset($p['teks']) ? $this->tulis("$a$q", $p['teks']) : $this->gambar($p['gambar'], $peta[$x['k']][0], $q, $p['w'], $p['h'], 'Gambar soal');
                }

                continue;
            }
            if ("$a$r1" !== "$z$r2") {
                $this->w->mergeCells("$a$r1:$z$r2");
            }
            if (! empty($s['sum'])) {
                $this->w->setCellValue("$a$r1", '=SUM('.$a.($mulai[$x['b'] - $s['sum']]).':'.$a.($r1 - 1).')');
            } else {
                $this->tulis("$a$r1", $s['t'] ?? '');
            }
        }
        $this->baris = $r;
    }

    /** Teks soal digabung dalam satu sel; tiap gambar memakai barisnya sendiri. @return list<array> */
    private function potongSoal(array $balok, float $lebar, float $pt): array
    {
        $out = [];
        $teks = [];
        $tutup = function () use (&$out, &$teks, $lebar, $pt) {
            if (! $teks) {
                return;
            }
            $kaya = new RichText;
            $polos = '';
            foreach ($teks as [$t, $gaya]) {
                $t = self::bersih($t);
                if ($t === '') {
                    continue;
                }
                $polos .= $t;
                $f = $kaya->createTextRun($t)->getFont();
                $f->setName('Arial')->setSize($pt)->setBold(str_contains($gaya, 'b'))->setItalic(str_contains($gaya, 'i'))->setUnderline(str_contains($gaya, 'u') ? 'single' : 'none');
                str_contains($gaya, 'p') && $f->setSuperscript(true);
                str_contains($gaya, 'n') && $f->setSubscript(true);
            }
            $out[] = ['teks' => $kaya, 'tinggi' => min(405, self::jumlahBaris($polos, $lebar, $pt) * $pt * 1.32 + 5)];
            $teks = [];
        };
        $jumlah = 0;
        foreach ($balok as $q) {
            if (isset($q['gambar'])) {
                $tutup();
                $jumlah = 0;
                $s = min(0.75, (self::pt($lebar) - 12) / $q['gambar']['w'], 230 / $q['gambar']['h']);
                $out[] = ['gambar' => $q['gambar'], 'w' => $q['gambar']['w'] * $s, 'h' => $q['gambar']['h'] * $s, 'tinggi' => $q['gambar']['h'] * $s * 1.08 + 8]; // Excel mencetak gambar sedikit lebih besar daripada barisnya

                continue;
            }
            foreach (isset($q['tabel']) ? array_map(fn ($b) => collect($b)->flatMap(fn ($r, $i) => $i ? [['  |  ', ''], ...$r] : $r)->all(), $q['tabel']) : [$q['run']] as $run) {
                $n = self::jumlahBaris(IsiHtml::polos($run), $lebar, $pt);
                if ($jumlah && ($jumlah + $n) * $pt * 1.32 > self::MAKS_BARIS) {
                    $tutup();
                    $jumlah = 0;
                }
                $teks = [...$teks, ...($teks ? [["\n", '']] : []), ...(empty($q['masuk']) ? [] : [['   ', '']]), ...$run];
                $jumlah += $n;
            }
        }
        $tutup();

        return $out;
    }
}
