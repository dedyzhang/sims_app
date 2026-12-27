<?php

namespace App\Support;

use App\Models\Guru;
use App\Models\PerangkatKisi;
use App\Models\PerangkatOnline;
use App\Models\PerangkatTp;
use App\Models\Setting;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Isi lembar cetak perangkat ajar, satu susunan untuk PDF, Word, dan Excel supaya ketiganya selalu sama.
 *
 * Lembar: ['kunci', 'nama', 'mendatar', 'kop', 'bingkai', 'blok' => list<blok>]
 * Blok:   ['jenis' => 'judul'|'subjudul'|'teks'|'tengah'|'gambar'|'identitas'|'tabel'|'ttd', ...]
 * Tabel:  'garis' => warna garis (tanpa ini hitam).
 * Sel:    teks, atau ['t' => teks, 'r' => rowspan, 'c' => colspan, 'b' => tebal, 'a' => 'center', 'f' => warna latar, 'w' => warna huruf,
 *         'alir' => teks panjang yang boleh menyambung antarbaris, 'putar' => teks tegak, 'tanpa' => tanpa garis,
 *         'sum' => jumlah n baris di atasnya, 'soal' => isi soal].
 */
final class PerangkatCetak
{
    public const DOKUMEN = [
        'sampul' => 'Sampul',
        'pengesahan' => 'Lembar pengesahan',
        'minggu' => 'Minggu efektif',
        'cptp' => 'CP dan TP',
        'alur' => 'Alur TP',
        'kriteria' => 'KKTP',
        'tahunan' => 'Program tahunan',
        'semester1' => 'Program semester ganjil',
        'semester2' => 'Program semester genap',
        'kisi' => 'Kisi-kisi',
        'soal' => 'Lembar soal',
    ];

