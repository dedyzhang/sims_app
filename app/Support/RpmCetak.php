<?php

namespace App\Support;

use App\Models\PerangkatOnline;
use App\Models\RpmDigital;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Lembar cetak RPM per materi, mengikuti format "Perencanaan Pembelajaran Mendalam" sekolah: satu tabel dengan
 * empat kelompok di kolom kiri, lalu lampiran soal dan rubrik. Bentuk bloknya sama dengan PerangkatCetak (PDF dan Word).
 */
final class RpmCetak
{
    private const LATAR = 'E8ECF1';

    private const LAMPIRAN = [
        'awal' => 'ASESMEN AWAL PEMBELAJARAN',
        'proses' => 'ASESMEN PADA PROSES PEMBELAJARAN',
        'akhir' => 'ASESMEN PADA AKHIR PEMBELAJARAN',
    ];

    private const PRINSIP = '(Berkesadaran, Bermakna, dan Menggembirakan)';

    /** @return list<array> RPM dan lampiran yang ada isinya */
    public static function lembar(RpmDigital $rpm): array
    {
        $s = $rpm->susunan;
        $x = $s['sumber'];
        $guru = $rpm->user?->guru;
        $nama = (string) ($guru?->nama ?? $rpm->user?->displayName());
        $romawi = PerangkatOnline::ROMAWI[$x['tingkat']] ?? (string) $x['tingkat'];
        $kelas = $romawi.' / '.($x['semester'] === 1 ? 'Ganjil' : 'Genap');
        $jp = array_sum(array_column($x['tp'], 'jp'));
        $ttd = PerangkatCetak::ttdOtomatis($guru, $nama);
        $siap = $s['persiapan'];
        $isi = fn (string $k) => self::teks(RpmSusun::bernomor((string) ($siap[$k] ?? '')));

        $blok = [
            ['jenis' => 'judul', 'baris' => ['PERENCANAAN PEMBELAJARAN MENDALAM']],
            ['jenis' => 'identitas', 'isi' => [
                'SEKOLAH' => mb_strtoupper(SchoolLetterhead::schoolName()),
                'NAMA GURU' => $nama,
                'MATA PELAJARAN' => $x['mapel'],
                'KELAS / SEMESTER' => $kelas,
                'TAHUN PELAJARAN' => $x['tahun'],
                'ALOKASI WAKTU' => $jp.' x '.RpmSusun::menit($x['tingkat']).' menit ('.count($s['pertemuan']).' pertemuan)',
            ]],
            ['jenis' => 'tabel', 'belah' => true, 'lebar' => [15, 21, 32, 32], 'kepala' => [], 'baris' => [
                ...self::kelompok('IDENTIFIKASI', [
                    [self::label('Peserta Didik'), $isi('murid')],
                    [self::label('Materi Pelajaran'), self::teks($x['materi'])],
                    [self::label('Dimensi Profil Lulusan (DPL)') + ['r' => 2], ['t' => 'Dimensi profil lulusan yang akan dicapai dalam pembelajaran:', 'c' => 2, 'tahan' => true]],
                    array_map(fn ($no) => ['soal' => array_map(fn ($i) => self::butir("DPL $i ".RpmSusun::PROFIL[$i].($i === 1 ? ' terhadap Tuhan Yang Maha Esa' : ''), in_array($i, $siap['profil'], true) ? '☑' : '☐'), $no)], array_chunk(array_keys(RpmSusun::PROFIL), 4)),
                ]),
                ...self::kelompok('DESAIN PEMBELAJARAN', [
                    [self::label('Capaian Pembelajaran'), self::teks(implode("\n", array_map(fn ($e) => $e['nama'].': '.$e['teks'], $x['cp'])))],
                    [self::label('Lintas Disiplin Ilmu'), $isi('lintas')],
                    [self::label('Tujuan Pembelajaran'), self::teks(RpmSusun::bernomor(implode("\n", array_column($x['tp'], 'tujuan'))))],
                    [self::label('Topik Pembelajaran'), $isi('topik')],
                    [self::label('Praktik Pedagogis'), $isi('metode')],
                    [self::label('Kemitraan Pembelajaran'), $isi('kemitraan')],
                    [self::label('Lingkungan Pembelajaran'), $isi('lingkungan')],
                    [self::label('Pemanfaatan Digital'), $isi('media')],
                ]),
                ...self::kelompok('PENGALAMAN BELAJAR', self::pengalaman($s)),
                ...self::kelompok('ASESMEN PEMBELAJARAN', array_map(
                    fn ($k, $n) => [self::label($n), self::teks(RpmSusun::bernomor($s['asesmen'][$k]))],
                    ['awal', 'proses', 'akhir'], ['Asesmen pada Awal Pembelajaran', 'Asesmen pada Proses Pembelajaran', 'Asesmen pada Akhir Pembelajaran'],
                )),
            ]],
            $ttd,
        ];
        $soal = $s['lampiran'] ?? [];
        $lampiran = array_filter([
            'awal' => self::naskah((string) ($soal['awal'] ?? '')),
            'proses' => trim(implode('', array_merge(...array_column($x['tp'], 'kktp')))) === '' ? [] : ['jenis' => 'tabel', 'huruf' => 9, 'lebar' => [28, 18, 18, 18, 18], 'kepala' => [
                [self::kepala('Tujuan Pembelajaran', ['r' => 2]), self::kepala('Kriteria', ['c' => 4])],
                array_map(self::kepala(...), PerangkatHitung::TINGKAT_KKTP),
            ], 'baris' => array_map(fn ($t, $i) => [($i + 1).'. '.$t['tujuan'], ...array_map(fn ($k) => trim((string) $k) ?: '-', $t['kktp'])], $x['tp'], array_keys($x['tp']))],
            'akhir' => self::naskah((string) ($soal['akhir'] ?? '')),
        ]);
        $berkas = $s['berkas'] ?? [];
        if ($berkas) {
            // PDF guru dicetak apa adanya tanpa judul, jadi nomornya dijelaskan di sini.
            $nama = [...array_map(fn ($k) => ucfirst(mb_strtolower(self::LAMPIRAN[$k])), array_keys($lampiran)), ...array_column($berkas, 'nama')];
            array_splice($blok, -1, 0, [['jenis' => 'teks', 'teks' => 'Daftar lampiran: '.implode('; ', array_map(fn ($n, $i) => ($i + 1).'. '.$n, $nama, array_keys($nama))).'.']]);
        }
        $lembar = [self::satuLembar('rpm', 'RPM', true, $blok)];
        foreach ($lampiran as $k => $isiLampiran) {
            $no = count($lembar);
            $lembar[] = self::satuLembar("lampiran$no", "Lampiran $no", false, [
                ['jenis' => 'judul', 'baris' => ["LAMPIRAN $no: ".self::LAMPIRAN[$k]]],
                ['jenis' => 'identitas', 'isi' => ['Materi' => $x['materi'], 'Kelas / semester' => $kelas]],
                $isiLampiran,
                // Tanda tangan lampiran cukup sekali, di lampiran terakhir.
                ...($k === array_key_last($lampiran) ? [$ttd] : []),
            ]);
        }
        foreach ($berkas as $b) {
            $lembar[] = self::lembarBerkas($rpm->uuid, $b, count($lembar));
        }

        return $lembar;
    }

