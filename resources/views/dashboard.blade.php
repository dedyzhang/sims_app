@extends('layouts.app')
@section('title', 'Dashboard')

@push('styles')
<link rel="stylesheet" href="{{ asset('css/dashboard-themes.css') }}">
<style>
    /* Ilustrasi kartu — animatif & interaktif */
    .ill { transition: transform .4s cubic-bezier(.2,.8,.2,1); transform-origin: center bottom; will-change: transform; }
    .group:hover .ill { transform: scale(1.07); }
    .ill-bob { animation: illBob 3.2s ease-in-out infinite; }
    .group:hover .ill-bob { animation-duration: 1.6s; }
    @keyframes illBob { 0%,100%{ transform: translateY(0); } 50%{ transform: translateY(-4px); } }
    .ill-glow { transform-box: fill-box; transform-origin: center; animation: illGlow 2s ease-in-out infinite; }
    @keyframes illGlow { 0%,100%{ opacity:.85; transform: scale(1); } 50%{ opacity:1; transform: scale(1.15); } }
    .ill-tw1 { animation: illTw 2.2s ease-in-out infinite; }
    .ill-tw2 { animation: illTw 2.6s ease-in-out infinite .4s; }
    @keyframes illTw { 0%,100%{ opacity:.35; } 50%{ opacity:1; } }
    .ill-flag { transform-box: fill-box; transform-origin: left center; animation: illFlag 1.6s ease-in-out infinite; }
    @keyframes illFlag { 0%,100%{ transform: scaleX(1); } 50%{ transform: scaleX(.74); } }
    .ill-w1,.ill-w2,.ill-w3,.ill-w4 { animation: illWin 2.4s ease-in-out infinite; }
    .ill-w2 { animation-delay:.3s; } .ill-w3 { animation-delay:.6s; } .ill-w4 { animation-delay:.9s; }
    @keyframes illWin { 0%,100%{ opacity:.45; } 50%{ opacity:1; } }
    @media (prefers-reduced-motion: reduce) {
        .ill-bob,.ill-glow,.ill-tw1,.ill-tw2,.ill-flag,.ill-w1,.ill-w2,.ill-w3,.ill-w4 { animation: none; }
    }

    /* ===== Kutipan harian: minimalis & modern ===== */
    .motiv-card { animation: motivIn .55s cubic-bezier(.2,.8,.2,1) both; }
    .motiv-label { font-size: 10px; letter-spacing: .22em; }
    @keyframes motivIn { from { opacity: 0; transform: translateY(8px); } to { opacity: 1; transform: translateY(0); } }
    @media (prefers-reduced-motion: reduce) { .motiv-card { animation: none; } }
    /* ===== Dashboard Google Education Theme ===== */
    .edu-dashboard { position: relative; }
    .dashboard-theme-windows11 {
        --dash-card-radius: 14px;
        --dash-card-bg: color-mix(in srgb, white 88%, var(--cp) 12%);
        --dash-card-border: color-mix(in srgb, #dbeafe 72%, var(--cp) 28%);
        --dash-card-shadow: 0 10px 28px rgba(37, 99, 235, .10);
    }
    .dashboard-theme-windows11 .card-batik.edu-hero {
        border-radius: 18px !important;
        border-color: color-mix(in srgb, var(--cp) 24%, #dbeafe) !important;
        background:
            linear-gradient(135deg, rgba(255,255,255,.94), rgba(239,246,255,.82)),
            radial-gradient(circle at 12% 0%, color-mix(in srgb, var(--cp) 18%, transparent), transparent 34%),
            radial-gradient(circle at 90% 18%, rgba(20, 184, 166, .16), transparent 30%) !important;
        box-shadow: 0 18px 40px rgba(37, 99, 235, .13) !important;
    }
    .dashboard-theme-windows11 .google-accent-bar {
        height: 4px;
        background: linear-gradient(90deg, #2563eb, #38bdf8, #22c55e);
    }
    .dashboard-theme-windows11 .google-chip,
    .dashboard-theme-windows11 .google-info-card,
    .dashboard-theme-windows11 .google-side-panel {
        border-radius: 14px;
        border-color: var(--dash-card-border);
        background: rgba(255,255,255,.82);
        box-shadow: var(--dash-card-shadow);
        backdrop-filter: blur(12px);
    }
    .dashboard-theme-windows11 .dash-content > .card,
    .dashboard-theme-windows11 .dash-content > div:not([class*="card-batik"]):not(.edu-hero) {
        border-radius: var(--dash-card-radius);
        border-color: var(--dash-card-border);
        background: var(--dash-card-bg);
        box-shadow: var(--dash-card-shadow);
    }
    .dashboard-theme-macos {
        --dash-card-radius: 22px;
        --dash-card-bg: rgba(255,255,255,.72);
        --dash-card-border: rgba(255,255,255,.72);
        --dash-card-shadow: 0 20px 48px rgba(15, 23, 42, .12);
    }
    .dashboard-theme-macos .card-batik.edu-hero {
        padding-top: 2.75rem !important;
        border-radius: 26px !important;
        border-color: rgba(255,255,255,.72) !important;
        background:
            linear-gradient(135deg, rgba(255,255,255,.84), rgba(248,250,252,.58)),
            radial-gradient(circle at 18% 18%, rgba(96, 165, 250, .22), transparent 34%),
            radial-gradient(circle at 78% 0%, rgba(244, 114, 182, .18), transparent 28%),
            radial-gradient(circle at 88% 72%, rgba(52, 211, 153, .16), transparent 32%) !important;
        box-shadow: 0 26px 64px rgba(15, 23, 42, .16) !important;
        backdrop-filter: blur(18px);
    }
    .dashboard-theme-macos .card-batik.edu-hero::before {
        content: '';
        position: absolute;
        top: 1rem;
        left: 1.1rem;
        width: 3.25rem;
        height: .8rem;
        background:
            radial-gradient(circle at .4rem .4rem, #ff5f57 0 .31rem, transparent .33rem),
            radial-gradient(circle at 1.55rem .4rem, #ffbd2e 0 .31rem, transparent .33rem),
            radial-gradient(circle at 2.7rem .4rem, #28c840 0 .31rem, transparent .33rem);
        z-index: 2;
        pointer-events: none;
    }
    .dashboard-theme-macos .google-accent-bar { display: none; }
    .dashboard-theme-macos .google-chip,
    .dashboard-theme-macos .google-info-card,
    .dashboard-theme-macos .google-side-panel {
        border-radius: 20px;
        border-color: var(--dash-card-border);
        background: rgba(255,255,255,.64);
        box-shadow: 0 14px 34px rgba(15,23,42,.10);
        backdrop-filter: blur(18px);
    }
    .dashboard-theme-macos .dash-content > .card,
    .dashboard-theme-macos .dash-content > div:not([class*="card-batik"]):not(.edu-hero) {
        border-radius: var(--dash-card-radius);
        border-color: var(--dash-card-border);
        background: var(--dash-card-bg);
        box-shadow: var(--dash-card-shadow);
        backdrop-filter: blur(18px);
    }
    .dark .dashboard-theme-windows11 .card-batik.edu-hero,
    .dark .dashboard-theme-macos .card-batik.edu-hero {
        border-color: rgba(148, 163, 184, .18) !important;
        background:
            radial-gradient(circle at 20% 0%, color-mix(in srgb, var(--cp) 26%, transparent), transparent 34%),
            linear-gradient(135deg, rgba(15,23,42,.92), rgba(30,41,59,.72)) !important;
        box-shadow: 0 24px 58px rgba(2, 6, 23, .42) !important;
    }
    .dark .dashboard-theme-windows11 .google-chip,
    .dark .dashboard-theme-windows11 .google-info-card,
    .dark .dashboard-theme-windows11 .google-side-panel,
    .dark .dashboard-theme-macos .google-chip,
    .dark .dashboard-theme-macos .google-info-card,
    .dark .dashboard-theme-macos .google-side-panel,
    .dark .dashboard-theme-windows11 .dash-content > .card,
    .dark .dashboard-theme-windows11 .dash-content > div:not([class*="card-batik"]):not(.edu-hero),
    .dark .dashboard-theme-macos .dash-content > .card,
    .dark .dashboard-theme-macos .dash-content > div:not([class*="card-batik"]):not(.edu-hero) {
        border-color: rgba(148, 163, 184, .18);
        background: rgba(15, 23, 42, .72);
        box-shadow: 0 18px 42px rgba(2, 6, 23, .32);
    }
    .card-batik.edu-hero {
        border: 1px solid #e8eaed !important;
        background: #fff !important;
        box-shadow: 0 14px 32px rgba(60, 64, 67, .10) !important;
    }
    .dark .card-batik.edu-hero {
        border-color: rgba(148, 163, 184, .18) !important;
        background: #0f172a !important;
        box-shadow: 0 18px 45px rgba(2, 6, 23, .34) !important;
    }
    .edu-hero-grid {
        position: absolute; inset: 0; pointer-events: none; opacity: .08;
        background-image:
            linear-gradient(#4285F4 1px, transparent 1px),
            linear-gradient(90deg, #34A853 1px, transparent 1px);
        background-size: 32px 32px;
        mask-image: linear-gradient(120deg, transparent 0%, #000 18%, #000 64%, transparent 100%);
    }
    .dark .edu-hero-grid { opacity: .12; }
    .google-accent-bar {
        position: absolute; inset: 0 auto auto 0; height: 5px; width: 100%;
        background: linear-gradient(90deg, #4285F4 0 25%, #EA4335 25% 50%, #FBBC05 50% 75%, #34A853 75% 100%);
    }
    .google-chip {
        display: inline-flex; align-items: center; gap: .4rem;
        border-radius: 9999px; padding: .35rem .75rem;
        border: 1px solid #e8eaed; background: #fff;
        color: #3c4043; font-size: 11px; font-weight: 800;
        box-shadow: 0 1px 2px rgba(60,64,67,.08);
    }
    .dark .google-chip { background: rgba(15,23,42,.72); border-color: rgba(148,163,184,.2); color: #e2e8f0; box-shadow: none; }
    .google-dot { width: .55rem; height: .55rem; border-radius: 9999px; display: inline-block; flex-shrink: 0; }
    .google-dot.blue { background: #4285F4; }
    .google-dot.red { background: #EA4335; }
    .google-dot.yellow { background: #FBBC05; }
    .google-dot.green { background: #34A853; }
    .google-title span:nth-child(1) { color: #4285F4; }
    .google-title span:nth-child(2) { color: #EA4335; }
    .google-title span:nth-child(3) { color: #FBBC05; }
    .google-title span:nth-child(4) { color: #4285F4; }
    .google-title span:nth-child(5) { color: #34A853; }
    .google-title span:nth-child(6) { color: #EA4335; }
    .edu-salam-icon {
        width: 2.75rem; height: 2.75rem; display: grid; place-items: center;
        border-radius: 1rem; color: #fff;
        background: #4285F4;
        box-shadow: 0 10px 24px rgba(66, 133, 244, .22);
    }
    .google-side-panel {
        position: relative; overflow: hidden; border-radius: 1.25rem;
        padding: 1rem; background: #f8fafd;
        border: 1px solid #e8eaed;
    }
    .dark .google-side-panel { background: rgba(15,23,42,.62); border-color: rgba(148,163,184,.18); }
    .google-info-card {
        display: flex; align-items: center; gap: .75rem;
        min-height: 3.9rem; padding: .75rem .85rem;
        border-radius: 1rem; background: #fff;
        border: 1px solid #e8eaed;
        box-shadow: 0 1px 2px rgba(60,64,67,.08);
    }
    .dark .google-info-card { background: rgba(15,23,42,.72); border-color: rgba(148,163,184,.18); box-shadow: none; }
    .google-icon-box {
        width: 2.35rem; height: 2.35rem; display: grid; place-items: center;
        border-radius: .85rem; color: #fff; flex-shrink: 0;
    }
    .google-school-art {
        margin-top: .9rem; width: 100%; height: 82px; color: #4285F4;
    }
    .dark .google-school-art { color: #93c5fd; opacity: .9; }
    .edu-dashboard #dashGrid { gap: 1rem; }
    /* Blok yang isinya tampil lewat panel (ringkas-angka, analisis-siswa): hanya muncul saat Atur tata letak. */
    .edu-dashboard:not(.dash-editing) .dash-ringkas-kartu { display: none; }
    @media (min-width: 1024px) { .edu-dashboard #dashGrid { gap: 1.25rem; } }
    .edu-dashboard .dash-content > .card,
    .edu-dashboard .dash-content > div:not([class*="card-batik"]):not(.edu-hero) {
        border: 1px solid #e8eaed;
        box-shadow: 0 6px 18px rgba(60, 64, 67, .08);
        transition: transform .18s ease, box-shadow .18s ease, border-color .18s ease;
    }
    .edu-dashboard .dash-content > .card:hover,
    .edu-dashboard .dash-content > div:not([class*="card-batik"]):not(.edu-hero):hover {
        transform: translateY(-1px);
        border-color: #d2e3fc;
        box-shadow: 0 10px 24px rgba(60, 64, 67, .12);
    }
    .dark .edu-dashboard .dash-content > .card,
    .dark .edu-dashboard .dash-content > div:not([class*="card-batik"]):not(.edu-hero) {
        border-color: rgba(148, 163, 184, .18);
        box-shadow: 0 12px 26px rgba(2, 6, 23, .22);
    }
    .edu-dashboard .dash-content h2,
    .edu-dashboard .dash-content h3 { letter-spacing: 0; }
    /* ===== Tampilan Khusus Ringkasan Baru ===== */
    .card-siswa {
        background: linear-gradient(160deg, color-mix(in srgb, var(--cp) 18%, white), color-mix(in srgb, var(--cp) 6%, white)) !important;
        border-color: color-mix(in srgb, var(--cp) 12%, #e2e8f0) !important;
    }
    .dark .card-siswa {
        background: linear-gradient(160deg, #1e293b, #0f172a) !important;
        border-color: #334155 !important;
    }
    .card-siswa .text-title { color: color-mix(in srgb, var(--cp) 78%, black); }
    .card-siswa .text-sub { color: color-mix(in srgb, var(--cp) 62%, black); }

    /* ===== Kartu sambutan bermotif batik "Kawung" ===== */
    .card-batik {
        background: linear-gradient(120deg,
            color-mix(in srgb, var(--cp) 16%, white),
            color-mix(in srgb, var(--ca) 12%, white) 55%,
            color-mix(in srgb, var(--cps) 14%, white)) !important;
        border-color: color-mix(in srgb, var(--cp) 18%, #e2e8f0) !important;
    }
    .dark .card-batik {
        background: linear-gradient(120deg, #1e293b, #17233a 55%, #0f172a) !important;
        border-color: #334155 !important;
    }
    .dark .card-batik svg rect:first-of-type { opacity: .28 !important; }
    .dark .card-batik svg rect:last-of-type { opacity: .22 !important; }

    .card-guru {
        background: linear-gradient(160deg, color-mix(in srgb, var(--cps) 20%, white), color-mix(in srgb, var(--cps) 8%, white)) !important;
        border-color: color-mix(in srgb, var(--cps) 12%, #e2e8f0) !important;
    }
    .dark .card-guru {
        background: linear-gradient(160deg, #1e293b, #0f172a) !important;
        border-color: #334155 !important;
    }
    .card-guru .text-title { color: color-mix(in srgb, var(--cps) 80%, black); }
    .card-guru .text-sub { color: color-mix(in srgb, var(--cps) 64%, black); }

    .card-kelas {
        background: linear-gradient(160deg, color-mix(in srgb, var(--ca) 20%, white), color-mix(in srgb, var(--ca) 8%, white)) !important;
        border-color: color-mix(in srgb, var(--ca) 12%, #e2e8f0) !important;
    }
    .dark .card-kelas {
        background: linear-gradient(160deg, #1e293b, #0f172a) !important;
        border-color: #334155 !important;
    }
    .card-kelas .text-title { color: color-mix(in srgb, var(--ca) 80%, black); }
    .card-kelas .text-sub { color: color-mix(in srgb, var(--ca) 64%, black); }

    .dark .card-siswa .text-title, .dark .card-guru .text-title, .dark .card-kelas .text-title {
        color: #f1f5f9 !important;
    }
    .dark .card-siswa .text-sub, .dark .card-guru .text-sub, .dark .card-kelas .text-sub {
        color: #94a3b8 !important;
    }

    /* ===== Mode atur tata letak (drag & drop) ===== */
    .dash-block { position: relative; }
    .dash-handle { display: none; }
    .dash-editing .dash-block {
        border: 2px dashed color-mix(in srgb, var(--cp) 55%, transparent);
        border-radius: 22px; padding: .55rem; cursor: grab;
        background: color-mix(in srgb, var(--cp) 5%, transparent);
        transition: border-color .2s, background .2s;
    }
    .dash-editing .dash-block:hover { border-color: var(--cp); }
    .dash-editing .dash-handle {
        display: inline-flex; align-items: center; gap: .35rem;
        position: absolute; top: -.7rem; left: 1rem; z-index: 20;
        padding: .15rem .55rem; border-radius: 9999px;
        background: var(--cp); color: #fff; font-size: 11px; font-weight: 700;
        box-shadow: 0 4px 12px rgba(15,12,10,.18); user-select: none;
    }
    .dash-block.sortable-ghost { opacity: .4; }
    .dash-block.sortable-chosen { cursor: grabbing; }
    .dash-block.sortable-drag { box-shadow: 0 18px 40px rgba(15,12,10,.22); }
    /* matikan link saat sedang menyusun supaya tidak salah klik */
    .dash-editing .dash-block a { pointer-events: none; }

    /* tombol hapus/sembunyikan blok */
    .dash-remove { display: none; }
    .dash-editing .dash-remove {
        display: inline-flex; align-items: center; justify-content: center;
        position: absolute; top: -.7rem; right: 1rem; z-index: 21;
        width: 1.7rem; height: 1.7rem; border-radius: 9999px;
        background: #ef4444; color: #fff; cursor: pointer;
        box-shadow: 0 4px 12px rgba(15,12,10,.2); transition: transform .15s, background .15s;
    }
    .dash-editing .dash-remove:hover { transform: scale(1.12); }

    /* tombol ciutkan blok dashboard */
    .dash-collapse { display: none; }
    .dash-editing .dash-collapse {
        display: inline-flex; align-items: center; justify-content: center;
        position: absolute; top: -.7rem; right: 3.05rem; z-index: 21;
        width: 1.7rem; height: 1.7rem; border-radius: 9999px;
        background: #0f172a; color: #fff; cursor: pointer;
        box-shadow: 0 4px 12px rgba(15,12,10,.2); transition: transform .15s, background .15s;
    }
    .dash-editing .dash-collapse:hover { transform: scale(1.12); }
    .dash-collapsed .dash-content { display: none; }
    .dash-editing .dash-collapsed { min-height: 4.25rem; }
    .dash-collapsed-badge { display: none; }
    .dash-editing .dash-collapsed .dash-collapsed-badge {
        display: inline-block; position: absolute; bottom: .85rem; left: 1rem;
        z-index: 20; padding: .2rem .65rem; border-radius: 9999px;
        background: color-mix(in srgb, var(--cp) 12%, #fff); color: var(--cp);
        font-size: 11px; font-weight: 800; user-select: none;
    }
    .dark .dash-editing .dash-collapsed .dash-collapsed-badge { background: #1e293b; color: #cbd5e1; }

    /* blok yang disembunyikan */
    .dash-hidden { display: none; }
    .dash-editing .dash-hidden { display: block; opacity: .55; filter: grayscale(.6); }
    .dash-editing .dash-hidden .dash-remove { background: var(--cp); }
    .dash-hidden-badge { display: none; }
    .dash-editing .dash-hidden .dash-hidden-badge {
        display: inline-block; position: absolute; top: -.7rem; left: 50%; transform: translateX(-50%);
        z-index: 21; padding: .15rem .6rem; border-radius: 9999px;
        background: #64748b; color: #fff; font-size: 11px; font-weight: 700; user-select: none;
    }
</style>
@endpush

@section('content')
@php
    $access = auth()->user()?->access;
    $nama = auth()->user() ? auth()->user()->displayName() : 'Tamu';
    $tickerStats = \App\Support\TickerStats::raw();
    $totalSiswa = $stats['total_siswa'] ?? $tickerStats['siswa'];
    $totalGuru  = $stats['total_guru'] ?? $tickerStats['guru'];
    $totalKelas = $stats['total_kelas'] ?? $tickerStats['kelas'];
    $totalMapel = $tickerStats['mapel'];
    $siswaL = $stats['siswa_l'] ?? $tickerStats['siswaL'];
    $siswaP = $stats['siswa_p'] ?? $tickerStats['siswaP'];
    // $siswaL/$siswaP TIDAK dihitung di sini — hanya dipakai blok recent_komposisi, yg sudah
    // menghitungnya sendiri (dulu dobel: header + blok). Biar blok yg hitung sekali (admin saja).
    $pref = auth()->user()?->prefTampilan(); // memo per-instance (sudah dihitung di controller/layout)
    $motif = $pref->motif ?? 'botanical';
    $dashboardTheme = in_array($pref->dashboard_theme ?? 'windows11', ['windows11', 'macos', 'fluent', 'macos-minimal', 'bento'], true)
        ? $pref->dashboard_theme
        : 'windows11';
    $motifIcon = ['botanical'=>'flower-2','ocean'=>'waves','forest'=>'trees','sunset'=>'sunset','robot'=>'bot','space'=>'rocket','minimal'=>'circle','nightocean'=>'anchor','rainbow'=>'sparkles'][$motif] ?? 'flower-2';

    // Salam berdasarkan waktu + tanggal hari ini (Bahasa Indonesia)
    $now  = \Carbon\Carbon::now();
    $jam  = (int) $now->format('H');
    $salam     = $jam < 11 ? 'Selamat Pagi' : ($jam < 15 ? 'Selamat Siang' : ($jam < 18 ? 'Selamat Sore' : 'Selamat Malam'));
    $salamIcon = $jam < 11 ? 'sunrise' : ($jam < 15 ? 'sun' : ($jam < 18 ? 'sunset' : 'moon'));
    $tanggalHari = $now->locale('id')->isoFormat('dddd, D MMMM Y');

    // Pesan pendidikan Ki Hajar Dewantara, berganti setiap hari.
    // Sumber: Karya Ki Hadjar Dewantara Bagian Pertama: Pendidikan (MLPTS) dan kutipan Tamansiswa Pusat.
    $pesanKhd = [
        'Ing ngarsa sung tuladha: di depan memberi teladan.',
        'Ing madya mangun karsa: di tengah membangun semangat.',
        'Tut wuri handayani: di belakang memberi dorongan.',
        'Anak-anak hidup dan tumbuh sesuai kodratnya sendiri.',
        'Lawan Sastra Ngesti Mulya: dengan ilmu kita menuju kemuliaan.',
        'Ngerti, ngrasa, lan nglakoni: menyadari, menginsyafi, dan melakukan.',
        'Di mana ada kemerdekaan, di situ harus ada disiplin yang kuat.',
        'Dengan budi pekerti, tiap-tiap manusia berdiri sebagai manusia merdeka.',
    ];
    $kataTeks = $pesanKhd[$now->dayOfYear % count($pesanKhd)];
    $kataPenulis = 'Ki Hajar Dewantara';
@endphp

@if(auth()->user()->must_change_password)
<div class="mb-6 p-4 rounded-2xl bg-amber-50 dark:bg-amber-950/20 border border-amber-200 dark:border-amber-900/50 flex flex-col sm:flex-row sm:items-center justify-between gap-3 text-amber-800 dark:text-amber-200 text-sm">
    <div class="flex gap-3 items-start">
        <i data-lucide="shield-alert" class="w-5 h-5 flex-shrink-0 text-amber-600 dark:text-amber-400 mt-0.5"></i>
        <div>
            <p class="font-bold">Keamanan Akun: Harap Ganti Password Default Anda</p>
            <p class="text-xs text-amber-700/90 dark:text-amber-300/90 mt-0.5 leading-relaxed">
                Akun Anda saat ini menggunakan password default atau baru saja direset. Silakan ganti password lama demi keamanan data Anda.
            </p>
        </div>
    </div>
    <a href="{{ route('ganti.password') }}" class="flex-shrink-0 inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-amber-600 hover:bg-amber-700 text-white text-xs font-bold transition shadow-sm w-fit">
        <i data-lucide="key-round" class="w-3.5 h-3.5"></i> Ganti Password Sekarang
    </a>
</div>
@endif

@if(in_array($access, ['superadmin','admin','kepala']))
@php
    // Kehadiran pribadi (admin & kepala) + panel pemantauan kepala; lihat App\Support\DashboardPanel.
    $tambahan = \App\Support\DashboardPanel::pemantau($user);
    $allBlocks = [...\App\Support\DashboardPanel::ADMIN, ...$tambahan];
    $savedLayout = is_array($pref->dashboard_layout) ? $pref->dashboard_layout : [];
    $blockOrder  = array_values(array_unique(array_merge(
        array_values(array_intersect($savedLayout, $allBlocks)),
        $allBlocks
    )));
    $hiddenBlocks = is_array($pref->dashboard_hidden)
        ? array_values(array_intersect($pref->dashboard_hidden, $allBlocks))
        : [];
    $blockLabel = [
        'ringkasan_siswa' => 'Ringkasan Siswa',
        'ringkasan_guru'  => 'Ringkasan Guru',
        'ringkasan_kelas' => 'Ringkasan Kelas',
        'ringkasan_tahun' => 'Tahun Ajaran',
        'presensi_hadir'   => 'Presensi Guru: Hadir',
        'presensi_terlambat' => 'Presensi Guru: Terlambat',
        'presensi_tidak_hadir' => 'Presensi Guru: Izin/Sakit/Alpa',
        'presensi_belum'   => 'Presensi Guru: Belum Presensi',
        'sarpras_aset'    => 'Sarpras Total Aset',
        'sarpras_kerusakan' => 'Sarpras Laporan Kerusakan',
        'sarpras_peminjaman' => 'Sarpras Peminjaman Aktif',
        'sarpras_pengadaan' => 'Sarpras Pengadaan Pending',
        'recent_tingkat'  => 'Sebaran Siswa per Tingkat',
        'recent_komposisi' => 'Komposisi Jenis Kelamin',
        'sebaran'         => 'Grafik Sebaran Kelas',
        ...array_intersect_key(\App\Support\DashboardPanel::LABEL, array_flip($tambahan)),
    ];
    if (in_array('kesiswaan_hari_ini', $tambahan, true)) {
        $blockLabel['kesiswaan_hari_ini'] = 'Absensi Siswa Hari Ini';
    }
    if (in_array('guru_presensi', $tambahan, true)) {
        $blockLabel['guru_presensi'] = 'Hari Ini Saya';
    }
    $spans = [
        'ringkasan_siswa' => 'col-span-6 lg:col-span-3 dash-ringkas-kartu',
        'ringkasan_guru'  => 'col-span-6 lg:col-span-3 dash-ringkas-kartu',
        'ringkasan_kelas' => 'col-span-6 lg:col-span-3 dash-ringkas-kartu',
        'ringkasan_tahun' => 'col-span-6 lg:col-span-3 dash-ringkas-kartu',
        'presensi_hadir'   => 'col-span-6 lg:col-span-3 dash-ringkas-kartu',
        'presensi_terlambat' => 'col-span-6 lg:col-span-3 dash-ringkas-kartu',
        'presensi_tidak_hadir' => 'col-span-6 lg:col-span-3 dash-ringkas-kartu',
        'presensi_belum'   => 'col-span-6 lg:col-span-3 dash-ringkas-kartu',
        'sarpras_aset'    => 'col-span-6 lg:col-span-3 dash-ringkas-kartu',
        'sarpras_kerusakan' => 'col-span-6 lg:col-span-3 dash-ringkas-kartu',
        'sarpras_peminjaman' => 'col-span-6 lg:col-span-3 dash-ringkas-kartu',
        'sarpras_pengadaan' => 'col-span-6 lg:col-span-3 dash-ringkas-kartu',
        // 3 blok siswa tampil lewat panel Analisis Siswa (dashboard/analisis-siswa); bloknya hanya saat Atur tata letak.
        'recent_tingkat'  => 'col-span-12 lg:col-span-5 dash-ringkas-kartu',
        'recent_komposisi' => 'col-span-12 lg:col-span-7 dash-ringkas-kartu',
        'sebaran'         => 'col-span-12 dash-ringkas-kartu',
        ...array_fill_keys($tambahan, 'col-span-12 lg:col-span-4 dash-ringkas-kartu'),
    ];
    $tambahanTampil = array_values(array_diff($tambahan, $hiddenBlocks));
    $adaKehadiran = in_array('guru_kehadiran', $tambahanTampil, true);
    $adaPresensi = in_array('guru_presensi', $tambahanTampil, true);
    $kehadiranSaya = $adaKehadiran || $adaPresensi ? \App\Support\KehadiranGuru::bulanIni($user->guru) : null;
    // Kepala: panel pemantauan di samping kalender. Admin: kalender di samping Analisis Siswa.
    $panelKepala = array_values(array_diff($tambahanTampil, ['guru_kehadiran', 'guru_presensi']));
    $adaAnalisis = (bool) array_diff(['recent_komposisi', 'recent_tingkat', 'sebaran'], $hiddenBlocks);
    $kalenderDiAnalisis = $adaKehadiran && ! $panelKepala;
@endphp

<div x-data="dashLayout()" class="edu-dashboard dashboard-theme-{{ $dashboardTheme }}" :class="{ 'dash-editing': editing }">
    @include('dashboard.theme-picker')
    @include('partials.dash-greeting')
    @include('dashboard.menu-hp')
    @if($adaPresensi)
    <div class="mb-4 lg:mb-5" x-show="!editing">@include('dashboard.blocks.guru_presensi', ['prsJudul' => 'Hari Ini Saya'])</div>
    @endif
    {{-- 12 kartu angka (ringkasan/presensi/sarpras) tampil sebagai panel ringkas; kartu hanya muncul saat Atur tata letak --}}
    @if($panelKepala)
        @include('dashboard.ringkas-angka', ['rkHanya' => ['ringkasan', 'presensi']])
        <div data-panel-kepala class="grid grid-cols-1 gap-3 lg:gap-5 mb-4 lg:mb-5 {{ $adaKehadiran ? 'lg:grid-cols-12' : (count($panelKepala) > 1 ? 'lg:grid-cols-2' : '') }}" x-show="!editing">
            @if($adaKehadiran)
            <div class="min-w-0 lg:col-span-5">@include('dashboard.blocks.guru_kehadiran')</div>
            <div class="min-w-0 flex flex-col gap-3 lg:gap-5 lg:col-span-7">
            @endif
                @foreach($panelKepala as $block)
                <div class="min-w-0 flex-1">@include('dashboard.blocks.'.$block, ['khPengajuan' => false, 'tlDisiplin' => true])</div>
                @endforeach
            @if($adaKehadiran)
            </div>
            @endif
        </div>
        @include('dashboard.ringkas-angka', ['rkHanya' => ['sarpras']])
    @else
        @include('dashboard.ringkas-angka')
    @endif
    {{-- Komposisi + Siswa per Tingkat + Sebaran per Kelas dalam satu panel --}}
    @if($kalenderDiAnalisis)
    <div class="grid grid-cols-1 lg:grid-cols-12 lg:gap-x-5">
        <div class="min-w-0 mb-4 lg:mb-5 {{ $adaAnalisis ? 'lg:col-span-5' : 'lg:col-span-12' }}" x-show="!editing">@include('dashboard.blocks.guru_kehadiran')</div>
        @include('dashboard.analisis-siswa', ['anLebar' => 'lg:col-span-7'])
    </div>
    @else
    @include('dashboard.analisis-siswa')
    @endif
    {{-- Grid blok yang bisa di-drag --}}
    <div id="dashGrid" class="grid grid-cols-12 gap-5" x-ref="grid">
        @foreach($blockOrder as $block)
            @if(str_starts_with($block, 'sarpras_') && ! $sarpras)
                @continue
            @endif
            @if(str_starts_with($block, 'presensi_') && ! \App\Support\ModulAktif::aktif('absensi'))
                @continue
            @endif
            @include('partials.dash-block-item', ['blokPanel' => $tambahan, 'block' => $block, 'spans' => $spans, 'hiddenBlocks' => $hiddenBlocks, 'blockLabel' => $blockLabel, 'kelasStats' => $kelasStats ?? null])
        @endforeach
    </div>
</div>

@include('partials.sosmed-bar')

@elseif(in_array($access, ['siswa', 'orangtua']) && $siswaWidget)
{{-- ===== Siswa & orang tua: panel bergaya admin yang bisa disusun ulang ===== --}}
@php
    $siswa = $siswaWidget['siswa']; $jadwals = $siswaWidget['jadwals']; $hariIni = $siswaWidget['hariIni'];
    $absensiHariIni = $siswaWidget['absensiHariIni']; $rekapAbsensi = $siswaWidget['rekapAbsensi'];
    $persenHadir = $siswaWidget['persenHadir']; $kalenderBulan = $siswaWidget['kalenderBulan'];
    $offsetAwal = $siswaWidget['offsetAwal']; $streakHadir = $siswaWidget['streakHadir'];
    $jenisAturan = $siswaWidget['jenisAturan']; $poin = $siswaWidget['poin']; $podium = $siswaWidget['podium'];

    $allBlocks = \App\Support\DashboardPanel::siswa($jenisAturan);
    $blockOrder = \App\Support\DashboardPanel::urutkan($pref->dashboard_layout, $allBlocks);
    $hiddenBlocks = \App\Support\DashboardPanel::tersembunyi($pref->dashboard_hidden, $allBlocks);
    $blockLabel = \App\Support\DashboardPanel::LABEL;
    $spans = \App\Support\DashboardPanel::lebar($blockOrder, $hiddenBlocks);
@endphp

<div x-data="dashLayout()" class="edu-dashboard dashboard-theme-{{ $dashboardTheme }}" :class="{ 'dash-editing': editing }">
    @include('dashboard.theme-picker')
    @include('partials.dash-greeting')
    @include('dashboard.menu-hp')

    <div id="dashGrid" class="grid grid-cols-12 gap-5" x-ref="grid">
        @foreach($blockOrder as $block)
            @include('partials.dash-block-item', ['block' => $block, 'spans' => $spans, 'hiddenBlocks' => $hiddenBlocks, 'blockLabel' => $blockLabel])
        @endforeach
    </div>
</div>

@include('partials.sosmed-bar')

@else
{{-- ===== Semua peran lain: panel bergaya admin sesuai data guru, izin, dan modul aktif (App\Support\DashboardPanel) ===== --}}
@php
    $allBlocks = \App\Support\DashboardPanel::staf($user);
    $blockOrder = \App\Support\DashboardPanel::urutkan($pref?->dashboard_layout, $allBlocks);
    $hiddenBlocks = \App\Support\DashboardPanel::tersembunyi($pref?->dashboard_hidden, $allBlocks);
    $blockLabel = \App\Support\DashboardPanel::LABEL;
    $spans = \App\Support\DashboardPanel::lebar($blockOrder, $hiddenBlocks);
    $shown = array_diff($allBlocks, $hiddenBlocks);

    // Satu query sebulan dipakai panel hari ini dan kalender.
    $kehadiranSaya = array_intersect(['guru_hari_ini', 'guru_presensi', 'guru_kehadiran'], $shown) && \App\Support\DashboardPanel::kehadiranSaya($user)
        ? \App\Support\KehadiranGuru::bulanIni($user->guru)
        : null;

    // Panel Hari Ini Saya dan Jadwal berbagi jadwal walau urutannya dibalik pengguna.
    $guruJdwHari = now()->isoWeekday();
    $guruJadwals = collect();
    $showSchedule = in_array('guru_jadwal', $shown, true);
    $agendaAktif = in_array('guru_hari_ini', $shown, true) && \App\Support\ModulAktif::aktif('agenda');
    if ($showSchedule || ($guruJdwHari <= 6 && $agendaAktif)) {
        $query = \App\Models\Jadwal::where('id_guru', $user->guru->uuid)->where('hari', $guruJdwHari);
        $guruJadwals = $showSchedule
            ? $query->with(['kelas', 'pelajaran'])->orderBy('jam_mulai')->get()
            : $query->whereNotNull('id_pelajaran')->get(['id_kelas', 'id_pelajaran']);
    }
    // Agenda hari ini dibaca sekali; dipakai juga oleh tanda per jam di Jadwal.
    $guruAgdTerisiKeys = null;
    if ($agendaAktif && $guruJdwHari <= 6 && $guruJadwals->whereNotNull('id_pelajaran')->isNotEmpty()) {
        $guruAgdTerisiKeys = \App\Models\Agenda::where('id_guru', $user->guru->uuid)
            ->whereDate('tanggal', now()->toDateString())->get(['id_kelas', 'id_pelajaran'])
            ->map(fn ($a) => $a->id_kelas . '|' . $a->id_pelajaran)->unique()->values();
    }
@endphp

<div x-data="dashLayout()" class="edu-dashboard dashboard-theme-{{ $dashboardTheme }}" :class="{ 'dash-editing': editing }">
    @include('dashboard.theme-picker')
    @include('partials.dash-greeting')
    @include('dashboard.menu-hp')

    <div id="dashGrid" class="grid grid-cols-12 gap-5" x-ref="grid">
        @foreach($blockOrder as $block)
            @include('partials.dash-block-item', ['block' => $block, 'spans' => $spans, 'hiddenBlocks' => $hiddenBlocks, 'blockLabel' => $blockLabel])
        @endforeach
    </div>
</div>

@include('partials.sosmed-bar')
@endif
@endsection

@push('scripts')
<script>
// Jam + salam realtime dashboard — selalu mengikuti waktu WIB (Asia/Jakarta)
(function () {
    var TZ = 'Asia/Jakarta';
    var fmtJam, fmtJam24, fmtTanggal;
    try {
        fmtJam     = new Intl.DateTimeFormat('id-ID', { timeZone: TZ, hour12: false, hour: '2-digit', minute: '2-digit', second: '2-digit' });
        fmtJam24   = new Intl.DateTimeFormat('en-GB', { timeZone: TZ, hour12: false, hour: '2-digit' });
        fmtTanggal = new Intl.DateTimeFormat('id-ID', { timeZone: TZ, weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' });
    } catch (e) { fmtJam = fmtJam24 = fmtTanggal = null; }

    // Nilai awal dari server agar tidak ada "kedip" saat halaman dibuka.
    var lastSalam = @json($salam);
    var lastDate  = @json($tanggalHari);

    function salamFor(h) {
        if (h < 11) return ['Selamat Pagi',  'sunrise'];
        if (h < 15) return ['Selamat Siang', 'sun'];
        if (h < 18) return ['Selamat Sore',  'sunset'];
        return ['Selamat Malam', 'moon'];
    }

    // Satu jam untuk banner dan jadwal; bangunkan widget hanya saat menit berganti.
    var lastMinute = null;
    function tick() {
        var now = new Date();
        var minute = Math.floor(now.getTime() / 60000);
        if (minute !== lastMinute) {
            lastMinute = minute;
            window.dispatchEvent(new CustomEvent('sims-minute', { detail: now }));
        }

        // Jam berdetak
        document.querySelectorAll('.js-dash-clock').forEach(function (n) {
            n.textContent = fmtJam ? fmtJam.format(now) : now.toTimeString().slice(0, 8);
        });

        if (!fmtJam24) return;

        // Salam — perbarui hanya saat melewati batas waktu (mis. malam → pagi)
        var jam = parseInt(fmtJam24.format(now), 10);
        var s = salamFor(jam);
        if (s[0] !== lastSalam) {
            lastSalam = s[0];
            document.querySelectorAll('.js-salam-text').forEach(function (n) { n.textContent = s[0]; });
            document.querySelectorAll('.js-salam-icon').forEach(function (n) {
                n.innerHTML = '<i data-lucide="' + s[1] + '" class="' + (n.getAttribute('data-icon-class') || '') + '"></i>';
            });
            if (window.lucide) window.lucide.createIcons();
        }

        // Tanggal — perbarui saat berganti hari (lewat tengah malam)
        var d = fmtTanggal.format(now);
        if (d !== lastDate) {
            lastDate = d;
            document.querySelectorAll('.js-dash-date').forEach(function (n) { n.textContent = d; });
        }
    }

    tick();
    // Jam dashboard 1s hanya saat tab visible (hemat CPU HP/lab).
    setInterval(function () {
        if (document.hidden) return;
        tick();
    }, 1000);
    document.addEventListener('visibilitychange', function () {
        if (!document.hidden) tick();
    });
})();
</script>
@endpush

@push('scripts')
<script>
function dashLayout() {
    return {
        editing: false,
        sortable: null,
        hidden: @json($hiddenBlocks),
        deferred: @json($hiddenBlocks),
        // Blok yang tampil lewat panel (dashboard/ringkas-angka & analisis-siswa): panel dirender server,
        // jadi sembunyi/tampilkan salah satunya perlu muat ulang halaman.
        ringkasBlocks: @json(array_keys(array_filter($spans ?? [], fn ($kelas) => str_contains($kelas, 'dash-ringkas-kartu')))),
        // Staf, siswa & orang tua: lebar panel dihitung server dari urutan yang tampil (DashboardPanel::lebar).
        lebarDinamis: {{ in_array($access, ['superadmin', 'admin', 'kepala'], true) ? 'false' : 'true' }},
        tersimpan: '',
        saving: false,
        collapsed: (() => { try { return JSON.parse(localStorage.getItem('dash_collapsed_blocks') || '[]'); } catch (_) { return []; } })(),
        saveUrl: '{{ route('dashboard.layout') }}',
        csrf: document.querySelector('meta[name="csrf-token"]')?.getAttribute('content'),

        init() { this.tersimpan = this.susunan(); },

        susunan() { return JSON.stringify(this.currentOrder().filter(b => !this.hidden.includes(b))); },

        toggle() {
            if (this.saving) return;
            this.editing = !this.editing;
            if (this.editing) {
                this.enableSort();
            } else {
                this.save();
            }
            this.$nextTick(() => window.lucide && window.lucide.createIcons());
        },

        toggleHide(block) {
            if (this.saving) return;
            const i = this.hidden.indexOf(block);
            if (i === -1) this.hidden.push(block);
            else this.hidden.splice(i, 1);
            this.$nextTick(() => window.lucide && window.lucide.createIcons());
        },

        toggleCollapse(block) {
            if (this.saving) return;
            const i = this.collapsed.indexOf(block);
            if (i === -1) this.collapsed.push(block);
            else this.collapsed.splice(i, 1);
            localStorage.setItem('dash_collapsed_blocks', JSON.stringify(this.collapsed));
            this.$nextTick(() => window.lucide && window.lucide.createIcons());
        },

        enableSort() {
            if (this.sortable || typeof Sortable === 'undefined') return;
            this.sortable = Sortable.create(this.$refs.grid, {
                animation: 180,
                handle: '.dash-block',
                draggable: '.dash-block',
                ghostClass: 'sortable-ghost',
                chosenClass: 'sortable-chosen',
                dragClass: 'sortable-drag',
            });
        },

        currentOrder() {
            return Array.from(this.$refs.grid.querySelectorAll('.dash-block'))
                        .map(el => el.dataset.block);
        },

        save() {
            if (this.saving) return;
            this.saving = true;
            // Urutan blok yang tampil saja; blok tersembunyi dikirim terpisah.
            const order  = this.currentOrder();
            const layout = order.filter(b => !this.hidden.includes(b));
            const hidden = this.hidden;
            fetch(this.saveUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': this.csrf,
                    'Accept': 'application/json',
                },
                body: JSON.stringify({ layout, hidden }),
            })
            .then(async response => {
                const data = await response.json();
                if (!response.ok || data.success !== true || !Array.isArray(data.hidden)) throw new Error();
                const panelBerubah = this.ringkasBlocks.some(key => this.deferred.includes(key) !== data.hidden.includes(key));
                if (panelBerubah || (this.lebarDinamis && this.tersimpan !== this.susunan()) || this.deferred.some(key => !data.hidden.includes(key))) {
                    window.location.reload();
                    return;
                }
                window.showToast?.('Tata letak dashboard tersimpan', 'success');
            })
            .catch(() => {
                this.editing = true;
                window.showToast?.('Gagal menyimpan tata letak', 'error');
            })
            .finally(() => { this.saving = false; });
        },

        reset() {
            if (this.saving) return;
            const def = @json($allBlocks);
            const grid = this.$refs.grid;
            def.forEach(key => {
                const el = grid.querySelector('.dash-block[data-block="' + key + '"]');
                if (el) grid.appendChild(el); // urutkan ulang sesuai default
            });
            this.hidden = []; // tampilkan kembali semua blok
            this.collapsed = [];
            localStorage.removeItem('dash_collapsed_blocks');
            this.save();
            this.$nextTick(() => window.lucide && window.lucide.createIcons());
        },
    };
}
</script>
@endpush
