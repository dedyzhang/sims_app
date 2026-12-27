@extends('layouts.app')
@section('title', 'Mulai Perangkat Ajar')
@include('perangkat-online.gaya')

@php
    $pilihan = array_values(array_filter([
        $lalu ? ['lalu', 'Salin dari tahun '.$lalu->tahun, $jumlahLalu.' tujuan beserta kriterianya disalin. Anda tinggal mengubah yang berbeda.', 'Salin'] : null,
        $bukuGuru ? ['buku', 'Ambil dari Buku Guru', collect($bukuGuru)->sum(fn ($m) => count($m['tujuan'])).' tujuan dari '.count($bukuGuru).' materi yang sudah Anda tulis diambil. Tinggal lengkapi elemen dan jam pelajarannya.', 'Ambil'] : null,
        $ai ? ['ai', 'Dibantu AI', 'Tulis nama materinya saja. AI membuat usulan tujuan dan kriteria, lalu Anda periksa.', 'Pakai AI'] : null,
        ['kosong', 'Isi sendiri', 'Mulai dari halaman kosong, satu materi demi satu materi.', 'Isi sendiri'],
    ]));
    $tanya = $cpResmi && ! $cpResmi['terpilih'];
@endphp

@section('content')
<div class="space-y-5">
    <div class="flex items-start justify-between gap-3 flex-wrap">
        <div>
            <h1 class="page-title">{{ $mapel->nama }}, kelas {{ \App\Models\PerangkatOnline::ROMAWI[$tingkat] ?? $tingkat }}</h1>
            <p class="text-sm text-slate-500 dark:text-slate-400 mt-0.5">Untuk {{ $kelas }}, tahun {{ $tahun }}. Pilih cara mulai yang paling mudah.</p>
        </div>
        <a href="{{ route('susun.index') }}" class="sp-btn">Kembali</a>
    </div>
    <section class="card px-5" x-data="{ kirim: false, pilihan: @js(old('pilihan', '')), kurang: @js($errors->has('pilihan')) }">
        @if($tanya)
        <div class="py-5 border-b sp-garis" role="group" aria-labelledby="spPilihan">
            <p class="font-bold text-slate-800 dark:text-slate-100" id="spPilihan">Pilih {{ $cpResmi['label'] }} yang Anda ajarkan</p>
            <p class="text-sm text-slate-600 dark:text-slate-300 mt-0.5">Elemen dan capaian pembelajarannya langsung terisi dari dokumen resmi.</p>
            <div class="flex gap-1.5 flex-wrap mt-3">
                @foreach($cpResmi['opsi'] as $k => $o)
                <button type="button" class="sp-btn" :class="pilihan === '{{ $k }}' ? 'sp-on' : ''" :aria-pressed="pilihan === '{{ $k }}'" @click="pilihan = '{{ $k }}'; kurang = false">{{ $o['nama'] }}</button>
                @endforeach
            </div>
            <p class="sp-info sp-buruk mt-3" x-show="kurang" x-cloak role="alert">Pilih dulu {{ $cpResmi['label'] }}, lalu pilih cara mulainya.</p>
        </div>
        @elseif(! $cpResmi)
        <p class="sp-info mt-5">Mapel ini tidak ada di daftar capaian pembelajaran resmi Fase {{ \App\Support\StandardCurriculumCp::fase($tingkat) }}. Elemennya Anda isi sendiri setelah mulai, di halaman Identitas dan CP.</p>
        @endif
        @foreach($pilihan as $i => [$cara, $judul, $ket, $tombol])
        <form method="POST" action="{{ route('susun.store') }}" @submit="{{ $tanya && $cara !== 'lalu' ? 'if (! pilihan) { $event.preventDefault(); kurang = true; return }' : '' }} kirim = true" class="flex items-center justify-between gap-4 flex-wrap sm:flex-nowrap py-5 border-b sp-garis last:border-0">
            @csrf
            <input type="hidden" name="id_pelajaran" value="{{ $mapel->uuid }}">
            <input type="hidden" name="tingkat" value="{{ $tingkat }}">
            <input type="hidden" name="cara" value="{{ $cara }}">
            @if($tanya)<input type="hidden" name="pilihan" :value="pilihan">@endif
            <div class="min-w-0">
                <p class="font-bold text-slate-800 dark:text-slate-100">{{ $judul }}</p>
                <p class="text-sm text-slate-600 dark:text-slate-300 mt-0.5">{{ $ket }}</p>
            </div>
            <button type="submit" :disabled="kirim" class="{{ $i === 0 ? 'btn-primary sp-utama px-5 rounded-xl text-sm font-bold whitespace-nowrap disabled:opacity-60' : 'sp-btn' }}">{{ $tombol }}</button>
        </form>
        @endforeach
    </section>
</div>
@endsection
