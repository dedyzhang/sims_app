@push('styles')
<style>
.edu-hero .sims-welcome{container:welcome / inline-size;position:relative;isolation:isolate;overflow:hidden;border-radius:16px;background:#fff;outline:1px solid #d5e4ff;outline-offset:-1px}
.edu-hero .sims-welcome::after{content:'';position:absolute;inset:auto 0 0;height:5px;background:linear-gradient(90deg,#1e3a8a 0 24%,#fbbc05 24% 38%,transparent 38%);pointer-events:none}
.edu-dashboard .card.edu-hero .google-accent-bar{background:linear-gradient(90deg,#1e3a8a 0 66%,#fff 66% 68%,#fbbc05 68%)}
/* Banner 3:1 dikunci; teks hanya di area kosong kiri (±32%) agar tidak menyentuh siswa. */
.sims-welcome .campus-scene{position:absolute;inset:0;z-index:-1;width:100%;height:100%;object-fit:cover;object-position:right center}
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
    .sims-welcome .campus-scene{position:static;display:block;width:100%;height:auto;aspect-ratio:2/1;object-fit:cover;object-position:center;mask-image:linear-gradient(transparent,#000 22%)}
    /* Jendela laptop yang disempitkan (pakai mouse) tetap rata kanan; HP di tengah. */
    @media (hover:hover) and (pointer:fine){.sims-welcome .campus-scene{object-position:right center}}
}
</style>
@endpush
{{-- Hero dashboard utama: identitas sekolah dan data inti --}}
<div class="card card-batik edu-hero relative overflow-hidden p-5 sm:p-6 mb-6">
    <div class="google-accent-bar" aria-hidden="true"></div>
    <div class="edu-hero-grid" aria-hidden="true"></div>
    <div class="relative z-10 min-w-0">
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
                <span class="google-chip" title="Data Inti">
                    <i data-lucide="layers-3" class="w-4 h-4" aria-hidden="true"></i>
                    {{ number_format($totalSiswa) }} siswa, {{ number_format($totalGuru) }} guru
                </span>
                <button type="button" x-cloak x-show="hidden.length || collapsed.length" :disabled="saving" @click="reset()" class="google-chip">
                    Pulihkan tampilan awal
                </button>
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

        </div>
    </div>
</div>
