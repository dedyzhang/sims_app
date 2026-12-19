@extends('sarpras.layouts.app')
@section('title', 'Perbaikan ' . $perbaikan->kode)
@section('sarpras_title', 'Detail Perbaikan')

@section('sarpras_actions')
    <a href="{{ route('sarpras.perbaikan.index') }}" class="sarpras-google-btn px-4 py-2 text-sm font-bold">
        <i data-lucide="arrow-left" class="w-4 h-4"></i> Daftar Perbaikan
    </a>
@endsection

@section('sarpras_body')
<div class="max-w-2xl bg-white rounded-lg shadow p-6">
    <div class="flex justify-between items-start mb-3">
        <div>
            <h2 class="text-lg font-semibold text-gray-800">{{ $perbaikan->kode }}</h2>
            <p class="text-sm text-gray-500">
                @if($perbaikan->aset && Gate::allows('sarpras.aset.lihat'))
                    <a href="{{ route('sarpras.aset.show', $perbaikan->aset) }}" class="text-primary hover:underline">{{ $perbaikan->aset->nama }}</a>
                @else
                    {{ $perbaikan->aset?->nama ?? 'Tanpa aset' }}
                @endif
            </p>
        </div>
        <span class="px-3 py-1 rounded text-xs capitalize bg-gray-100">{{ $perbaikan->status }}</span>
    </div>
    <p class="text-sm text-gray-700 mb-3">{{ $perbaikan->deskripsi }}</p>
    <dl class="text-sm grid grid-cols-2 gap-2 mb-4">
        <dt class="text-gray-500">Teknisi</dt><dd>{{ $perbaikan->nama_teknisi ?: ($perbaikan->teknisi?->nama ?? '-') }}</dd>
        <dt class="text-gray-500">Biaya</dt><dd>{{ $perbaikan->biaya_rp }}</dd>
        <dt class="text-gray-500">Mulai</dt><dd>{{ optional($perbaikan->tgl_mulai)->format('d/m/Y') ?? '-' }}</dd>
        <dt class="text-gray-500">Selesai</dt><dd>{{ optional($perbaikan->tgl_selesai)->format('d/m/Y') ?? '-' }}</dd>
        @if($perbaikan->laporan && Gate::allows('sarpras.kerusakan.lihat') && (Gate::allows('sarpras.kerusakan.kelola') || $perbaikan->laporan->pelapor_id === auth()->id()))
            <dt class="text-gray-500">Laporan kerusakan</dt>
            <dd><a href="{{ route('sarpras.kerusakan.show', $perbaikan->laporan) }}" class="font-semibold text-primary hover:underline">{{ $perbaikan->laporan->kode }}</a></dd>
        @endif
        @if($perbaikan->catatan)
            <dt class="text-gray-500">Catatan</dt><dd>{{ $perbaikan->catatan }}</dd>
        @endif
    </dl>

    @can('sarpras.perbaikan.kelola')
        <h3 class="font-semibold text-gray-700 mb-2 text-sm">Perbarui</h3>
        <form method="POST" action="{{ route('sarpras.perbaikan.update', $perbaikan) }}" class="space-y-3 text-sm">
            @csrf @method('PUT')
            <input type="hidden" name="deskripsi" value="{{ $perbaikan->deskripsi }}">
            <input type="hidden" name="nama_teknisi" value="{{ $perbaikan->nama_teknisi }}">
            <div class="grid grid-cols-2 gap-3">
                <label>Status
                    <select name="status" class="block w-full border rounded px-3 py-2">
                        @foreach (['antri','dikerjakan','selesai','batal'] as $s)
                            <option value="{{ $s }}" @selected(old('status', $perbaikan->status) === $s)>{{ ucfirst($s) }}</option>
                        @endforeach
                    </select>
                </label>
                <label>Biaya (Rp)
                    <input name="biaya" type="number" min="0" value="{{ old('biaya', $perbaikan->biaya) }}" required class="block w-full border rounded px-3 py-2">
                </label>
                <label>Tanggal mulai
                    <input name="tgl_mulai" type="date" value="{{ old('tgl_mulai', $perbaikan->tgl_mulai?->format('Y-m-d')) }}" class="block w-full border rounded px-3 py-2">
                </label>
                <label>Tanggal selesai
                    <input name="tgl_selesai" type="date" value="{{ old('tgl_selesai', $perbaikan->tgl_selesai?->format('Y-m-d')) }}" class="block w-full border rounded px-3 py-2">
                </label>
            </div>
            <textarea name="catatan" rows="2" aria-label="Catatan" placeholder="Catatan" class="w-full border rounded px-3 py-2">{{ old('catatan', $perbaikan->catatan) }}</textarea>
            <button class="bg-slate-900 text-white rounded px-4 py-2">Simpan</button>
        </form>
        <p class="text-xs text-gray-500 mt-2">Laporan ditutup setelah tidak ada order yang berjalan. Aset tetap tercatat dipinjam bila pinjaman masih aktif, dan kondisinya tidak diubah jika masih ada laporan atau perbaikan terbuka.</p>
    @endcan
</div>
@endsection
