<?php

namespace App\Support;

use RuntimeException;

/**
 * Menulis ulang PDF unggahan ke bentuk sederhana yang bisa digabung GabungPdf: hanya halaman beserta isinya.
 * Objek dibaca berurutan dari berkas (yang terakhir menang), jadi tabel xref yang rusak tidak jadi masalah.
 * Skrip, aksi pembuka, dan lampiran di dalam PDF ikut terbuang karena tidak terhubung ke halaman.
 */
final class RapikanPdf
{
    private const MAKS_URAI = 40 * 1024 * 1024;

    /** @var array<int, array{0: string, 1: ?string}> nomor => [kamus, isi stream] */
    private array $objek = [];

    private int $pages = 0;

    private int $terurai = 0;

    /** @return array{data: string, halaman: int} */
    public static function rapikan(string $isi): array
    {
        if (! str_contains(substr($isi, 0, 1024), '%PDF-')) {
            throw new RuntimeException('Berkas ini bukan PDF yang sah.');
        }

        return (new self)->tulis($isi);
    }

    private function tulis(string $isi): array
    {
        $this->baca($isi);
        $halaman = $this->hitung($this->pages);
        if ($halaman === 0) {
            throw self::rusak();
        }

        // 1 = Catalog, 2 = induk baru, 3 = induk halaman yang asli.
        $nomor = [$this->pages => 3];
        $antre = [$this->pages];
        $out = "%PDF-1.7\n%\xE2\xE3\xCF\xD3\n";
        $letak = [];
        $tambah = function (int $no, string $o) use (&$out, &$letak) {
            $letak[$no] = strlen($out);
            $out .= "$no 0 obj\n$o\nendobj\n";
        };
        $tambah(1, '<< /Type /Catalog /Pages 2 0 R >>');
        $tambah(2, "<< /Type /Pages /Kids [3 0 R] /Count $halaman >>");
        for ($i = 0; $i < count($antre); $i++) {
            [$kamus, $data] = $this->objek[$antre[$i]];
            if ($i === 0) {
                $kamus = preg_replace(['~/Parent\s+\d+\s+\d+\s+R~', '~<<~'], ['', '<< /Parent @induk'], $kamus, 1);
            }
            $kamus = preg_replace('~/S\s*/(JavaScript|Launch)\b~', '/S /Mati', $kamus);
            $kamus = $this->rujukan($kamus, function (int $r) use (&$nomor, &$antre) {
                if (! isset($this->objek[$r])) {
                    return 'null';
                }
                if (! isset($nomor[$r])) {
                    $nomor[$r] = count($nomor) + 3;
                    $antre[] = $r;
                }

                return $nomor[$r].' 0 R';
            });
            $kamus = str_replace('/Parent @induk', '/Parent 2 0 R', $kamus);
            if ($data !== null) {
                $kamus = preg_replace('~/Length\s+\d+(\s+\d+\s+R\b)?~', '/Length '.strlen($data), $kamus, 1)."\nstream\n".$data."\nendstream";
            }
            $tambah($nomor[$antre[$i]], $kamus);
        }

        $xref = strlen($out);
        $n = count($letak) + 1;
        $out .= "xref\n0 $n\n0000000000 65535 f \n";
        for ($i = 1; $i < $n; $i++) {
            $out .= sprintf("%010d 00000 n \n", $letak[$i]);
        }

        return ['data' => $out."trailer\n<< /Size $n /Root 1 0 R >>\nstartxref\n$xref\n%%EOF\n", 'halaman' => $halaman];
    }

