@extends('layouts.app')
@section('title', 'P3 Saya')
@include('poin.partials.self-history-styles')

@php
$p3Warna = ['prestasi'=>'emerald','partisipasi'=>'blue','pelanggaran'=>'rose'];
$p3Icon  = ['prestasi'=>'award','partisipasi'=>'handshake','pelanggaran'=>'triangle-alert'];
@endphp

@section('content')
<div class="max-w-3xl mx-auto space-y-5">
    <div>
        <h1 class="page-title [overflow-wrap:anywhere]">P3 {{ auth()->user()->access === 'orangtua' ? $siswa->nama : 'Saya' }}</h1>
        <p class="text-sm text-slate-500 dark:text-slate-400 mt-0.5">Pelanggaran, Prestasi &amp; Partisipasi</p>
    </div>

    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
        @foreach(['prestasi'=>'Poin Prestasi','partisipasi'=>'Poin Partisipasi','pelanggaran'=>'Poin Pelanggaran'] as $jenis => $label)
        @php $w = $p3Warna[$jenis]; @endphp
        <div class="card p-5 flex items-center justify-between">
            <div>
                <p class="text-xs text-slate-400 font-semibold">{{ $label }}</p>
                <p class="text-2xl font-extrabold text-{{ $w }}-600 dark:text-{{ $w }}-400 mt-1">{{ $totals[$jenis] }}</p>
            </div>
            <span class="grid place-items-center w-10 h-10 rounded-xl bg-{{ $w }}-100 dark:bg-{{ $w }}-900 text-{{ $w }}-600 dark:text-{{ $w }}-300"><i data-lucide="{{ $p3Icon[$jenis] }}" class="w-5 h-5"></i></span>
        </div>
        @endforeach
    </div>

    <div class="card">
        <div class="min-w-0">
            <table class="data-table discipline-self-history" role="table" aria-label="Catatan P3">
                <thead role="rowgroup">
                    <tr role="row">
                        <th class="w-10 max-md:sr-only" role="columnheader" scope="col">#</th>
                        <x-sortable-th field="tanggal" label="Tanggal" role="columnheader" scope="col" />
                        <x-sortable-th field="jenis" label="Jenis" role="columnheader" scope="col" />
                        <x-sortable-th field="deskripsi" label="Keterangan" role="columnheader" scope="col" />
                        <x-sortable-th field="poin" label="Poin" align="right" role="columnheader" scope="col" />
                    </tr>
                </thead>
                <tbody role="rowgroup">
                    @forelse($rows as $i => $r)
                    @php $w = $p3Warna[$r->jenis] ?? 'slate'; @endphp
                    <tr role="row">
                        <td role="cell" class="text-slate-500 dark:text-slate-400"><span class="discipline-cell-label" aria-hidden="true">No.</span>{{ $rows->firstItem() + $i }}</td>
                        <td role="cell" class="text-slate-500 dark:text-slate-400"><span class="discipline-cell-label" aria-hidden="true">Tanggal</span>{{ $r->tanggal->isoFormat('D MMM Y') }}</td>
                        <td role="cell"><span class="discipline-cell-label text-slate-500 dark:text-slate-400" aria-hidden="true">Jenis</span><span class="badge bg-{{ $w }}-100 dark:bg-{{ $w }}-900 text-{{ $w }}-700 dark:text-{{ $w }}-300">{{ \App\Models\P3Kategori::JENIS[$r->jenis] ?? $r->jenis }}</span></td>
                        <td role="cell" class="discipline-cell-detail text-slate-600 dark:text-slate-300"><span class="discipline-cell-label" aria-hidden="true">Keterangan</span>{{ $r->deskripsi }}</td>
                        <td role="cell" class="text-right font-bold text-slate-700 dark:text-slate-200"><span class="discipline-cell-label font-normal" aria-hidden="true">Poin</span>{{ $r->poin }}</td>
                    </tr>
                    @empty
                    <tr role="row"><td role="cell" colspan="5" class="text-center text-slate-400 py-8">Belum ada catatan P3.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="p-4 border-t border-slate-100 dark:border-slate-700">{{ $rows->links() }}</div>
    </div>
</div>
@endsection
