<?php

namespace App\Support;

use App\Models\Guru;
use App\Models\PresensiGuru;
use App\Models\Setting;

/** Kehadiran satu guru/tendik sepanjang bulan berjalan (kalender dashboard). Satu query, termasuk hari ini. */
class KehadiranGuru
{
    /** kode => [label, kelas warna] sesuai urutan legenda. */
    public const KODE = [
        'tepat' => ['Tepat waktu', 'kh-tepat'],
        'telat' => ['Terlambat', 'kh-telat'],
        'izin' => ['Izin', 'kh-izin'],
        'sakit' => ['Sakit', 'kh-sakit'],
        'alpa' => ['Alpa', 'kh-alpa'],
    ];

    /**
     * @return array{hariIni: ?PresensiGuru, batas: string, hari: list<array<string, mixed>>, offset: int,
     *               jumlah: array<string, int>, hadir: int, tercatat: int}
     */
    public static function bulanIni(Guru $guru): array
    {
        $batas = substr((string) Setting::get('waktu_terlambat_guru', Setting::get('waktu_terlambat', '07:30')), 0, 5);
        $awal = now()->startOfMonth();
        // Batas atas eksklusif: aman untuk kolom DATE (MySQL) maupun teks tanggal+jam (SQLite).
        $catatan = PresensiGuru::where('id_guru', $guru->uuid)
            ->where('tanggal', '>=', $awal->toDateString())
            ->where('tanggal', '<', $awal->copy()->addMonth()->toDateString())
            ->get()
            ->keyBy(fn (PresensiGuru $p) => $p->tanggal->toDateString());

        $jumlah = array_fill_keys(array_keys(self::KODE), 0);
        $hari = [];
        for ($i = 0; $i < $awal->daysInMonth; $i++) {
            $tanggal = $awal->copy()->addDays($i)->locale('id');
            $p = $catatan->get($tanggal->toDateString());
            $jam = $p?->jam_masuk ? str_replace(':', '.', substr($p->jam_masuk, 0, 5)) : null;
            $kode = match (true) {
                ! $p => null,
                $p->status === 'hadir' => $p->terlambat($batas) ? 'telat' : 'tepat',
                default => $p->status,
            };
            if ($kode !== null && isset($jumlah[$kode])) {
                $jumlah[$kode]++;
            }
            $keterangan = match (true) {
                $kode === 'telat' => "Terlambat, masuk {$jam}, batas ".str_replace(':', '.', $batas),
                $kode === 'tepat' => $jam ? "Hadir tepat waktu, masuk {$jam}" : 'Hadir',
                $kode !== null => PresensiGuru::STATUS[$kode] ?? ucfirst($kode),
                $tanggal->isFuture() => 'Tanggal mendatang',
                $tanggal->isWeekend() => 'Akhir pekan, belum ada catatan',
                default => 'Belum ada catatan',
            };
            $hari[] = [
                'tanggal' => $tanggal,
                'warna' => self::KODE[$kode][1] ?? null,
                'jam' => $kode === 'telat' ? $jam : null,
                'teks' => $tanggal->isoFormat('dddd, D MMMM Y').': '.$keterangan,
                'redup' => $kode === null && $tanggal->isWeekend(),
            ];
        }

        return [
            'hariIni' => $catatan->get(now()->toDateString()),
            'batas' => $batas,
            'hari' => $hari,
            'offset' => $awal->dayOfWeekIso - 1,
            'jumlah' => $jumlah,
            'hadir' => $jumlah['tepat'] + $jumlah['telat'],
            'tercatat' => array_sum($jumlah),
        ];
    }
}