    private function baca(string $isi): void
    {
        $pos = 0;
        $sela = '';
        while (preg_match('~(?<!\d)(\d{1,8})\s+\d{1,5}\s+obj\b~', $isi, $m, PREG_OFFSET_CAPTURE, $pos)) {
            $sela .= substr($isi, $pos, $m[0][1] - $pos);
            $no = (int) $m[1][0];
            $awal = $m[0][1] + strlen($m[0][0]);
            $akhir = strpos($isi, 'endobj', $awal);
            $akhir = $akhir === false ? strlen($isi) : $akhir;
            $teks = substr($isi, $awal, $akhir - $awal);
            $data = null;
            if (preg_match('~>>\s*stream(\r\n|\n|\r)~', $teks, $s, PREG_OFFSET_CAPTURE)) {
                $mulai = $awal + $s[0][1] + strlen($s[0][0]);
                $teks = substr($teks, 0, $s[0][1] + 2);
                $panjang = preg_match('~/Length\s+(\d+)(?!\s+\d+\s+R|\d)~', $teks, $l) ? (int) $l[1] : -1;
                if ($panjang < 0 || preg_match('~\G\s*endstream~', $isi, $x, 0, min(strlen($isi), $mulai + $panjang)) !== 1) {
                    $tutup = strpos($isi, 'endstream', $mulai);
                    if ($tutup === false) {
                        throw self::rusak();
                    }
                    $panjang = $tutup - $mulai;
                    $panjang -= substr($isi, $tutup - 2, 2) === "\r\n" ? 2 : (in_array($isi[$tutup - 1], ["\n", "\r"], true) ? 1 : 0);
                }
                $data = substr($isi, $mulai, max(0, $panjang));
                $akhir = strpos($isi, 'endobj', $mulai + max(0, $panjang)) ?: strlen($isi);
            }
            $pos = min(strlen($isi), $akhir + 6);
            if (preg_match('~/Type\s*/XRef\b~', $teks)) {
                $sela .= $teks;
            } elseif ($data !== null && preg_match('~/Type\s*/ObjStm\b~', $teks)) {
                $this->urai($teks, $data);
            } else {
                $this->simpan($no, trim($teks), $data);
            }
        }
        if (preg_match('~/Encrypt\b~', $sela.substr($isi, $pos))) {
            throw new RuntimeException('PDF ini dikunci. Buka kuncinya dulu, lalu unggah lagi.');
        }
    }

    private function simpan(int $no, string $kamus, ?string $data = null): void
    {
        $this->objek[$no] = [$kamus, $data];
        if (preg_match('~/Type\s*/Catalog\b~', $kamus) && preg_match('~/Pages\s+(\d+)\s+\d+\s+R~', $kamus, $m)) {
            $this->pages = (int) $m[1];
        }
    }

    /** Objek yang dipadatkan dalam satu stream (PDF 1.5 ke atas). */
    private function urai(string $kamus, string $data): void
    {
        if (str_contains($kamus, '/Filter')) {
            $data = preg_match('~/Filter\s*\[?\s*/(FlateDecode|Fl)\b\s*\]?~', $kamus) ? (@gzuncompress($data, self::MAKS_URAI) ?: @gzinflate(substr($data, 2), self::MAKS_URAI)) : false;
        }
        $this->terurai += strlen((string) $data);
        if (! is_string($data) || $this->terurai > self::MAKS_URAI || ! preg_match('~/N\s+(\d+)~', $kamus, $n) || ! preg_match('~/First\s+(\d+)~', $kamus, $f)) {
            throw self::rusak();
        }
        $kepala = array_map('intval', preg_split('~\s+~', trim(substr($data, 0, (int) $f[1])), -1, PREG_SPLIT_NO_EMPTY));
        for ($i = 0; $i < (int) $n[1] && isset($kepala[$i * 2 + 1]); $i++) {
            $dari = (int) $f[1] + $kepala[$i * 2 + 1];
            $sampai = isset($kepala[$i * 2 + 3]) ? (int) $f[1] + $kepala[$i * 2 + 3] : strlen($data);
            $this->simpan($kepala[$i * 2], trim(substr($data, $dari, max(0, $sampai - $dari))));
        }
    }

    /** Jumlah halaman yang benar-benar ada di pohon halaman. */
    private function hitung(int $akar): int
    {
        $n = 0;
        $antre = [$akar];
        $sudah = [];
        while ($antre) {
            $no = array_pop($antre);
            if (isset($sudah[$no]) || ! isset($this->objek[$no])) {
                continue;
            }
            $sudah[$no] = true;
            $kamus = $this->objek[$no][0];
            if (! preg_match('~/Kids\s*(?:\[([^\]]*)\]|(\d+)\s+\d+\s+R)~', $kamus, $m)) {
                $n += preg_match('~/Type\s*/Page(?![A-Za-z])~', $kamus);

                continue;
            }
            $this->rujukan(isset($m[2]) ? ($this->objek[(int) $m[2]][0] ?? '') : $m[1], function (int $r) use (&$antre) {
                $antre[] = $r;

                return '';
            });
        }

        return $n;
    }

    /** Ganti tiap rujukan "12 0 R", kecuali yang kebetulan berada di dalam teks. */
    private function rujukan(string $kamus, callable $ganti): string
    {
        $hasil = preg_replace_callback('~(\((?:[^()\\\\]++|\\\\.|(?1))*+\))(*SKIP)(*F)|(?<![\d.])(\d+)\s+\d+\s+R\b~s', fn ($m) => $ganti((int) $m[2]), $kamus);
        if ($hasil === null) {
            throw self::rusak();
        }

        return $hasil;
    }

    private static function rusak(): RuntimeException
    {
        return new RuntimeException('PDF ini tidak bisa dibaca. Buka berkasnya, cetak ke "Save as PDF", lalu unggah hasilnya.');
    }
}
