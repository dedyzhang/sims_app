@extends('sarpras.layouts.app')
@section('title', 'Perbaikan & Teknisi')
@section('sarpras_title', 'Perbaikan & Pemeliharaan')
@section('sarpras_subtitle', 'Pencatatan perbaikan barang rusak, penugasan teknisi, serta jadwal pemeliharaan rutin.')

@section('sarpras_actions')
    @can('sarpras.perbaikan.kelola')
        <a href="{{ route('sarpras.perbaikan.create') }}" class="sarpras-google-btn-primary px-4 py-2 text-sm font-semibold">
            <i data-lucide="wrench" class="w-4 h-4"></i> Buat Order Perbaikan
        </a>
    @endcan
    @can('sarpras.jadwal.kelola')
        <a href="{{ route('sarpras.jadwal.create') }}" class="inline-flex items-center gap-2 bg-slate-900 dark:bg-primary text-white px-4 py-2 rounded-lg text-sm font-semibold">
            <i data-lucide="calendar-plus" class="w-4 h-4"></i> Jadwalkan Pemeliharaan
        </a>
    @endcan
@endsection

@section('sarpras_body')
@php
    $prbStatus = [
        'antri'      => ['Antri',          'bg-slate-100 dark:bg-slate-700 text-slate-600 dark:text-slate-300'],
        'dikerjakan' => ['Sedang Diproses','bg-amber-100 dark:bg-amber-900 text-amber-700 dark:text-amber-300'],
        'selesai'    => ['Selesai',        'bg-emerald-100 dark:bg-emerald-900 text-emerald-700 dark:text-emerald-300'],
        'batal'      => ['Batal',          'bg-rose-100 dark:bg-rose-900 text-rose-700 dark:text-rose-300'],
    ];
@endphp

<div class="grid grid-cols-1 xl:grid-cols-3 gap-4">

    {{-- Log perbaikan / service --}}
    <div class="card p-5 xl:col-span-2">
        <h3 class="flex items-center gap-2 font-bold text-slate-800 dark:text-slate-100 mb-4">
            <span class="grid place-items-center w-8 h-8 rounded-lg bg-amber-100 dark:bg-amber-900/40 text-amber-500"><i data-lucide="wrench" class="w-4 h-4"></i></span>
            Log Perbaikan / Service
        </h3>
        @if(request()->query('status') === 'berjalan')
            <p class="mb-3 text-sm text-slate-500">Hanya order yang berjalan. <a href="{{ route('sarpras.perbaikan.index') }}" class="text-primary hover:underline">Lihat semua</a></p>
        @endif
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead><tr class="text-left text-slate-400 dark:text-slate-500 border-b border-slate-100 dark:border-slate-700">
                    <th class="pb-2 font-semibold">Deskripsi Perbaikan</th><th class="pb-2 font-semibold">Teknisi</th><th class="pb-2 font-semibold">Biaya</th><th class="pb-2 font-semibold">Tanggal</th><th class="pb-2 font-semibold">Status</th><th class="pb-2 font-semibold">Aksi</th>
                </tr></thead>
                <tbody>
                @foreach($perbaikan as $p)
                    @php [$sl, $sc] = $prbStatus[$p->status] ?? [ucfirst($p->status), 'bg-slate-100 text-slate-500']; @endphp
                    <tr class="border-b border-slate-50 dark:border-slate-700/50 align-top">
                        <td class="py-3">
                            <p class="font-semibold text-slate-700 dark:text-slate-200">Aset: {{ $p->aset?->nama ?? '—' }} @if($p->aset)({{ $p->aset->kode }})@endif</p>
                            @if($p->catatan ?? $p->deskripsi)<p class="text-[11px] text-slate-400 italic mt-0.5">Notes: {{ $p->catatan ?? $p->deskripsi }}</p>@endif
                        </td>
                        <td class="py-3">
                            <p class="text-slate-700 dark:text-slate-200">{{ $p->nama_teknisi ?: ($p->teknisi?->nama ?? '—') }}</p>
                        </td>
                        <td class="py-3 text-slate-600 dark:text-slate-300 whitespace-nowrap">{{ $p->biaya_rp }}</td>
                        <td class="py-3 text-slate-600 dark:text-slate-300 whitespace-nowrap">{{ optional($p->tgl_mulai)->format('d/m/Y') ?? '—' }}</td>
                        <td class="py-3"><span class="badge {{ $sc }}">{{ $sl }}</span></td>
                        <td class="py-3">
                            <a href="{{ route('sarpras.perbaikan.show', $p) }}" class="text-blue-600 hover:underline text-xs">Detail</a>
                            @if(in_array($p->status, ['antri', 'dikerjakan'], true))
                                @can('sarpras.perbaikan.kelola')
                                <form method="POST" class="mt-1" action="{{ route('sarpras.perbaikan.selesai', $p) }}"
                                      onsubmit="return confirmAction(this, 'Tandai perbaikan ini sebagai selesai?', 'blue')">
                                    @csrf
                                    <button class="px-3 py-1.5 rounded-lg text-xs font-bold text-white bg-emerald-500 hover:bg-emerald-600">Selesai</button>
                                </form>
                                @endcan
                            @endif
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        
    </div>

    {{-- Jadwal pemeliharaan rutin --}}
    <div class="card p-5" id="jadwal-pemeliharaan">
        <h3 class="flex items-center gap-2 font-bold text-slate-800 dark:text-slate-100 mb-4">
            <span class="grid place-items-center w-8 h-8 rounded-lg bg-emerald-100 dark:bg-emerald-900/40 text-emerald-500"><i data-lucide="calendar-clock" class="w-4 h-4"></i></span>
            Jadwal Pemeliharaan Rutin
        </h3>
        @if($jatuhTempo)
            <p class="mb-3 text-sm text-slate-500">Hanya jadwal jatuh tempo. <a href="{{ route('sarpras.perbaikan.index').'#jadwal-pemeliharaan' }}" class="text-primary hover:underline">Lihat semua</a></p>
        @endif
        @forelse($jadwal as $j)
        <div class="flex items-start justify-between gap-2 py-2.5 border-b border-slate-50 dark:border-slate-700/50 last:border-0">
            <div>
                <p class="font-semibold text-slate-700 dark:text-slate-200">{{ $j->nama }}</p>
                <p class="text-[11px] text-slate-400">{{ $j->aset?->nama ?? 'Umum' }} · tiap {{ $j->interval_hari }} hari</p>
            </div>
            <div class="text-right whitespace-nowrap">
                <p class="text-[11px] text-slate-400">Berikutnya</p>
                <p class="text-xs font-semibold {{ $j->tgl_berikutnya?->lt(today()) ? 'text-rose-500' : 'text-slate-700 dark:text-slate-200' }}">{{ optional($j->tgl_berikutnya)->format('d/m/Y') ?? '—' }}</p>
            </div>
        </div>
        @empty
            <p class="text-sm text-slate-500">Belum ada jadwal pemeliharaan yang sesuai.</p>
        @endforelse
    </div>
</div>
@endsection
