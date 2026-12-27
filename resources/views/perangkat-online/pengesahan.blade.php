@extends('layouts.app')
@section('title', 'Pengesahan Perangkat')
@include('perangkat-online.gaya')

@php
    $apa = $jenis === 'kisi' ? 'kisi-kisi' : 'perangkat';
    $kosong = [
        'diajukan' => "Tidak ada $apa yang menunggu diperiksa.",
        'revisi' => "Tidak ada $apa yang sedang diperbaiki guru.",
        'disahkan' => "Belum ada $apa yang disahkan.",
        'belum' => $tahun === $daftarTahun->first() ? 'Semua guru sudah mengajukan.' : 'Daftar ini hanya ada untuk tahun pelajaran yang sedang berjalan.',
    ];
@endphp

@section('content')
<div class="space-y-5" x-data="{ tab:@js($kelompok), cari:'', teks:@js($baris->map(fn ($b) => ['s' => $b['status'], 't' => mb_strtolower($b['guru'].' '.$b['mapel'].' '.$b['kelas'].' '.$b['ket'])])), cocok(i){ return this.teks[i].s === this.tab && this.teks[i].t.includes(this.cari.trim().toLowerCase()); }, ada(){ return this.teks.some((x, i) => this.cocok(i)); } }">
    <div class="flex items-start justify-between gap-3 flex-wrap">
        <div class="min-w-0">
            <h1 class="page-title">Pengesahan Perangkat</h1>
            <p class="text-sm text-slate-500 dark:text-slate-400 mt-0.5">Tahun pelajaran {{ $tahun }}. {{ $mengesahkan ? 'Buka yang diajukan guru, periksa isinya, lalu sahkan atau kembalikan.' : 'Anda bisa melihat yang sudah diajukan. Pengesahan dilakukan Kurikulum, kecuali untuk perangkat dan kisi-kisi milik Kurikulum sendiri.' }}</p>
        </div>
        @if($daftarTahun->count() > 1)
        <div class="flex gap-1.5 flex-wrap" role="group" aria-label="Tahun pelajaran">
            @foreach($daftarTahun as $t)<a href="{{ route('pengesahan.index', ['tahun' => $t, 'jenis' => $jenis]) }}" @if($t === $tahun) aria-current="true" @endif class="sp-btn {{ $t === $tahun ? 'sp-on' : '' }}">{{ $t }}</a>@endforeach
        </div>
        @endif
    </div>

    <div class="flex gap-1.5 flex-wrap" role="group" aria-label="Yang diperiksa">
        @foreach(['perangkat' => 'Perangkat ajar', 'kisi' => 'Soal dan kisi-kisi'] as $j => $n)
        <a href="{{ route('pengesahan.index', ['jenis' => $j, 'tahun' => $tahun]) }}" @if($j === $jenis) aria-current="true" @endif class="sp-btn {{ $j === $jenis ? 'sp-on' : '' }}">{{ $n }}@if($menunggu[$j]) <span class="tabular-nums">({{ $menunggu[$j] }} menunggu)</span>@endif</a>
        @endforeach
    </div>

    <section class="card px-5 pt-5 pb-1">
        <div class="flex items-center justify-between gap-3 flex-wrap pb-3 border-b sp-garis">
            <div class="flex gap-1.5 flex-wrap" role="group" aria-label="Kelompok">
                @foreach($judul as $k => $n)
                <button type="button" class="sp-btn" :class="tab === '{{ $k }}' ? 'sp-on' : ''" :aria-pressed="tab === '{{ $k }}'" @click="tab = '{{ $k }}'">{{ $n }} <span class="tabular-nums">{{ $jumlah[$k] ?? 0 }}</span></button>
                @endforeach
            </div>
            <input type="search" x-model="cari" class="form-input w-full sm:w-64" placeholder="Cari guru, mapel, atau kelas" aria-label="Cari guru, mapel, atau kelas">
        </div>
        @foreach($baris as $i => $b)
        <div class="grid grid-cols-[minmax(0,1fr)_auto] md:grid-cols-[minmax(0,1.1fr)_minmax(0,1.3fr)_6rem] gap-x-5 gap-y-1.5 items-center py-4 border-b sp-garis last:border-0" x-show="cocok({{ $i }})" x-cloak>
            <p class="font-bold text-slate-800 dark:text-slate-100 break-words min-w-0">{{ $b['guru'] }}@if($b['milik']) <span class="font-normal text-sm text-slate-500 dark:text-slate-400">(Anda)</span>@endif</p>
            <div class="col-span-2 md:col-span-1 row-start-2 md:row-start-auto min-w-0 text-sm">
                <p class="text-slate-700 dark:text-slate-200 break-words">{{ $b['mapel'] }}@if($b['kelas']) <span class="text-slate-500 dark:text-slate-400">({{ $b['kelas'] }})</span>@endif</p>
                @if($b['ket'])<p class="text-slate-700 dark:text-slate-200 break-words">{{ $b['ket'] }}</p>@endif
                @if($b['tanggal'])<p class="text-slate-500 dark:text-slate-400">{{ $b['tanggal'] }}</p>@endif
                @if($b['catatan'])<p class="text-slate-600 dark:text-slate-300 mt-0.5 break-words">Catatan: {{ $b['catatan'] }}</p>@endif
            </div>
            @if($b['url'])
            <a href="{{ $b['url'] }}" class="{{ $b['bisa'] ? 'btn-primary sp-utama inline-flex items-center px-4 rounded-xl text-sm font-bold' : 'sp-btn' }} justify-self-end" aria-label="{{ $b['bisa'] ? 'Periksa' : 'Lihat' }} {{ $b['mapel'] }}{{ $b['ket'] ? ', '.$b['ket'] : '' }}, {{ $b['guru'] }}">{{ $b['bisa'] ? 'Periksa' : 'Lihat' }}</a>
            @else<span></span>@endif
        </div>
        @endforeach
        <p class="text-sm text-slate-500 dark:text-slate-400 py-8" x-show="!ada()" x-cloak x-text="cari.trim() ? 'Tidak ada yang cocok dengan pencarian.' : @js($kosong)[tab]"></p>
    </section>
</div>
@endsection
