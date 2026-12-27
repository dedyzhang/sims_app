<?php

namespace App\Support;

use App\Models\Ngajar;
use App\Models\PerangkatMateri;
use App\Models\PerangkatOnline;
use App\Models\PerangkatTp;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Semua yang "dibuat otomatis" dari isian guru: kode TP, jam efektif, Prota, Prosem,
 * rentang KKTP, dan daftar yang masih kurang. Tidak menulis apa pun ke database.
 */
final class PerangkatHitung
{
    public const TINGKAT_KKTP = ['Perlu bimbingan', 'Cukup', 'Baik', 'Sangat baik'];

    /** @var array<int, list<array>> */
    private array $minggu;

    /** @var array<string, string>|null */
    private ?array $kode = null;

    /** @var array<int, array> */
    private array $semester = [];

    public function __construct(private PerangkatOnline $p)
    {
        $p->loadMissing('materi.tp');
        $p->loadMissing(PerangkatOnline::muatKisi());
        // Perangkat yang sudah disahkan tidak ikut berubah bila kalendernya diubah belakangan.
        $arsip = $p->status === 'disahkan' ? ($p->arsip['minggu'] ?? null) : null;
        $semua = $arsip ? array_map(fn ($m) => ['senin' => CarbonImmutable::parse($m['senin'])] + $m, $arsip) : MingguEfektif::daftar($p->tahun, $p->tingkat);
        foreach ([1, 2] as $s) {
            $this->minggu[$s] = array_values(array_filter($semua, fn ($m) => $m['semester'] === $s));
        }
    }

    /** Hitung lagi setelah isian Prosem berubah, tanpa membaca ulang kalender. */
    public function ulang(): self
    {
        $h = clone $this;
        $h->semester = [];

        return $h;
    }

    /** @return Collection<int, PerangkatMateri> */
    public function materi(int $s): Collection
    {
        return $this->p->materi->where('semester', $s)->values();
    }

    /** @return Collection<int, PerangkatTp> urut semester, materi, tujuan */
    public function tp(?int $s = null): Collection
    {
        return $this->p->materi->when($s, fn ($c) => $c->where('semester', $s))->flatMap->tp->values();
    }

    /** Yang dibekukan saat disahkan. @return array{minggu: list<array>, kkm: int} */
    public function arsip(): array
    {
        return [
            'minggu' => array_map(fn ($m) => ['senin' => $m['senin']->toDateString()] + $m, [...$this->minggu[1], ...$this->minggu[2]]),
            'kkm' => self::kkm($this->p),
        ];
    }

    public function minggu(int $s): array
    {
        return $this->minggu[$s];
    }

    /** uuid TP => kode, mis. MB.7.1 (nomor berlanjut per elemen sepanjang tahun). @return array<string, string> */
    public function kode(): array
    {
        if ($this->kode !== null) {
            return $this->kode;
        }
        $awalan = self::awalanElemen([...$this->p->namaElemen(), ...$this->tp()->pluck('elemen')->filter()->all()], $this->p->kodeElemen());
        $no = [];
        $out = [];
        foreach ($this->tp() as $t) {
            $a = $awalan[$t->elemen ?? ''] ?? 'TP';
            $no[$a] = ($no[$a] ?? 0) + 1;
            $out[$t->uuid] = "{$a}.{$this->p->tingkat}.{$no[$a]}";
        }

        return $this->kode = $out;
    }

    /**
     * Singkatan unik per elemen: "Membaca dan Memirsa" => MM, "Bilangan" => BI.
     * `$khusus` = singkatan pilihan guru; yang otomatis menghindarinya.
     *
     * @param  array<string, string>  $khusus
     * @return array<string, string>
     */
    public static function awalanElemen(array $elemen, array $khusus = []): array
    {
        $out = $khusus;
        foreach (array_unique($elemen) as $nama) {
            if (isset($khusus[$nama])) {
                continue;
            }
            $bersih = trim((string) preg_replace('/[^A-Za-z ]+/u', ' ', Str::ascii((string) preg_replace('/\(.*?\)|（.*?）/u', ' ', (string) $nama))));
            $kata = array_values(array_filter(preg_split('/\s+/', $bersih) ?: [], fn ($k) => $k !== '' && ! in_array(strtolower($k), ['dan', 'and', 'of', 'the', 'di', 'pada', 'serta'], true)));
            $huruf = strtoupper(implode('', $kata)) ?: 'TP';
            $calon = count($kata) > 1 ? [strtoupper(implode('', array_map(fn ($k) => $k[0], array_slice($kata, 0, 3))))] : [];
            for ($i = 1; $i < strlen($huruf); $i++) {
                $calon[] = $huruf[0].$huruf[$i];
            }
            $calon[] = $huruf;
            $a = null;
            foreach ($calon as $c) {
                if (! in_array($c, $out, true)) {
                    $a = $c;
                    break;
                }
            }
            for ($n = 2; $a === null; $n++) {
                $a = in_array($calon[0].$n, $out, true) ? null : $calon[0].$n;
            }
            $out[$nama] = $a;
        }

        return $out;
    }

