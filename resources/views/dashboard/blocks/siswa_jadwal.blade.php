<div class="card p-5 h-full flex flex-col">
    <div class="mb-4 flex flex-wrap items-start justify-between gap-x-3 gap-y-2 border-b border-slate-100 pb-3 dark:border-slate-700">
        <h3 class="flex items-center gap-2 font-bold text-slate-800 dark:text-slate-100"><i data-lucide="calendar-clock" class="h-4 w-4 shrink-0 text-primary" aria-hidden="true"></i> Jadwal Hari Ini</h3>
        <span class="rounded-lg bg-primary/10 px-2.5 py-1 text-xs font-semibold text-primary">{{ \App\Models\Jadwal::HARI[$hariIni] ?? 'Minggu' }}</span>
    </div>
    @if($jadwals->isEmpty())
    <div class="flex-1 flex flex-col items-center justify-center text-center text-slate-400">
        <i data-lucide="coffee" class="w-8 h-8 mx-auto mb-2 opacity-40"></i>
        <p class="text-sm font-medium">Tidak ada jadwal pelajaran hari ini.</p>
    </div>
    @else
    @php
        $slots = [];
        $warnaMapel = [];
        $palet = [
            'bg-sky-500 text-sky-800 dark:bg-sky-400 dark:text-sky-200',
            'bg-emerald-500 text-emerald-800 dark:bg-emerald-400 dark:text-emerald-200',
            'bg-amber-500 text-amber-900 dark:bg-amber-400 dark:text-amber-200',
            'bg-violet-500 text-violet-800 dark:bg-violet-400 dark:text-violet-200',
        ];
        foreach ($jadwals as $j) {
            $key = array_key_last($slots);
            $terakhir = $key === null ? null : $slots[$key]['akhir'];
            if ($terakhir && $j->id_pelajaran && $j->id_pelajaran === $terakhir->id_pelajaran
                && $j->id_guru === $terakhir->id_guru && $j->jam_mulai && $j->jam_mulai === $terakhir->jam_selesai
                && $j->jam_ke && $terakhir->jam_ke && (int) $j->jam_ke === (int) $terakhir->jam_ke + 1
                && ! $j->keterangan && ! $terakhir->keterangan) {
                $slots[$key]['akhir'] = $j;
            } else {
                $slots[] = ['awal' => $j, 'akhir' => $j];
            }
        }
    @endphp
    <ol class="space-y-2" aria-label="Urutan jadwal pelajaran">
        @foreach($slots as ['awal' => $awal, 'akhir' => $akhir])
        @php
            $idMapel = $awal->id_pelajaran;
            $warna = $idMapel
                ? ($warnaMapel[$idMapel] ??= $palet[count($warnaMapel) % count($palet)])
                : 'bg-slate-400 text-slate-700 dark:text-slate-200';
        @endphp
        <li class="grid grid-cols-[auto_minmax(0,1fr)] items-start gap-3 border-b border-slate-100 py-2 last:border-0 dark:border-slate-700">
            <div class="min-w-[3.4rem] pt-0.5 text-right tabular-nums">
                <time class="block text-sm font-extrabold leading-tight text-slate-800 dark:text-slate-100">{{ $awal->jam_mulai ? substr($awal->jam_mulai, 0, 5) : '—' }}</time>
                @if($akhir->jam_selesai)<span class="text-xs text-slate-600 dark:text-slate-300">s.d. <time>{{ substr($akhir->jam_selesai, 0, 5) }}</time></span>@endif
            </div>
            <div class="min-w-0 rounded-xl bg-slate-50 px-3 py-2 dark:bg-slate-800/60">
                @if($awal->jam_ke)
                    <p class="mb-1 flex items-center gap-1.5 text-xs font-bold text-slate-700 dark:text-slate-200">
                        <span class="h-2 w-2 shrink-0 rounded-full {{ $warna }}" aria-hidden="true"></span>
                        JP {{ $awal->jam_ke }}@if($akhir !== $awal)–{{ $akhir->jam_ke }}@endif
                    </p>
                @endif
                <p class="text-sm font-bold leading-snug text-slate-800 dark:text-slate-100 [overflow-wrap:anywhere]">{{ $awal->pelajaran?->nama ?? $awal->keterangan ?: 'Jadwal kelas' }}</p>
                @if($awal->guru?->nama)<p class="mt-1 text-xs leading-snug text-slate-600 dark:text-slate-300 [overflow-wrap:anywhere]">{{ $awal->guru->nama }}</p>@endif
                @if($awal->id_pelajaran && $awal->keterangan)<p class="mt-1 text-xs text-slate-600 dark:text-slate-300 [overflow-wrap:anywhere]">{{ $awal->keterangan }}</p>@endif
            </div>
        </li>
        @endforeach
    </ol>
    @endif
</div>
