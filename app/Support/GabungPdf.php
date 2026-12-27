<?php

namespace App\Support;

use RuntimeException;

/**
 * Menggabung PDF buatan DomPDF menjadi satu berkas, supaya halaman tegak dan mendatar bisa bercampur.
 * Hanya untuk keluaran DomPDF (tabel xref klasik, tanpa enkripsi), bukan PDF sembarang.
 */
final class GabungPdf
{
    /** @param list<string> $pdf */
    public static function gabung(array $pdf): string
    {
        if (count($pdf) === 1) {
            return $pdf[0];
        }
        // Objek 1 = Catalog, 2 = Pages; isi tiap berkas dinomori ulang sesudahnya.
        $objek = [];
        $induk = [];
        $halaman = 0;
        $geser = 2;
        foreach ($pdf as $isi) {
            $daftar = self::objek($isi);
            $akar = preg_match('~/Root (\d+) 0 R~', substr($isi, (int) strrpos($isi, 'trailer')), $m) ? (int) $m[1] : 0;
            $pages = preg_match('~/Pages (\d+) 0 R~', $daftar[$akar] ?? '', $m) ? (int) $m[1] : 0;
            if (! $pages || ! preg_match('~/Count (\d+)~', $daftar[$pages] ?? '', $m)) {
                throw new RuntimeException('Berkas PDF tidak bisa digabung.');
            }
            $halaman += (int) $m[1];
            $daftar[$pages] = preg_replace('~<<~', '<< /Parent 0 0 R', $daftar[$pages], 1);
            foreach ($daftar as $no => $o) {
                if ($no === $akar) {
                    continue;
                }
                // Nomor rujukan hanya ada di kamus, bukan di data biner setelah "stream".
                $batas = preg_match('~\bstream\r?\n~', $o, $s, PREG_OFFSET_CAPTURE) ? $s[0][1] : strlen($o);
                $kamus = preg_replace_callback('~\b(\d+) 0 R\b~', fn ($r) => ($r[1] === '0' ? 2 : $r[1] + $geser).' 0 R', substr($o, 0, $batas));
                $objek[$no + $geser] = $kamus.substr($o, $batas);
            }
            $induk[] = ($pages + $geser).' 0 R';
            $geser += max(array_keys($daftar));
        }
        $objek[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $objek[2] = '<< /Type /Pages /Kids ['.implode(' ', $induk).'] /Count '.$halaman.' >>';
        ksort($objek);

        $out = "%PDF-1.7\n%\xE2\xE3\xCF\xD3\n";
        $letak = [];
        foreach ($objek as $no => $o) {
            $letak[$no] = strlen($out);
            $out .= "$no 0 obj\n$o\nendobj\n";
        }
        $xref = strlen($out);
        $maks = max(array_keys($objek)) + 1;
        $out .= "xref\n0 $maks\n0000000000 65535 f \n";
        for ($i = 1; $i < $maks; $i++) {
            $out .= isset($letak[$i]) ? sprintf("%010d 00000 n \n", $letak[$i]) : "0000000000 65535 f \n";
        }

        return $out."trailer\n<< /Size $maks /Root 1 0 R >>\nstartxref\n$xref\n%%EOF\n";
    }

    /** @return array<int, string> nomor objek => isinya */
    private static function objek(string $isi): array
    {
        if (! preg_match('~startxref\s+(\d+)~', substr($isi, -80), $m)) {
            throw new RuntimeException('Berkas PDF tidak lengkap.');
        }
        $xref = (int) $m[1];
        preg_match_all('~^(\d{10}) \d{5} n~m', substr($isi, $xref), $m);
        $awal = array_map('intval', $m[1]);
        sort($awal);
        $awal[] = $xref;
        $out = [];
        for ($i = 0; $i < count($awal) - 1; $i++) {
            $o = substr($isi, $awal[$i], $awal[$i + 1] - $awal[$i]);
            if (preg_match('~^\s*(\d+) 0 obj\s*(.*)\bendobj\s*$~s', $o, $x)) {
                $out[(int) $x[1]] = rtrim($x[2]);
            }
        }

        return $out;
    }
}
