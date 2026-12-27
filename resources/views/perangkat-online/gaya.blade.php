@once
@push('styles')
<style>
.sp-btn { display:inline-flex; align-items:center; justify-content:center; gap:6px; min-height:40px; padding:0 14px; border:1px solid #cbd5e1; border-radius:11px; font-size:.8125rem; font-weight:600; color:#334155; background:#fff; white-space:nowrap; }
.sp-btn:hover { background:#f8fafc; }
.sp-btn:disabled { opacity:.55; cursor:default; }
.sp-btn:focus-visible, .sp-ah:focus-visible, .sp-rail a:focus-visible { outline:2px solid var(--cp); outline-offset:2px; }
.dark .sp-btn { background:#0f172a; border-color:#475569; color:#cbd5e1; }
.dark .sp-btn:hover { background:#1e293b; }
.sp-btn.sp-on { background:color-mix(in srgb, var(--cp) 16%, #fff); border-color:var(--cp); color:#1e293b; }
.dark .sp-btn.sp-on { background:color-mix(in srgb, var(--cp) 35%, #0f172a); color:#fff; }
.sp-utama { min-height:44px; }
.sp-chip { display:inline-block; border-radius:7px; padding:2px 8px; font-size:.75rem; font-weight:600; background:#eef2f6; color:#475569; white-space:nowrap; }
.sp-chip.sp-ok { background:color-mix(in srgb, var(--cp) 16%, #fff); color:#1e293b; }
.sp-chip.sp-kurang { background:#fef3c7; color:#78350f; }
.dark .sp-chip { background:#334155; color:#e2e8f0; }
.dark .sp-chip.sp-ok { background:color-mix(in srgb, var(--cp) 35%, #0f172a); color:#fff; }
.dark .sp-chip.sp-kurang { background:#78350f; color:#fef3c7; }
.sp-info { border-radius:12px; padding:10px 14px; font-size:.875rem; color:#334155; background:color-mix(in srgb, var(--cp) 9%, #fff); }
.dark .sp-info { background:color-mix(in srgb, var(--cp) 20%, #0f172a); color:#e2e8f0; }
.sp-info.sp-buruk { background:#fee2e2; color:#7f1d1d; }
.dark .sp-info.sp-buruk { background:#7f1d1d; color:#fee2e2; }
.sp-info.sp-ingat { background:#fef3c7; color:#78350f; }
.dark .sp-info.sp-ingat { background:#78350f; color:#fef3c7; }
.sp-garis { border-color:#e2e8f0; }
.dark .sp-garis { border-color:#334155; }
.sp-bar { height:6px; border-radius:4px; background:#e2e8f0; overflow:hidden; }
.sp-bar i { display:block; height:100%; background:var(--cp); }
.dark .sp-bar { background:#334155; }
.sp-label { font-size:.8125rem; font-weight:600; color:#475569; }
.dark .sp-label { color:#cbd5e1; }
.sp-modal { max-width:560px; padding:20px 22px 22px; display:flex; flex-direction:column; gap:16px; }
.sp-tabel { width:100%; border-collapse:collapse; font-size:.875rem; }
.sp-tabel th { text-align:left; font-size:.8125rem; font-weight:600; color:#64748b; padding:8px; border-bottom:1px solid #e2e8f0; vertical-align:bottom; }
.sp-tabel td { padding:9px 8px; border-bottom:1px solid #f1f5f9; vertical-align:top; color:#334155; }
.sp-tabel .n { text-align:right; font-variant-numeric:tabular-nums; }
.sp-tabel .sp-grup td { font-weight:700; background:color-mix(in srgb, var(--cp) 9%, #fff); }
.sp-tabel .sp-jml td { font-weight:700; }
.sp-tabel .sp-submateri td { font-weight:600; color:#1e293b; background:#f8fafc; }
.dark .sp-tabel .sp-submateri td { color:#f1f5f9; background:#0f172a; }
.dark .sp-tabel th { color:#94a3b8; border-color:#334155; }
.dark .sp-tabel td { color:#cbd5e1; border-color:#334155; }
.dark .sp-tabel .sp-grup td { background:color-mix(in srgb, var(--cp) 25%, #0f172a); color:#fff; }
</style>
@endpush
@endonce
