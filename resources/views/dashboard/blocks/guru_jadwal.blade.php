@php
    // Status jam dihitung di browser dari jam mulai/selesai; tidak ada request tambahan.
    $guruJdwMenit = fn ($jam) => (int) substr($jam, 0, 2) * 60 + (int) substr($jam, 3, 2);
    $guruJdwTotal = $guruJadwals->sum(fn ($j) => max(0, $guruJdwMenit($j->jam_selesai) - $guruJdwMenit($j->jam_mulai)));
    $guruJdwKelas = $guruJadwals->pluck('id_kelas')->filter()->unique()->count();
@endphp
<div class="card p-5 h-full flex flex-col" x-data="{
        now: 0,
        tick(d = new Date()) { this.now = ((d.getUTCHours() + 7) % 24) * 60 + d.getUTCMinutes(); },
        status(a, b) { return this.now >= b ? 'done' : (this.now >= a ? 'live' : 'next'); },
        firstNext() { return [...this.$root.querySelectorAll('[data-start]')].map(e => +e.dataset.start).find(s => s > this.now); },
     }" x-init="tick()" @sims-minute.window="tick($event.detail)">
    <div class="mb-4 flex flex-wrap items-start justify-between gap-2">
        <div>
            <h3 class="flex items-center gap-2 font-bold text-slate-800 dark:text-slate-100"><i data-lucide="calendar-clock" class="h-4 w-4 text-blue-700 dark:text-sky-300"></i> Jadwal Mengajar Hari Ini</h3>
            @if($guruJadwals->isNotEmpty())
            <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">{{ $guruJadwals->count() }} jam pelajaran · {{ $guruJdwKelas }} kelas · {{ intdiv($guruJdwTotal, 60) ? intdiv($guruJdwTotal, 60).' jam ' : '' }}{{ $guruJdwTotal % 60 ? ($guruJdwTotal % 60).' menit' : '' }}</p>
            @endif
        </div>
        <span class="rounded-full bg-amber-100 px-2.5 py-1 text-xs font-bold text-amber-800 dark:bg-amber-400/15 dark:text-amber-200">{{ \App\Models\Jadwal::HARI[$guruJdwHari] ?? 'Minggu' }}</span>
    </div>
    @if($guruJadwals->isEmpty())
    <div class="flex flex-1 flex-col items-center justify-center rounded-xl bg-slate-50 py-8 text-center text-slate-500 dark:bg-slate-800/50 dark:text-slate-400">
        <i data-lucide="coffee" class="mx-auto mb-2 h-8 w-8 opacity-50"></i>
        <p class="text-sm font-semibold">Tidak ada jadwal mengajar hari ini.</p>
        <p class="mt-1 text-xs">Waktu yang tepat untuk menyiapkan materi berikutnya.</p>
    </div>
    @else
    {{-- Form agenda memakai JP pertama per kelas dan mapel, diurutkan berdasarkan jam_mulai. --}}
    @php $firstSlot = []; @endphp
    <ol class="flex-1 space-y-2 overflow-y-auto pr-1">
        @foreach($guruJadwals as $j)
        @php
            $mulai = $guruJdwMenit($j->jam_mulai);
            $selesai = $guruJdwMenit($j->jam_selesai);
            $slotKey = $j->id_kelas . '|' . $j->id_pelajaran;
            $firstSlot[$slotKey] ??= $j->uuid;
            $terisi = $guruAgdTerisiKeys?->contains($slotKey);
        @endphp
        <li data-start="{{ $mulai }}" class="relative flex items-center gap-3 rounded-xl border p-3 transition"
            :class="{
                'border-blue-600 bg-blue-50 shadow-sm dark:border-sky-400 dark:bg-sky-400/10': status({{ $mulai }}, {{ $selesai }}) === 'live',
                'border-transparent bg-slate-50 opacity-70 dark:bg-slate-800/40': status({{ $mulai }}, {{ $selesai }}) === 'done',
                'border-slate-200 bg-white dark:border-slate-700 dark:bg-slate-900': status({{ $mulai }}, {{ $selesai }}) === 'next',
            }">
            <div class="w-14 flex-shrink-0 border-r border-slate-200 pr-2 text-center tabular-nums dark:border-slate-700">
                <p class="text-sm font-bold text-slate-800 dark:text-slate-100">{{ substr($j->jam_mulai, 0, 5) }}</p>
                <p class="text-[11px] text-slate-500 dark:text-slate-400">{{ substr($j->jam_selesai, 0, 5) }}</p>
            </div>
            <div class="min-w-0 flex-1">
                <p class="truncate text-sm font-semibold text-slate-800 dark:text-slate-100">{{ $j->pelajaran?->nama ?? 'Mata pelajaran' }}</p>
                <p class="truncate text-xs text-slate-500 dark:text-slate-400">Kelas {{ $j->kelas ? $j->kelas->tingkat . $j->kelas->kelas : '-' }} · JP {{ $j->jam_ke }}</p>
            </div>
            <div class="flex flex-shrink-0 flex-col items-end gap-1 text-[11px] font-semibold">
                <span x-show="status({{ $mulai }}, {{ $selesai }}) === 'live'" class="rounded-full bg-blue-700 px-2 py-0.5 text-white">Berlangsung</span>
                <span x-show="status({{ $mulai }}, {{ $selesai }}) === 'done'" class="text-slate-500 dark:text-slate-400">Selesai</span>
                <span x-show="status({{ $mulai }}, {{ $selesai }}) === 'next' && firstNext() === {{ $mulai }}" class="rounded-full bg-amber-100 px-2 py-0.5 text-amber-800 dark:bg-amber-400/15 dark:text-amber-200">Berikutnya</span>
                @if($terisi === true)
                <span class="text-emerald-700 dark:text-emerald-300">✓ Agenda terisi</span>
                @elseif($terisi === false && $j->uuid && $j->id_pelajaran)
                <a href="{{ route('agenda.create', ['jadwal' => $firstSlot[$slotKey]]) }}" class="text-blue-700 underline-offset-2 hover:underline dark:text-sky-300">Isi agenda</a>
                @endif
            </div>
        </li>
        @endforeach
    </ol>
    @endif
</div>
