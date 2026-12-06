@extends('layouts.app')
@section('title', 'Kokurikuler Kelas')

@section('content')
<div class="max-w-3xl mx-auto space-y-5">
    <div>
        <h1 class="page-title">Kokurikuler</h1>
        <p class="text-sm text-slate-500 dark:text-slate-400 mt-0.5">
            Kelas {{ $kelas->tingkat }}{{ $kelas->kelas }}
            @if($semester) &bull; Semester {{ $semester->semester }} ({{ $semester->tahun }}) @endif
        </p>
    </div>

    <div class="rounded-xl bg-sky-50 dark:bg-sky-900/20 border border-sky-200 dark:border-sky-800 text-sky-700 dark:text-sky-300 px-4 py-3 text-sm flex items-start gap-2">
        <i data-lucide="info" class="w-4 h-4 flex-shrink-0 mt-0.5"></i>
        <span>Deskripsi kokurikuler tiap siswa untuk semester aktif. Isinya tercetak di rapor, tepat sebelum tanda tangan wali kelas dan kepala sekolah. Kosongkan bila belum ada.</span>
    </div>

    @if($errors->any())
    <div class="rounded-xl bg-rose-50 dark:bg-rose-900/20 border border-rose-200 dark:border-rose-800 text-rose-700 dark:text-rose-300 px-4 py-3 text-sm">
        @foreach($errors->all() as $pesan)<p>{{ $pesan }}</p>@endforeach
    </div>
    @endif

    @if(! $semester)
    <div class="card p-6 text-sm text-amber-700 dark:text-amber-300">Belum ada semester aktif — hubungi admin untuk mengaktifkan semester terlebih dahulu.</div>
    @else
    <form method="POST" action="{{ route('walikelas.kokurikuler.simpan') }}" class="card p-5 sm:p-6 space-y-4">
        @csrf
        @forelse($siswas as $i => $s)
        <div class="space-y-1.5 pb-4 border-b border-slate-100 dark:border-slate-700/60 last:border-0 last:pb-0">
            <label for="kokuri-{{ $s->uuid }}" class="flex items-baseline gap-2 min-w-0">
                <span class="text-xs text-slate-400 w-6 shrink-0">{{ $i + 1 }}.</span>
                <span class="font-semibold text-sm text-slate-800 dark:text-slate-200 truncate">{{ $s->nama }}</span>
                <span class="text-xs text-slate-400 shrink-0">NIS {{ $s->nis }}</span>
            </label>
            <textarea id="kokuri-{{ $s->uuid }}" name="deskripsi[{{ $s->uuid }}]" rows="3" maxlength="1000"
                      class="form-input w-full text-sm" placeholder="Contoh: Ananda aktif berkolaborasi dalam kegiatan bank sampah dan mulai menunjukkan kepedulian pada lingkungan sekolah.">{{ old('deskripsi.' . $s->uuid, $deskripsi[$s->uuid] ?? '') }}</textarea>
        </div>
        @empty
        <p class="text-sm text-slate-400 text-center py-6">Belum ada siswa di kelas ini.</p>
        @endforelse

        @if($siswas->isNotEmpty())
        <button type="submit" class="btn-primary w-full py-3 rounded-xl text-sm font-bold flex items-center justify-center gap-2">
            <i data-lucide="save" class="w-4 h-4"></i> Simpan Semua
        </button>
        @endif
    </form>
    @endif
</div>
@endsection
