@include('dashboard.panel-css')
@php
    $jdBaris = array_map(fn (array $b) => $b + [
        'judul' => $b['awal']->pelajaran?->nama ?? ($b['awal']->keterangan ?: 'Jadwal kelas'),
        'sub' => [
            implode(' · ', array_filter([
                $b['awal']->jam_ke ? 'JP ' . $b['awal']->jam_ke . ($b['akhir'] !== $b['awal'] ? '–' . $b['akhir']->jam_ke : '') : null,
                $b['awal']->guru?->nama,
            ])),
            $b['awal']->id_pelajaran ? $b['awal']->keterangan : null,
        ],
    ], \App\Support\JadwalGabung::baris($jadwals));
    $jdMapel = $jadwals->pluck('id_pelajaran')->filter()->unique()->count();
@endphp
<section class="rk-pn h-full" aria-label="Jadwal Hari Ini">
    <div class="rk-head">
        <div class="min-w-0"><h3 class="rk-judul">Jadwal Hari Ini</h3>@if($jdMapel)<div class="rk-semester">{{ $jdMapel }} mata pelajaran</div>@endif</div>
        <span class="rk-chip">{{ \App\Models\Jadwal::HARI[$hariIni] ?? 'Minggu' }}</span>
    </div>
    @if($jadwals->isEmpty())
    <div class="rk-kosong"><i data-lucide="coffee" class="w-7 h-7 opacity-50" aria-hidden="true"></i>Tidak ada jadwal pelajaran hari ini.</div>
    @else
    @include('dashboard.daftar-jadwal')
    @endif
</section>
