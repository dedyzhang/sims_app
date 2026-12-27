@php
    $p = $b['perangkat'];
    $romawi = \App\Models\PerangkatOnline::ROMAWI[$b['tingkat']] ?? $b['tingkat'];
@endphp
<div class="grid grid-cols-[minmax(0,1fr)_auto] md:grid-cols-[minmax(0,1.2fr)_minmax(0,1.4fr)_auto] gap-x-5 gap-y-3 items-center py-4 border-b sp-garis last:border-0">
    <div class="min-w-0">
        <p class="font-bold text-slate-800 dark:text-slate-100 break-words">{{ $b['mapel'] }}, kelas {{ $romawi }}</p>
        <p class="text-sm text-slate-500 dark:text-slate-400">{{ $b['kelas'] ?? 'Tahun '.$b['tahun'] }}</p>
    </div>
    <div class="col-span-2 md:col-span-1 row-start-2 md:row-start-auto min-w-0">
        <div class="flex items-center gap-2 flex-wrap text-sm">
            <span class="sp-chip {{ $p?->status === 'disahkan' ? 'sp-ok' : ($p?->status === 'revisi' ? 'sp-kurang' : '') }}">{{ $p ? \App\Models\PerangkatOnline::STATUS[$p->status] ?? $p->status : 'Belum mulai' }}</span>
            @if($p)<span class="text-slate-600 dark:text-slate-300">{{ $b['persen'] }}% terisi</span>@endif
        </div>
        @if($p)
        <div class="sp-bar mt-2 max-w-xs" aria-hidden="true"><i style="width:{{ $b['persen'] }}%"></i></div>
        @if($p->status === 'revisi' && $p->catatan)<p class="text-sm text-slate-700 dark:text-slate-200 mt-1.5 break-words">Catatan: {{ \Illuminate\Support\Str::limit($p->catatan, 140) }}</p>@endif
        @if($p->status === 'draf' && ! $b['kurang'])<p class="text-xs text-slate-500 dark:text-slate-400 mt-1.5">Sudah lengkap, siap diajukan</p>@endif
        @if($b['kurang'])<p class="text-xs text-slate-500 dark:text-slate-400 mt-1.5">{{ $b['kurang'] }}</p>@endif
        @endif
    </div>
    @if($p)
    <a href="{{ route('susun.edit', $p) }}" class="{{ $p->bisaDiubah() && $b['persen'] < 100 ? 'btn-primary sp-utama inline-flex items-center px-4 rounded-xl text-sm font-bold' : 'sp-btn' }}" aria-label="{{ $p->bisaDiubah() ? 'Lanjutkan' : 'Lihat' }} {{ $b['mapel'] }} kelas {{ $romawi }}">{{ $p->bisaDiubah() ? ($b['persen'] < 100 ? 'Lanjutkan' : 'Buka') : 'Lihat' }}</a>
    @else
    <a href="{{ route('susun.mulai', [$b['id_pelajaran'], $b['tingkat']]) }}" class="sp-btn" aria-label="Mulai {{ $b['mapel'] }} kelas {{ $romawi }}">Mulai</a>
    @endif
</div>
