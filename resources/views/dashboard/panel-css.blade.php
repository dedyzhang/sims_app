{{-- Gaya panel putih dashboard semua peran (rk-*) dan kalender kehadiran (kh-*). Sekali per halaman. --}}
@once
@push('styles')
<style>
.rk-pn { display:flex; flex-direction:column; container-type:inline-size; min-width:0; background:#fff; border:1px solid #e6ebf2; border-radius:18px; padding:14px; box-shadow:0 1px 3px rgba(15,23,42,.06); color:#0f172a; }
.dark .rk-pn { background:#0f172a; border-color:#1e293b; color:#e2e8f0; }
a.rk-pn, .rk-q { -webkit-tap-highlight-color:transparent; }
a.rk-pn:active, .rk-q:active { background:color-mix(in srgb, var(--cp) 6%, #fff); }
.dark a.rk-pn:active, .dark .rk-q:active { background:#1e293b; }
a.rk-pn:focus-visible, .rk-q:focus-visible { outline:2px solid var(--cp); outline-offset:2px; }
.rk-head { display:flex; align-items:flex-start; justify-content:space-between; gap:8px; }
.rk-judul { font-size:14px; font-weight:800; line-height:1.25; color:#0f172a; }
.dark .rk-judul { color:#f1f5f9; }
.rk-semester { margin-top:2px; font-size:11.5px; color:#64748b; }
.rk-semester b { color:var(--cp); font-weight:700; }
.dark .rk-semester { color:#94a3b8; }
.dark .rk-semester b { color:color-mix(in srgb, var(--cp) 55%, white); }
.rk-lihat { flex:none; font-size:11.5px; font-weight:700; color:var(--cp); }
.dark .rk-lihat { color:color-mix(in srgb, var(--cp) 55%, white); }
.rk-strip { display:grid; margin-block:auto; padding-top:8px; }
.rk-strip > div { min-width:0; text-align:center; padding:2px 4px; border-left:1px solid #eef2f6; }
.rk-strip > div:first-child { border-left:0; }
.dark .rk-strip > div { border-color:#1e293b; }
.rk-strip svg { display:block; width:46px; height:38px; margin:0 auto 2px; }
.rk-n { display:block; font-size:22px; font-weight:800; letter-spacing:-.02em; line-height:1.1; }
.rk-c { display:block; font-size:11.5px; font-weight:600; color:#64748b; }
.dark .rk-c { color:#94a3b8; }
.rk-n-guru { color:color-mix(in srgb, var(--cps) 80%, black); }
.rk-n-kelas { color:color-mix(in srgb, var(--ca) 80%, black); }
.rk-n-siswa { color:color-mix(in srgb, var(--cp) 78%, black); }
.dark :is(.rk-n-guru, .rk-n-kelas, .rk-n-siswa) { color:#f1f5f9; }
.rk-besar { display:flex; flex-wrap:wrap; align-items:baseline; gap:2px 6px; margin-top:6px; }
.rk-hadir { font-size:30px; font-weight:800; letter-spacing:-.02em; line-height:1; color:#059669; }
.rk-dari { font-size:14px; font-weight:700; color:#94a3b8; }
.rk-ket { font-size:11.5px; color:#64748b; }
.dark .rk-hadir { color:#34d399; }
.dark .rk-ket { color:#94a3b8; }
.rk-bar { display:flex; height:9px; margin:10px 0 12px; border-radius:999px; overflow:hidden; background:#e2e8f0; }
.rk-bar > span { display:block; height:100%; }
.rk-bar > span + span { box-shadow:inset 2px 0 0 #fff; }
.dark .rk-bar { background:#1e293b; }
.dark .rk-bar > span + span { box-shadow:inset 2px 0 0 #0f172a; }
.rk-tri { display:grid; gap:8px; }
.rk-tri > div, .rk-q { min-width:0; }
.rk-h { display:flex; align-items:center; gap:5px; font-size:11px; font-weight:700; line-height:1.2; color:#475569; }
.dark .rk-h { color:#cbd5e1; }
.rk-dot { width:8px; height:8px; flex:none; border-radius:50%; }
.rk-warna-tepat { background:#10b981; } .rk-warna-terlambat { background:#f59e0b; } .rk-warna-tidak-hadir { background:#f43f5e; } .rk-warna-belum { background:#cbd5e1; }
.dark .rk-warna-belum { background:#475569; }
.rk-v { margin-top:3px; font-size:18px; font-weight:800; line-height:1.15; }
.rk-v small { font-size:11px; font-weight:600; color:#94a3b8; }
.rk-s { margin-top:1px; font-size:10.5px; line-height:1.3; color:#94a3b8; }
.rk-quad { display:grid; grid-template-columns:1fr 1fr; margin-top:4px; }
.rk-q { display:block; padding:10px 10px 10px 0; border-radius:10px; }
.rk-q:nth-child(2n) { padding-left:12px; padding-right:0; border-left:1px solid #eef2f6; border-radius:0 10px 10px 0; }
.rk-q:nth-child(n+3) { border-top:1px solid #eef2f6; }
.dark .rk-q { border-color:#1e293b; }
.rk-q .rk-h { font-size:11.5px; }
.rk-q .rk-s { white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
/* Panel lebar (Sarpras selebar penuh di laptop): 4 kotak sebaris. */
@container (min-width: 560px) {
    .rk-quad { grid-template-columns:none; grid-auto-flow:column; grid-auto-columns:minmax(0,1fr); margin-block:auto; }
    .rk-q, .rk-q:nth-child(2n), .rk-q:nth-child(n+3) { padding:6px 14px; border-top:0; border-left:1px solid #eef2f6; border-radius:10px; }
    .rk-q:first-child { padding-left:0; border-left:0; }
    .dark .rk-q { border-color:#1e293b; }
}
.rk-badge { display:inline-grid; place-items:center; min-width:16px; height:16px; padding:0 4px; border-radius:999px; background:#f43f5e; color:#fff; font-size:9.5px; font-weight:800; }
.rk-emerald { color:#059669; } .rk-amber { color:#d97706; } .rk-rose { color:#f43f5e; } .rk-slate { color:#334155; } .rk-blue { color:#3b82f6; } .rk-cp { color:var(--cp); }
.dark .rk-emerald { color:#34d399; } .dark .rk-amber { color:#fbbf24; } .dark .rk-rose { color:#fb7185; } .dark .rk-slate { color:#e2e8f0; } .dark .rk-blue { color:#60a5fa; } .dark .rk-cp { color:color-mix(in srgb, var(--cp) 55%, white); }

/* ===== Panel per peran ===== */
/* Panel berdampingan sama tinggi */
.edu-dashboard:not(.dash-editing) .dash-content:has(> .rk-pn) { height:100%; }
.rk-chip { flex:none; padding:4px 10px; border-radius:999px; font-size:11px; font-weight:800; white-space:nowrap; background:color-mix(in srgb, var(--ca) 18%, #fff); color:color-mix(in srgb, var(--ca) 55%, black); }
.dark .rk-chip { background:color-mix(in srgb, var(--ca) 22%, #0f172a); color:color-mix(in srgb, var(--ca) 45%, white); }
.rk-lihat { white-space:nowrap; }
a.rk-lihat:hover { text-decoration:underline; }
a.rk-lihat:focus-visible, .rk-tombol:focus-visible, .rk-taut:focus-visible { outline:2px solid var(--cp); outline-offset:2px; border-radius:6px; }
.rk-sub { margin:4px 0 6px; font-size:10.5px; font-weight:800; letter-spacing:.05em; text-transform:uppercase; color:#94a3b8; }
.rk-tombol { display:inline-flex; align-self:flex-start; align-items:center; gap:6px; min-height:36px; margin-top:12px; padding:7px 14px; border-radius:11px; font-size:12px; font-weight:800; background:var(--cp); color:#fff; }
.rk-tombol:hover { filter:brightness(1.06); }
.rk-taut { color:var(--cp); text-decoration:underline; text-underline-offset:2px; }
.dark .rk-taut { color:color-mix(in srgb, var(--cp) 55%, white); }
.rk-kosong { display:flex; flex:1; flex-direction:column; align-items:center; justify-content:center; gap:4px; padding:22px 8px; text-align:center; font-size:13px; font-weight:600; color:#64748b; }
.rk-kosong small { font-size:11.5px; font-weight:500; color:#94a3b8; }
.dark .rk-kosong { color:#94a3b8; }
/* Sel berjajar dengan garis pemisah */
.rk-sel { display:grid; grid-template-columns:repeat(var(--n,2),minmax(0,1fr)); margin-top:10px; }
.rk-sel > div { min-width:0; padding:4px 10px; border-left:1px solid #eef2f6; }
.rk-sel > div:first-child { padding-left:0; border-left:0; }
.dark .rk-sel > div { border-color:#1e293b; }
.rk-sel .rk-bar { height:7px; margin:7px 0 4px; }
.rk-sel .rk-s { font-size:11px; color:#64748b; }
.dark .rk-sel .rk-s { color:#94a3b8; }
@container (max-width: 420px) {
    .rk-sel.is-empat { grid-template-columns:repeat(2,minmax(0,1fr)); }
    .rk-sel.is-empat > div:nth-child(3) { padding-left:0; border-left:0; }
    .rk-sel.is-empat > div:nth-child(n+3) { margin-top:8px; padding-top:10px; border-top:1px solid #eef2f6; }
    .dark .rk-sel.is-empat > div:nth-child(n+3) { border-color:#1e293b; }
}
/* Dua bagian di dalam satu panel */
.rk-duo { display:grid; gap:14px; margin-top:6px; }
.rk-duo > * { min-width:0; }
@container (min-width: 480px) {
    .rk-duo.is-dua { grid-template-columns:repeat(2,minmax(0,1fr)); }
    .rk-duo.is-dua > * + * { padding-left:14px; border-left:1px solid #eef2f6; }
    .dark .rk-duo.is-dua > * + * { border-color:#1e293b; }
}
/* Baris pekerjaan yang menunggu */
.rk-baris { display:flex; align-items:center; gap:10px; padding:10px 0; border-top:1px solid #eef2f6; }
.rk-baris:first-child { border-top:0; }
.dark .rk-baris { border-color:#1e293b; }
.rk-baris-ikon { display:grid; place-items:center; flex:none; width:34px; height:34px; border-radius:11px; background:#fef3c7; color:#b45309; }
.rk-baris-ikon.is-biru { background:#e0f2fe; color:#0369a1; }
.rk-baris-ikon.is-beres { background:#d1fae5; color:#047857; }
.dark .rk-baris-ikon { background:#1e293b; color:#fbbf24; }
.dark .rk-baris-ikon.is-biru { color:#7dd3fc; } .dark .rk-baris-ikon.is-beres { color:#34d399; }
.rk-baris-isi { flex:1; min-width:0; }
.rk-baris-isi b { display:block; font-size:12.5px; font-weight:700; line-height:1.3; }
.rk-baris-isi span { font-size:11px; color:#64748b; }
.dark .rk-baris-isi span { color:#94a3b8; }
.rk-baris-n { flex:none; font-size:20px; font-weight:800; line-height:1; color:#b45309; }
.dark .rk-baris-n { color:#fbbf24; }
/* Daftar jadwal */
.rk-jd { margin:8px 0 0; padding:0; list-style:none; }
.rk-jd > li { display:grid; grid-template-columns:48px minmax(0,1fr) auto; align-items:center; gap:10px; padding:9px 8px; border-top:1px solid #eef2f6; }
.rk-jd > li:first-child { border-top:0; }
.dark .rk-jd > li { border-color:#1e293b; }
.rk-jd time, .rk-jd .rk-jd-jam { display:block; text-align:right; font-size:13px; font-weight:800; line-height:1.15; font-variant-numeric:tabular-nums; }
.rk-jd .rk-jd-jam small { display:block; font-size:10.5px; font-weight:600; color:#94a3b8; }
.rk-jd-isi b { display:block; font-size:13px; font-weight:700; line-height:1.3; overflow-wrap:anywhere; }
.rk-jd-isi span { display:block; font-size:11px; line-height:1.35; color:#64748b; overflow-wrap:anywhere; }
.dark .rk-jd-isi span { color:#94a3b8; }
.rk-jd-st { display:flex; flex-direction:column; align-items:flex-end; gap:3px; font-size:10.5px; font-weight:700; white-space:nowrap; color:#64748b; }
.rk-jd > li.is-done .rk-jd-jam, .rk-jd > li.is-done .rk-jd-isi { opacity:.8; }
.rk-jd > li.is-live { border-top-color:transparent; border-radius:12px; background:color-mix(in srgb, var(--cp) 9%, #fff); box-shadow:inset 3px 0 0 var(--cp); }
.rk-jd > li.is-live + li { border-top-color:transparent; }
.dark .rk-jd > li.is-live { background:color-mix(in srgb, var(--cp) 24%, #0f172a); }
.rk-bdg { display:inline-block; padding:2px 8px; border-radius:999px; font-size:10.5px; font-weight:800; }
.rk-bdg.is-live { background:var(--cp); color:#fff; } .rk-bdg.is-next { background:#fef3c7; color:#92400e; }
/* Kalender kehadiran: selalu selebar panel */
.kh-kal { display:grid; grid-template-columns:repeat(7,minmax(0,1fr)); gap:5px; width:100%; margin-top:10px; }
.kh-kal > i { font-style:normal; font-size:10px; font-weight:800; text-align:center; color:#94a3b8; }
.kh-tgl { display:flex; flex-direction:column; align-items:center; justify-content:center; height:38px; min-width:0; border-radius:9px; font-size:12px; font-weight:700; line-height:1.05; background:#f1f5f9; color:#475569; }
.kh-tgl small { margin-top:1px; font-size:9px; font-weight:800; }
.kh-tgl.is-redup { background:#f8fafc; color:#94a3b8; }
.dark .kh-tgl { background:#1e293b; color:#cbd5e1; } .dark .kh-tgl.is-redup { background:#131d31; color:#64748b; }
.kh-tgl.is-kini { outline:2px solid var(--cp); outline-offset:1px; }
.kh-tgl[aria-pressed="true"] { box-shadow:0 0 0 2px #fff, 0 0 0 4px var(--cp); }
.dark .kh-tgl[aria-pressed="true"] { box-shadow:0 0 0 2px #0f172a, 0 0 0 4px color-mix(in srgb, var(--cp) 55%, white); }
.kh-tgl:focus-visible { outline:2px solid var(--cp); outline-offset:3px; }
:is(.kh-tgl, .rk-bar > span, .rk-dot):is(.kh-tepat) { background:#059669; color:#fff; }
:is(.kh-tgl, .rk-bar > span, .rk-dot):is(.kh-telat, .kh-izin-siswa) { background:#f59e0b; color:#3b2500; }
:is(.kh-tgl, .rk-bar > span, .rk-dot):is(.kh-izin) { background:#7c3aed; color:#fff; }
:is(.kh-tgl, .rk-bar > span, .rk-dot):is(.kh-sakit) { background:#2563eb; color:#fff; }
:is(.kh-tgl, .rk-bar > span, .rk-dot):is(.kh-alpa) { background:#e11d48; color:#fff; }
.kh-ket { min-height:18px; margin-top:8px; font-size:11.5px; font-weight:600; color:#475569; }
.dark .kh-ket { color:#cbd5e1; }
@container (max-width: 420px) { .kh-ket { min-height:35px; } } /* dua baris: isi di bawahnya tidak melompat saat tanggal dipilih */
.kh-leg { display:grid; grid-template-columns:1fr 1fr; gap:6px 14px; font-size:11.5px; color:#475569; }
.kh-leg > div { display:flex; align-items:center; gap:6px; min-width:0; }
.kh-leg b { margin-left:auto; color:#0f172a; }
.dark .kh-leg { color:#cbd5e1; } .dark .kh-leg b { color:#f1f5f9; }
@container (min-width: 520px) {
    .kh-leg { display:flex; flex-wrap:wrap; justify-content:space-between; gap:6px 18px; }
    .kh-leg b { margin-left:2px; }
}
/* Papan peringkat */
.rk-pod { display:grid; grid-template-columns:repeat(3,minmax(0,1fr)); align-items:end; gap:10px; margin-top:10px; }
.rk-pod > div { min-width:0; padding:10px 6px; border-radius:14px 14px 6px 6px; text-align:center; background:#f8fafc; }
.rk-pod > .is-satu { padding-top:20px; padding-bottom:16px; background:color-mix(in srgb, var(--ca) 16%, #fff); }
.dark .rk-pod > div { background:#1e293b; } .dark .rk-pod > .is-satu { background:color-mix(in srgb, var(--ca) 24%, #0f172a); }
.rk-pod-m { display:block; font-size:22px; line-height:1.2; }
.rk-pod-n { display:block; font-size:12px; font-weight:700; line-height:1.3; overflow-wrap:anywhere; }
.rk-pod small { display:block; font-size:11px; color:#64748b; }
.dark .rk-pod small { color:#94a3b8; }
</style>
@endpush
@endonce
