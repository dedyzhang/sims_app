@extends('layouts.app')
@section('title', 'Susun Perangkat')
@include('perangkat-online.gaya')

@section('content')
<div class="space-y-5">
    <div>
        <h1 class="page-title">Perangkat Ajar Saya</h1>
        <p class="text-sm text-slate-500 dark:text-slate-400 mt-0.5">Tahun pelajaran {{ $tahun }}. Daftar ini muncul dari mapel dan tingkat yang Anda ajar.</p>
    </div>

    <section class="card px-5">
        @forelse($baris as $b)
            @include('perangkat-online.baris')
        @empty
            <p class="text-sm text-slate-500 dark:text-slate-400 py-8">Belum ada mapel yang Anda ajar tahun ini. Hubungi Kurikulum supaya jadwal mengajar Anda diisi.</p>
        @endforelse
    </section>

    @if($lain->isNotEmpty())
    <section class="card px-5">
        <h2 class="font-bold text-slate-800 dark:text-slate-100 pt-5 pb-1">Perangkat lain</h2>
        <p class="text-sm text-slate-500 dark:text-slate-400 pb-1">Dari tahun sebelumnya, atau mapel yang tidak lagi Anda ajar.</p>
        @foreach($lain as $b)
            @include('perangkat-online.baris')
        @endforeach
    </section>
    @endif
</div>
@endsection
