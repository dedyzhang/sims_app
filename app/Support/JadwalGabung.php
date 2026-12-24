<?php

namespace App\Support;

/** Gabungkan jam pelajaran beruntun (kelas, mapel, dan guru sama, tanpa jeda) menjadi satu baris jadwal. */
class JadwalGabung
{
    /**
     * @param  iterable<\App\Models\Jadwal>  $jadwals  Sudah urut jam_mulai.
     * @return list<array{awal: \App\Models\Jadwal, akhir: \App\Models\Jadwal}>
     */
    public static function baris(iterable $jadwals): array
    {
        $baris = [];
        foreach ($jadwals as $j) {
            $key = array_key_last($baris);
            $t = $key === null ? null : $baris[$key]['akhir'];
            $lanjut = $t && $j->id_pelajaran && $j->id_pelajaran === $t->id_pelajaran
                && $j->id_guru === $t->id_guru && $j->id_kelas === $t->id_kelas
                && $j->jam_mulai && $j->jam_mulai === $t->jam_selesai
                && $j->jam_ke && $t->jam_ke && (int) $j->jam_ke === (int) $t->jam_ke + 1
                && ! $j->keterangan && ! $t->keterangan;
            if ($lanjut) {
                $baris[$key]['akhir'] = $j;
            } else {
                $baris[] = ['awal' => $j, 'akhir' => $j];
            }
        }

        return $baris;
    }
}
