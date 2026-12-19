@php
    // Jadwal dan agenda dibaca sekali di dashboard.blade.php.
    $guruAgdSlots = $guruJdwHari <= 6
        ? $guruJadwals->whereNotNull('id_pelajaran')->unique(fn ($j) => $j->id_kelas . '|' . $j->id_pelajaran)
        : collect();
    $guruAgdSlot = $guruAgdSlots->count();
    $guruAgdKosong = $guruAgdSlots->reject(fn ($j) => ($guruAgdTerisiKeys ?? collect())->contains($j->id_kelas . '|' . $j->id_pelajaran));
    $guruAgdBelum = $guruAgdKosong->count();
    $guruAgdTerisi = $guruAgdSlot - $guruAgdBelum;
    $guruAgdPersen = $guruAgdSlot ? (int) round($guruAgdTerisi / $guruAgdSlot * 100) : 0;
@endphp
<div class="card p-5 h-full flex flex-col">
    <p class="mb-3 flex items-center gap-1.5 text-sm font-bold text-slate-800 dark:text-slate-100"><i data-lucide="clipboard-pen-line" class="h-4 w-4 text-blue-700 dark:text-sky-300"></i> Agenda Hari Ini</p>
    @if($guruAgdSlot === 0)
        <p class="text-sm text-slate-500 dark:text-slate-400">Tidak ada agenda yang perlu diisi hari ini.</p>
    @else
        <div class="flex items-end justify-between gap-2">
            <p class="text-2xl font-extrabold tabular-nums {{ $guruAgdBelum ? 'text-slate-800 dark:text-slate-100' : 'text-emerald-700 dark:text-emerald-300' }}">{{ $guruAgdTerisi }}<span class="text-sm font-semibold text-slate-500 dark:text-slate-400"> / {{ $guruAgdSlot }} terisi</span></p>
            <span class="text-xs font-bold text-slate-500 dark:text-slate-400">{{ $guruAgdPersen }}%</span>
        </div>
        <div class="mt-2 h-2 overflow-hidden rounded-full bg-slate-100 dark:bg-slate-800" role="progressbar" aria-valuemin="0" aria-valuemax="{{ $guruAgdSlot }}" aria-valuenow="{{ $guruAgdTerisi }}" aria-label="Agenda terisi">
            <div class="h-full rounded-full {{ $guruAgdBelum ? 'bg-amber-400' : 'bg-emerald-500' }}" style="width: {{ $guruAgdPersen }}%"></div>
        </div>
        @if($guruAgdBelum)
            @php $guruAgdNama = $guruAgdKosong->map(fn ($j) => $j->relationLoaded('kelas') && $j->kelas ? $j->kelas->tingkat . $j->kelas->kelas : null)->filter()->unique()->values(); @endphp
            <p class="mt-3 text-xs text-slate-600 dark:text-slate-300">Belum diisi{{ $guruAgdNama->isNotEmpty() ? ': Kelas ' . $guruAgdNama->join(', ', ' dan ') : ' ' . $guruAgdBelum . ' kelas' }}.</p>
            <a href="{{ route('agenda.create') }}" class="mt-auto inline-flex min-h-10 items-center justify-center gap-1.5 rounded-xl bg-blue-700 px-3 text-xs font-bold text-white hover:bg-blue-800">Isi agenda <i data-lucide="arrow-right" class="h-3.5 w-3.5"></i></a>
        @else
            <p class="mt-3 text-xs font-semibold text-emerald-700 dark:text-emerald-300">Semua agenda hari ini sudah terisi. Terima kasih!</p>
            <a href="{{ route('agenda.index') }}" class="mt-auto inline-flex min-h-10 items-center justify-center gap-1 pt-3 text-xs font-semibold text-blue-700 hover:underline dark:text-sky-300">Lihat agenda <i data-lucide="arrow-right" class="h-3.5 w-3.5"></i></a>
        @endif
    @endif
</div>