    /** Gambar dicetak satu halaman; PDF digabung utuh di unduhan PDF, sedangkan di Word hanya disebutkan. */
    private static function lembarBerkas(string $rpm, array $b, int $no): array
    {
        $isi = Storage::disk('local')->get(RpmSusun::pathBerkas($rpm, $b));
        if ($isi === null) {
            throw new RuntimeException("Berkas lampiran \"{$b['nama']}\" tidak ditemukan di server. Hapus lampiran itu, lalu unggah lagi.");
        }
        $judul = ['jenis' => 'judul', 'baris' => ["LAMPIRAN $no: ".mb_strtoupper($b['nama'])]];
        if ($b['jenis'] === 'pdf') {
            return ['pdf' => ['data' => $isi]] + self::satuLembar("lampiran$no", "Lampiran $no", false, [
                $judul,
                ['jenis' => 'tengah', 'atas' => 12, 'huruf' => 10, 'baris' => ["Lampiran ini berkas PDF {$b['halaman']} halaman.", 'Cetak terpisah, atau pakai unduhan PDF yang sudah memuatnya.']],
            ]);
        }
        $rebah = $b['w'] > $b['h'] * 1.2;

        return ['mendatar' => $rebah] + self::satuLembar("lampiran$no", "Lampiran $no", false, [
            $judul,
            ['jenis' => 'gambar', 'atas' => 4, 'lebar' => $rebah ? 740 : 500, 'tinggi' => $rebah ? 460 : 700, 'gambar' => ['data' => $isi, 'mime' => 'image/jpeg', 'w' => $b['w'], 'h' => $b['h']]],
        ]);
    }

