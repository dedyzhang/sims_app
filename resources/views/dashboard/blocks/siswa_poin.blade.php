@include('dashboard.panel-css')
<section class="rk-pn h-full" aria-label="{{ $jenisAturan === 'poin' ? 'Poin Kedisiplinan' : 'P3 Kedisiplinan' }}">
    <div class="rk-head">
        <div class="min-w-0"><h3 class="rk-judul">{{ $jenisAturan === 'poin' ? 'Poin Kedisiplinan' : 'P3 Kedisiplinan' }}</h3><div class="rk-semester">{{ $jenisAturan === 'poin' ? 'Basis 100, dikurangi tiap pelanggaran' : 'Pelanggaran, Prestasi & Partisipasi' }}</div></div>
        <a href="{{ route($jenisAturan === 'poin' ? 'poin.self' : 'p3.self') }}" class="rk-lihat">Detail &rarr;</a>
    </div>

    <div class="mt-3 flex-1 flex flex-col">
        @if($jenisAturan === 'poin')
        @php
            $sisa = $poin['sisa'];
            $warna = $sisa < 50 ? ['rose', '#f43f5e'] : ($sisa < 75 ? ['amber', '#f59e0b'] : ['emerald', '#10b981']);
            $ring = max(0, min(100, $sisa));
            $pesan = match (true) {
                $sisa >= 100 => 'Mantap, pertahankan sikap baikmu!',
                $sisa >= 75  => 'Kedisiplinanmu terjaga dengan baik.',
                $sisa >= 50  => 'Perhatikan sikapmu, jangan sampai poin terus berkurang.',
                default      => 'Segera perbaiki sikap — bicarakan dengan wali kelas jika perlu.',
            };
            // Batasi tanggal, bukan jumlah kegiatan, agar catatan di hari yang sama tetap utuh.
            $recent = collect(array_reverse($poin['ledger']))
                ->groupBy(fn ($entry) => $entry['row']->tanggal->toDateString())
                ->take(3);
        @endphp
        <div class="flex items-center gap-5">
            <div class="relative w-24 h-24 flex-shrink-0">
                <svg viewBox="0 0 36 36" class="w-full h-full transform -rotate-90">
                    <circle cx="18" cy="18" r="15.9155" fill="none" stroke="currentColor" class="text-slate-100 dark:text-slate-800" stroke-width="3" />
                    <circle cx="18" cy="18" r="15.9155" fill="none" stroke="{{ $warna[1] }}" stroke-width="3.5" stroke-dasharray="{{ $ring }} 100" stroke-linecap="round" class="transition-all duration-500" />
                </svg>
                <div class="absolute inset-0 flex flex-col items-center justify-center text-center">
                    <span class="text-xl font-black text-{{ $warna[0] }}-600 dark:text-{{ $warna[0] }}-400 leading-none">{{ $sisa }}</span>
                    <span class="text-[9px] text-slate-400 mt-0.5">/ 100</span>
                </div>
            </div>
            <div class="min-w-0">
                <p class="text-xs text-slate-400">Sisa Poin</p>
                @if($poin['peringatan'] !== '-')
                <span class="badge bg-rose-100 dark:bg-rose-900 text-rose-600 dark:text-rose-300 font-semibold">{{ $poin['peringatan'] }}</span>
                @else
                <span class="badge bg-emerald-100 dark:bg-emerald-900 text-emerald-700 dark:text-emerald-300 font-semibold">Aman</span>
                @endif
                <p class="text-xs text-slate-500 dark:text-slate-400 mt-2 leading-relaxed">{{ $pesan }}</p>
            </div>
        </div>

        <div class="mt-5 pt-4 border-t border-slate-100 dark:border-slate-700 flex-1">
            <p class="rk-sub">Riwayat Terbaru</p>
            @if(count($recent))
            <div class="space-y-2">
                @foreach($recent as $hari)
                @php
                    $tambah = $hari->where('delta', '>', 0)->sum('delta');
                    $kurang = $hari->where('delta', '<', 0)->sum('delta');
                @endphp
                <details class="group rounded-xl bg-slate-50 dark:bg-slate-800/50">
                    <summary class="flex min-h-11 cursor-pointer list-none items-center gap-2 rounded-xl p-2.5 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary [&::-webkit-details-marker]:hidden">
                        <span class="flex min-w-0 flex-1 flex-wrap items-baseline gap-x-2 gap-y-1 text-xs">
                            <time datetime="{{ $hari->first()['row']->tanggal->toDateString() }}" class="font-semibold text-slate-700 dark:text-slate-200">{{ $hari->first()['row']->tanggal->copy()->locale('id')->translatedFormat('j M Y') }}</time>
                            <span class="text-slate-600 dark:text-slate-400">{{ $hari->count() }} kegiatan</span>
                            @if($tambah > 0)<span class="font-bold text-emerald-700 dark:text-emerald-300">+{{ $tambah }}</span>@endif
                            @if($kurang < 0)<span class="font-bold text-rose-700 dark:text-rose-300">{{ $kurang }}</span>@endif
                            @if($tambah === 0 && $kurang === 0)<span class="font-semibold text-slate-600 dark:text-slate-400">0 poin</span>@endif
                        </span>
                        <i data-lucide="chevron-down" class="h-4 w-4 shrink-0 text-slate-500 group-open:rotate-180" aria-hidden="true"></i>
                    </summary>
                    <ul class="divide-y divide-slate-200 border-t border-slate-200 px-2.5 dark:divide-slate-700 dark:border-slate-700">
                        @foreach($hari as $entry)
                            <li class="flex items-start gap-2 py-2.5 text-xs">
                                <span class="min-w-0 flex-1 font-semibold text-slate-700 dark:text-slate-200 [overflow-wrap:anywhere]">{{ $entry['row']->aturan?->aturan ?? '-' }}</span>
                                <span class="shrink-0 font-bold {{ $entry['delta'] > 0 ? 'text-emerald-700 dark:text-emerald-300' : ($entry['delta'] < 0 ? 'text-rose-700 dark:text-rose-300' : 'text-slate-600 dark:text-slate-400') }}">{{ $entry['delta'] > 0 ? '+' : '' }}{{ $entry['delta'] }}</span>
                            </li>
                        @endforeach
                    </ul>
                </details>
                @endforeach
            </div>
            @else
            <div class="flex flex-col items-center justify-center text-center text-slate-400 py-6">
                <i data-lucide="sparkles" class="w-6 h-6 mx-auto mb-2 opacity-40"></i>
                <p class="text-xs font-medium">Belum ada catatan poin. Pertahankan sikap baikmu!</p>
            </div>
            @endif
        </div>
        @else
        @php
            $p3Meta = ['prestasi' => ['Prestasi', 'emerald', 'award'], 'partisipasi' => ['Partisipasi', 'blue', 'handshake'], 'pelanggaran' => ['Pelanggaran', 'rose', 'triangle-alert']];
        @endphp
        <div class="rk-sel" style="--n:3">
            @foreach($p3Meta as $key => [$label, $w, $icon])
            <div>
                <div class="rk-h"><i data-lucide="{{ $icon }}" class="w-3.5 h-3.5 flex-none rk-{{ $w }}" aria-hidden="true"></i>{{ $label }}</div>
                <div class="rk-v rk-{{ $w }}">{{ $poin[$key] }}</div>
            </div>
            @endforeach
        </div>
        @endif
    </div>
</section>
