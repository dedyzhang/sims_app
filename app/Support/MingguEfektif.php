<?php

namespace App\Support;

use App\Models\KalenderPendidikan;
use App\Models\Semester;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Hitung minggu efektif satu tahun pelajaran dari kalender pendidikan.
 * Satu minggu = Senin-Jumat, masuk ke bulan tempat hari Rabunya (= bulan dengan hari terbanyak).
 */
final class MingguEfektif
{
    /** Minimal hari belajar supaya satu minggu dihitung efektif. */
    public const MIN_HARI = 3;

    public static function tahunValid(?string $tahun): bool
    {
        return (bool) preg_match('/^(\d{4})\/(\d{4})$/', (string) $tahun, $m) && (int) $m[2] === (int) $m[1] + 1;
    }

    public static function tahunAktif(): string
    {
        $tahun = Semester::aktif()?->tahun;
        if (self::tahunValid($tahun)) {
            return $tahun;
        }
        $y = now()->month >= 7 ? now()->year : now()->year - 1;

        return $y.'/'.($y + 1);
    }

    /**
     * @param  Collection<int, KalenderPendidikan>|null  $kegiatan  default: semua kegiatan tahun itu
     * @return list<array{senin: CarbonImmutable, bulan: int, ke: int, semester: int, hari: int, efektif: bool, keterangan: string}>
     */
    public static function daftar(string $tahun, int $tingkat, ?Collection $kegiatan = null): array
    {
        $y = (int) substr($tahun, 0, 4);
        $off = self::hariTidakEfektif($tahun, $tingkat, $kegiatan);

        // Rabu pertama Juli s.d. Rabu terakhir Juni.
        $rabu = CarbonImmutable::create($y, 7, 1);
        while ($rabu->dayOfWeekIso !== 3) {
            $rabu = $rabu->addDay();
        }
        $akhir = CarbonImmutable::create($y + 1, 6, 30);

        $out = [];
        $ke = [];
        for (; $rabu <= $akhir; $rabu = $rabu->addWeek()) {
            $senin = $rabu->subDays(2);
            $nama = [];
            for ($i = 0; $i < 5; $i++) {
                if ($n = $off[$senin->addDays($i)->toDateString()] ?? null) {
                    $nama[$n] = ($nama[$n] ?? 0) + 1;
                }
            }
            arsort($nama);
            $hari = 5 - array_sum($nama);
            $bulan = $rabu->month;
            $ke[$bulan] = ($ke[$bulan] ?? 0) + 1;
            $out[] = [
                'senin' => $senin,
                'bulan' => $bulan,
                'ke' => $ke[$bulan],
                'semester' => $bulan >= 7 ? 1 : 2,
                'hari' => $hari,
                'efektif' => $hari >= self::MIN_HARI,
                'keterangan' => (string) array_key_first($nama),
            ];
        }

        return $out;
    }

    /** Ringkasan per bulan, urut Juli-Juni. @return list<array{bulan:int,semester:int,kalender:int,efektif:int,tidak:int}> */
    public static function perBulan(array $daftar): array
    {
        $out = [];
        foreach ($daftar as $m) {
            $out[$m['bulan']] ??= ['bulan' => $m['bulan'], 'semester' => $m['semester'], 'kalender' => 0, 'efektif' => 0, 'tidak' => 0];
            $out[$m['bulan']]['kalender']++;
            $out[$m['bulan']][$m['efektif'] ? 'efektif' : 'tidak']++;
        }

        return array_values($out);
    }

    /** Tanggal (Y-m-d) => nama kegiatan yang membuatnya tidak efektif. @return array<string, string> */
    public static function hariTidakEfektif(string $tahun, int $tingkat, ?Collection $kegiatan = null): array
    {
        $kegiatan ??= KalenderPendidikan::where('tahun', $tahun)->orderBy('mulai')->get();
        $off = [];
        foreach ($kegiatan as $k) {
            if ($k->efektif || ! $k->berlakuUntuk($tingkat)) {
                continue;
            }
            for ($d = $k->mulai->toImmutable(); $d <= $k->selesai; $d = $d->addDay()) {
                $off[$d->toDateString()] ??= $k->nama;
            }
        }

        return $off;
    }
}