    /** Teks soal yang diketik bebas: nomor dan huruf pilihan di awal baris dibuat menggantung. Kosong bila tidak ada isinya. */
    private static function naskah(string $teks): array
    {
        $baris = [];
        $kunci = $jeda = false;
        foreach (explode("\n", $teks) as $l) {
            if (($l = trim($l)) === '') {
                $jeda = true;

                continue;
            }
            $x = ['t' => $l, 'tanda' => '', 'tingkat' => 0, 'atas' => $jeda ? 6 : 0];
            if (preg_match('/^kunci( jawaban)?\s*:?$/iu', $l)) {
                $kunci = true;
                $x = ['b' => true, 'tahan' => true, 'atas' => 10] + $x;
            } elseif (preg_match('/^(\d{1,3}[.)])\s+(.+)$/u', $l, $m)) {
                $x = ['t' => $m[2], 'tanda' => $m[1], 'tingkat' => 1, 'atas' => $kunci ? 0 : 6] + $x;
            } elseif (! $kunci && preg_match('/^([A-Ea-e][.)])\s+(.+)$/u', $l, $m)) {
                $x = ['t' => $m[2], 'tanda' => $m[1], 'tingkat' => 2] + $x;
                // Soal dan pilihannya tidak terpisah halaman.
                if ($baris && end($baris)['tingkat'] > 0) {
                    $baris[array_key_last($baris)]['tahan'] = true;
                }
            }
            $baris[] = $x;
            $jeda = false;
        }

        return $baris ? ['jenis' => 'naskah', 'baris' => $baris] : [];
    }

    /** Langkah tiap pertemuan, dengan judul langkah seperti format sekolah. @return list<list<array>> */
    private static function pengalaman(array $s): array
    {
        $no = array_flip(array_column($s['sumber']['tp'], 'id'));
        $langkah = [
            'awal' => ['AWAL', self::PRINSIP],
            'memahami' => ['Memahami', '(Berkesadaran dan Bermakna)'],
            'mengaplikasi' => ['Mengaplikasi', self::PRINSIP],
            'merefleksi' => ['Merefleksi', self::PRINSIP],
            'penutup' => ['PENUTUP', self::PRINSIP],
        ];
        $baris = [];
        foreach ($s['pertemuan'] as $i => $q) {
            $tujuan = implode(' dan ', array_map(fn ($id) => $no[$id] + 1, $q['tp']));
            $baris[] = [['t' => 'PERTEMUAN '.($i + 1)." ({$q['jp']} JP), TUJUAN ".mb_strtoupper($tujuan), 'b' => true, 'c' => 3, 'f' => self::LATAR, 'tahan' => true]];
            foreach ($langkah as $k => [$judul, $prinsip]) {
                if ($k === 'memahami') {
                    $baris[] = self::judulLangkah('INTI', self::PRINSIP);
                }
                $baris[] = self::judulLangkah($judul, $prinsip);
                // Pertanyaan pemantik dan refleksi yang ditulis dalam tanda kutip dicetak miring tanpa centang.
                $baris[] = [['c' => 3, 'soal' => array_map(
                    fn ($b) => preg_match('/^["“]/u', $b) ? ['run' => [[$b, 'i']], 'masuk' => true] : self::butir($b, '✓'),
                    RpmSusun::baris($q[$k]) ?: ['-'],
                )]];
            }
        }

        return $baris;
    }

    private static function judulLangkah(string $judul, string $prinsip): array
    {
        return [['c' => 3, 'tahan' => true, 'soal' => [['run' => [[$judul.' ', 'b'], [$prinsip, 'i']]]]]];
    }

    private static function butir(string $teks, string $tanda): array
    {
        // Pertanyaan pemantik: "..." => bagian pertanyaannya dicetak miring.
        $run = preg_match('/^(Pertanyaan [^:"“]{1,30}: *)(["“].+)$/iu', $teks, $m) ? [[$m[1], ''], [$m[2], 'i']] : [[$teks, '']];

        return ['run' => $run, 'tanda' => $teks === '-' ? '' : $tanda, 'masuk' => true];
    }

    /** Nama kelompok di kolom kiri, membentang sepanjang baris-barisnya. */
    private static function kelompok(string $nama, array $baris): array
    {
        array_unshift($baris[0], ['t' => $nama, 'b' => true, 'z' => 8, 'f' => self::LATAR, 'r' => count($baris)]);

        return $baris;
    }

    private static function label(string $t): array
    {
        return ['t' => $t, 'b' => true];
    }

    private static function teks(string $t): array
    {
        return ['t' => trim($t) === '' ? '-' : $t, 'alir' => true, 'c' => 2];
    }

    private static function kepala(string $t, array|int $lain = []): array
    {
        return ['t' => $t, 'b' => true, 'a' => 'center', 'f' => self::LATAR] + (is_array($lain) ? $lain : []);
    }

    private static function satuLembar(string $kunci, string $nama, bool $kop, array $blok): array
    {
        return ['kunci' => $kunci, 'nama' => $nama, 'mendatar' => false, 'kop' => $kop, 'bingkai' => false, 'blok' => $blok];
    }
}