    /**
     * Hasil satu semester. `baris` = isi Prosem: per materi tujuannya lalu penilaian sumatif, terakhir cadangan.
     *
     * @return array{minggu:list<array>,efektif:int,kapasitas:int,sumatif:int,terpakai:int,cadangan:int,baris:list<array>,total:list<int>,lebih:list<bool>,cocok:bool,diubah:bool}
     */
    public function semester(int $s): array
    {
        if (isset($this->semester[$s])) {
            return $this->semester[$s];
        }
        $w = $this->minggu[$s];
        $jpm = $this->p->jp_per_minggu;
        $efektif = count(array_filter($w, fn ($m) => $m['efektif']));
        $kapasitas = $efektif * $jpm;
        $kode = $this->kode();

        $baris = [];
        $antre = []; // [kunci baris, JP] sesuai urutan mengajar
        $sumatif = 0;
        foreach ($this->materi($s) as $m) {
            if ($m->tp->isEmpty()) {
                continue;
            }
            foreach ($m->tp as $t) {
                $baris["t{$t->uuid}"] = ['nama' => (string) $t->tujuan, 'kode' => $kode[$t->uuid], 'materi' => $m->uuid, 'jp' => $t->jp, 'jenis' => 'tujuan'];
                $antre[] = ["t{$t->uuid}", $t->jp];
            }
            if ($jp = $this->p->sumatif($m->uuid)) {
                $baris["s{$m->uuid}"] = ['nama' => 'Penilaian sumatif', 'kode' => '', 'materi' => $m->uuid, 'jp' => $jp, 'jenis' => 'penilaian'];
                $antre[] = ["s{$m->uuid}", $jp];
                $sumatif += $jp;
            }
        }
        $terpakai = array_sum(array_column($baris, 'jp'));
        $cadangan = max(0, $kapasitas - $terpakai);
        if ($cadangan > 0) {
            $baris["c$s"] = ['nama' => 'Cadangan', 'kode' => '', 'materi' => '', 'jp' => $cadangan, 'jenis' => 'cadangan'];
            $antre[] = ["c$s", $cadangan];
        }

        $sisa = array_map(fn ($m) => $m['efektif'] ? $jpm : 0, $w);
        $isi = array_map(fn () => array_fill(0, count($w), 0), $baris);
        $i = 0;
        foreach ($antre as [$k, $jp]) {
            while ($jp > 0 && $i < count($w)) {
                $ambil = min($jp, $sisa[$i]);
                $isi[$k][$i] += $ambil;
                $sisa[$i] -= $ambil;
                $jp -= $ambil;
                if ($sisa[$i] === 0) {
                    $i++;
                }
            }
        }

        $diubah = false;
        foreach ($w as $j => $m) {
            if (! $m['efektif']) {
                continue;
            }
            foreach (array_keys($baris) as $k) {
                $u = $this->p->prosem["$k|".$m['senin']->toDateString()] ?? null;
                if ($u !== null) {
                    $isi[$k][$j] = (int) $u;
                    $diubah = true;
                }
            }
        }

        $total = [];
        foreach (array_keys($w) as $j) {
            $total[$j] = array_sum(array_column($isi, $j));
        }
        $cocok = true;
        foreach ($baris as $k => $b) {
            $jumlah = array_sum($isi[$k]);
            $baris[$k] = $b + ['kunci' => $k, 'minggu' => $isi[$k], 'jumlah' => $jumlah, 'pas' => $jumlah === $b['jp']];
            $cocok = $cocok && $jumlah === $b['jp'];
        }
        $lebih = array_map(fn ($t) => $t > $jpm, $total);

        return $this->semester[$s] = [
            'minggu' => $w,
            'efektif' => $efektif,
            'kapasitas' => $kapasitas,
            'sumatif' => $sumatif,
            'terpakai' => $terpakai,
            'cadangan' => $cadangan,
            'baris' => array_values($baris),
            'total' => $total,
            'lebih' => $lebih,
            'cocok' => $cocok && ! in_array(true, $lebih, true),
            'diubah' => $diubah,
        ];
    }

