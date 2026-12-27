@extends('layouts.app')
@section('title', 'Berkas Perangkat Guru')
@include('perangkat-online.gaya')

@php
    // Guru => teks pencarian tiap barisnya, urutannya sama dengan yang ditampilkan.
    $teks = $daftar->mapWithKeys(fn ($g) => [$g['id'] => $g['isi']->isEmpty() ? [mb_strtolower($g['nama'])]
        : $g['isi']->map(fn ($b) => mb_strtolower($g['nama'].' '.$b['mapel'].' kelas '.$b['kelas'].' '.$b['tingkat']))->all()]);
    $total = $daftar->sum(fn ($g) => $g['isi']->count());
    $sah = $daftar->sum('sah');
    $status = ['diajukan' => 'Menunggu diperiksa', 'revisi' => 'Dikembalikan untuk diperbaiki', 'belum' => 'Belum diajukan'];
@endphp

@push('styles')
<style>
.bpg-guru { display:grid; grid-template-columns:minmax(0,1fr) auto 1.25rem; gap:6px 14px; align-items:center; width:100%; padding:14px 0; text-align:left; }
.bpg-guru .sp-bar { grid-column:1 / 3; }
.bpg-persen { font-weight:700; font-variant-numeric:tabular-nums; }
@media (min-width:768px) {
    .bpg-guru { grid-template-columns:minmax(0,1fr) 10rem 3.25rem 1.25rem; }
    .bpg-guru .sp-bar { grid-column:2; grid-row:1; }
    .bpg-persen { text-align:right; }
}
</style>
@endpush