    private const BULAN = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];

    private const SEMESTER = [1 => 'ganjil', 2 => 'genap'];

    // Warna punya arti yang sama di semua lembar: satu elemen satu warna, semester ganjil biru, genap hijau toska, sumatif kuning.
    private const GARIS = 'A9B4C4';

    private const UTAMA = '1E3A6E';

    /** Kepala tabel, baris materi, baris jumlah. */
    private const WARNA_SEMESTER = [1 => ['1F4E9E', 'DCE7F8', 'BFD3F2'], 2 => ['0F766E', 'D5EFEB', 'B0DED7']];

    /** Latar, latar muda, huruf; diulang bila elemennya lebih banyak. */
    private const WARNA_ELEMEN = [
        ['D3E3FC', 'F1F6FE', '1E40AF'], ['D3F0DC', 'F0FAF3', '166534'], ['E4DAFB', 'F7F3FE', '5B21B6'], ['FBD9E7', 'FEF3F8', '9D174D'],
        ['C9EEF0', 'EEFAFA', '155E63'], ['FCDCC4', 'FEF5EE', '9A3412'], ['E3EFBF', 'F8FBEC', '3F6212'], ['D9DEF7', 'F3F5FD', '3730A3'],
    ];

    private const NETRAL = ['E8ECF1', 'F6F8FA', '475569'];

    private const SUMATIF = ['f' => 'FFEFB8', 'w' => '7A4B00'];

    private const CADANGAN = ['f' => 'EEF1F5', 'w' => '475569'];

    /** Tingkat KKTP dari paling rendah: kepala, rentang nilai, isi. */
    private const TINGKAT = [['B4233A', 'FAD4DA', 'FEF1F3'], ['B45309', 'FFE3B0', 'FFF8E8'], ['15803D', 'CDEFD8', 'EFFAF2'], ['1D4ED8', 'CFDFFD', 'EFF5FF']];

    private const LEVEL = [1 => ['f' => 'D3F0DC', 'w' => '166534'], 2 => ['f' => 'FFE9AE', 'w' => '7A4B00'], 3 => ['f' => 'FAD4DA', 'w' => '9F1239']];

    /** @var array<string, array>|null nama elemen => WARNA_ELEMEN */
    private ?array $warna = null;

    private PerangkatHitung $h;

    /** @var array<string, string> */
    private array $kode;

    /** @var array<int, array> kepala sekolah saat ini; kunci = dengan tanda tangan atau tidak */
    private array $kepala = [];

    /** @var array<string, array> per kisi-kisi; '' = perangkatnya */
    private array $ttd = [];

    public function __construct(private PerangkatOnline $p)
    {
        $p->loadMissing(['pelajaran', 'guru', 'materi.tp']);
        $this->h = new PerangkatHitung($p);
        $this->kode = $this->h->kode();
    }

    /** @param list<string> $dok kunci DOKUMEN; $kisi = hanya kisi-kisi ini. @return list<array> */
    public function lembar(array $dok, ?PerangkatKisi $kisi = null): array
    {
        $out = [];
        if (array_intersect(['kisi', 'soal'], $dok)) {
            // Soal semua kisi-kisi dibaca sekali, bukan satu per satu.
            ($kisi ? $kisi->newCollection([$kisi]) : $this->p->kisi)->load(in_array('kisi', $dok, true) ? 'soal.tp.materi' : 'soal');
        }
        foreach (array_intersect(array_keys(self::DOKUMEN), $dok) as $k) {
            if ($k === 'kisi' || $k === 'soal') {
                $daftar = $kisi ? collect([$kisi]) : $this->p->kisi;
                foreach ($daftar->values() as $i => $x) {
                    $out[] = $this->{$k}($x, $daftar->count() > 1 ? ' '.($i + 1) : '');
                }

                continue;
            }
            $out[] = str_starts_with($k, 'semester') ? $this->semester((int) substr($k, -1)) : $this->{$k}();
        }

        return $out;
    }

    public function namaBerkas(array $lembar, ?PerangkatKisi $kisi = null): string
    {
        $awal = match (true) {
            $kisi !== null => $lembar[0]['nama'].' '.$kisi->jenis_penilaian,
            count($lembar) === 1 => $lembar[0]['nama'],
            default => 'Perangkat Ajar',
        };
        $nama = implode(' - ', [$awal, (string) $this->p->pelajaran?->nama, 'Kelas '.$this->p->romawi(), str_replace('/', '-', $this->p->tahun)]);

        return trim((string) preg_replace('/[^A-Za-z0-9 ()\-]+/', ' ', Str::ascii($nama)));
    }

    // ---------- Potongan bersama ----------

    private function lembarBaru(string $kunci, string $nama, array $blok, bool $mendatar = false, bool $kop = true, bool $bingkai = false): array
    {
        return compact('kunci', 'nama', 'mendatar', 'kop', 'bingkai', 'blok');
    }

    private function mapel(): string
    {
        return (string) ($this->p->pelajaran?->nama ?? 'Mapel terhapus');
    }

    private function judul(string $judul, bool $kelas = true): array
    {
        return ['jenis' => 'judul', 'baris' => array_values(array_filter([
            $judul.($kelas ? ' KELAS '.$this->p->romawi() : ''),
            'MATA PELAJARAN '.mb_strtoupper($this->mapel()),
            'TAHUN PELAJARAN '.$this->p->tahun,
        ]))];
    }

    private function identitasFase(): array
    {
        return ['jenis' => 'identitas', 'isi' => [
            'MATA PELAJARAN' => $this->mapel(),
            'FASE / KELAS' => StandardCurriculumCp::fase($this->p->tingkat).' / '.$this->p->romawi(),
            'TAHUN PELAJARAN' => $this->p->tahun,
        ]];
    }

    /** Teks "Tempat, tanggal" isian guru; kosong = kota sekolah dan tanggal disahkan (atau hari ini). */
    private function tempatTanggal(?PerangkatKisi $kisi = null): string
    {
        $isi = trim((string) $this->p->tempat_tanggal);
        if ($isi !== '' && ! $kisi) {
            return $isi;
        }
        // Kisi-kisi disahkan di waktu lain, jadi dari isian guru hanya tempatnya yang dipakai.
        $kota = self::kota() ?: trim(Str::before($isi, ','));

        return ltrim($kota.', '.(($kisi ?? $this->p)->disahkan_pada ?? now())->locale('id')->isoFormat('D MMMM Y'), ', ');
    }

    /** Tanda tangan dan cap kepala sekolah hanya setelah disahkan; tanda tangan guru selalu, bila sudah diunggah. */
    private function ttd(bool $kepala = true, ?PerangkatKisi $kisi = null): array
    {
        $kunci = (string) $kisi?->uuid;
        if (! isset($this->ttd[$kunci])) {
            $sumber = $kisi ?? $this->p;
            $g = $this->p->guru;
            $sah = $sumber->status === 'disahkan';
            $kini = $this->kepala[(int) $sah] ??= self::kepalaSekolah($sah);
            $arsip = $sah ? ($sumber->arsip['kepala'] ?? null) : null;
            if ($arsip && $arsip['nama'] !== $kini['nama']) {
                // Kepala sekolah sudah berganti: tetap memakai yang mengesahkan waktu itu.
                $g64 = $arsip['gambar'];
                $kini = ['gambar' => $g64 ? ['data' => (string) base64_decode($g64['data'])] + $g64 : null] + $arsip + $kini;
            }
            $this->ttd[$kunci] = [
                'tanggal' => $this->tempatTanggal($kisi),
                'guru' => self::guru($g, (string) $g?->nama),
                'kepala' => $kini,
            ];
        }
        $ttd = $this->ttd[$kunci];

        return ['jenis' => 'ttd'] + ['kepala' => $kepala ? $ttd['kepala'] : null] + $ttd;
    }

    private static function kota(): string
    {
        return trim((string) preg_replace('/^(kota|kabupaten|kab\.?)\s+/i', '', trim((string) Setting::get('kota', ''))));
    }

    /** Untuk RPM, yang tidak melalui pengesahan: tanda tangan guru, kepala sekolah, dan cap langsung tercetak bila sudah diunggah (permintaan sekolah). */
    public static function ttdOtomatis(?Guru $g, string $nama): array
    {
        return [
            'jenis' => 'ttd',
            'kepala' => self::kepalaSekolah(true),
            'tanggal' => ltrim(self::kota().', '.now()->locale('id')->isoFormat('D MMMM Y'), ', '),
            'guru' => self::guru($g, $nama),
        ];
    }

    private static function guru(?Guru $g, string $nama): array
    {
        return ['jabatan' => 'Guru Mata Pelajaran', 'nama' => $nama, 'nomor' => self::nomorInduk($g), 'gambar' => IsiHtml::berkas($g?->tanda_tangan)];
    }

    private static function nomorInduk(?Guru $g): string
    {
        return $g?->nik ? 'NIK. '.$g->nik : ($g?->nip ? 'NIP. '.$g->nip : '');
    }

    private static function kepalaSekolah(bool $bertandaTangan): array
    {
        $k = SchoolLetterhead::guruKepala();
        $nip = trim((string) Setting::get('nip_kepala', ''));
        $cap = $bertandaTangan ? IsiHtml::berkas(Setting::get('cap_sekolah')) : null;

        return [
            'jabatan' => 'Kepala '.SchoolLetterhead::schoolName(),
            'nama' => SchoolLetterhead::kepalaSekolah($k),
            'nomor' => self::nomorInduk($k) ?: ($nip !== '' ? 'NIP. '.$nip : ''),
            'gambar' => $bertandaTangan ? IsiHtml::capDanTtd($cap, IsiHtml::berkas(Setting::get('ttd_kepala_sekolah')) ?? IsiHtml::berkas($k?->tanda_tangan)) : null,
            'cap' => $cap !== null,
        ];
    }

    /** Kepala sekolah beserta tanda tangannya saat ini, untuk disimpan di arsip pengesahan. */
    public static function arsipKepala(): array
    {
        $k = self::kepalaSekolah(true);

        return ['gambar' => $k['gambar'] ? ['data' => base64_encode($k['gambar']['data'])] + $k['gambar'] : null] + $k;
    }

    private static function kepala(string $t, array $lain = []): array
    {
        return $lain + ['t' => $t, 'b' => true, 'a' => 'center', 'f' => self::UTAMA, 'w' => 'FFFFFF'];
    }

    /** @return array{string, string, string} latar, latar muda, huruf */
    private function warna(string $elemen): array
    {
        if ($this->warna === null) {
            $this->warna = [];
            $nama = [...array_map(fn ($e) => (string) $e['nama'], $this->p->cp ?? []), ...$this->h->tp()->map(fn ($t) => (string) $t->elemen)->all()];
            foreach (array_values(array_unique(array_filter($nama, fn ($n) => $n !== ''))) as $i => $n) {
                $this->warna[$n] = self::WARNA_ELEMEN[$i % count(self::WARNA_ELEMEN)];
            }
        }

        return $this->warna[$elemen] ?? self::NETRAL;
    }

    /** Sel berlatar warna elemennya, tulisan tebal. */
    private function selElemen(string|int $t, string $elemen, array $lain = []): array
    {
        [$latar, , $huruf] = $this->warna($elemen);

        return $lain + ['t' => $t, 'f' => $latar, 'w' => $huruf, 'b' => true];
    }

    private function selKode(PerangkatTp $t): array
    {
        return $this->selElemen($this->kode[$t->uuid], (string) $t->elemen, ['a' => 'center']);
    }

    private static function tengah(string|int $t, array $lain = []): array
    {
        return ['t' => $t, 'a' => 'center'] + $lain;
    }

    /** TP per elemen menurut urutan CP; TP tanpa elemen di akhir. @return list<array{nama: string, cp: string, tp: Collection<int, PerangkatTp>}> */
    private function perElemen(): array
    {
        $grup = $this->h->tp()->groupBy(fn ($t) => (string) $t->elemen);
        $out = [];
        foreach ($this->p->cp ?? [] as $e) {
            $out[] = ['nama' => (string) $e['nama'], 'cp' => (string) ($e['teks'] ?? ''), 'tp' => $grup->pull((string) $e['nama'], collect())];
        }
        foreach ($grup as $nama => $tp) {
            $out[] = ['nama' => (string) $nama ?: 'Belum dipilih', 'cp' => '', 'tp' => $tp];
        }

        return $out;
    }

    /** Baris tabel ELEMEN | CP | (kolom per TP). */
    private function barisElemen(callable $kolom, int $jumlahKolom): array
    {
        $materi = $this->p->materi->keyBy('uuid');
        $baris = [];
        foreach ($this->perElemen() as $e) {
            $n = max(1, $e['tp']->count());
            $kiri = [$this->selElemen($e['nama'], $e['nama'], ['r' => $n]), ['t' => $e['cp'], 'r' => $n, 'alir' => true, 'f' => $this->warna($e['nama'])[1]]];
            foreach ($e['tp']->values() as $i => $t) {
                $baris[] = [...($i ? [] : $kiri), ...$kolom($t, (string) $materi[$t->id_materi]?->nama)];
            }
            if ($e['tp']->isEmpty()) {
                $baris[] = [...$kiri, ...array_fill(0, $jumlahKolom, '')];
            }
        }

        return $baris ?: [array_fill(0, $jumlahKolom + 2, '')];
    }

    // ---------- Lembar ----------

    private function sampul(): array
    {
        $g = $this->p->guru;
        $alamat = array_filter([
            trim((string) Setting::get('alamat_sekolah', '')),
            ($t = trim((string) Setting::get('telp_sekolah', ''))) !== '' ? 'Telp. '.$t : '',
            implode(', ', array_filter([trim((string) Setting::get('kota', '')), trim((string) Setting::get('provinsi', ''))])),
        ]);

        return $this->lembarBaru('sampul', 'Sampul', [
            ['jenis' => 'tengah', 'atas' => 26, 'huruf' => 20, 'tebal' => true, 'baris' => ['PERANGKAT PEMBELAJARAN', mb_strtoupper($this->mapel()), 'SEMESTER GANJIL DAN GENAP', 'TAHUN PELAJARAN '.$this->p->tahun]],
            ['jenis' => 'gambar', 'atas' => 40, 'tinggi' => 200, 'gambar' => IsiHtml::berkas(Setting::get('logo_sampul_perangkat')) ?? IsiHtml::berkas(SchoolLetterhead::logoKananPath())],
            ['jenis' => 'tengah', 'atas' => 40, 'huruf' => 13, 'baris' => ['Disusun oleh', 'Nama: '.$g?->nama, ...($g?->nik ? ['NIK: '.$g->nik] : []), 'Mata pelajaran: '.$this->mapel(), 'Kelas: '.$this->p->romawi()]],
            ['jenis' => 'tengah', 'atas' => 60, 'huruf' => 18, 'tebal' => true, 'baris' => [mb_strtoupper(SchoolLetterhead::schoolName())]],
            ['jenis' => 'tengah', 'atas' => 6, 'huruf' => 11, 'baris' => array_values($alamat)],
        ], kop: false, bingkai: true);
    }

    private function pengesahan(): array
    {
        $g = $this->p->guru;
        $t = $this->ttd();

        return $this->lembarBaru('pengesahan', 'Lembar pengesahan', [
            ['jenis' => 'tengah', 'atas' => 30, 'huruf' => 18, 'tebal' => true, 'baris' => ['LEMBAR PENGESAHAN', 'PERANGKAT PEMBELAJARAN']],
            ['jenis' => 'tengah', 'atas' => 14, 'huruf' => 13, 'baris' => [mb_strtoupper(SchoolLetterhead::schoolName()), 'TAHUN PELAJARAN '.$this->p->tahun]],
            ['jenis' => 'tengah', 'atas' => 60, 'huruf' => 13, 'baris' => ['Disusun oleh', 'Nama: '.$g?->nama, ...($g?->nik ? ['NIK: '.$g->nik] : []), 'Mata pelajaran: '.$this->mapel(), 'Kelas: '.$this->p->romawi()]],
            ['jenis' => 'tengah', 'atas' => 70, 'huruf' => 13, 'baris' => ['TELAH DISETUJUI DAN DISAHKAN OLEH', $t['tanggal'], $t['kepala']['jabatan']]],
            ['jenis' => 'gambar', 'atas' => 4, 'tinggi' => $t['kepala']['cap'] ? 92 : 62, 'gambar' => $t['kepala']['gambar']],
            ['jenis' => 'tengah', 'atas' => 4, 'huruf' => 13, 'tebal' => true, 'baris' => [$t['kepala']['nama']]],
            ['jenis' => 'tengah', 'atas' => 0, 'huruf' => 12, 'baris' => array_values(array_filter([$t['kepala']['nomor']]))],
        ]);
    }

    private function minggu(): array
    {
        $blok = [$this->judul('ALOKASI WAKTU')];
        foreach ([1, 2] as $s) {
            [$tua, $muda, $jumlah] = self::WARNA_SEMESTER[$s];
            $kepala = fn (string $t, array $lain = []) => self::kepala($t, $lain + ['f' => $tua]);
            $bulan = MingguEfektif::perBulan($this->h->minggu($s));
            $r = $this->h->semester($s);
            [$k, $t] = [array_sum(array_column($bulan, 'kalender')), array_sum(array_column($bulan, 'tidak'))];
            $baris = [];
            foreach ($bulan as $i => $b) {
                $baris[] = [self::tengah($i + 1, ['f' => $muda]), ['t' => self::BULAN[$b['bulan']], 'f' => $muda], self::tengah($b['kalender']),
                    self::tengah($b['efektif'], $b['efektif'] ? ['b' => true, 'f' => 'E3F6E9', 'w' => '166534'] : []),
                    self::tengah($b['tidak'], $b['tidak'] ? ['b' => true, 'f' => 'FDE6EA', 'w' => '9F1239'] : [])];
            }
            $n = count($bulan);
            $baris[] = [self::tengah('JUMLAH', ['c' => 2, 'b' => true, 'f' => $jumlah]), ...array_map(fn ($x) => self::tengah($x, ['b' => true, 'f' => $jumlah, 'sum' => $n]), [$k, $r['efektif'], $t])];
            array_push($blok,
                ['jenis' => 'subjudul', 'teks' => ($s === 1 ? 'A' : 'C').'. JUMLAH MINGGU SEMESTER '.strtoupper(self::SEMESTER[$s])],
                ['jenis' => 'tabel', 'garis' => self::GARIS, 'lebar' => [8, 32, 20, 20, 20], 'kepala' => [
                    [$kepala('NO', ['r' => 2]), $kepala('BULAN', ['r' => 2]), $kepala('JUMLAH MINGGU', ['c' => 3])],
                    [$kepala('KALENDER'), $kepala('EFEKTIF'), $kepala('TIDAK EFEKTIF')],
                ], 'baris' => $baris],
                ['jenis' => 'subjudul', 'teks' => ($s === 1 ? 'B' : 'D').'. KETERANGAN'],
                ['jenis' => 'teks', 'teks' => "1. Minggu efektif = minggu kalender - minggu tidak efektif = {$k} - {$t} = {$r['efektif']} minggu"],
                ['jenis' => 'teks', 'teks' => "2. Jam efektif = minggu efektif x jam pelajaran per minggu = {$r['efektif']} x {$this->p->jp_per_minggu} = {$r['kapasitas']} JP"],
            );
        }

        return $this->lembarBaru('minggu', 'Minggu efektif', [...$blok, $this->ttd()]);
    }

    private function cptp(): array
    {
        return $this->lembarBaru('cptp', 'CP dan TP', [
            ['jenis' => 'judul', 'baris' => ['TUJUAN PEMBELAJARAN (TP)']],
            $this->identitasFase(),
            ['jenis' => 'tabel', 'garis' => self::GARIS, 'lebar' => [13, 29, 15, 25, 7, 6, 5], 'kepala' => [array_map(self::kepala(...), ['ELEMEN', 'CAPAIAN PEMBELAJARAN', 'LINGKUP MATERI', 'TUJUAN PEMBELAJARAN (TP)', 'KODE TP', 'WAKTU (JP)', 'KELAS'])],
                'baris' => $this->barisElemen(fn ($t, $materi) => [$materi, (string) $t->tujuan, $this->selKode($t), self::tengah($t->jp, ['b' => true]), self::tengah($this->p->romawi())], 5)],
            $this->ttd(false),
        ], mendatar: true);
    }

    private function kriteria(): array
    {
        $rentang = PerangkatHitung::rentang(PerangkatHitung::kkm($this->p));

        return $this->lembarBaru('kriteria', 'KKTP', [
            ['jenis' => 'judul', 'baris' => ['KRITERIA KETERCAPAIAN TUJUAN PEMBELAJARAN (KKTP)']],
            $this->identitasFase(),
            ['jenis' => 'tabel', 'garis' => self::GARIS, 'lebar' => [11, 23, 11, 15, 10, 10, 10, 10], 'kepala' => [
                [...array_map(fn ($t) => self::kepala($t, ['r' => 2]), ['ELEMEN', 'CAPAIAN PEMBELAJARAN', 'LINGKUP MATERI', 'TUJUAN PEMBELAJARAN (TP)']), ...array_map(fn ($t, $w) => self::kepala($t, ['f' => $w[0]]), PerangkatHitung::TINGKAT_KKTP, self::TINGKAT)],
                array_map(fn ($t, $w) => self::kepala($t, ['f' => $w[1], 'w' => '1F2937']), $rentang, self::TINGKAT),
            ], 'baris' => $this->barisElemen(fn ($t, $materi) => [$materi, $this->kode[$t->uuid].' '.$t->tujuan, ...array_map(fn ($k, $w) => ['t' => $k, 'f' => $w[2]], $t->kriteria(), self::TINGKAT)], 6)],
            $this->ttd(false),
        ], mendatar: true);
    }

    /** Kotak materi berurutan, tiga per baris, dihubungkan panah. */
    private function alur(): array
    {
        $blok = [['jenis' => 'judul', 'baris' => ['ALUR TUJUAN PEMBELAJARAN (ATP)']], $this->identitasFase()];
        foreach ([1, 2] as $s) {
            $blok[] = ['jenis' => 'subjudul', 'teks' => 'SEMESTER '.strtoupper(self::SEMESTER[$s])];
            $materi = $this->h->materi($s)->filter(fn ($m) => $m->tp->isNotEmpty())->values();
            if ($materi->isEmpty()) {
                $blok[] = ['jenis' => 'teks', 'teks' => 'Belum ada tujuan pembelajaran.'];

                continue;
            }
            $baris = [];
            foreach ($materi->chunk(3)->values() as $i => $tiga) {
                if ($i) {
                    $baris[] = [['t' => '', 'c' => 5, 'tanpa' => true]];
                }
                $sel = [];
                foreach ($tiga->values() as $j => $m) {
                    $sel[] = ['t' => ($i * 3 + $j + 1).'. '.($m->nama ?: 'Materi tanpa nama')."\n".$m->tp->map(fn ($t) => $this->kode[$t->uuid])->join(', ')."\n".$m->tp->sum('jp').' JP', 'a' => 'center', 'b' => true, 'f' => self::WARNA_SEMESTER[$s][1], 'w' => self::WARNA_SEMESTER[$s][0]];
                    if ($j < 2) {
                        $sel[] = ['t' => $i * 3 + $j + 1 < $materi->count() ? '→' : '', 'a' => 'center', 'tanpa' => true, 'b' => true, 'w' => self::WARNA_SEMESTER[$s][0]];
                    }
                }
                $kurang = 5 - count($sel);
                $baris[] = [...$sel, ...array_fill(0, $kurang, ['t' => '', 'tanpa' => true])];
            }
            $blok[] = ['jenis' => 'tabel', 'garis' => self::GARIS, 'lebar' => [29, 6.5, 29, 6.5, 29], 'kepala' => [], 'baris' => $baris];
        }
        $kelas = $this->p->romawi();
        $blok[] = ['jenis' => 'subjudul', 'teks' => 'KETERANGAN KODE'];
        $blok[] = ['jenis' => 'tabel', 'garis' => self::GARIS, 'lebar' => [12, 78, 10], 'kepala' => [array_map(self::kepala(...), ['KODE TP', 'TUJUAN PEMBELAJARAN', 'KELAS'])],
            'baris' => $this->h->tp()->map(fn ($t) => [$this->selKode($t), (string) $t->tujuan, self::tengah($kelas)])->all() ?: [['', '', '']]];

        return $this->lembarBaru('alur', 'Alur TP', [...$blok, $this->ttd(false)]);
    }

    private function tahunan(): array
    {
        $baris = [];
        foreach ([1, 2] as $s) {
            $r = $this->h->semester($s);
            [$tua, $muda, $jumlah] = self::WARNA_SEMESTER[$s];
            $baris[] = [self::kepala('SEMESTER '.($s === 1 ? 'I' : 'II'), ['c' => 4, 'f' => $tua])];
            $no = 0;
            foreach ($this->h->materi($s) as $m) {
                if ($m->tp->isEmpty()) {
                    continue;
                }
                $baris[] = [['t' => 'Materi '.(++$no).': '.($m->nama ?: 'belum diberi nama'), 'c' => 3, 'b' => true, 'f' => $muda], self::tengah($m->tp->sum('jp'), ['b' => true, 'f' => $muda])];
                foreach ($m->tp as $t) {
                    $baris[] = [$this->selKode($t), ['t' => (string) $t->elemen, 'f' => $this->warna((string) $t->elemen)[1]], (string) $t->tujuan, self::tengah($t->jp)];
                }
                if ($jp = $this->p->sumatif($m->uuid)) {
                    $baris[] = [['t' => 'PENILAIAN SUMATIF', 'c' => 3] + self::SUMATIF, self::tengah($jp, self::SUMATIF)];
                }
            }
            $baris[] = [['t' => 'CADANGAN', 'c' => 3] + self::CADANGAN, self::tengah($r['cadangan'], self::CADANGAN)];
            $baris[] = [['t' => 'TOTAL ALOKASI WAKTU SEMESTER '.$s, 'c' => 3, 'b' => true, 'f' => $jumlah], self::tengah($r['terpakai'] + $r['cadangan'], ['b' => true, 'f' => $jumlah])];
        }

        return $this->lembarBaru('tahunan', 'Program tahunan', [
            $this->judul('PROGRAM TAHUNAN'),
            ['jenis' => 'tabel', 'garis' => self::GARIS, 'lebar' => [11, 28, 48, 13], 'kepala' => [array_map(self::kepala(...), ['KODE TP', 'ELEMEN', 'TUJUAN PEMBELAJARAN (TP)', 'ALOKASI WAKTU (JP)'])], 'baris' => $baris],
            $this->ttd(),
        ]);
    }

    private function semester(int $s): array
    {
        $r = $this->h->semester($s);
        [$tua, $muda, $jumlah] = self::WARNA_SEMESTER[$s];
        $kepala = fn (string $t, array $lain = []) => self::kepala($t, $lain + ['f' => $tua]);
        // Minggu tidak efektif yang berurutan dengan alasan sama menjadi satu kolom lebar.
        $kolom = [];
        foreach ($r['minggu'] as $j => $m) {
            $z = array_key_last($kolom);
            if (! $m['efektif'] && $z !== null && $kolom[$z]['ket'] === $m['keterangan']) {
                $kolom[$z]['lebar']++;
            } else {
                $kolom[] = ['j' => $j, 'lebar' => 1, 'ket' => $m['efektif'] ? null : $m['keterangan']];
            }
        }
        $susun = [];
        $grup = '';
        $no = 0;
        $materi = $this->h->materi($s)->keyBy('uuid');
        $elemen = $this->h->tp()->mapWithKeys(fn ($t) => ["t{$t->uuid}" => (string) $t->elemen]);
        foreach ($r['baris'] as $b) {
            if ($b['materi'] !== '' && $b['materi'] !== $grup) {
                $m = $materi[$grup = $b['materi']];
                $susun[] = ['nama' => 'Materi '.(++$no).': '.($m->nama ?: 'belum diberi nama'), 'jp' => $m->tp->sum('jp'), 'minggu' => null];
            }
            $susun[] = $b['jenis'] === 'tujuan' ? ['nama' => trim($b['kode'].' '.$b['nama'])] + $b : ['nama' => mb_strtoupper($b['nama'])] + $b;
        }
        $susun[] = ['nama' => 'TOTAL JP', 'jp' => $r['terpakai'] + $r['cadangan'], 'minggu' => $r['total'], 'total' => true];
        $n = count($susun);
        $baris = [];
        foreach ($susun as $i => $b) {
            $tebal = $b['minggu'] === null || isset($b['total']);
            [$latar, $terang, $huruf] = $this->warna($elemen[$b['kunci'] ?? ''] ?? '');
            // Warna baris, lalu warna kotak minggu yang terisi jam.
            [$gaya, $terisi] = match (true) {
                isset($b['total']) => [['f' => $jumlah], ['f' => $jumlah]],
                $tebal => [['f' => $muda], ['f' => $muda]],
                $b['jenis'] === 'penilaian' => [self::SUMATIF, ['f' => 'FFD75E', 'w' => '5C3800']],
                $b['jenis'] === 'cadangan' => [self::CADANGAN, ['f' => 'D5DCE5', 'w' => '334155']],
                default => [['f' => $terang], ['f' => $latar, 'w' => $huruf]],
            };
            $kosong = $tebal ? $gaya : [];
            $sel = [['t' => $b['nama'], 'b' => $tebal] + $gaya, self::tengah($b['jp'], ['b' => true] + $gaya)];
            foreach ($kolom as $k) {
                if ($k['ket'] === null) {
                    $v = $b['minggu'][$k['j']] ?? 0;
                    $sel[] = self::tengah($v ?: '', ['b' => $tebal || $v] + ($v ? $terisi : $kosong) + (isset($b['total']) && $n > 1 ? ['sum' => $n - 1] : []));
                } elseif ($i === 0) {
                    $sel[] = ['t' => $k['ket'], 'c' => $k['lebar'], 'r' => $n, 'putar' => true, 'a' => 'center', 'f' => 'E2E7EE', 'w' => '475569'];
                }
            }
            $baris[] = $sel;
        }
        $bulan = collect($r['minggu'])->countBy('bulan');
        $w = 68 / max(1, count($r['minggu']));

        return $this->lembarBaru("semester$s", 'Program semester '.self::SEMESTER[$s], [
            $this->judul('PROGRAM SEMESTER '.strtoupper(self::SEMESTER[$s])),
            ['jenis' => 'tabel', 'garis' => self::GARIS, 'huruf' => 8, 'rapat' => true, 'lebar' => [27, 5, ...array_fill(0, count($r['minggu']), $w)], 'kepala' => [
                [$kepala('MATERI POKOK / TUJUAN PEMBELAJARAN', ['r' => 2]), $kepala('JP', ['r' => 2]), ...$bulan->map(fn ($n, $b) => $kepala(self::BULAN[$b], ['c' => $n]))->values()->all()],
                array_map(fn ($m) => $kepala((string) $m['ke'], ['f' => $jumlah, 'w' => '1F2937']), $r['minggu']),
            ], 'baris' => $baris],
            $this->ttd(),
        ], mendatar: true);
    }

    private function identitasKisi(PerangkatKisi $kisi, Collection $soal): array
    {
        return ['jenis' => 'identitas', 'isi' => [
            'Jenjang pendidikan' => SchoolLetterhead::schoolName(),
            'Mata pelajaran' => $this->mapel(),
            'Kurikulum' => 'Kurikulum Merdeka',
            'Kelas / semester' => $this->p->romawi().' / '.ucfirst(self::SEMESTER[$kisi->semester]),
            'Jumlah soal' => $soal->count().' soal',
            'Bentuk soal' => $soal->map->bentuk()->unique()->implode(', ') ?: '-',
            'Jenis penilaian' => $kisi->jenis_penilaian,
            'Alokasi waktu' => $kisi->alokasi_waktu ?: '-',
            'Penyusun' => (string) $this->p->guru?->nama,
        ]];
    }

    private function kisi(PerangkatKisi $kisi, string $no): array
    {
        $soal = $kisi->isiSoal();
        $cp = $kisi->teksCp($this->p);
        $elemen = $soal->map(fn ($s) => (string) $s->tp?->elemen)->all();
        $pertama = [];
        $baris = [];
        foreach ($soal as $i => $s) {
            $sel = [self::tengah($i + 1, ['b' => true])];
            if ($i === 0 || $elemen[$i] === '' || $elemen[$i] !== $elemen[$i - 1]) {
                for ($n = 1; $elemen[$i] !== '' && ($elemen[$i + $n] ?? null) === $elemen[$i]; $n++);
                $teks = (string) ($cp[$elemen[$i]] ?? '');
                // CP satu elemen panjang: ditulis penuh sekali, berikutnya cukup menunjuk nomornya.
                $sel[] = ['t' => $teks !== '' && isset($pertama[$elemen[$i]]) ? 'Sama dengan nomor '.$pertama[$elemen[$i]] : $teks, 'r' => $n, 'alir' => true] + ($elemen[$i] === '' ? [] : ['f' => $this->warna($elemen[$i])[1]]);
                $pertama[$elemen[$i]] ??= $i + 1;
            }
            $baris[] = [...$sel, (string) $s->tp?->materi?->nama, $elemen[$i] === '' ? '' : $this->selElemen($elemen[$i], $elemen[$i]), (string) $s->tp?->tujuan, self::tengah($this->p->romawi()), (string) $s->indikator,
                self::tengah($s->level ? 'Level '.$s->level : '', $s->level ? ['b' => true] + (self::LEVEL[$s->level] ?? []) : []), self::tengah($i + 1), self::tengah($s->bentuk())];
        }

        return $this->lembarBaru('kisi', 'Kisi-kisi'.$no, [
            $this->judul('KISI-KISI SOAL', false),
            $this->identitasKisi($kisi, $soal),
            ['jenis' => 'tabel', 'garis' => self::GARIS, 'huruf' => 8, 'lebar' => [4, 21, 10, 10, 15, 5, 16, 6, 5, 8], 'kepala' => [array_map(self::kepala(...), ['NO', 'CAPAIAN PEMBELAJARAN', 'LINGKUP MATERI', 'ELEMEN', 'TUJUAN PEMBELAJARAN', 'KELAS', 'INDIKATOR SOAL', 'LEVEL', 'NOMOR SOAL', 'BENTUK SOAL'])],
                'baris' => $baris ?: [[['t' => 'Belum ada soal.', 'c' => 10]]]],
            $this->ttd(kisi: $kisi),
        ], mendatar: true);
    }

    private function soal(PerangkatKisi $kisi, string $no): array
    {
        $soal = $kisi->soal;
        $baris = $soal->values()->map(fn ($s, $i) => [self::tengah($i + 1, ['b' => true, 'f' => 'E4EAF5', 'w' => self::UTAMA]), ['soal' => self::balokSoal((array) $s->soal)], ['t' => (string) $s->kunci, 'alir' => true, 'f' => 'EFFAF2']])->all();

        return $this->lembarBaru('soal', 'Lembar soal'.$no, [
            $this->judul('LEMBAR SOAL', false),
            $this->identitasKisi($kisi, $soal),
            ['jenis' => 'tabel', 'garis' => self::GARIS, 'lebar' => [7, 73, 20], 'kepala' => [array_map(self::kepala(...), ['NO', 'SOAL', 'KUNCI JAWABAN'])], 'baris' => $baris ?: [[['t' => 'Belum ada soal.', 'c' => 3]]]],
            $this->ttd(kisi: $kisi),
        ]);
    }

    /** Pertanyaan, pilihan A-E, atau pasangan menjodohkan sebagai balok berurutan. */
    private static function balokSoal(array $isi): array
    {
        $out = IsiHtml::balok($isi['teks'] ?? '');
        $daftar = function (array $butir, callable $label) use (&$out) {
            foreach (array_values($butir) as $i => $html) {
                $b = IsiHtml::balok($html);
                if (! isset($b[0]['run'])) {
                    array_unshift($b, ['run' => []]);
                }
                array_unshift($b[0]['run'], [$label($i).'. ', '']);
                foreach ($b as $x) {
                    $out[] = $x + ['masuk' => true];
                }
            }
        };
        $daftar($isi['opsi'] ?? [], fn ($i) => KisiSoal::huruf($i));
        if (! empty($isi['kiri'])) {
            $daftar($isi['kiri'], fn ($i) => $i + 1);
            $out[] = ['run' => [['Pilihan jawaban:', 'i']]];
            $daftar($isi['kanan'] ?? [], fn ($i) => KisiSoal::huruf($i, true));
        }

        return $out;
    }

    // ---------- Bantu untuk pembuat berkas ----------

    /** Letak tiap sel setelah rowspan/colspan. @return array{list<array{b:int,k:int,r:int,c:int,sel:array}>, int} */
    public static function petak(array $baris): array
    {
        $isi = [];
        $pakai = [];
        foreach (array_values($baris) as $b => $sel) {
            $k = 0;
            foreach ($sel as $x) {
                $x = is_array($x) ? $x : ['t' => $x];
                while (isset($pakai[$b][$k])) {
                    $k++;
                }
                [$r, $c] = [$x['r'] ?? 1, $x['c'] ?? 1];
                for ($i = 0; $i < $r; $i++) {
                    for ($j = 0; $j < $c; $j++) {
                        $pakai[$b + $i][$k + $j] = true;
                    }
                }
                $isi[] = ['b' => $b, 'k' => $k, 'r' => $r, 'c' => $c, 'sel' => $x];
                $k += $c;
            }
        }

        return [$isi, count($baris)];
    }
}
