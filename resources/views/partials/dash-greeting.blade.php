@push('styles')
<style>
.edu-hero .sims-welcome{container:welcome / inline-size;position:relative;isolation:isolate;overflow:hidden;border-radius:16px;background:#fff;outline:1px solid #d5e4ff;outline-offset:-1px}
.edu-hero .sims-welcome::after{content:'';position:absolute;inset:auto 0 0;height:5px;background:linear-gradient(90deg,#1e3a8a 0 24%,#fbbc05 24% 38%,transparent 38%);pointer-events:none}
.edu-dashboard .card.edu-hero .google-accent-bar{background:linear-gradient(90deg,#1e3a8a 0 66%,#fff 66% 68%,#fbbc05 68%)}
/* Banner 3:1 dikunci; teks hanya di area kosong kiri (±32%) agar tidak menyentuh siswa. */
.sims-welcome .campus-scene{position:absolute;inset:0;z-index:-1;width:100%;height:100%;object-fit:cover;object-position:left center}
.sims-welcome .welcome-copy{box-sizing:border-box;display:flex;flex-direction:column;justify-content:flex-start;gap:clamp(5px,1cqw,10px);width:32%;height:33.333cqw;padding:clamp(10px,2.6cqw,34px) 0 0 3.2%;background:linear-gradient(90deg,#fff 70%,#fff0)}
.sims-welcome .welcome-copy h1{margin:0;color:#17346c!important;font-size:clamp(15px,2.9cqw,34px);font-weight:800;line-height:1.15;letter-spacing:-.025em}
.sims-welcome .welcome-name{display:block;color:#1d4ed8}
.sims-welcome .welcome-quote{margin:0;padding-left:clamp(6px,1cqw,10px);border-left:3px solid #fbbc05}
.sims-welcome .welcome-quote blockquote{color:#334a77!important;font-size:clamp(11px,1.3cqw,15px);font-weight:500;line-height:1.45;text-wrap:pretty}
.sims-welcome .welcome-quote figcaption{margin-top:2px;color:#1e3a8a!important;font-size:clamp(10px,1.05cqw,12px);font-weight:700}
@container welcome (max-width: 459px){
    .sims-welcome .welcome-copy{width:auto;height:auto;padding:18px 18px 4px;background:linear-gradient(#edf5ff,#fff)}
    .edu-hero .sims-welcome::after{inset:0 0 auto;height:4px;background:linear-gradient(90deg,#1e3a8a 70%,#fbbc05 70%)}
    .sims-welcome .welcome-copy h1{font-size:clamp(20px,5.2cqw,30px)}
    .sims-welcome .welcome-quote blockquote{font-size:13.5px}
    .sims-welcome .campus-scene{position:static;display:block;width:100%;height:auto;aspect-ratio:2/1;object-fit:cover;object-position:68% center;mask-image:linear-gradient(transparent,#000 22%)}
}
</style>
@endpush
{{-- Hero dashboard utama: Google education theme + tata letak widget --}}
<div class="card card-batik edu-hero relative overflow-hidden p-5 sm:p-6 mb-6">
    <div class="google-accent-bar" aria-hidden="true"></div>
    <div class="edu-hero-grid" aria-hidden="true"></div>
    <div class="relative z-10 grid gap-5 xl:grid-cols-[minmax(0,1fr)_340px]">
        <div class="min-w-0 pt-1">
            <div class="mb-4 flex flex-wrap items-center gap-2">
                <span class="google-chip">
                    <span class="google-dot blue"></span>
                    Dashboard SIMS
                </span>
                <span class="google-chip">
                    <span class="google-dot yellow"></span>
                    {{ auth()->user()?->roleLabel() ?? ucfirst((string) $access) }}
                </span>
                @if($semester)
                <span class="google-chip">
                    <span class="google-dot yellow"></span>
                    Semester {{ $semester->semester }} / {{ $semester->tahun }}
                </span>
                @endif
            </div>

            <div class="sims-welcome">
                <div class="welcome-copy">
                    <h1><span class="js-salam-text">{{ $salam }}</span>, <span class="welcome-name">{{ $nama }}</span></h1>
                    <figure class="welcome-quote">
                        <blockquote>“{{ $kataTeks }}”</blockquote>
                        @if($kataPenulis)<figcaption>— {{ $kataPenulis }}</figcaption>@endif
                    </figure>
                </div>
                <img class="campus-scene" src="{{ asset('images/sims-dashboard-banner.webp') }}" alt="" width="1620" height="540" fetchpriority="high">
            </div>

            @if($access === 'orangtua' && $siswaWidget)
            <div class="mt-4 inline-flex max-w-full items-center gap-2 rounded-2xl bg-blue-50 px-3 py-2 text-xs font-bold text-blue-700 ring-1 ring-blue-100 dark:bg-blue-500/10 dark:text-blue-200 dark:ring-blue-400/20">
                <i data-lucide="user-round" class="w-4 h-4 flex-shrink-0"></i>
                <span class="truncate">Memantau {{ $siswaWidget['siswa']->nama }} - Kelas {{ $siswaWidget['siswa']->kelas ? $siswaWidget['siswa']->kelas->tingkat . $siswaWidget['siswa']->kelas->kelas : '-' }}</span>
            </div>
            @endif
        </div>

        <div class="google-side-panel">
            <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-1">
                <div class="google-info-card">
                    <span class="google-icon-box" style="background:#ffcf33;color:#142e65"><i data-lucide="layers-3" class="w-4 h-4"></i></span>
                    <div class="min-w-0">
                        <p class="text-[10px] font-bold uppercase text-slate-400">Data Inti</p>
                        <p class="truncate text-xs font-extrabold text-slate-700 dark:text-slate-100">{{ number_format($totalSiswa) }} siswa, {{ number_format($totalGuru) }} guru</p>
                    </div>
                </div>
            <div class="rounded-2xl bg-white px-4 py-3 text-slate-800 shadow-sm ring-1 ring-slate-200 dark:bg-slate-950/70 dark:text-white dark:ring-slate-700">
                <div class="flex items-center justify-between gap-3">
                    <div>
                        <p class="text-[10px] font-bold uppercase text-slate-400">Kontrol Dashboard</p>
                        <p class="text-sm font-extrabold">Atur Widget</p>
                    </div>
                    <div class="flex items-center gap-2">
                        <button type="button" x-show="editing" x-cloak @click="reset()"
                                class="inline-flex h-9 w-9 items-center justify-center rounded-xl bg-slate-100 text-slate-700 transition hover:bg-slate-200 dark:bg-white/10 dark:text-white dark:hover:bg-white/20" title="Reset tata letak">
                            <i data-lucide="rotate-ccw" class="w-4 h-4"></i>
                        </button>
                        <button type="button" @click="toggle()"
                                class="inline-flex items-center gap-2 rounded-xl bg-blue-600 px-3 py-2 text-xs font-extrabold text-white transition hover:bg-blue-700">
                            <i data-lucide="layout-dashboard" class="w-4 h-4" x-show="!editing"></i>
                            <i data-lucide="check" class="w-4 h-4" x-show="editing" x-cloak></i>
                            <span x-text="editing ? 'Selesai' : 'Tata Letak'"></span>
                        </button>
                    </div>
                </div>
                <p class="mt-2 text-xs leading-relaxed text-slate-500 dark:text-slate-400" x-show="editing" x-cloak>Seret, ciutkan, atau sembunyikan kartu sesuai alur kerja harian.</p>
            </div>
            </div>
        </div>
    </div>
</div>