    /** Yang masih kurang per langkah; string kosong = selesai. @return array{tujuan:string,kriteria:string,kisi:string,semester:string} */
    public function kurang(): array
    {
        $tp = $this->tp();
        $kosong = $tp->filter(fn ($t) => trim((string) $t->tujuan) === '' || ! $t->elemen || $t->jp < 1)->count()
            + $this->p->materi->filter(fn ($m) => trim((string) $m->nama) === '')->count();
        $belum = array_values(array_filter([1, 2], fn ($s) => $this->tp($s)->isEmpty()));
        $lebih = array_values(array_filter([1, 2], fn ($s) => $this->semester($s)['terpakai'] > $this->semester($s)['kapasitas']));
        $nama = fn ($s) => $s === 1 ? 'ganjil' : 'genap';

        $tujuan = match (true) {
            count($belum) === 2 => 'Belum diisi',
            $this->p->namaElemen() === [] => 'Elemen belum diisi',
            $lebih !== [] => 'JP semester '.$nama($lebih[0]).' berlebih',
            $kosong > 0 => "$kosong isian belum lengkap",
            count($belum) === 1 => 'Semester '.$nama($belum[0]).' belum diisi',
            default => '',
        };
        $n = $tp->reject->kriteriaLengkap()->count();
        // Yang sudah diajukan atau disahkan pasti lengkap; hitungannya tidak ikut bila tujuannya dihapus belakangan.
        $kisi = $this->p->kisi->filter->bisaDiubah();
        $soal = (int) $kisi->sum('soal_count');
        $belumKisi = (int) $kisi->sum('belum_count');

        return [
            'tujuan' => $tujuan,
            'kriteria' => $tp->isEmpty() ? 'Isi tujuan dulu' : ($n ? "$n dari {$tp->count()} belum diisi" : ''),
            'kisi' => match (true) {
                $this->p->kisi->isEmpty() => 'Belum dibuat',
                ($n = $kisi->where('status', 'revisi')->count()) > 0 => "$n perlu diperbaiki",
                $kisi->contains(fn ($k) => $k->soal_count === 0) => 'Ada yang belum berisi soal',
                $belumKisi > 0 => "$belumKisi dari $soal soal belum lengkap",
                $this->p->status === 'disahkan' && $kisi->isNotEmpty() => "{$kisi->count()} belum diajukan",
                default => '',
            },
            'semester' => $lebih === [] && ! ($this->semester(1)['cocok'] && $this->semester(2)['cocok']) ? 'Ada yang belum pas' : '',
        ];
    }

    /** Kelengkapan 0-100 untuk daftar: tujuan dan kriteria dihitung sama berat. */
    public function persen(): int
    {
        $tp = $this->tp();
        if ($tp->isEmpty()) {
            return 0;
        }
        $isi = $tp->filter(fn ($t) => trim((string) $t->tujuan) !== '' && $t->elemen && $t->jp > 0)->count();
        $k = $tp->filter->kriteriaLengkap()->count();
        $setengah = $this->tp(1)->isEmpty() || $this->tp(2)->isEmpty() ? 2 : 1;
        $persen = (int) floor(($isi + $k) / $tp->count() / $setengah * 100 / 2 + 1e-9);
        $kurang = $this->kurang();
        unset($kurang['kisi']); // diajukan terpisah

        return $persen === 100 && array_filter($kurang) ? 99 : $persen;
    }

    /** KKTP di Buku Guru untuk mapel + tingkat ini. */
    public static function kkm(PerangkatOnline $p): int
    {
        if ($p->status === 'disahkan' && isset($p->arsip['kkm'])) {
            return (int) $p->arsip['kkm'];
        }
        $ngajar = Ngajar::where('id_guru', $p->id_guru)->where('id_pelajaran', $p->id_pelajaran)
            ->whereHas('kelas', fn ($q) => $q->where('tingkat', $p->tingkat))->first();

        return $ngajar?->setRelation('pelajaran', $p->pelajaran)->kktp ?? (int) ($p->pelajaran?->kkm ?? 75);
    }

    /** Rentang nilai 4 tingkat KKTP. @return list<string> */
    public static function rentang(int $kkm): array
    {
        $k = max(1, min(97, $kkm));
        $i = intdiv(100 - $k, 3);

        return ['0–'.($k - 1), $k.'–'.($k + $i - 1), ($k + $i).'–'.($k + 2 * $i - 1), ($k + 2 * $i).'–100'];
    }
}
