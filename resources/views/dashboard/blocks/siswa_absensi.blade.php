{{-- Kalender kehadiran siswa bulan berjalan (tanpa query; data dari DashboardController::buildSiswaWidget). --}}
@include('dashboard.panel-css')
@php
    $saWarna = ['hadir' => 'kh-tepat', 'izin' => 'kh-izin-siswa', 'sakit' => 'kh-sakit', 'alpa' => 'kh-alpa'];
    $saHari = array_map(function (array $d) use ($saWarna) {
        $tanggal = $d['tanggal']->copy()->locale('id');
        $status = \App\Models\Absensi::STATUS[$d['status']] ?? match (true) {
            $d['isFuture'] => 'Tanggal mendatang',
            $d['isWeekend'] => 'Akhir pekan, belum ada catatan',
            default => 'Belum ada catatan',
        };

        return [
            'tanggal' => $tanggal, 'warna' => $saWarna[$d['status']] ?? null, 'jam' => null,
            'teks' => $tanggal->isoFormat('dddd, D MMMM Y') . ': ' . $status,
            'redup' => ! $d['status'] && $d['isWeekend'],
        ];
    }, $kalenderBulan);
    $saTotal = array_sum($rekapAbsensi);
@endphp
<section class="rk-pn h-full" aria-label="Kehadiran bulan ini">
    <div class="rk-head"><div class="min-w-0">
        <h3 class="rk-judul">Kehadiran {{ now()->locale('id')->isoFormat('MMMM') }}</h3>
        <div class="rk-semester">@if($saTotal)<b>{{ $rekapAbsensi['hadir'] }}</b> dari {{ $saTotal }} hari hadir @else Belum ada data absensi bulan ini @endif</div>
    </div></div>
    @include('dashboard.kalender-hadir', [
        'khHari' => $saHari, 'khOffset' => $offsetAwal, 'khPetunjuk' => 'Pilih tanggal untuk melihat status absensi.',
        'khLegenda' => [['Hadir', 'kh-tepat', $rekapAbsensi['hadir']], ['Izin', 'kh-izin-siswa', $rekapAbsensi['izin']], ['Sakit', 'kh-sakit', $rekapAbsensi['sakit']], ['Alpa', 'kh-alpa', $rekapAbsensi['alpa']]],
    ])
</section>
