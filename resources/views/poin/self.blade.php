@extends('layouts.app')
@section('title', 'Poin Kedisiplinan')
@include('poin.partials.self-history-styles')

@section('content')
<div class="max-w-3xl mx-auto space-y-5">
    <div class="flex items-center justify-between flex-wrap gap-3">
        <div class="min-w-0 max-w-full [overflow-wrap:anywhere]">
            <h1 class="page-title">Poin Kedisiplinan</h1>
            <p class="mt-1 text-sm font-semibold text-slate-700 dark:text-slate-200">Siswa: {{ $siswa->nama }}</p>
            <p class="mt-0.5 text-sm text-slate-500 dark:text-slate-400">Riwayat penambahan dan pengurangan poin (poin awal 100)</p>
        </div>
        <a href="{{ route('poin.siswa.print', $siswa) }}" target="_blank" class="flex items-center gap-2 px-4 py-2 rounded-xl text-sm font-semibold border border-slate-200 dark:border-slate-600 text-slate-600 dark:text-slate-300 hover:bg-slate-50 dark:hover:bg-slate-700 transition"><i data-lucide="printer" class="w-4 h-4"></i> Cetak Dokumen</a>
    </div>

    <div class="card p-5">
        <div class="flex items-center justify-between flex-wrap gap-4">
            <div>
                <p class="text-xs text-slate-400">Kelas {{ $siswa->kelas ? $siswa->kelas->tingkat.$siswa->kelas->kelas : '-' }} &bull; NIS {{ $siswa->nis }}</p>
            </div>
            <div class="text-right">
                <p class="text-xs text-slate-400">Sisa Poin</p>
                <p class="text-3xl font-extrabold {{ $sisa < 50 ? 'text-rose-600' : ($sisa < 75 ? 'text-amber-600' : 'text-emerald-600') }}">{{ $sisa }}</p>
                @if($peringatan !== '-')
                <span class="badge bg-rose-100 dark:bg-rose-900 text-rose-600 dark:text-rose-300 font-semibold">{{ $peringatan }}</span>
                @else
                <span class="badge bg-emerald-100 dark:bg-emerald-900 text-emerald-700 dark:text-emerald-300 font-semibold">Aman</span>
                @endif
            </div>
        </div>
    </div>

    <div class="card">
        <div class="min-w-0">
            <table class="data-table discipline-self-history" role="table" aria-label="Catatan Poin">
                <thead role="rowgroup">
                    <tr role="row">
                        <th class="w-10 max-md:sr-only" role="columnheader" scope="col">#</th>
                        <x-sortable-th field="tanggal" label="Tanggal" role="columnheader" scope="col" />
                        <x-sortable-th field="jenis" label="Jenis" role="columnheader" scope="col" />
                        <th class="max-md:sr-only" role="columnheader" scope="col">Aturan</th>
                        <x-sortable-th field="poin" label="Poin" align="right" role="columnheader" scope="col" />
                        <x-sortable-th field="sisa" label="Sisa Poin" align="right" role="columnheader" scope="col" />
                    </tr>
                </thead>
                <tbody role="rowgroup">
                    @if($ledger->onFirstPage())
                    <tr role="row" class="bg-slate-50 dark:bg-slate-800/50">
                        <td role="cell" colspan="4" class="discipline-cell-initial text-xs font-semibold text-slate-500 dark:text-slate-400">Poin Awal</td>
                        <td role="cell" class="text-right font-bold text-slate-700 dark:text-slate-200">100</td>
                        <td role="cell" class="hidden md:table-cell"></td>
                    </tr>
                    @endif
                    @forelse($ledger as $i => $l)
                    <tr role="row">
                        <td role="cell" class="text-slate-500 dark:text-slate-400"><span class="discipline-cell-label" aria-hidden="true">No.</span>{{ $ledger->firstItem() + $i }}</td>
                        <td role="cell" class="text-slate-500 dark:text-slate-400"><span class="discipline-cell-label" aria-hidden="true">Tanggal</span><time datetime="{{ $l['row']->tanggal->toDateString() }}">{{ $l['row']->tanggal->copy()->locale('id')->translatedFormat('j F Y') }}</time></td>
                        <td role="cell">
                            <span class="discipline-cell-label text-slate-500 dark:text-slate-400" aria-hidden="true">Jenis</span>
                            @switch($l['row']->aturan?->jenis)
                                @case('tambah')
                                    <span class="badge max-w-full whitespace-normal bg-emerald-100 dark:bg-emerald-900 text-emerald-700 dark:text-emerald-300">Tambahan Poin</span>
                                    @break
                                @case('kurang')
                                    <span class="badge max-w-full whitespace-normal bg-rose-100 dark:bg-rose-900 text-rose-600 dark:text-rose-300">Pengurangan Poin</span>
                                    @break
                                @default
                                    <span class="text-slate-500 dark:text-slate-400">Tidak tercatat</span>
                            @endswitch
                        </td>
                        <td role="cell" class="discipline-cell-detail text-slate-600 dark:text-slate-300"><span class="discipline-cell-label" aria-hidden="true">Aturan</span>{{ $l['row']->aturan?->aturan }}</td>
                        <td role="cell" class="text-right font-semibold {{ $l['delta'] < 0 ? 'text-rose-600' : 'text-emerald-600' }}"><span class="discipline-cell-label font-normal text-slate-500 dark:text-slate-400" aria-hidden="true">Poin</span>{{ $l['delta'] > 0 ? '+' : '' }}{{ $l['delta'] }}</td>
                        <td role="cell" class="text-right font-bold text-slate-700 dark:text-slate-200"><span class="discipline-cell-label font-normal" aria-hidden="true">Sisa Poin</span>{{ $l['sisa'] }}</td>
                    </tr>
                    @empty
                    <tr role="row"><td role="cell" colspan="6" class="text-center text-slate-400 py-8">Belum ada catatan poin.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="p-4 border-t border-slate-100 dark:border-slate-700">{{ $ledger->links() }}</div>
    </div>
</div>
@endsection
