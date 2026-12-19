{{-- Baris atas dashboard: tanggal & jam (selalu tampil) + pemilih tema. --}}
@once
@push('styles')
<style>
@media (max-width: 1279px) {
    .tema-label-text { position: absolute; width: 1px; height: 1px; overflow: hidden; clip: rect(0 0 0 0); white-space: nowrap; }
}
@media (max-width: 639px) {
    .tema-picker-row { width: 100%; }
    .tema-picker-row select { flex: 1; min-width: 0; }
}
</style>
@endpush
@endonce
<div class="mb-4 flex flex-wrap items-center justify-between gap-x-4 gap-y-2 text-sm">
<p class="inline-flex flex-wrap items-center gap-x-3 gap-y-1 font-semibold text-slate-700 dark:text-slate-200">
    <span class="inline-flex items-center gap-1.5"><i data-lucide="calendar-days" class="h-4 w-4 text-blue-700 dark:text-sky-300" aria-hidden="true"></i><span class="js-dash-date capitalize">{{ $tanggalHari }}</span></span>
    <span class="inline-flex items-center gap-1.5"><i data-lucide="clock-3" class="h-4 w-4 text-amber-500" aria-hidden="true"></i><span class="js-dash-clock tabular-nums">--:--:--</span> WIB</span>
</p>
<div x-data="dashboardThemePicker()" x-show="enabled" x-cloak data-save-url="{{ route('profile.preference.dashboard-theme') }}"
     class="tema-picker-row ml-auto flex flex-wrap items-center justify-end gap-x-2 gap-y-1">
    <label for="dashboard-theme-select" class="inline-flex items-center gap-1.5 font-semibold text-slate-700 dark:text-slate-200">
        <i data-lucide="book-open" class="h-4 w-4 text-blue-700 dark:text-sky-300" aria-hidden="true"></i>
        <span class="tema-label-text">Tema ruang belajar</span>
    </label>
    <select id="dashboard-theme-select" x-init="$el.value = saved" :disabled="Boolean(pending)"
            @change="choose($event.target.value).finally(() => { $event.target.value = saved })"
            class="min-h-10 rounded-xl border border-slate-300 bg-white py-1.5 pl-3 pr-8 text-sm text-slate-800 focus:border-blue-600 focus:ring-2 focus:ring-blue-600/20 disabled:cursor-wait dark:border-slate-600 dark:bg-slate-900 dark:text-slate-100">
        @foreach (\App\Models\UserPreference::DASHBOARD_THEME_LABELS as $id => $label)
            <option value="{{ $id }}">{{ $label }}</option>
        @endforeach
    </select>
    <p role="status" class="w-full text-right text-xs font-medium text-emerald-700 dark:text-emerald-300" x-show="pending || message" x-text="pending ? 'Menyimpan tema…' : message"></p>
    <p role="alert" class="w-full text-right text-xs font-medium text-rose-700 dark:text-rose-300" x-show="error" x-text="error"></p>
</div>
</div>