@section('content')
<div class="space-y-5" x-data="{ cari:'', buka:@js([(string) request()->query('guru')]), teks:@js($teks), kata(){ return this.cari.trim().toLowerCase(); }, cocok(g, i){ return this.teks[g][i].includes(this.kata()); }, ada(g){ return this.teks[g].some((x, i) => this.cocok(g, i)); }, terbuka(g){ return this.kata() !== '' || this.buka.includes(g); }, alih(g){ this.buka = this.buka.includes(g) ? this.buka.filter(x => x !== g) : [...this.buka, g]; } }">
    <div class="flex items-start justify-between gap-3 flex-wrap">
        <div class="min-w-0">
            <h1 class="page-title">Berkas Perangkat Guru</h1>
            <p class="text-sm text-slate-500 dark:text-slate-400 mt-0.5">{{ $berjalan ? "Kesiapan perangkat ajar tiap guru, tahun pelajaran $tahun. Persentase dihitung dari yang sudah disahkan." : "Perangkat ajar yang disahkan di tahun pelajaran $tahun." }}</p>
        </div>
        @if($daftarTahun->count() > 1)
        <div class="flex gap-1.5 flex-wrap" role="group" aria-label="Tahun pelajaran">
            @foreach($daftarTahun as $t)<a href="{{ route('perangkat.index', ['tahun' => $t]) }}" @if($t === $tahun) aria-current="true" @endif class="sp-btn {{ $t === $tahun ? 'sp-on' : '' }}">{{ $t }}</a>@endforeach
        </div>
        @endif
    </div>
    @include('perangkat.pilihan', ['aktif' => 'disahkan'])

    <section class="card px-5 pt-5 pb-1">
        @if($daftar->isEmpty())
        <p class="text-sm text-slate-500 dark:text-slate-400 pb-6">{{ $berjalan ? 'Belum ada data guru.' : 'Belum ada perangkat ajar yang disahkan di tahun pelajaran ini.' }}</p>
        @else
        <div class="flex items-center justify-between gap-3 flex-wrap pb-3 border-b sp-garis">
            <p class="text-sm font-semibold text-slate-700 dark:text-slate-200">{{ $daftar->count() }} guru, {{ $berjalan ? "$sah dari $total" : $sah }} perangkat disahkan</p>
            <input type="search" x-model="cari" class="form-input w-full sm:w-64" placeholder="Cari guru, mapel, atau kelas" aria-label="Cari guru, mapel, atau kelas">
        </div>
        @foreach($daftar as $g)
        <div class="border-b sp-garis last:border-0" x-show="ada('{{ $g['id'] }}')">
            @if($g['isi']->isEmpty())
            <div class="py-3.5">
                <h2 class="font-bold text-slate-800 dark:text-slate-100 break-words">{{ $g['nama'] }}</h2>
                <p class="text-sm text-slate-500 dark:text-slate-400 mt-0.5">Belum ada mapel yang diajar</p>
            </div>
            @else
            <h2>
                <button type="button" class="sp-ah bpg-guru" aria-controls="bpg-{{ $g['id'] }}" :aria-expanded="terbuka('{{ $g['id'] }}')" @click="alih('{{ $g['id'] }}')">
                    <span class="min-w-0">
                        <span class="block font-bold text-slate-800 dark:text-slate-100 break-words">{{ $g['nama'] }}</span>
                        <span class="block text-sm text-slate-500 dark:text-slate-400 mt-0.5">{{ $berjalan ? $g['sah'].' dari '.$g['isi']->count() : $g['sah'] }} perangkat disahkan</span>
                    </span>
                    @if($berjalan)
                    <span class="bpg-persen text-slate-800 dark:text-slate-100">{{ $g['persen'] }}%</span>
                    <span class="sp-bar" aria-hidden="true"><i style="width:{{ $g['persen'] }}%"></i></span>
                    @else<span></span>@endif
                    <svg class="w-5 h-5 text-slate-400 transition-transform" style="grid-column:-2;grid-row:1" :class="terbuka('{{ $g['id'] }}') ? 'rotate-180' : ''" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>
                </button>
            </h2>
            <div id="bpg-{{ $g['id'] }}" x-show="terbuka('{{ $g['id'] }}')" x-cloak class="pb-4 space-y-4 sm:pl-4">
                @foreach($g['isi']->groupBy('pelajaran', true) as $isi)
                <div x-show="@js($isi->keys()).some(i => cocok('{{ $g['id'] }}', i))">
                    <h3 class="text-sm font-bold text-slate-700 dark:text-slate-200">{{ $isi->first()['mapel'] }}</h3>
                    @foreach($isi as $i => $b)
                    <div class="flex items-start justify-between gap-4 py-2.5" x-show="cocok('{{ $g['id'] }}', {{ $i }})">
                        <div class="min-w-0 text-sm">
                            <p class="font-semibold text-slate-700 dark:text-slate-200">Kelas {{ $b['kelas'] }}</p>
                            <p class="text-slate-500 dark:text-slate-400">{{ $b['uuid'] ? 'Disahkan '.$b['tanggal']?->locale('id')->isoFormat('D MMM Y') : $status[$b['status']] }}</p>
                            @foreach($b['kisi'] as $k)
                            <a href="{{ route('susun.edit', ['perangkat' => $b['uuid'], 'bagian' => 'kisi', 'k' => $k->uuid, 'dari' => 'berkas']) }}" class="block py-1 underline text-slate-700 dark:text-slate-200 break-words">Kisi-kisi {{ $k->jenis_penilaian }}, semester {{ $k->semester === 1 ? 'ganjil' : 'genap' }}</a>
                            @endforeach
                        </div>
                        @if($b['uuid'])<a href="{{ route('susun.edit', ['perangkat' => $b['uuid'], 'dari' => 'berkas']) }}" class="sp-btn flex-shrink-0" aria-label="Lihat {{ $b['mapel'] }} kelas {{ $b['kelas'] }}, {{ $g['nama'] }}">Lihat</a>@endif
                    </div>
                    @endforeach
                </div>
                @endforeach
            </div>
            @endif
        </div>
        @endforeach
        <p class="text-sm text-slate-500 dark:text-slate-400 py-8" x-show="!Object.keys(teks).some(g => ada(g))" x-cloak>Tidak ada yang cocok dengan pencarian.</p>
        @endif
    </section>
</div>
@endsection
