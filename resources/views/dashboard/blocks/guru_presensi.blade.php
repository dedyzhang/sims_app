@php
    $guruPrsGuru = auth()->user()->guru;
    $guruPrsHariIni = $guruPrsGuru
        ? \App\Models\PresensiGuru::where('id_guru', $guruPrsGuru->uuid)->whereDate('tanggal', now()->toDateString())->first()
        : null;
    $guruPrsBatas = \App\Models\Setting::get('waktu_terlambat_guru', \App\Models\Setting::get('waktu_terlambat', '07:30'));
    $guruPrsWarna = ['hadir' => 'emerald', 'izin' => 'amber', 'sakit' => 'blue', 'alpa' => 'rose'];
    $guruPrsTelat = $guruPrsHariIni?->terlambat($guruPrsBatas);
@endphp
<div class="card p-5 h-full flex flex-col">
    <p class="mb-3 flex items-center gap-1.5 text-sm font-bold text-slate-800 dark:text-slate-100"><i data-lucide="user-check" class="h-4 w-4 text-blue-700 dark:text-sky-300"></i> Absensi Saya</p>
    @if($guruPrsHariIni)
        @php $sw = $guruPrsWarna[$guruPrsHariIni->status] ?? 'slate'; @endphp
        <div class="flex items-center gap-3">
            <span class="grid h-11 w-11 flex-shrink-0 place-items-center rounded-full bg-{{ $sw }}-100 text-{{ $sw }}-700 dark:bg-{{ $sw }}-900 dark:text-{{ $sw }}-300"><i data-lucide="{{ $guruPrsHariIni->status === 'hadir' ? 'check' : 'info' }}" class="h-5 w-5"></i></span>
            <div>
                <p class="text-lg font-extrabold text-slate-800 dark:text-slate-100">{{ \App\Models\PresensiGuru::STATUS[$guruPrsHariIni->status] ?? ucfirst($guruPrsHariIni->status) }}</p>
                @if($guruPrsHariIni->status === 'hadir' && $guruPrsHariIni->jam_masuk)
                <p class="text-xs font-semibold {{ $guruPrsTelat ? 'text-amber-700 dark:text-amber-300' : 'text-emerald-700 dark:text-emerald-300' }}">{{ $guruPrsTelat ? 'Terlambat' : 'Tepat waktu' }} · batas {{ $guruPrsBatas }}</p>
                @endif
            </div>
        </div>
        @if($guruPrsHariIni->status === 'hadir')
        <dl class="mt-4 grid grid-cols-2 gap-2 text-center tabular-nums">
            <div class="rounded-xl bg-slate-50 p-2 dark:bg-slate-800/60"><dt class="text-[11px] text-slate-500 dark:text-slate-400">Masuk</dt><dd class="text-sm font-bold text-slate-800 dark:text-slate-100">{{ $guruPrsHariIni->jam_masuk ? substr($guruPrsHariIni->jam_masuk, 0, 5) : '--:--' }}</dd></div>
            <div class="rounded-xl bg-slate-50 p-2 dark:bg-slate-800/60"><dt class="text-[11px] text-slate-500 dark:text-slate-400">Pulang</dt><dd class="text-sm font-bold text-slate-800 dark:text-slate-100">{{ $guruPrsHariIni->jam_pulang ? substr($guruPrsHariIni->jam_pulang, 0, 5) : '--:--' }}</dd></div>
        </dl>
        @endif
    @else
        <div class="flex items-center gap-3">
            <span class="grid h-11 w-11 flex-shrink-0 place-items-center rounded-full bg-slate-100 text-slate-500 dark:bg-slate-800 dark:text-slate-400"><i data-lucide="scan-face" class="h-5 w-5"></i></span>
            <div>
                <p class="text-lg font-extrabold text-slate-800 dark:text-slate-100">Belum presensi</p>
                <p class="text-xs text-slate-500 dark:text-slate-400">Batas masuk pukul {{ $guruPrsBatas }}</p>
            </div>
        </div>
    @endif
    @if(Route::has('presensi-guru.self'))
    <a href="{{ route('presensi-guru.self') }}" class="mt-auto inline-flex min-h-10 items-center justify-center gap-1 rounded-xl pt-4 text-xs font-semibold text-blue-700 hover:underline dark:text-sky-300">Lihat riwayat absensi <i data-lucide="arrow-right" class="h-3.5 w-3.5"></i></a>
    @endif
</div>
