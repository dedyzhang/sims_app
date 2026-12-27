<!DOCTYPE html>
<html lang="id" x-data="appShell()" :class="{ 'dark': darkMode }" x-cloak>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Dashboard') — {{ $namaSekolah ?? 'Edutive' }}</title>

    @if($sekolahLogoUrl)
        <link rel="shortcut icon" href="{{ $sekolahLogoUrl }}" type="image/x-icon">
    @else
        <link rel="shortcut icon" href="{{ asset('favicon.ico') }}" type="image/x-icon">
    @endif

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">

    @php
        // Halaman kiosk publik (lihat EnsureKioskOrPermission) bisa dirender TANPA user login sama
        // sekali → $pref harus tetap objek valid (bukan null) agar semua akses $pref->xxx di bawah aman.
        $pref = auth()->user()?->prefTampilan()
            ?? new \App\Models\UserPreference(\App\Models\UserPreference::defaults());
        // Mode kiosk: sidebar/header/ticker disembunyikan. Dihitung PER-REQUEST dari variabel
        // $isKiosk yg dikirim controller (lihat AbsensiController::scan/QrAbsensiController::show),
        // BUKAN dari session — supaya membuka link kiosk tak pernah memengaruhi tab lain di
        // browser yang sama yg mungkin sedang login sbg user lain.
        $kioskChrome = (bool) ($isKiosk ?? false);
        // Dibuka dari aplikasi Android SIMS (WebView utama): sembunyikan elemen yang terasa "situs".
        $diAplikasiAndroid = \App\Support\AplikasiAndroid::dari(request());
        $halamanSurvei = request()->routeIs('survei.*');
        $isPanduanPage = request()->routeIs('panduan.visual');
        $tickerBawahAktif = !$halamanSurvei && \App\Models\Setting::get('ticker_bawah_aktif', '1') === '1';
        $animasiFadeAktif = \App\Models\Setting::get('animasi_fade_aktif', '1') === '1';
        // $access/$isAdmin/$modulOn/$activeGroups dipakai di luar blok sidebar juga (mis.
        // floating chat, script badge Grup Chat) — jadi dihitung di sini, bukan cuma di dalam
        // <aside> yang bisa disembunyikan (mode kiosk). Definisi di dalam <aside> sengaja TIDAK
        // dihapus (redefinisi yg identik itu aman) supaya diff perubahan ini tetap kecil.
        $access  = auth()->user()?->access;
        $isAdmin = in_array($access, ['superadmin','admin']);
        // Mode Ujian + siswa → halaman ujian dibuat RINGAN: dekorasi motif (±30 KB SVG), widget
        // AsistenAI & chatbot, popup "Apa yang Baru", foto profil, & breadcrumb dilewati — semua
        // itu tak dipakai (dan rutenya memang dikunci EnforceModeUjian) saat ujian, tapi dulu
        // tetap dirender & di-query di SETIAP halaman ujian ×ribuan siswa.
        // Halaman gerbang/kerjakan/terkunci ujian siswa selalu ringan, juga saat Mode Ujian nonaktif
        // (ujian harian): query layout yg tak dipakai di sana (izin peran, grup chat, "Apa yang Baru") dilewati.
        $halamanUjianSiswa = $access === 'siswa' && request()->routeIs('ujian.siswa.gate', 'ujian.siswa.start', 'ujian.siswa.kerjakan');
        $ujianRingan = $access === 'siswa' && ($halamanUjianSiswa || \App\Support\ModeUjian::aktif());
        $canManageFeedback = ! $ujianRingan && (auth()->user()?->canAccess('manage_feedback') ?? false);
        $modulOn = fn (string $kode) => \App\Support\ModulAktif::aktif($kode);
        // Default aman (array kosong) — nilai sungguhan cuma dihitung di dalam <aside>. Dulu
        // $activeGroups di skrip badge (baris ~1548) cuma lolos di mode kios krn kebetulan
        // ditulis dgn fallback `?? []`; kalau fallback itu suatu saat dihapus tanpa sadar, bug
        // "Undefined variable" yg sama persis dgn $modulOn akan muncul lagi. Definisi di sini
        // menutup celah itu tanpa bergantung pada fallback yg gampang lupa.
        $activeGroups = [];
        // Dihitung di sini (blok yg SELALU jalan, termasuk mode kios tanpa sidebar) — dipakai di
        // 3 tempat (menu, item, skrip badge). Kalau didefinisikan di dalam <aside> saja, skrip
        // badge grup di bawah (di luar aside) kena "Undefined variable" saat kios (bug nyata).
        $grupChatTampil = auth()->user() && ! $ujianRingan ? \App\Support\GrupChatMenu::tampil(auth()->user()) : false;
        $navRegistry = [
            'dashboard' => [
                'route'    => 'dashboard',
                'label'    => 'Dashboard',
                'icon'     => 'layout-dashboard',
                'url'      => route('dashboard'),
                'patterns' => ['dashboard'],
            ],
        ];
        $navExpandedDefaults = [];
        // Badge kosmetik — JANGAN sampai menjatuhkan seluruh halaman kalau tabelnya belum
        // dimigrasikan (mis. baru deploy, migration belum jalan → tampil blank di production).
        $feedbackUnreadCount = 0;
        if ($canManageFeedback) {
            try { $feedbackUnreadCount = \App\Models\UserFeedback::where('status', 'baru')->count(); }
            catch (\Throwable $e) { $feedbackUnreadCount = 0; }
        }
        $fontMap = ['sm' => ['11px','13px','15px'], 'md' => ['12px','14px','16px'], 'lg' => ['13px','15px','17px']];
        $fonts = $fontMap[$pref->font_size ?? 'md'];

        // Cek apakah background sidebar gelap
        $sbgHex = str_replace('#', '', $pref->sidebar_bg ?? '#fceadb');
        if (strlen($sbgHex) === 3) {
            $sbgHex = $sbgHex[0].$sbgHex[0].$sbgHex[1].$sbgHex[1].$sbgHex[2].$sbgHex[2];
        }
        $r = hexdec(substr($sbgHex, 0, 2) ?: 'fc');
        $g = hexdec(substr($sbgHex, 2, 2) ?: 'ea');
        $b = hexdec(substr($sbgHex, 4, 2) ?: 'db');
        $yiq = (($r * 299) + ($g * 587) + ($b * 114)) / 1000;
        $isSidebarDark = $yiq < 140; // threshold untuk mendeteksi sidebar gelap
    @endphp

    <style id="theme-vars">
        :root {
            --cp:  {{ $pref->primary_color ?? '#7ba088' }};
            --cps: {{ $pref->secondary_color ?? '#9db89f' }};
            --ca:  {{ $pref->accent_color ?? '#e5996c' }};
            --sbg: {{ $pref->sidebar_bg ?? '#fceadb' }};
            --stx: {{ $pref->sidebar_text ?? '#57534e' }};
            --sims-sidebar-bg: {{ $pref->sidebar_bg ?? '#fceadb' }};
            --sims-sidebar-text: {{ $pref->sidebar_text ?? '#57534e' }};
            --sia: {{ $isSidebarDark ? '#ffffff' : ($pref->primary_color ?? '#7ba088') }};
            --fsm: {{ $fonts[0] }};
            --fmd: {{ $fonts[1] }};
            --flg: {{ $fonts[2] }};
        }
        .dark {
            --sbg: #111c30;
            --stx: #edf2fa;
            --sims-sidebar-bg: #111c30;
            --sims-sidebar-text: #edf2fa;
            --sia: #ffffff;
        }
    </style>

    <script src="https://cdn.tailwindcss.com/3.4.17"></script>
    <script>
        tailwind.config = {
            darkMode: 'class',
            theme: {
                extend: {
                    fontFamily: { sans: ['Plus Jakarta Sans','Inter','sans-serif'], display: ['Plus Jakarta Sans','sans-serif'] },
                    colors: {
                        primary: {
                            DEFAULT: 'var(--cp)',
                            50:  'color-mix(in srgb, var(--cp) 9%, white)',
                            100: 'color-mix(in srgb, var(--cp) 16%, white)',
                            200: 'color-mix(in srgb, var(--cp) 28%, white)',
                            300: 'color-mix(in srgb, var(--cp) 46%, white)',
                            400: 'color-mix(in srgb, var(--cp) 72%, white)',
                            500: 'var(--cp)',
                            600: 'var(--cp)',
                            700: 'color-mix(in srgb, var(--cp) 82%, black)',
                            800: 'color-mix(in srgb, var(--cp) 66%, black)',
                            900: 'color-mix(in srgb, var(--cp) 52%, black)',
                        },
                        accent: { DEFAULT: 'var(--ca)', 100:'color-mix(in srgb, var(--ca) 16%, white)', 500:'var(--ca)', 600:'color-mix(in srgb, var(--ca) 86%, black)' },
                    },
                }
            }
        }
    </script>

    @php
        // Perf R1: muat library berat hanya di halaman yang memakainya (bukan global).
        $path = request()->path();
        $needsDataTables = str_contains($path, 'sarpras');
        $needsSortable = $path === 'dashboard'
            || str_starts_with($path, 'dashboard/')
            || str_contains($path, 'pelajaran');
        $needsTomSelect = str_contains($path, 'walikelas')
            || str_contains($path, 'pemanggilan')
            || str_contains($path, 'poin/')
            || (str_contains($path, 'guru') && str_contains($path, 'pelajaran'))
            || str_contains($path, 'ngajar');
        // Scan QR kamera — guru: daftar "Ruang Ujian Hari Ini"; siswa: "Ujian Saya" (tombol
        // scan proaktif) & gerbang "ujian/{ujian}/mulai" (wall wajib-scan/gate token, keduanya
        // pakai view yg sama <x-qr-scan-button>).
        $needsQrScanner = $path === 'ujian/ruangan-saya'
            || $path === 'ujian/saya'
            || (str_starts_with($path, 'ujian/') && str_ends_with($path, '/mulai'));
        // Chart hasil pemilihan OSIS — app ini belum py library chart JS lain, muat CDN cuma di sini.
        $needsChartJs = str_starts_with($path, 'osis/') && str_contains($path, '/hasil');
        // Kiosk / scan: kurangi widget floating AI (R4.1).
        $isScanKioskSurface = (bool) ($isKiosk ?? false)
            || request()->routeIs([
                'absensi.scan', 'presensi-guru.scan', 'absensi.kioskEnter',
                'absensi.wajah', 'absensi.wajah-guru', 'face.self',
            ])
            || str_contains($path, 'absensi/scan')
            || str_contains($path, 'presensi-guru/scan')
            || str_contains($path, 'kiosk-absensi')
            || str_contains($path, 'wajah-saya');
    @endphp
    {{-- WAJIB tampil SEBELUM tag <script defer> Alpine di bawah — Alpine TIDAK menunggu
         DOMContentLoaded utk auto-start; ia mulai (dan langsung memproses semua x-init) segera
         setelah script defer-nya SENDIRI selesai dieksekusi, krn saat itu document.readyState
         sudah 'interactive' (parsing kelar — itulah makna defer). Kalau TomSelect/Sortable/
         DataTables didaftar SETELAH Alpine dlm urutan dokumen, Alpine akan SELALU start duluan
         dan x-init yg langsung manggil `new TomSelect(...)` (poin/siswa/create, poin/guru/create,
         walikelas, pemanggilan/create, guru+pelajaran, ngajar) SELALU dapat `TomSelect is not
         defined` — bukan race condition/flaky, tapi pasti terjadi tiap kali, krn defer HANYA
         menjamin urutan ANTAR sesama script defer, bukan menunggu Alpine start. Taruh SEMUA
         library kondisional ini di sini (sebelum Alpine) supaya window.TomSelect/Sortable/dll
         sudah pasti ada saat Alpine mulai scan DOM. --}}
    @if($needsTomSelect)
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/tom-select@2.3.1/dist/css/tom-select.bootstrap5.min.css">
    <script defer src="https://cdn.jsdelivr.net/npm/tom-select@2.3.1/dist/js/tom-select.complete.min.js"></script>
    @endif
    @if($needsSortable)
    <script defer src="https://cdn.jsdelivr.net/npm/sortablejs@1.15.0/Sortable.min.js"></script>
    @endif
    @if($needsDataTables)
    <link rel="stylesheet" href="https://cdn.datatables.net/1.13.6/css/jquery.dataTables.min.css">
    <script defer src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
    @endif
    @if($needsQrScanner)
    <script defer src="https://cdn.jsdelivr.net/npm/qr-scanner@1.4.2/qr-scanner.umd.min.js"></script>
    @endif
    @if($needsChartJs)
    <script defer src="https://cdn.jsdelivr.net/npm/chart.js@4.4.4/dist/chart.umd.min.js"></script>
    @endif

    {{-- Pin versi CDN (hindari @latest floating). Perf: jangan unduh versi tak terduga tiap hari. --}}
    <script defer src="https://unpkg.com/@alpinejs/collapse@3.14.8/dist/cdn.min.js"></script>
    <script defer src="{{ asset('js/sims-appearance.js') }}?v={{ filemtime(public_path('js/sims-appearance.js')) }}"></script>
    <script defer src="https://unpkg.com/alpinejs@3.14.8/dist/cdn.min.js"></script>
    <script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/jquery-confirm/3.3.4/jquery-confirm.min.css">
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jquery-confirm/3.3.4/jquery-confirm.min.js"></script>
    {{-- defer: lucide cuma dipakai lewat lucide.createIcons(), yg di HAMPIR semua tempat sudah
         dijaga `if(window.lucide)`/`window.lucide &&` (aman kalau belum sempat load) — dipanggil
         ULANG scr penuh di DOMContentLoaded paling bawah (lihat script utama), jadi ikon tetap
         muncul walau sempat "telat" krn defer. --}}
    <script defer src="https://unpkg.com/lucide@0.468.0/dist/umd/lucide.min.js"></script>
    <script>
        // Polling bijak: skip saat tab hidden; refresh saat kembali visible.
        window.simsWhenVisible = function (fn) {
            if (typeof document !== 'undefined' && document.hidden) return;
            try { fn(); } catch (_) {}
        };
        // Performa Server (admin, /settings tab "Performa Server"): daftar kode widget yg
        // admin matikan satu-per-satu (App\Support\PollingWidget). Dibaca sekali per
        // page-load — toggle admin berlaku ke tab yg dimuat/reload SETELAHNYA, bukan instan
        // ke tab yg sudah terbuka (sengaja, biar toggle-nya sendiri tak perlu polling status).
        window.SIMS_POLLING_NONAKTIF = @json(\App\Support\PollingWidget::daftarNonaktif());
        window.simsPollingNonaktif = function (kode) {
            return !!kode && window.SIMS_POLLING_NONAKTIF.includes(kode);
        };
        // kode: kode widget dari App\Support\PollingWidget — biarkan null/kosong utk polling
        // yg TAK PERNAH boleh dimatikan lewat Performa Server (ujian berjalan, pemantauan
        // ruangan ujian).
        window.simsPollTimers = window.simsPollTimers || new Map();
        window.simsPollStoppers = window.simsPollStoppers || new Map();
        window.simsStopPoll = function (key) {
            if (!key) return;
            if (window.simsPollStoppers && window.simsPollStoppers.has(key)) {
                try { window.simsPollStoppers.get(key)(); } catch (_) {}
                window.simsPollStoppers.delete(key);
            }
            if (window.simsPollTimers && window.simsPollTimers.has(key)) {
                clearInterval(window.simsPollTimers.get(key));
                window.simsPollTimers.delete(key);
            }
        };
        window.simsPollInterval = function (fn, ms, kode = null, key = null) {
            if (key && window.simsPollTimers.has(key)) return window.simsPollTimers.get(key);
            let stopped = false;
            let running = false;
            let lastStarted = Date.now();
            // Timer browser ber-jitter beberapa ms; tanpa toleransi, tick sah bisa terlewat
            // sehingga interval 60 dtk diam-diam jadi 120 dtk.
            const toleransi = Math.min(1000, ms / 10);
            const run = async () => {
                if (stopped || document.hidden || window.simsPollingNonaktif(kode) || running) return;
                // A visibility event and timer tick can arrive together; honour one cadence.
                if (Date.now() - lastStarted < ms - toleransi) return;
                running = true;
                lastStarted = Date.now();
                try { await fn(); } catch (_) {} finally { running = false; }
            };
            const id = setInterval(run, ms);
            const onVisibility = () => { if (!stopped) run(); };
            document.addEventListener('visibilitychange', onVisibility);
            const stop = () => {
                stopped = true;
                clearInterval(id);
                document.removeEventListener('visibilitychange', onVisibility);
            };
            if (key) {
                window.simsPollTimers.set(key, id);
                window.simsPollStoppers.set(key, stop);
            }
            return id;
        };
    </script>

    @if($needsDataTables)
    <style>
        /* Penyesuaian DataTables dengan Tailwind & Dark Mode */
        .dataTables_wrapper { font-size: var(--fsm); margin-top: 1rem; }
        .dataTables_wrapper .dataTables_length select, .dataTables_wrapper .dataTables_filter input {
            border: 1px solid #e2e8f0; border-radius: 0.375rem; padding: 0.25rem 0.5rem; outline: none;
        }
        .dataTables_wrapper .dataTables_length select {
            min-width: 4.75rem; padding-right: 1.5rem;
        }
        .dark .dataTables_wrapper .dataTables_length select, .dark .dataTables_wrapper .dataTables_filter input {
            background-color: #1e293b; border-color: #334155; color: #f8fafc;
        }
        .dark .dataTables_wrapper .dataTables_length, .dark .dataTables_wrapper .dataTables_filter, .dark .dataTables_wrapper .dataTables_info {
            color: #94a3b8 !important;
        }
        table.dataTable, .dataTables_scrollHead table.dataTable, .dataTables_scrollBody table.dataTable {
            margin-left: 0 !important;
            margin-right: 0 !important;
        }
        .dataTables_scrollHead { overflow: hidden !important; }
        .dataTables_scrollBody { overflow-x: auto !important; }
        table.dataTable.dtr-inline.collapsed>tbody>tr>td.dtr-control:before, table.dataTable.dtr-inline.collapsed>tbody>tr>th.dtr-control:before {
            display: none;
        }
        .dataTables_wrapper .dataTables_paginate .paginate_button.current {
            background: var(--cp) !important; color: white !important; border: none; border-radius: 0.375rem;
        }
        .dataTables_wrapper .dataTables_paginate .paginate_button { border-radius: 0.375rem; padding: 0.25rem 0.75rem; }
    </style>
    {{-- `defer` di <script> INLINE tak ada efeknya di browser (cuma diabaikan) — script ini aman
         BUKAN krn defer, tapi krn $(document).ready() sendiri sudah menunda ISI callback-nya sampai
         DOM siap (setelah semua <script defer src="..."> beneran selesai, termasuk DataTables yg
         kini defer). Yang jalan lgsg cuma pendaftaran ready()-nya, itu cuma butuh $ yg TETAP
         blocking/tak di-defer di layout ini, jadi sudah pasti tersedia. --}}
    <script>
        $(document).ready(function() {
            if (window.location.pathname.includes('/sarpras') && typeof $.fn.DataTable === 'function') {
                var $tables = $('table:not(.ttd, .no-dt)').filter(function() {
                    return $(this).find('thead th').length > 0;
                });
                // Beberapa view Sarpras merender baris placeholder "Belum ada data" sbg satu
                // <td colspan> penuh saat koleksinya kosong. DataTable salah hitung jumlah kolom
                // baris itu (makin ketat krn scrollX:true) -> muncul alert "Incorrect column
                // count" (tn/18) & tabel gagal ter-render. Kosongkan tbody-nya di sini supaya
                // DataTables sendiri yg tampilkan status kosong lewat language.emptyTable.
                $tables.each(function () {
                    var $rows = $(this).find('tbody tr');
                    if ($rows.length === 1 && $rows.children().length === 1 && $rows.find('td[colspan]').length === 1) {
                        $(this).find('tbody').empty();
                    }
                });
                $tables.addClass('display w-full').DataTable({
                    scrollX: true,
                    pageLength: 15,
                    autoWidth: false,
                    dom: '<"sarpras-dt-toolbar"lf>t<"sarpras-dt-footer"ip>',
                    language: {
                        search: "Cari:",
                        lengthMenu: "Tampilkan _MENU_",
                        info: "Menampilkan _START_–_END_ dari _TOTAL_",
                        infoEmpty: "Tidak ada data",
                        zeroRecords: "Data tidak ditemukan",
                        emptyTable: "Belum ada data",
                        paginate: { first: "Awal", last: "Akhir", next: "Selanjutnya", previous: "Sebelumnya" }
                    },
                    initComplete: function() {
                        var api = this.api();
                        setTimeout(function() {
                            api.columns.adjust();
                        }, 50);
                    }
                });
                $(window).on('resize.dtSarpras', function () {
                    $.fn.dataTable.tables({ visible: true, api: true }).columns.adjust();
                });
            }
        });
    </script>
    @endif
    <style>
        * { font-family: 'Plus Jakarta Sans','Inter',sans-serif; }
        [x-cloak] { display:none !important; }
        body { font-size: var(--fmd); }

        ::-webkit-scrollbar { width:7px; height:7px; }
        ::-webkit-scrollbar-track { background:transparent; }
        ::-webkit-scrollbar-thumb { background:rgba(120,120,120,.25); border-radius:8px; }

        /* ===== App background (full screen, ikut tema) ===== */
        .app-bg { background: linear-gradient(135deg, color-mix(in srgb, var(--cp) 7%, white) 0%, color-mix(in srgb, var(--cps) 3%, white) 50%, #ffffff 100%); }
        .dark .app-bg { background:#0f172a; }
        body[data-motif="rainbow"].app-bg {
            background:
                linear-gradient(115deg, rgba(66,133,244,.13) 0 18%, transparent 18% 100%),
                linear-gradient(38deg, transparent 0 62%, rgba(251,188,5,.16) 62% 77%, transparent 77% 100%),
                linear-gradient(145deg, transparent 0 42%, rgba(52,168,83,.12) 42% 55%, transparent 55% 100%),
                linear-gradient(135deg, #ffffff 0%, color-mix(in srgb, var(--cp) 7%, white) 44%, color-mix(in srgb, var(--ca) 8%, white) 100%);
        }
        .dark body[data-motif="rainbow"].app-bg {
            background:
                linear-gradient(115deg, rgba(66,133,244,.18) 0 18%, transparent 18% 100%),
                linear-gradient(38deg, transparent 0 62%, rgba(251,188,5,.15) 62% 77%, transparent 77% 100%),
                linear-gradient(145deg, transparent 0 42%, rgba(52,168,83,.15) 42% 55%, transparent 55% 100%),
                #0f172a;
        }
        /* Motif decorations (hanya yang aktif tampil) */
        .motif-set { position:fixed; inset:0; z-index:0; pointer-events:none; overflow:hidden; display:none; }
        .motif-set.on { display:block; }

        /* ===== Sidebar (light gradient) ===== */
        .sidebar {
            background: linear-gradient(180deg, color-mix(in srgb, var(--sbg) 92%, white) 0%, var(--sbg) 55%, color-mix(in srgb, var(--sbg) 80%, white) 100%);
            color: var(--stx);
            transition: width .28s cubic-bezier(.4,0,.2,1), transform .28s cubic-bezier(.4,0,.2,1);
        }
        .sidebar-resize-handle {
            position:absolute; top:0; right:-4px; width:8px; height:100%; z-index:60;
            cursor:col-resize; border:0; background:transparent; display:none;
        }
        .sidebar-resize-handle::after {
            content:""; position:absolute; top:50%; right:2px; width:3px; height:54px;
            transform:translateY(-50%); border-radius:9999px; background:color-mix(in srgb, var(--cp) 42%, transparent);
            opacity:0; transition:opacity .15s, height .15s;
        }
        .sidebar-resize-handle:hover::after, .sidebar-resize-handle:focus-visible::after { opacity:1; height:72px; }
        @media (min-width:1024px){ .sidebar:not(.is-mini) .sidebar-resize-handle{ display:block; } }
        /* Dark mode: paksa --sbg & --stx jadi terang agar semua turunan (nav-link, nav-group,
           nama sekolah, nama user) yang memakai var(--stx) tetap terbaca di atas sidebar gelap,
           berapa pun warna preset/tema "cozy" yang dipilih. */
        .dark .sidebar { background:#111c30; color:#cbd5e1; --sbg:#111c30; --stx:#cbd5e1; }
        .nav-link { position:relative; color: color-mix(in srgb, var(--stx) 72%, transparent); border-radius:14px; transition:all .16s; }
        .nav-link:hover { background: color-mix(in srgb, var(--cp) 12%, transparent); color: {{ $isSidebarDark ? '#ffffff' : 'color-mix(in srgb, var(--stx) 95%, black)' }}; }
        .nav-link.active {
            background: {{ $isSidebarDark ? 'color-mix(in srgb, var(--cp) 30%, transparent)' : 'color-mix(in srgb, var(--cp) 16%, white)' }};
            color: {{ $isSidebarDark ? '#ffffff' : 'color-mix(in srgb, var(--cp) 80%, black)' }};
            font-weight:700;
            box-shadow: none;
            border-radius: 12px;
        }
        .nav-link.active .nav-icon { color: {{ $isSidebarDark ? 'color-mix(in srgb, var(--cp) 55%, white)' : 'var(--cp)' }}; stroke-width:2.5; }
        .dark .nav-link.active { background: color-mix(in srgb, var(--cp) 26%, transparent); color: #ffffff; }
        .dark .nav-link.active .nav-icon { color: color-mix(in srgb, var(--cp) 55%, white); }
        .nav-section { color: color-mix(in srgb, var(--stx) 45%, transparent); }
        .dark .nav-section { color:#64748b; }
        .nav-personal { border-color: color-mix(in srgb, var(--stx) 12%, transparent); }
        .nav-search-input {
            border: 1px solid color-mix(in srgb, var(--stx) 18%, transparent);
            background: color-mix(in srgb, var(--sbg) 88%, white);
            color: var(--stx);
            outline: none;
            transition: border-color .15s, box-shadow .15s;
        }
        .nav-search-input::placeholder { color: color-mix(in srgb, var(--stx) 45%, transparent); }
        .nav-search-input:focus {
            border-color: color-mix(in srgb, var(--cp) 45%, transparent);
            box-shadow: 0 0 0 3px color-mix(in srgb, var(--cp) 14%, transparent);
        }
        .dark .nav-search-input { background: rgba(15,23,42,.55); border-color: rgba(148,163,184,.22); color:#e2e8f0; }
        .nav-search-results { border: 1px solid color-mix(in srgb, var(--stx) 12%, transparent); background: color-mix(in srgb, var(--sbg) 94%, white); }
        .dark .nav-search-results { background: rgba(15,23,42,.72); border-color: rgba(148,163,184,.18); }
        /* Tooltip melayang utk sidebar mode ikon (mini) — fixed agar tak terpotong scroll */
        .sb-tip { position:fixed; transform:translateY(-50%); background:#1e293b; color:#fff; font-size:12px;
            font-weight:600; line-height:1; padding:7px 11px; border-radius:9px; box-shadow:0 8px 22px rgba(15,23,42,.28);
            white-space:nowrap; z-index:9999; opacity:0; pointer-events:none; transition:opacity .12s ease; }
        .sb-tip.show { opacity:1; }
        .sb-tip::before { content:""; position:absolute; right:100%; top:50%; transform:translateY(-50%);
            border:5px solid transparent; border-right-color:#1e293b; }
        .dark .sb-tip { background:#334155; }
        .dark .sb-tip::before { border-right-color:#334155; }
        /* Tombol grup (kategori) + submenu */
        .nav-group { color: color-mix(in srgb, var(--stx) 78%, transparent); border-radius:14px; transition:all .16s; cursor:pointer; }
        .nav-group:hover { background: color-mix(in srgb, var(--cp) 10%, transparent); color: {{ $isSidebarDark ? '#ffffff' : 'color-mix(in srgb, var(--stx) 95%, black)' }}; }
        .nav-group.has-active { color: {{ $isSidebarDark ? '#ffffff' : 'color-mix(in srgb, var(--cp) 78%, black)' }}; }
        .nav-group.has-active .nav-icon { color: var(--sia); }
        .dark .nav-group.has-active { color:#e2e8f0; }
        .nav-submenu { border-left:1.5px solid color-mix(in srgb, var(--stx) 16%, transparent); }
        .dark .nav-submenu { border-left-color: rgba(255,255,255,.1); }
        .nav-sublink-wrap { position: relative; }
        .nav-sublink-wrap .nav-sublink { flex: 1; min-width: 0; }
        .nav-fav-btn {
            flex-shrink: 0; width: 22px; height: 22px; border-radius: 8px;
            display: grid; place-items: center; color: color-mix(in srgb, var(--stx) 45%, transparent);
            opacity: 0; transition: opacity .15s, color .15s, background .15s;
        }
        .nav-sublink-wrap:hover .nav-fav-btn, .nav-fav-btn.is-fav { opacity: 1; }
        .nav-fav-btn:hover { background: color-mix(in srgb, var(--cp) 12%, transparent); color: var(--cp); }
        .nav-fav-btn.is-fav { color: #f59e0b; opacity: 1; }
        .nav-sublink-more {
            width: 100%; text-align: left; font-size: 12px; font-weight: 700;
            color: color-mix(in srgb, var(--stx) 62%, transparent);
            padding: 6px 12px; border-radius: 10px; transition: background .15s;
        }
        .nav-sublink-more:hover { background: color-mix(in srgb, var(--cp) 8%, transparent); color: var(--cp); }
        .nav-sublink { font-weight:500; }

        /* ===== Buttons ===== */
        .btn-primary { background:var(--cp); color:#fff; transition:all .18s; box-shadow:0 6px 16px -6px color-mix(in srgb, var(--cp) 60%, transparent); }
        .btn-primary:hover { filter:brightness(1.06); transform:translateY(-1px); box-shadow:0 10px 22px -6px color-mix(in srgb, var(--cp) 65%, transparent); }
        .btn-primary:active { transform:translateY(0); }
        .btn-accent { background:var(--ca); color:#fff; transition:all .18s; box-shadow:0 6px 16px -6px color-mix(in srgb, var(--ca) 60%, transparent); }
        .btn-accent:hover { filter:brightness(1.06); transform:translateY(-1px); box-shadow:0 10px 22px -6px color-mix(in srgb, var(--ca) 65%, transparent); }
        .btn-accent:active { transform:translateY(0); }
        .btn-yellow { background:#f59e0b; color:#fff; transition:all .18s; box-shadow:0 6px 16px -6px rgba(245,158,11,0.4); }
        .btn-yellow:hover { filter:brightness(1.06); transform:translateY(-1px); box-shadow:0 10px 22px -6px rgba(245,158,11,0.5); }
        .btn-yellow:active { transform:translateY(0); }
        .btn-ghost { transition:all .18s; }
        .btn-ghost:hover { background:var(--cp); color:#fff; border-color:var(--cp); }

        /* ===== Cards (tint halus ikut tema) ===== */
        .card { background: color-mix(in srgb, var(--cp) 3.5%, #fff); border:1.5px solid color-mix(in srgb, var(--ca) 25%, color-mix(in srgb, var(--cp) 11%, #e2e8f0)); border-radius:22px; box-shadow:0 4px 18px -10px rgba(15,23,42,.08); transition:box-shadow .2s, transform .2s, border-color .2s; }
        .card-hover:hover { box-shadow:0 16px 36px -16px color-mix(in srgb, var(--cp) 30%, rgba(15,23,42,.18)); transform:translateY(-3px); }
        .dark .card { background:#1e293b; border-color: color-mix(in srgb, var(--ca) 15%, #334155); }

        /* ===== Table ===== */
        .data-table { width:100%; border-collapse:collapse; }
        .data-table thead th { background: color-mix(in srgb, var(--cp) 4%, #f8fafc); font-size:11px; font-weight:700; letter-spacing:.04em; text-transform:uppercase; color: color-mix(in srgb, var(--cp) 55%, #64748b); padding:13px 18px; text-align:left; border-bottom:1px solid color-mix(in srgb, var(--cp) 11%, #e2e8f0); }
        .dark .data-table thead th { background:#0f172a; color:#94a3b8; border-color:#334155; }
        .data-table tbody td { padding:14px 18px; border-bottom:1px solid color-mix(in srgb, var(--cp) 6%, #f1f5f9); font-size:14px; }
        .dark .data-table tbody td { border-color:#293548; }
        .data-table tbody tr { transition:background .12s; }
        .data-table tbody tr:hover td { background: color-mix(in srgb, var(--cp) 5%, #fff); }
        .dark .data-table tbody tr:hover td { background: color-mix(in srgb, var(--cp) 12%, #1e293b); }
        .data-table tbody tr:last-child td { border-bottom:none; }
        /* ===== Tabel responsif: bisa di-scroll horizontal di mobile ===== */
        .table-responsive { overflow-x:auto; -webkit-overflow-scrolling:touch; max-width:100%; }
        .table-responsive .data-table { width:max-content; min-width:100%; }
        .data-table th, .data-table td { white-space:nowrap; }

        .badge { display:inline-flex; align-items:center; gap:4px; padding:3px 11px; border-radius:9999px; font-size:11px; font-weight:600; }

        .form-input, .form-select { width:100%; border:1.5px solid color-mix(in srgb, var(--cp) 11%, #cbd5e1); border-radius:14px; padding:.65rem .9rem; font-size:.875rem; background:#fff; color: color-mix(in srgb, var(--cp) 85%, #1e293b); transition:border-color .15s, box-shadow .15s; }
        .form-input:focus, .form-select:focus { border-color:var(--cp); box-shadow:0 0 0 4px color-mix(in srgb, var(--cp) 14%, transparent); outline:none; }
        .form-input::placeholder { color: color-mix(in srgb, var(--cp) 25%, #94a3b8); }
        .dark .form-input, .dark .form-select { background:#0f172a; border-color:#334155; color:#e2e8f0; }
        .form-label { display:block; font-size:.8rem; font-weight:600; color: color-mix(in srgb, var(--cp) 45%, #475569); margin-bottom:.4rem; }
        .dark .form-label { color:#94a3b8; }

        /* ===== TomSelect — samakan dengan form & pastikan dropdown opaque + di atas ===== */
        .ts-wrapper { width:100%; }
        .ts-wrapper.single .ts-control { border:1.5px solid color-mix(in srgb, var(--cp) 11%, #cbd5e1) !important; border-radius:14px !important; padding:.55rem .9rem !important; min-height:42px; background:#fff !important; box-shadow:none !important; font-size:.875rem; color: color-mix(in srgb, var(--cp) 85%, #1e293b); }
        .ts-wrapper.focus .ts-control { border-color:var(--cp) !important; box-shadow:0 0 0 4px color-mix(in srgb, var(--cp) 14%, transparent) !important; }
        .dark .ts-wrapper.single .ts-control { background:#0f172a !important; border-color:#334155 !important; color:#e2e8f0; }
        .ts-control .ts-input::placeholder, .ts-control input::placeholder { color: color-mix(in srgb, var(--cp) 25%, #94a3b8); }
        .ts-dropdown { z-index:9999 !important; background:#fff !important; border:1px solid color-mix(in srgb, var(--cp) 11%, #e2e8f0) !important; border-radius:14px !important; box-shadow:0 16px 38px -12px rgba(15,23,42,.15) !important; overflow:hidden; margin-top:6px !important; }
        .dark .ts-dropdown { background:#1e293b !important; border-color:#334155 !important; }
        .ts-dropdown .option { padding:9px 14px !important; font-size:.875rem; color: color-mix(in srgb, var(--cp) 80%, #334155); background:transparent; }
        .dark .ts-dropdown .option { color:#cbd5e1; }
        .ts-dropdown .option.active, .ts-dropdown .ts-dropdown-content .active { background:color-mix(in srgb, var(--cp) 12%, #fff) !important; color:var(--cp) !important; }
        .dark .ts-dropdown .option.active { background:color-mix(in srgb, var(--cp) 22%, #1e293b) !important; }
        .ts-dropdown .no-results { padding:9px 14px; color:#94a3b8; font-size:.85rem; }

        .page-title { font-size:1.5rem; font-weight:800; color:#3f3a34; letter-spacing:-.02em; }
        .dark .page-title { color:#f1f5f9; }

        .modal-backdrop { position:fixed; inset:0; margin:0 !important; background:rgba(40,35,30,.5); backdrop-filter:blur(6px); z-index:80; display:flex; align-items:center; justify-content:center; padding:1rem; }
        .modal-box { background:#fff; border-radius:24px; width:100%; max-height:92vh; overflow-y:auto; box-shadow:0 30px 60px -15px rgba(0,0,0,.3); }
        .dark .modal-box { background:#1e293b; }

        /* ===== jQuery-confirm — disesuaikan tema & dibatasi lebarnya ===== */
        .jconfirm .jconfirm-bg { background:rgba(40,35,30,.5) !important; backdrop-filter:blur(5px); }
        /* paksa lebar container (override grid bootstrap col-md-* yang melebar penuh) */
        .jconfirm .jc-bs3-row, .jconfirm .jconfirm-row { display:flex !important; justify-content:center !important; align-items:flex-start !important; }
        .jconfirm .jconfirm-box-container { width:420px !important; max-width:calc(100vw - 40px) !important; flex:0 0 auto !important; margin:0 !important; float:none !important; left:0 !important; }
        .jconfirm.jconfirm-material .jconfirm-box { width:100% !important; border-radius:20px !important; padding:24px 26px 18px !important; box-shadow:0 30px 60px -15px rgba(0,0,0,.32) !important; font-family:'Plus Jakarta Sans','Inter',sans-serif; }
        .jconfirm.jconfirm-material .jconfirm-title { font-weight:700 !important; color:#0f172a; font-size:1.05rem; }
        .jconfirm.jconfirm-material .jconfirm-content { color:#64748b; font-size:.9rem; line-height:1.5; }
        .jconfirm .jconfirm-buttons { text-align:right; padding-top:10px !important; }
        .jconfirm .jconfirm-buttons button { border-radius:11px !important; font-weight:600 !important; text-transform:none !important; padding:8px 18px !important; margin:0 0 0 8px !important; box-shadow:none !important; transition:filter .15s, background .15s; }
        .jconfirm .jconfirm-buttons button:hover { filter:brightness(1.06); }
        .jconfirm .jconfirm-buttons button.btn-red { background:#ef4444 !important; color:#fff !important; }
        .jconfirm .jconfirm-buttons button.btn-blue { background:var(--cp) !important; color:#fff !important; }
        .jconfirm .jconfirm-buttons button.btn-warning { background:#f59e0b !important; color:#fff !important; }
        .jconfirm .jconfirm-buttons button.btn-default { background:#f1f5f9 !important; color:#475569 !important; }
        .dark .jconfirm .jconfirm-box { background:#1e293b !important; border: 1px solid #334155 !important; }
        .dark .jconfirm .jconfirm-title { color:#f1f5f9 !important; }
        .dark .jconfirm .jconfirm-content { color:#cbd5e1 !important; }
        .dark .jconfirm .jconfirm-buttons button.btn-default { background:#334155 !important; color:#cbd5e1 !important; }

        .sidebar-overlay { display:none; position:fixed; inset:0; background:rgba(40,35,30,.45); backdrop-filter:blur(2px); z-index:40; }
        @media (max-width:1024px){ .mob-open .sidebar-overlay{ display:block; } .mob-open .sidebar{ transform:translateX(0)!important; } }

        @keyframes fadeUp { from{opacity:0;transform:translateY(12px)} to{opacity:1;transform:none} }
        @keyframes slideToast { from{opacity:0;transform:translateX(40px)} to{opacity:1;transform:translateX(0)} }
        /* fill mode forwards (bukan both) supaya transform akhir = none → tidak jadi containing block bagi modal position:fixed */
        @if($animasiFadeAktif)
        .anim-fade { animation:fadeUp .4s cubic-bezier(.2,.8,.2,1); }
        @else
        .anim-fade { animation:none !important; }
        @endif
        .stagger > * { animation:fadeUp .45s cubic-bezier(.2,.8,.2,1) both; }
        .stagger > *:nth-child(1){animation-delay:.02s} .stagger > *:nth-child(2){animation-delay:.07s}
        .stagger > *:nth-child(3){animation-delay:.12s} .stagger > *:nth-child(4){animation-delay:.17s}
        .stagger > *:nth-child(5){animation-delay:.22s} .stagger > *:nth-child(6){animation-delay:.27s}

        @media (max-width:640px){ main{padding:1rem 1.25rem} .page-title{font-size:1.2rem} .hide-mobile{display:none!important} }

        /* ============================================================
           GAYA "CORPORATE / ANALYZER" — sidebar gelap, kartu putih tegas,
           latar krem, tanpa motif. Tetap ikut warna tema lewat var(--cp).
           ============================================================ */
        body[data-style="corporate"] {
            --sbg: color-mix(in srgb, var(--cp) 42%, #0a140f);  /* sidebar gelap pekat = tint primary */
            --stx: #eef2ee;                                      /* teks sidebar terang */
        }
        body[data-style="corporate"] { background: linear-gradient(135deg, color-mix(in srgb, var(--cp) 4%, #f8fafc) 0%, #ffffff 100%) !important; }
        .dark body[data-style="corporate"] { background:#0b1220 !important; }
        body[data-style="corporate"] .motif-set { display:none !important; }

        /* Sidebar flat gelap */
        body[data-style="corporate"] .sidebar { background: var(--sbg) !important; box-shadow: 1px 0 0 rgba(0,0,0,.04); }
        body[data-style="corporate"] .nav-link { border-radius:10px; color: color-mix(in srgb, var(--stx) 70%, transparent); }
        body[data-style="corporate"] .nav-link:hover { background: rgba(255,255,255,.08); color:#fff; }
        body[data-style="corporate"] .nav-link.active { background: rgba(255,255,255,.13); color:#fff; }
        body[data-style="corporate"] .nav-link.active::before { display:none; }
        body[data-style="corporate"] .nav-link.active .nav-icon { color:#fff; filter:none; }
        body[data-style="corporate"] .nav-group { border-radius:10px; color: color-mix(in srgb, var(--stx) 70%, transparent); }
        body[data-style="corporate"] .nav-group:hover { background: rgba(255,255,255,.08); color:#fff; }
        body[data-style="corporate"] .nav-group.has-active { color:#fff; }
        body[data-style="corporate"] .nav-group.has-active .nav-icon { color:#fff; }
        body[data-style="corporate"] .nav-section { color: rgba(233,239,234,.4); }

        /* Kartu: putih, border tipis, sudut lebih kecil, shadow halus */
        body[data-style="corporate"] .card { background:#fff !important; border:1.5px solid color-mix(in srgb, var(--ca) 20%, #ececec) !important; border-radius:14px !important; box-shadow:0 1px 3px rgba(0,0,0,.05) !important; }
        .dark body[data-style="corporate"] .card { background:#1e293b !important; border-color: color-mix(in srgb, var(--ca) 15%, #334155) !important; }
        body[data-style="corporate"] .card-hover:hover { transform:none !important; box-shadow:0 6px 18px -8px rgba(0,0,0,.14) !important; }

        /* Tombol & input sedikit lebih kotak */
        body[data-style="corporate"] .btn-primary { border-radius:10px; box-shadow:none; }
        body[data-style="corporate"] .btn-primary:hover { transform:none; }
        body[data-style="corporate"] .form-input, body[data-style="corporate"] .form-select { border-radius:10px; }
        body[data-style="corporate"] .modal-box { border-radius:16px; }
        body[data-style="corporate"] .data-table thead th { background:#f7f9f8; }

        /* Ticker status bar animation */
    </style>
    @stack('styles')
    <link rel="stylesheet" href="{{ asset('css/sims-appearance.css') }}?v={{ filemtime(public_path('css/sims-appearance.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/theme-experiences.css') }}?v={{ filemtime(public_path('css/theme-experiences.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/sims-net.css') }}?v={{ filemtime(public_path('css/sims-net.css')) }}">
    <style>
        .sidebar nav .menu-glyph { width:30px; height:30px; flex:none; color:var(--menu-ink, inherit); }
        .sidebar nav :is(.nav-link,.nav-group):has(> .menu-glyph) { min-height:44px; padding-block:5px; padding-inline:9px; gap:9px; }
        .sidebar nav :is(.nav-link,.nav-group) > span.truncate { white-space:normal; overflow-wrap:anywhere; min-width:0; line-height:1.3; }
        .sidebar.is-mini nav .nav-link { padding-inline:0; gap:0; }
        .sidebar:not(.is-mini) nav .nav-sublink .menu-glyph { width:20px; height:20px; }
        .sidebar:not(.is-mini) nav .nav-sublink:has(> .menu-glyph) { min-height:38px; padding-inline:6px; gap:8px; }
        .sidebar nav :is(.nav-link,.nav-group) > span.text-sm { font-size:13px; }
        .sidebar nav .nav-sublink > span { font-size:12.5px; }
        /* Layar sentuh: baris submenu tetap cukup tinggi untuk jari. */
        @media (max-width:1023px) { .sidebar:not(.is-mini) nav .nav-sublink:has(> .menu-glyph) { min-height:44px; } }
        body[data-ui-theme="macos"] .sidebar { --menu-ink:{{ $isSidebarDark ? '#ffb695' : '#a84124' }}; }
        body[data-ui-theme="fluent"] .sidebar { --menu-ink:{{ $isSidebarDark ? '#80dafe' : '#135e99' }}; }
        body[data-ui-theme="macos-minimal"] .sidebar { --menu-ink:{{ $isSidebarDark ? '#94e2b8' : '#206a48' }}; }
        body[data-ui-theme="bento"] .sidebar { --menu-ink:{{ $isSidebarDark ? '#f9ca88' : '#79421e' }}; }
        .dark body[data-ui-theme="macos"] .sidebar { --menu-ink:#ffb695; }
        .dark body[data-ui-theme="fluent"] .sidebar { --menu-ink:#80dafe; }
        .dark body[data-ui-theme="macos-minimal"] .sidebar { --menu-ink:#94e2b8; }
        .dark body[data-ui-theme="bento"] .sidebar { --menu-ink:#f9ca88; }
        .sidebar nav :is(.active,.has-active) .menu-glyph { color:inherit; }
    </style>
</head>
<body @if($diAplikasiAndroid) data-sims-app="android" data-sims-peran="{{ $access }}" @endif data-ui-theme="{{ $pref->dashboard_theme ?? 'windows11' }}" data-saved-ui-theme="{{ $pref->dashboard_theme ?? 'windows11' }}"
      data-wallpaper-base="{{ asset('images/themes') }}" data-appearance-owner="{{ auth()->id() }}" data-appearance-enabled="{{ !$kioskChrome && auth()->check() && !(\App\Support\ModeUjian::aktif() && $access === 'siswa') ? '1' : '0' }}"
      class="app-bg antialiased text-slate-800 dark:text-slate-100 relative overflow-hidden" data-motif="{{ $pref->motif ?? 'botanical' }}" data-style="{{ $pref->ui_style ?? 'soft' }}">

<div id="sims-wallpaper" aria-hidden="true"></div><div id="sims-wallpaper-shade" aria-hidden="true"></div>
{{-- ===== Dekorasi motif (ikut tema pilihan) — dilewati di halaman ujian (lihat $ujianRingan) ===== --}}
@unless($ujianRingan)
@include('partials.decorations')
@endunless

@php $myFace = $ujianRingan ? null : (auth()->user()?->siswa?->face_photo_url ?? auth()->user()?->guru?->face_photo_url); @endphp

{{-- h-screen (100vh) TIDAK cocok di mobile: address bar yang muncul/hilang bikin 100vh
     ≠ tinggi layar terlihat → konten terpotong & muncul area putih saat scroll. h-[100dvh]
     (dynamic viewport height) mengikuti tinggi layar sebenarnya; h-screen jadi fallback
     utk browser lama yang belum dukung dvh. --}}
<div class="sims-app-frame h-screen h-[100dvh] flex flex-col relative z-10 min-h-0" :class="{ 'mob-open': mobileOpen }">
@if(\App\Support\ModeUjian::aktif() && in_array(auth()->user()?->access, ['superadmin', 'admin', 'kepala', 'kurikulum']))
    <div class="bg-amber-500 text-slate-900 px-4 py-2 text-xs sm:text-sm font-bold flex items-center justify-between shadow-md z-[100] flex-shrink-0">
        <div class="flex items-center gap-2 min-w-0">
            <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" class="flex-shrink-0"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
            <span class="truncate">MODE UJIAN AKTIF: Siswa terkunci hanya di ruang ujian. Seluruh polling, ticker SIMS-NET, dan notifikasi dinonaktifkan.</span>
        </div>
        <form method="POST" action="{{ route('setting.mode-ujian.toggle') }}" class="m-0 flex-shrink-0">
            @csrf
            <button type="submit" class="bg-slate-900 hover:bg-black text-white px-3 py-1 rounded-lg text-xs font-semibold flex items-center gap-1.5 transition cursor-pointer">
                Matikan Mode Ujian
            </button>
        </form>
    </div>
@endif

@if(\App\Support\ModeUjian::aktif() && auth()->user()?->access === 'siswa')
    <div class="bg-emerald-600 text-white px-4 py-1.5 text-xs font-bold text-center flex-shrink-0 shadow-sm">
        🛡️ Mode Ujian Aktif — Siswa berada di ruang ujian terisolasi.
    </div>
@endif
    <div class="sims-workspace flex-1 flex relative overflow-hidden min-h-0">
        <div class="sidebar-overlay lg:hidden" @click="mobileOpen=false"></div>

    {{-- ============ SIDEBAR (disembunyikan di mode kiosk) ============ --}}
    @unless($kioskChrome)
    <aside class="sidebar flex flex-col flex-shrink-0 z-50 fixed inset-y-0 left-0 lg:relative -translate-x-full lg:translate-x-0"
           :class="mini ? 'w-[78px] is-mini' : 'w-[258px]'"
           :style="sidebarStyle">

        <div class="flex items-center gap-3 h-16 px-5 pt-2 flex-shrink-0">
            <div class="flex items-center gap-2.5 min-w-0">
                <div class="w-9 h-9 rounded-xl grid place-items-center flex-shrink-0 shadow overflow-hidden" style="{{ $sekolahLogoUrl && $sekolahLogoExt === 'png' ? '' : 'background:linear-gradient(135deg,var(--cp),var(--cps))' }}">
                    @if($sekolahLogoUrl)
                        <img src="{{ $sekolahLogoUrl }}" class="w-full h-full {{ in_array($sekolahLogoExt, ['jpg', 'jpeg']) ? 'object-contain' : 'object-cover' }}" alt="Logo">
                    @else
                        <svg viewBox="0 0 24 24" fill="none" class="w-5 h-5 text-white" stroke="currentColor" stroke-width="2.2"><path d="M12 3L1 9l11 6 9-4.91V17M1 9v7" stroke-linecap="round" stroke-linejoin="round"/></svg>
                    @endif
                </div>
                <span x-show="!mini" class="font-extrabold text-[15px] leading-tight break-words" style="color:var(--stx)">{{ $namaSekolah ?? 'Edutive' }}</span>
            </div>
        </div>

        {{-- overflow-x-hidden: label panjang di "Baru dibuka" dulu melebarkan nav (273 > 250 px) sehingga sidebar bisa digeser ke samping di HP. --}}
        <nav class="flex-1 overflow-y-auto overflow-x-hidden px-3 py-2 pb-6 space-y-0.5"
             data-icon-base="{{ parse_url(asset('images/sidebar'), PHP_URL_PATH) }}"
             x-data="{
                 iconTheme: document.body.dataset.uiTheme,
                 iconBase: $el.dataset.iconBase,
                 get iconSheet() {
                     const theme = ['windows11','macos','fluent','macos-minimal','bento'].includes(this.iconTheme) ? this.iconTheme : 'windows11';
                     return this.iconBase + '/' + theme + '.svg?v=1#';
                 }
             }"
             @sims-theme-changed.window="iconTheme = document.body.dataset.uiTheme">
            @if(\App\Support\ModeUjian::aktif() && auth()->user()?->access === 'siswa')
                <div class="px-2 py-4 space-y-2">
                    <div class="px-3 py-1.5 text-[10px] font-bold uppercase tracking-wider text-slate-400">
                        Mode Ujian Aktif
                    </div>
                    <a href="{{ route('ujian.siswa.index') }}" class="nav-link active flex items-center px-3 py-2.5 gap-3 rounded-xl bg-primary text-white font-bold shadow-sm">
                        <i data-lucide="file-text" class="w-5 h-5 flex-shrink-0"></i>
                        <span x-show="!mini" class="text-sm">Ujian Saya</span>
                    </a>
                </div>
            @else
            @php
                // $access/$isAdmin sudah dihitung di atas (dekat $kioskChrome), dipakai lagi di sini.
                // Grup menu: key => [label, ikon, items[]]; item = [route, [pattern...], ikon, label]
                // ModulAktif: on/off per sekolah dari Pengaturan → Fitur (default aktif).
                $modulOn = fn (string $kode) => \App\Support\ModulAktif::aktif($kode);
                // $grupChatTampil sudah dihitung sekali di blok @php paling atas (dipakai ulang di
                // sini + skrip badge di bawah) — GrupChatMenu::tampil() query keanggotaan grup 1x.
                $groups = [];

                // ── Absensi (self-service: absen QR + absensi guru pribadi) ──
                if ($modulOn('absensi')) {
                    $absensiSayaItems = [];
                    // Absen QR hanya ditawarkan bila metode absensi sekolah mengizinkan QR
                    // (default 'wajah' → menu yang selalu ditolak server tidak ditampilkan).
                    if ((auth()->user()?->siswa || auth()->user()?->guru) && \App\Support\AbsensiGuru::bolehQr()) {
                        $absensiSayaItems[] = ['absen.qr', ['absen.qr'], 'qr-code', 'Absen QR'];
                    }
                    if (auth()->user()?->guru) {
                        $absensiSayaItems[] = ['presensi-guru.self', ['presensi-guru.self'], 'clock', 'Absensi'];
                    }
                    if (!empty($absensiSayaItems)) {
                        $groups['absensi_saya'] = ['Absensi', 'qr-code', $absensiSayaItems];
                    }
                }

                if ($isAdmin || auth()->user()?->canAccess('manage_users')) {
                    $masterItems = [];
                    if ($isAdmin || auth()->user()?->canAccess('manage_users')) {
                        $masterItems[] = ['guru.index',      ['guru.*'],            'users',          'Data Guru'];
                        $masterItems[] = ['siswa.index',     ['siswa.*'],           'graduation-cap', 'Data Siswa'];
                        if ($modulOn('alumni')) {
                            $masterItems[] = ['alumni.index',    ['alumni.*'],          'award',          'Data Alumni'];
                        }
                        $masterItems[] = ['kelas.index',     ['kelas.*'],           'door-open',      'Data Kelas'];
                        $masterItems[] = ['pelajaran.index', ['pelajaran.*'],       'book-open-text', 'Mata Pelajaran'];
                        if ($modulOn('kartu_pelajar')) {
                            $masterItems[] = ['kartu-pelajar.kelola', ['kartu-pelajar.kelola'], 'id-card', 'Kartu Pelajar'];
                        }
                        $masterItems[] = ['kartu-guru.kelola', ['kartu-guru.*'], 'contact-round', 'Kartu ID Guru'];
                    }
                    if (!empty($masterItems)) {
                        $groups['master'] = ['Data Master', 'database', $masterItems];
                    }
                }

                // ── Absensi & Presensi ──
                if ($modulOn('absensi')) {
                    $presensiItems = [];
                    if ($isAdmin || auth()->user()?->canAccess('manage_absensi')) {
                        $presensiItems[] = ['kalender.index', ['kalender.*'], 'calendar-days', 'Kalender Absensi'];
                        $presensiItems[] = ['absensi.index',       ['absensi.*'],       'clipboard-check', 'Absensi Siswa'];
                        $presensiItems[] = ['presensi-guru.index', ['presensi-guru.*'], 'user-check',      'Presensi Guru'];
                        $presensiItems[] = ['wajah.galeri',        ['wajah.*'],         'scan-face',       'Validasi Wajah'];
                        $presensiItems[] = ['qr.absensi',          ['qr.*'],            'qr-code',         'QR Absensi'];
                        // Pantau Lokasi: admin / kepala / kesiswaan (sekolah) — riwayat GPS absen, bukan live track.
                        if (\App\Support\PantauLokasi::menuTampil() && \App\Support\PantauLokasi::canViewSchoolWide(auth()->user())) {
                            $presensiItems[] = ['pantau-lokasi.index', ['pantau-lokasi.*'], 'map-pinned', 'Pantau Lokasi'];
                        }
                    }
                    // 7 KAIH: siswa isi sendiri tiap pagi; walikelas/admin lihat rekap; admin/kurikulum kelola soal.
                    if (auth()->user()?->siswa) {
                        $presensiItems[] = ['kaih.isi', ['kaih.isi'], 'heart-handshake', 'Isi 7 KAIH'];
                    }
                    if ($isAdmin || auth()->user()?->canAccess('manage_kaih')) {
                        $presensiItems[] = ['kaih.rekap', ['kaih.rekap', 'kaih.override.*'], 'list-checks', 'Rekap 7 KAIH'];
                    }
                    if ($isAdmin || auth()->user()?->canAccess('manage_kaih')) {
                        $presensiItems[] = ['kaih.soal', ['kaih.soal', 'kaih.opsi.*'], 'settings-2', 'Soal 7 KAIH'];
                    }
                    if (!empty($presensiItems)) {
                        $groups['presensi'] = ['Absensi & Presensi', 'clipboard-check', $presensiItems];
                    }
                }

                // Survei Pembelajaran: hanya admin, role yang diberi akses (view_survei atau jadi_surveyor), dan siswa.
                // Selebihnya (guru biasa tanpa izin khusus, walikelas tanpa izin, tendik, dll) benar-benar dihilangkan dari menu.
                // Mati total selama Mode Ujian.
                $canAccessSurvei = $access === 'siswa'
                    || ($isAdmin ?? false)
                    || (auth()->user()?->canViewSurveiResults() ?? false)
                    || (auth()->user()?->canFacilitateSurvei() ?? false);

                if (\App\Support\ModeUjian::nonaktif() && $canAccessSurvei) {
                    $groups['survei'] = ['Survei', 'clipboard-list', [['survei.index', ['survei.*'], 'clipboard-list', 'Survei Pembelajaran']]];
                }

                // ── Akademik ──
                $akademik = [];
                if ($modulOn('akademik')) {
                    if ($access !== 'orangtua') {
                        $akademik[] = ['classroom.index', ['classroom.*'], 'graduation-cap', 'Ruang Kelas'];
                    }

                    if ($modulOn('arena_belajar') && $access !== 'orangtua') {
                        $akademik[] = ['jagat-misi.index', ['jagat-misi.*'], 'gamepad-2', 'Arena Belajar'];
                    }

                    // Ludensa datang dari paket composer terpisah (ludensa/ludensa) yg route-nya baru
                    // ada setelah paket itu terpasang. Setting modulnya default AKTIF, jadi tanpa cek
                    // Route::has() ini setiap halaman 500 ("Route [ludensa.beranda] not defined") di
                    // instalasi yg belum/tidak memasang paketnya.
                    $ludensaSiap = $modulOn('ludensa') && \Illuminate\Support\Facades\Route::has('ludensa.beranda');

                    if ($ludensaSiap && $access === 'siswa' && \App\Integrations\Ludensa\LudensaJenjang::bolehAksesSiswa(auth()->user())) {
                        $akademik[] = ['ludensa.beranda', ['ludensa.siswa.*'], 'sparkles', 'Arena Petualangan SD'];
                    }

                    if ($ludensaSiap && \App\Support\UserRole::matches($access, 'guru', 'walikelas', 'admin', 'superadmin')) {
                        $akademik[] = ['ludensa.beranda', ['ludensa.guru.*', 'ludensa.admin.*'], 'sparkles', 'Arena Petualangan SD'];
                    }

                    if ($isAdmin || auth()->user()?->canAccess('manage_jadwal')) {
                        $akademik[] = ['jadwal.index', ['jadwal.*'], 'calendar-clock', 'Jadwal Pelajaran'];
                    } elseif (auth()->user()?->guru) {
                        $akademik[] = ['jadwal.guru', ['jadwal.guru'], 'calendar-clock', 'Jadwal Mengajar'];
                    }

                    if ($isAdmin || auth()->user()?->canAccess('view_all_nilai')) {
                        $akademik[] = ['nilai.index', ['nilai.*'], 'pencil-line', 'Penilaian'];
                        $akademik[] = ['ekskul.index', ['ekskul.*'], 'volleyball', 'Ekstrakurikuler'];
                    } elseif (auth()->user()?->guru) {
                        $akademik[] = ['nilai.index', ['nilai.*'], 'pencil-line', 'Buku Guru'];
                        $akademik[] = ['ekskul.index', ['ekskul.*'], 'volleyball', 'Ekstrakurikuler'];
                    }

                    if ($isAdmin || auth()->user()?->canAccess('manage_rapor')) {
                        $akademik[] = ['rekap.nilai', ['rekap.*'], 'table-2', 'Rekap Nilai'];
                        $akademik[] = ['cetak.rapor.index', ['cetak.*'], 'printer', 'Cetak Rapor'];
                    }

                    if (auth()->user()?->siswa || $access === 'orangtua') {
                        $akademik[] = ['nilai.self', ['nilai.self'], 'chart-column', 'Nilai Saya'];
                    }

                    if ($modulOn('ujian') && $access === 'siswa') {
                        $akademik[] = ['ujian.siswa.index', ['ujian.siswa.*'], 'file-check-2', 'Ujian Saya'];
                    }
                }

                // Asisten Guru: guru mapel, wali kelas, Kepala Sekolah, semua Waka, admin — bukan siswa/orang tua
                if ($modulOn('asisten_guru') && \App\Support\UserRole::matches($access, 'guru', 'walikelas', 'kepala', 'kurikulum', 'kesiswaan', 'humas', 'sarpras', 'sapras', 'admin')) {
                    $akademik[] = ['ai.teacher.index', ['ai.teacher.*'], 'sparkles', 'Asisten Guru'];
                }

                if (!empty($akademik)) {
                    $groups['akademik'] = ['Akademik', 'book-open-check', $akademik];
                }

                // ── Perangkat Ajar ── semua dokumen perencanaan guru dalam satu grup
                if ($modulOn('akademik')) {
                    $perangkatItems = [];
                    $pantauPerangkat = $isAdmin || auth()->user()?->canAccess('manage_perangkat');
                    if ($pantauPerangkat || auth()->user()?->guru || auth()->user()?->canAccess('sahkan_perangkat')) {
                        $perangkatItems[] = ['kalpen.index', ['kalpen.*'], 'calendar-days', 'Kalender Pendidikan'];
                    }
                    if (auth()->user()?->guru) {
                        $perangkatItems[] = ['susun.index', ['susun.*'], 'notebook-pen', 'Susun Perangkat'];
                    }
                    if (auth()->user() && \App\Models\PerangkatOnline::pemeriksa(auth()->user())) {
                        $perangkatItems[] = ['pengesahan.index', ['pengesahan.*'], 'clipboard-check', 'Pengesahan Perangkat'];
                    }
                    if ($pantauPerangkat) {
                        $perangkatItems[] = ['perangkat.index', ['perangkat.index', 'perangkat.show'], 'folder-check', 'Berkas Perangkat Guru'];
                    } elseif (auth()->user()?->guru) {
                        $perangkatItems[] = ['perangkat.self', ['perangkat.self', 'perangkat.show'], 'folder-check', 'Berkas Perangkat Saya'];
                    }
                    if (\App\Support\UserRole::matches($access, 'guru', 'walikelas', 'kepala', 'kurikulum', 'kesiswaan', 'humas', 'sarpras', 'sapras', 'admin', 'superadmin')) {
                        $perangkatItems[] = ['rpm.index', ['rpm.*'], 'scroll-text', 'RPM Digital'];
                    }
                    if (!empty($perangkatItems)) {
                        $groups['perangkat'] = ['Perangkat Ajar', 'folder-check', $perangkatItems];
                    }
                }

                // ── Analisis Data (Fase 4) — narasi data untuk pimpinan/staf ──
                if ($modulOn('analisis_ai') && ($isAdmin || in_array($access, ['kepala', 'kurikulum', 'kesiswaan']))) {
                    $groups['analisis'] = ['Analisis Data', 'sparkles', [
                        ['ai.analyze.index', ['ai.analyze.*'], 'chart-line', 'Narasi Data'],
                        ['ai.rag.index',     ['ai.rag.*'],     'file-search', 'Asisten Dokumen'],
                    ]];
                }

                // ── Agenda ──
                if ($modulOn('agenda')) {
                    $agendaItems = [];
                    if (auth()->user()?->guru) {
                        $agendaItems[] = ['agenda.index', ['agenda.index','agenda.create','agenda.edit'], 'clipboard-pen-line', 'Agenda Guru'];
                    }
                    if ($isAdmin || auth()->user()?->canAccess('manage_agenda')) {
                        $agendaItems[] = ['agenda.rekap', ['agenda.rekap','agenda.validasi'], 'calendar-check-2', 'Rekap Agenda'];
                        $agendaItems[] = ['agenda.batas', ['agenda.batas'], 'book-open-text', 'Buku Batas'];
                    }
                    // Agenda Rapat: semua guru/staff boleh lihat; kelola penuh utk admin/manage_rapat/sekretaris rapat.
                    if (auth()->user()?->guru || $isAdmin || auth()->user()?->canAccess('manage_rapat') || in_array($access, ['kesiswaan','humas','sarpras','kurikulum','kepala','tendik','bendahara'])) {
                        $agendaItems[] = ['rapat.index', ['rapat.*'], 'users-round', 'Agenda Rapat'];
                    }
                    if ($isAdmin) {
                        $agendaItems[] = ['kegiatan.index', ['kegiatan.*'], 'calendar-check', 'Absensi Kegiatan'];
                    }
                    if (!empty($agendaItems)) {
                        $groups['agenda'] = ['Agenda', 'notebook-pen', $agendaItems];
                    }
                }

                // ── Piket Guru & Substitusi Kelas ──
                if ($modulOn('piket')) {
                    $piketItems = [];

                    // Rotasi jadwal: admin saja (selaras JadwalPiketPolicy::manage)
                    if ($isAdmin) {
                        $piketItems[] = ['piket.jadwal', ['piket.jadwal'], 'calendar-days', 'Jadwal Piket'];
                    }

                    // Operasional harian: kepala/kurikulum (read-only) atau guru piket aktif
                    $bolehOperasionalPiket = in_array($access, ['kepala', 'kurikulum', 'admin', 'superadmin'])
                        || (auth()->user()?->guru?->uuid && \App\Models\JadwalPiket::isPiketAktif(auth()->user()->guru->uuid));

                    if ($bolehOperasionalPiket) {
                        $piketItems = array_merge($piketItems, [
                            ['piket.tidak-hadir', ['piket.tidak-hadir'], 'user-x', 'Guru Tidak Hadir'],
                            ['piket.penugasan', ['piket.penugasan*'], 'user-cog', 'Penugasan Pengganti'],
                            ['piket.tugas', ['piket.tugas', 'piket.tugas.unduh'], 'briefcase', 'Tugas Kelas'],
                        ]);
                    }
                    
                    // Semua guru bisa melapor ketidakhadiran mandiri / isi tugas
                    if (auth()->user()?->guru?->uuid) {
                        $piketItems[] = ['piket.tugas-saya', ['piket.tugas-saya'], 'calendar-minus', 'Penugasan Ketidakhadiran'];
                    }
                    
                    if (!empty($piketItems)) {
                        $groups['piket'] = ['Guru Piket', 'shield-check', $piketItems];
                    }
                }

                // ── Kedisiplinan ──
                // $bolehKelolaDisiplin/$bolehLihatDisiplin/$disiplinItems didefinisikan DI LUAR gate
                // modulOn('disiplin') karena Pemanggilan Ortu/Siswa (di bawah) memakainya independen
                // dari modul disiplin — kalau di dalam gate, saat modul off variabelnya undefined
                // dan bikin seluruh layout (dipakai di semua halaman) crash.
                $jenisAturan = \App\Models\Setting::get('jenis_aturan', 'p3');
                $bolehKelolaDisiplin = $isAdmin || auth()->user()?->canAccess('manage_disiplin');
                $sekretarisKelasId = auth()->user()?->siswa?->sekretarisKelasId();
                $bolehAjukanDisiplin = auth()->user()?->guru || $sekretarisKelasId;
                $bolehLihatDisiplin = auth()->user()?->siswa || $access === 'orangtua';
                $disiplinItems = [];
                if ($modulOn('disiplin')) {
                    if ($jenisAturan === 'poin') {
                        if ($bolehKelolaDisiplin) {
                            $disiplinItems[] = ['poin.index', ['poin.index', 'poin.create', 'poin.edit'], 'list-checks', 'Master Aturan'];
                            $disiplinItems[] = ['poin.siswa.index', ['poin.siswa.*'], 'users', 'Poin Siswa'];
                            $disiplinItems[] = ['poin.dashboard', ['poin.dashboard'], 'trophy', 'Dashboard Kedisiplinan'];
                            $disiplinItems[] = ['poin.temp.index', ['poin.temp.*'], 'inbox', 'Pengajuan Poin'];
                        }
                        if ($bolehAjukanDisiplin) {
                            $disiplinItems[] = ['poin.guru.index', ['poin.guru.*'], 'square-plus', 'Ajukan Poin'];
                        }
                        if ($bolehLihatDisiplin) {
                            $disiplinItems[] = ['poin.self', ['poin.self'], 'user-round', 'Poin Saya'];
                        }
                    } else {
                        if ($bolehKelolaDisiplin) {
                            $disiplinItems[] = ['p3.index', ['p3.index', 'p3.create', 'p3.edit'], 'list-checks', 'Master Kategori'];
                            $disiplinItems[] = ['p3.siswa.index', ['p3.siswa.*'], 'users', 'P3 Siswa'];
                            $disiplinItems[] = ['p3.temp.index', ['p3.temp.*'], 'inbox', 'Pengajuan P3'];
                        }
                        if ($bolehAjukanDisiplin) {
                            $disiplinItems[] = ['p3.guru.index', ['p3.guru.*'], 'square-plus', 'Ajukan P3'];
                        }
                        if ($bolehLihatDisiplin) {
                            $disiplinItems[] = ['p3.self', ['p3.self'], 'user-round', 'P3 Saya'];
                        }
                    }
                    if (!empty($disiplinItems)) {
                        $groups['disiplin'] = [$jenisAturan === 'poin' ? 'Poin & Aturan' : 'P3 Kedisiplinan', 'shield-alert', $disiplinItems];
                    }
                }
                // Pemanggilan Ortu/Siswa: independen dari jenis_aturan, tampil di grup disiplin
                // yg sedang aktif. Admin/kesiswaan lihat semua; guru biasa lihat riwayat sendiri.
                if ($bolehKelolaDisiplin) {
                    $disiplinItems[] = ['pemanggilan.index', ['pemanggilan.index', 'pemanggilan.show', 'pemanggilan.edit', 'pemanggilan.create'], 'phone-call', 'Pemanggilan Ortu/Siswa'];
                } elseif (auth()->user()?->guru) {
                    $disiplinItems[] = ['pemanggilan.riwayat', ['pemanggilan.riwayat', 'pemanggilan.create', 'pemanggilan.show', 'pemanggilan.edit'], 'phone-call', 'Pemanggilan Ortu/Siswa'];
                }
                if ($bolehLihatDisiplin) {
                    $disiplinItems[] = ['pemanggilan.self', ['pemanggilan.self'], 'phone-call', 'Pemanggilan Saya'];
                }

                if (!empty($disiplinItems)) {
                    $groups['disiplin'] = [$jenisAturan === 'poin' ? 'Poin & Aturan' : 'P3 Kedisiplinan', 'shield-alert', $disiplinItems];
                }

                // ── Wali Kelas ──
                if (auth()->user()?->guru?->walikelas) {
                    $walikelasItems = [
                        ['walikelas.siswa.index', ['walikelas.siswa.*'], 'users-round', 'Data Siswa Kelas'],
                                                ['walikelas.sekretaris.form', ['walikelas.sekretaris.*'], 'user-cog', 'Set Sekretaris'],
                        ['walikelas.ruang_kelas.index', ['walikelas.ruang_kelas.*'], 'monitor-play', 'Pantau Tugas Ruang Kelas'],
                    ];
                    if ($modulOn('absensi')) {
                        // Digabung 1 menu (Absensi + Rekap + Daftar Wajah sudah saling ditautkan
                        // lewat tombol di dalam halaman absensi.index), pola sama dgn menu admin
                        // "Absensi Siswa" yang juga pakai wildcard absensi.*.
                        $walikelasItems[] = ['absensi.index', ['absensi.*'], 'clipboard-check', 'Absensi Kelas Saya'];
                        $walikelasItems[] = ['wajah.galeri', ['wajah.*'], 'scan-face', 'Validasi Wajah Kelas'];
                        $walikelasItems[] = ['kaih.rekap', ['kaih.rekap', 'kaih.override.*'], 'list-checks', 'Rekap 7 KAIH Kelas'];
                        if (\App\Support\PantauLokasi::menuTampil()) {
                            $walikelasItems[] = ['pantau-lokasi.index', ['pantau-lokasi.*'], 'map-pinned', 'Pantau Lokasi Kelas'];
                        }
                    }
                    if ($modulOn('disiplin')) {
                        // ?lingkup=kelas: wali kelas yg juga kesiswaan tetap melihat KELASNYA saja di
                        // menu ini; menu "Poin Siswa"/"P3 Siswa" (grup disiplin) tanpa param = semua siswa.
                        $walikelasItems[] = $jenisAturan === 'poin'
                            ? ['poin.siswa.index', ['poin.siswa.*'], 'shield-alert', 'Poin Siswa Kelas', ['lingkup' => 'kelas']]
                            : ['p3.siswa.index', ['p3.siswa.*'], 'shield-alert', 'P3 Siswa Kelas', ['lingkup' => 'kelas']];
                    }
                    if ($modulOn('kokurikuler')) {
                        $walikelasItems[] = ['walikelas.kokurikuler.index', ['walikelas.kokurikuler.*'], 'clipboard-list', 'Kokurikuler'];
                    }
                    if ($modulOn('akademik') && \App\Models\Setting::get('walikelas_lihat_nilai', '0') === '1') {
                        $walikelasItems[] = ['walikelas.nilai.index', ['walikelas.nilai.*'], 'graduation-cap', 'Nilai Kelas Saya'];
                    }

                    if ($modulOn('akademik') && !$isAdmin && !auth()->user()?->canAccess('manage_rapor')) {
                        $walikelasItems[] = ['rekap.nilai', ['rekap.*'], 'table-2', 'Rekap Nilai'];
                        $walikelasItems[] = ['cetak.rapor.index', ['cetak.*'], 'printer', 'Cetak Rapor'];
                    }

                    $groups['walikelas'] = ['Wali Kelas', 'presentation', $walikelasItems];
                }

                // ── Sekretaris Kelas (siswa yg ditunjuk wali kelas) ──
                // "Ajukan Poin/P3" sekretaris sudah tampil di grup Kedisiplinan di atas
                // ($bolehAjukanDisiplin); di sini cuma menu absensi krn beda modul (absensi vs
                // disiplin) — kalau digabung ke grup lain, menu itu ikut hilang saat modul
                // disiplin/absensi yg lain sedang off.
                if ($sekretarisKelasId && $modulOn('absensi')) {
                    $groups['sekretaris'] = ['Sekretaris Kelas', 'clipboard-check', [
                        ['absensi.index', ['absensi.*'], 'clipboard-check', 'Absensi Kelas Saya'],
                    ]];
                }

                // ── Sarana & Prasarana ──
                if ($modulOn('sarpras')) {
                    $bolehKelolaSarpras = Gate::allows('sarpras.aset.kelola');
                    if ($bolehKelolaSarpras) {
                        $groups['sarpras'] = ['Sarana & Prasarana', 'building-2', [
                            ['sarpras.dashboard',        ['sarpras.dashboard'],                          'layout-dashboard', 'Dashboard'],
                            ['sarpras.aset.index',       ['sarpras.aset.*','sarpras.kategori.*','sarpras.supplier.*'], 'package', 'Inventaris'],
                            ['sarpras.denah.index',      ['sarpras.denah.*','sarpras.ruangan.*'],        'map',              'Ruangan & Denah'],
                            ['sarpras.peminjaman.index', ['sarpras.peminjaman.*'],                       'hand-helping',     'Peminjaman'],
                            ['sarpras.kerusakan.index',  ['sarpras.kerusakan.*','sarpras.perbaikan.*','sarpras.jadwal.*'], 'wrench', 'Kerusakan & Perawatan'],
                            ['sarpras.laporan.index',    ['sarpras.laporan.*','sarpras.mutasi.*','sarpras.penghapusan.*','sarpras.pengadaan.*','sarpras.stok-opname.*'], 'file-bar-chart', 'Laporan & Administrasi'],
                        ]];
                    } elseif (Gate::allows('sarpras.dashboard.lihat')) {
                        $groups['sarpras'] = ['Sarana & Prasarana', 'building-2', [
                            ['sarpras.peminjaman.index', ['sarpras.peminjaman.*'],                       'hand-helping',     'Peminjaman'],
                            ['sarpras.kerusakan.index',  ['sarpras.kerusakan.*'],                        'triangle-alert',   'Lapor Kerusakan'],
                            ['sarpras.denah.index',      ['sarpras.denah.*','sarpras.ruangan.*'],        'map',              'Ruangan & Denah'],
                        ]];
                    }
                }

                // ── Keuangan ──
                if ($modulOn('keuangan') && ($isAdmin || auth()->user()?->canAccess('manage_keuangan') || in_array($access, ['kepala', 'kepala_sekolah'], true))) {
                    $groups['keuangan'] = ['Keuangan / SPP', 'wallet', [
                        ['keuangan.index',      ['keuangan.index','keuangan.kelas','keuangan.bendahara-ai.wawasan','keuangan.bendahara-ai.export-paket'], 'layout-dashboard', 'Pembayaran SPP'],
                        ['keuangan.verifikasi', ['keuangan.verifikasi','keuangan.bendahara-ai.*'],             'badge-check',      'Verifikasi'],
                        ['keuangan.bank',       ['keuangan.bank'],                   'landmark',         'Bank & Metode'],
                        ['keuangan.rkas.index', ['keuangan.rkas.*'],                'file-spreadsheet', 'RKAS / BOSP'],
                    ]];
                }

                // ── Ujian (formal: Harian/PTS/PAS/UAS) — terpisah dari Ruang Kelas/Arena Belajar ──
                // auth()->user()?->guru (bukan cuma access==='guru') supaya staf dual-role
                // kurikulum/kesiswaan/sapras yg JUGA mengajar (punya profil Guru + Ngajar)
                // ikut lihat menu ini — kepala/kurikulum tetap dipertahankan terpisah krn
                // mereka boleh MEMANTAU semua ujian (UjianPolicy::monitor()) walau tak mengajar.
                if ($modulOn('ujian') && ($isAdmin || auth()->user()?->canAccess('manage_ujian') || auth()->user()?->guru || in_array($access, ['kepala', 'kurikulum'], true))) {
                    $ujianItems = [
                        ['ujian.index', [
                            'ujian.index', 'ujian.show', 'ujian.edit', 'ujian.pratinjau', 'ujian.update', 'ujian.publish', 'ujian.close', 'ujian.reopen', 'ujian.destroy',
                            'ujian.pengaturan.*', 'ujian.kelas.*', 'ujian.token.*', 'ujian.soal.*', 'ujian.analisis.*', 'ujian.grading.*', 'ujian.hasil.*', 'ujian.pembahasan.*', 'ujian.monitor.*'
                        ], 'file-check-2', 'Kelola Ujian'],
                    ];
                    // Paket Ujian (folder PTS/PAS/UAS formal + ruangan/jadwal/pengawas) khusus
                    // admin/pengelola — guru biasa cuma bikin Ulangan Harian lepas (lihat
                    // UjianController::store()), tak lagi perlu/boleh sentuh Paket sama sekali.
                    if ($isAdmin || auth()->user()?->canAccess('manage_ujian')) {
                        $ujianItems[] = ['ujian.paket.index', ['ujian.paket.*'], 'folder-check', 'Paket Ujian'];
                        $ujianItems[] = ['ujian.rekap.index', ['ujian.rekap.*'], 'clipboard-list', 'Rekap Berita Acara'];
                    }
                    $ujianItems[] = ['bank-soal.index', ['bank-soal.*'], 'library', 'Bank Soal'];
                    // Halaman "1 halaman" reset-kunci/hadir/berita-acara — jalur masuk UTAMA lewat scan
                    // QR fisik di ruangan (guru mana pun boleh, asal ruangan py jadwal hari itu), menu
                    // ini cuma jalur cadangan tanpa scan.
                    if (auth()->user()?->guru) {
                        $ujianItems[] = ['ujian.ruangan.saya', ['ujian.ruangan.*'], 'door-open', 'Ruang Ujian Hari Ini'];
                    }
                    $groups['ujian'] = ['Ujian', 'file-check-2', $ujianItems];
                }

                // ── Pemilihan OSIS (paslon, token QR, dashboard live, hasil) ──
                if ($modulOn('osis') && ($isAdmin || auth()->user()?->canAccess('manage_osis'))) {
                    $groups['osis'] = ['Pemilihan OSIS', 'award', [
                        ['osis.index', ['osis.*'], 'award', 'Kelola Pemilihan'],
                    ]];
                }

                // ── Cetak Data (export Excel: siswa, guru, kelas, absensi guru, agenda, nilai) ──
                if ($modulOn('cetak') && $isAdmin) {
                    $groups['cetak'] = ['Cetak Data', 'printer', [
                        ['cetak.siswa.index', ['cetak.siswa.*'], 'users-round', 'Data Siswa'],
                        ['cetak.guru.index', ['cetak.guru.*'], 'user-round', 'Data Guru'],
                        ['cetak.kelas.index', ['cetak.kelas.*'], 'school', 'Data Kelas'],
                        ['cetak.absensiGuru.index', ['cetak.absensiGuru.*'], 'clipboard-check', 'Absensi Guru'],
                        ['cetak.absensiSiswa.index', ['cetak.absensiSiswa.*'], 'calendar-check-2', 'Absensi Siswa'],
                        ['cetak.agenda.index', ['cetak.agenda.*'], 'notebook-pen', 'Data Agenda'],
                        ['cetak.bukuBatas.index', ['cetak.bukuBatas.*'], 'book-open-text', 'Buku Batas'],
                        ['cetak.formatif.index', ['cetak.formatif.*'], 'pencil', 'Nilai Formatif'],
                        ['cetak.sumatif.index', ['cetak.sumatif.*'], 'clipboard-check', 'Nilai Sumatif'],
                        ['cetak.nilaiRapor.index', ['cetak.nilaiRapor.*'], 'file-text', 'Nilai Rapor'],
                        ['cetak.pas.index', ['cetak.pas.*'], 'file-check-2', 'Nilai PAS'],
                        ['cetak.penjabaran.index', ['cetak.penjabaran.*'], 'list-tree', 'Nilai Penjabaran'],
                    ]];
                }

                // ── Sistem ──
                if ($isAdmin || auth()->user()?->canAccess('manage_settings')) {
                    $groups['sistem'] = ['Sistem', 'sliders-horizontal', [
                        ['setting.index', ['setting.index', 'setting.kopRapor', 'setting.penjabaran', 'setting.tpRange'], 'settings-2', 'Pengaturan'],
                        // Halaman ini juga memuat toggle Fitur Aktif (dipindah dari tab Pengaturan
                        // supaya jadi satu tempat bersama pengaturan akses lain).
                        ['setting.roles', ['setting.roles'], 'shield-check', 'Hak Akses & Fitur'],
                        ['pembaruan.index', ['pembaruan.*'], 'sparkles', 'Info Pembaruan'],
                    ]];
                    // Langganan (lisensi) — hanya superadmin
                    if ($access === 'superadmin') {
                        $groups['sistem'][2][] = ['langganan.index', ['langganan.*'], 'badge-check', 'Langganan'];
                    }
                }
                // (Akun Saya dipindah ke dropdown profil di navbar)

                // Grup yang memuat halaman aktif → dibuka otomatis saat load. Beberapa route
                // (mis. poin.siswa.index) sengaja dipakai bareng di 2 grup berbeda (Poin & Aturan
                // milik kesiswaan + Wali Kelas milik walikelas, untuk user yang punya kedua peran) —
                // jadi di sini kumpulkan SEMUA grup yang cocok, bukan cuma yang pertama ketemu.
                // Pemilihan mana yang dibuka (kalau localStorage masih ingat grup mana yg sedang
                // dibuka user) ditentukan di JS (lihat openGroup), supaya klik dari dalam menu
                // Wali Kelas tidak "meloncat" membuka Poin & Aturan begitu saja.
                $activeGroups = [];
                foreach ($groups as $gk => $g) {
                    foreach ($g[2] as $it) {
                        if (request()->routeIs(...$it[1])) { $activeGroups[] = $gk; break; }
                    }
                }
                if (request()->routeIs('panduan.*', 'feedback.*')) {
                    $activeGroups[] = 'bantuan';
                }

                // Progressive disclosure: grup panjang → item inti (by route) + sub-expand "Semua …"
                $sidebarProgressive = [
                    'cetak' => [
                        'label' => 'Semua Cetak',
                        'core'  => ['cetak.siswa.index', 'cetak.guru.index', 'cetak.kelas.index'],
                    ],
                    'sarpras' => [
                        'label' => 'Semua Sarpras',
                        'core'  => ['sarpras.dashboard', 'sarpras.denah.index', 'sarpras.aset.index', 'sarpras.kerusakan.index', 'sarpras.peminjaman.index'],
                    ],
                    'presensi' => [
                        'label' => 'Semua Absensi',
                        'core'  => ['absensi.index', 'presensi-guru.index', 'kalender.index'],
                    ],
                ];
                $navRegistry = [
                    'dashboard' => [
                        'route'    => 'dashboard',
                        'label'    => 'Dashboard',
                        'icon'     => 'layout-dashboard',
                        'url'      => route('dashboard'),
                        'patterns' => ['dashboard'],
                    ],
                ];
                $registerNav = function (string $route, array $patterns, string $icon, string $label, array $routeParams = [], ?string $group = null) use (&$navRegistry) {
                    if (! \Illuminate\Support\Facades\Route::has($route)) {
                        return;
                    }
                    $navRegistry[$route] = [
                        'route'    => $route,
                        'label'    => $label,
                        'icon'     => $icon,
                        'url'      => route($route, $routeParams),
                        'patterns' => $patterns,
                        'group'    => $group,
                    ];
                };
                $registerNav('dashboard', ['dashboard'], 'layout-dashboard', 'Dashboard');
                // Rute yg SELALU tampil permanen di sidebar (Dashboard + link statis lain di luar
                // grup kategori) — dikecualikan dari "Baru Dibuka"/"Favorit" biar tak dobel tampil
                // (nama-nama ini dicek terlepas dari kondisi modul/role yg sesungguhnya menentukan
                // tampil-tidaknya link itu — aman kalau berlebih, cuma jadi tak pernah cocok bagi
                // user yg memang tak pernah melihat link itu sama sekali).
                $navPinnedRoutes = [
                    'dashboard', 'kartu-pelajar.self', 'kartu-guru.self', 'forum.index', 'pengumuman.index',
                    'grup.index', 'app.download', 'chatbot.admin.inbox', 'keuangan.tagihan.index', 'pantau-lokasi.index',
                ];
                $navExpandedDefaults = [];
                foreach ($groups as $gk => $g) {
                    $items = $g[2];
                    $prog = $sidebarProgressive[$gk] ?? null;
                    $primary = $items;
                    $more = [];
                    $moreLabel = 'Semua';
                    if ($prog) {
                        $coreOrder = array_flip($prog['core']);
                        $primary = [];
                        $more = [];
                        foreach ($items as $it) {
                            if (isset($coreOrder[$it[0]])) {
                                $primary[$coreOrder[$it[0]]] = $it;
                            } else {
                                $more[] = $it;
                            }
                        }
                        ksort($primary);
                        $primary = array_values($primary);
                        $moreLabel = $prog['label'];
                        if (empty($more)) {
                            $primary = $items;
                        } else {
                            foreach ($more as $it) {
                                if (request()->routeIs(...$it[1])) {
                                    $navExpandedDefaults[$gk] = true;
                                    break;
                                }
                            }
                        }
                    }
                    $groups[$gk][2] = ['primary' => $primary, 'more' => $more, 'moreLabel' => $moreLabel];
                    foreach ($items as $it) {
                        $registerNav($it[0], $it[1], $it[2], $it[3], $it[4] ?? [], $g[0]);
                    }
                }
                if ($modulOn('kartu_pelajar') && auth()->user()?->siswa) {
                    $registerNav('kartu-pelajar.self', ['kartu-pelajar.self'], 'id-card', 'Kartu Pelajar');
                }
                if (auth()->user()?->guru) {
                    $registerNav('kartu-guru.self', ['kartu-guru.self'], 'contact-round', 'Kartu ID');
                }
                if ($modulOn('forum') && auth()->user()?->can('viewAny', App\Models\ForumTopic::class)) {
                    $registerNav('forum.index', ['forum.*'], 'messages-square', 'Forum Diskusi');
                }
                if ($modulOn('pengumuman')) {
                    $registerNav('pengumuman.index', ['pengumuman.*'], 'megaphone', 'Pengumuman');
                }
                if ($modulOn('grup_chat') && $grupChatTampil) {
                    $registerNav('grup.index', ['grup.*'], 'users-round', 'Grup Chat');
                }
                $appDownloadOn = \App\Models\Setting::get('app_download_aktif') === '1'
                    && (\App\Models\Setting::get('app_apk_path') || \App\Models\Setting::get('app_windows_path'));
                if ($appDownloadOn) {
                    $registerNav('app.download', ['app.download'], 'download', 'Unduh Aplikasi');
                }
                if ($modulOn('chatbot') && $isAdmin) {
                    $registerNav('chatbot.admin.inbox', ['chatbot.admin.*'], 'message-circle', 'Chat / Inbox');
                }
                if ($modulOn('keuangan') && (auth()->user()?->siswa || auth()->user()?->access === 'orangtua')) {
                    $registerNav('keuangan.tagihan.index', ['keuangan.tagihan.*'], 'wallet', 'Tagihan SPP');
                }
                if ($modulOn('absensi') && $access === 'orangtua' && \App\Support\PantauLokasi::menuTampil() && \App\Support\PantauLokasi::canAccess(auth()->user())) {
                    $registerNav('pantau-lokasi.index', ['pantau-lokasi.*'], 'map-pinned', 'Pantau Lokasi');
                }
                $registerNav('pembaruan.riwayat', ['pembaruan.riwayat'], 'sparkles', 'Info Pembaruan');
                $registerNav('panduan.visual', ['panduan.*'], 'book-open-check', 'Panduan Visual');
                $registerNav('feedback.index', ['feedback.*'], 'message-square-heart', 'Saran & Masukan');
                $registerNav('profile.preference', ['profile.preference'], 'palette', 'Personalisasi');

                // Dock/Baru dibuka/Favorit tampil tanpa konteks grup sidebar: label kembar
                // (mis. "Dashboard" utama vs Sarpras, "Data Guru" master vs Cetak Data)
                // diberi nama grupnya agar bisa dibedakan. Sidebar tetap memakai label aslinya.
                $navLabelCount = array_count_values(array_column($navRegistry, 'label'));
                foreach ($navRegistry as $route => $entry) {
                    if (($navLabelCount[$entry['label']] ?? 0) > 1 && ($entry['group'] ?? null) && $entry['group'] !== $entry['label']) {
                        $navRegistry[$route]['label'] = $entry['label'].' · '.$entry['group'];
                    }
                }

                $navSearchItems = [];
                foreach ($groups as $g) {
                    $glabel = $g[0];
                    $bucket = $g[2];
                    $flat = array_merge($bucket['primary'] ?? [], $bucket['more'] ?? []);
                    foreach ($flat as $it) {
                        if (! \Illuminate\Support\Facades\Route::has($it[0])) {
                            continue;
                        }
                        $navSearchItems[] = [
                            'route' => $it[0],
                            'label' => $it[3],
                            'group' => $glabel,
                            'icon'  => $it[2],
                            'url'   => route($it[0], $it[4] ?? []),
                        ];
                    }
                }
                $navSearchItems = collect($navSearchItems)->unique('route')->values()->all();
            @endphp

            {{-- Menu utama (selalu tampil) --}}
            <button type="button" @click="toggleNavSection('nav')" x-show="!mini"
                    class="nav-section w-full flex items-center justify-between px-3 pt-2 pb-2 text-[11px] font-bold uppercase tracking-[.1em] hover:opacity-80 transition">
                <span>Navigasi</span>
                <i data-lucide="chevron-down" class="w-3 h-3 flex-shrink-0 transition-transform duration-200" :class="navSectionOpen.nav ? '' : '-rotate-90'"></i>
            </button>
            <div x-show="mini || navSectionOpen.nav" x-collapse>
                <a href="{{ route('dashboard') }}" data-nav-route="dashboard" aria-label="Dashboard" data-tip="Dashboard" class="nav-link flex items-center px-3 py-2.5 {{ request()->routeIs('dashboard') ? 'active' : '' }}" :class="mini ? 'justify-center' : 'gap-3'">
                    <svg data-menu-icon="layout-dashboard" class="menu-glyph" aria-hidden="true" focusable="false"><use :href="iconSheet + $el.parentElement.dataset.menuIcon"></use></svg>
                    <span x-show="!mini" class="text-sm truncate">Dashboard</span>
                </a>
            </div>

            {{-- Favorit & Baru dibuka (personal, localStorage) --}}
            {{-- Menu 'Baru dibuka' dihilangkan di viewport desktop yang sudah menampilkan bilah tab dock bawah (>= 1024px), hanya dimunculkan di viewport mobile/tablet --}}
            <div x-show="!mini && (navFavorites.length || (isMobile && navRecent.length))" x-cloak
                 class="nav-personal mt-2 pt-2 pb-2 border-t border-b">
                <div x-show="navFavorites.length">
                    <button type="button" @click="toggleNavSection('fav')"
                            class="nav-section w-full flex items-center justify-between px-3 pt-1 pb-1 text-[10px] font-bold uppercase tracking-[.1em] hover:opacity-80 transition">
                        <span>Favorit</span>
                        <i data-lucide="chevron-down" class="w-3 h-3 flex-shrink-0 transition-transform duration-200" :class="navSectionOpen.fav ? '' : '-rotate-90'"></i>
                    </button>
                    <div x-show="mini || navSectionOpen.fav" x-collapse>
                    <template x-for="item in navFavorites" :key="item.route">
                        <a :href="item.url" :data-nav-route="item.route" :data-tip="item.label"
                           class="nav-link flex items-center gap-2.5 px-3 py-2"
                           :class="isNavActive(item) ? 'active' : ''">
                            <svg :data-menu-icon="item.icon" class="menu-glyph" aria-hidden="true" focusable="false"><use :href="iconSheet + item.icon"></use></svg>
                            <span class="text-[13px] truncate flex-1" x-text="item.label"></span>
                            <button type="button" @click.prevent.stop="toggleNavFavorite(item.route)"
                                    class="nav-fav-btn is-fav" title="Hapus dari favorit">
                                <i data-lucide="star" class="w-3.5 h-3.5 fill-current"></i>
                            </button>
                        </a>
                    </template>
                    </div>
                </div>
                <div x-show="isMobile && navRecent.length" class="nav-section-recent-wrapper lg:hidden" :class="navFavorites.length ? 'mt-1 pt-1 border-t border-black/[.04] dark:border-white/[.06]' : ''">
                    <button type="button" @click="toggleNavSection('recent')"
                            class="nav-section w-full flex items-center justify-between px-3 pt-1 pb-1 text-[10px] font-bold uppercase tracking-[.1em] hover:opacity-80 transition">
                        <span>Baru dibuka</span>
                        <i data-lucide="chevron-down" class="w-3 h-3 flex-shrink-0 transition-transform duration-200" :class="navSectionOpen.recent ? '' : '-rotate-90'"></i>
                    </button>
                    <div x-show="mini || navSectionOpen.recent" x-collapse>
                    <template x-for="item in navRecent" :key="item.route">
                        <div class="group/recent flex items-center justify-between min-w-0">
                            <a :href="item.url" :data-nav-route="item.route" :data-tip="item.label"
                               class="nav-link flex-1 min-w-0 flex items-center gap-2.5 px-3 py-2"
                               :class="isNavActive(item) ? 'active' : ''">
                                <svg :data-menu-icon="item.icon" class="menu-glyph" aria-hidden="true" focusable="false"><use :href="iconSheet + item.icon"></use></svg>
                                <span class="text-[13px] truncate" x-text="item.label"></span>
                            </a>
                            <button type="button" @click.stop.prevent="removeDockItem(item.route)" :title="'Hapus ' + item.label + ' dari daftar'" :aria-label="'Hapus ' + item.label + ' dari daftar'" class="hidden group-hover/recent:grid place-items-center w-6 h-6 mr-1 rounded text-slate-400 hover:text-rose-500 hover:bg-black/5 dark:hover:bg-white/10 transition">
                                <i data-lucide="x" class="w-3.5 h-3.5"></i>
                            </button>
                        </div>
                    </template>
                    </div>
                </div>
            </div>
            @if($modulOn('kartu_pelajar') && auth()->user()?->siswa)
            <a href="{{ route('kartu-pelajar.self') }}" aria-label="Kartu Pelajar" data-tip="Kartu Pelajar" class="nav-link flex items-center px-3 py-2.5 {{ request()->routeIs('kartu-pelajar.self') ? 'active' : '' }}" :class="mini ? 'justify-center' : 'gap-3'">
                <svg data-menu-icon="id-card" class="menu-glyph" aria-hidden="true" focusable="false"><use :href="iconSheet + $el.parentElement.dataset.menuIcon"></use></svg>
                <span x-show="!mini" class="text-sm truncate">Kartu Pelajar</span>
            </a>
            @endif
            @if(auth()->user()?->guru)
            <a href="{{ route('kartu-guru.self') }}" aria-label="Kartu ID" data-tip="Kartu ID" class="nav-link flex items-center px-3 py-2.5 {{ request()->routeIs('kartu-guru.self') ? 'active' : '' }}" :class="mini ? 'justify-center' : 'gap-3'">
                <svg data-menu-icon="contact-round" class="menu-glyph" aria-hidden="true" focusable="false"><use :href="iconSheet + $el.parentElement.dataset.menuIcon"></use></svg>
                <span x-show="!mini" class="text-sm truncate">Kartu ID</span>
            </a>
            @endif

            @if($modulOn('forum'))
            @can('viewAny', App\Models\ForumTopic::class)
            <a href="{{ route('forum.index') }}" aria-label="Forum Diskusi" data-tip="Forum Diskusi" class="nav-link flex items-center px-3 py-2.5 {{ request()->routeIs('forum.*') ? 'active' : '' }}" :class="mini ? 'justify-center' : 'gap-3'">
                <svg data-menu-icon="messages-square" class="menu-glyph" aria-hidden="true" focusable="false"><use :href="iconSheet + $el.parentElement.dataset.menuIcon"></use></svg>
                <span x-show="!mini" class="text-sm truncate">Forum Diskusi</span>
            </a>
            @endcan
            @endif

            @if($modulOn('pengumuman'))
            <a href="{{ route('pengumuman.index') }}" aria-label="Pengumuman" data-tip="Pengumuman" class="nav-link relative flex items-center px-3 py-2.5 {{ request()->routeIs('pengumuman.*') ? 'active' : '' }}" :class="mini ? 'justify-center' : 'gap-3'">
                <svg data-menu-icon="megaphone" class="menu-glyph" aria-hidden="true" focusable="false"><use :href="iconSheet + $el.parentElement.dataset.menuIcon"></use></svg>
                <span x-show="!mini" class="text-sm truncate flex-1">Pengumuman</span>
                <span x-show="pengumumanUnread > 0 && !mini" x-cloak x-text="pengumumanUnread > 99 ? '99+' : pengumumanUnread"
                      title="Pengumuman penting belum dibaca"
                      :aria-label="pengumumanUnread + ' pengumuman penting belum dibaca'"
                      class="ml-auto inline-flex min-w-[1.25rem] h-5 items-center justify-center rounded-full bg-rose-500 px-1.5 text-[10px] font-black text-white shadow-sm shadow-rose-500/30"></span>
                <span x-show="pengumumanUnread > 0 && mini" x-cloak
                      class="absolute right-2 top-1.5 h-2.5 w-2.5 rounded-full bg-rose-500 ring-2 ring-white dark:ring-slate-900"></span>
            </a>
            @endif



            {{-- Grup Chat: tampil hanya bila user benar-benar anggota sebuah grup (atau pengelola).
                 JANGAN mendefinisikan variabel PHP di dalam blok @if($modulOn(...)) ini — variabel
                 yang lahir di dalam cabang modul lalu dipakai di luarnya pernah membuat dashboard
                 crash saat modulnya dimatikan (lihat ModulAktifTest). --}}
            @if($modulOn('grup_chat') && $grupChatTampil)
            <a href="{{ route('grup.index') }}" aria-label="Grup Chat" data-tip="Grup Chat" class="nav-link relative flex items-center px-3 py-2.5 {{ request()->routeIs('grup.*') ? 'active' : '' }}" :class="mini ? 'justify-center' : 'gap-3'">
                <svg data-menu-icon="users-round" class="menu-glyph" aria-hidden="true" focusable="false"><use :href="iconSheet + $el.parentElement.dataset.menuIcon"></use></svg>
                <span x-show="!mini" class="text-sm truncate flex-1">Grup Chat</span>
                <span x-show="grupUnread > 0 && !mini" x-cloak x-text="grupUnread > 99 ? '99+' : grupUnread"
                      :aria-label="grupUnread + ' pesan grup belum dibaca'"
                      class="ml-auto inline-flex min-w-[1.25rem] h-5 items-center justify-center rounded-full bg-rose-500 px-1.5 text-[10px] font-black text-white shadow-sm shadow-rose-500/30"></span>
                <span x-show="grupUnread > 0 && mini" x-cloak
                      :aria-label="grupUnread + ' pesan grup belum dibaca'"
                      class="absolute right-2 top-1.5 h-2.5 w-2.5 rounded-full bg-rose-500 ring-2 ring-white dark:ring-slate-900"></span>
            </a>
            @endif

            {{-- Unduh Aplikasi: tampil untuk semua pengguna bila diaktifkan admin & ada file --}}
            @if($appDownloadOn && ! $diAplikasiAndroid)
            <a href="{{ route('app.download') }}" aria-label="Unduh Aplikasi" data-tip="Unduh Aplikasi" class="nav-link flex items-center px-3 py-2.5 {{ request()->routeIs('app.download') ? 'active' : '' }}" :class="mini ? 'justify-center' : 'gap-3'">
                <svg data-menu-icon="download" class="menu-glyph" aria-hidden="true" focusable="false"><use :href="iconSheet + $el.parentElement.dataset.menuIcon"></use></svg>
                <span x-show="!mini" class="text-sm truncate">Unduh Aplikasi</span>
            </a>
            @endif


            {{-- Asisten Sekolah: untuk pengguna non-admin dipakai lewat floating ball
                 (lihat akhir layout). Admin tetap punya menu Inbox di sidebar. --}}
            @if($modulOn('chatbot') && $isAdmin)
            <a href="{{ route('chatbot.admin.inbox') }}" aria-label="Chat / Inbox" data-tip="Chat / Inbox" class="nav-link relative flex items-center px-3 py-2.5 {{ request()->routeIs('chatbot.admin.*') ? 'active' : '' }}" :class="mini ? 'justify-center' : 'gap-3'">
                <svg data-menu-icon="message-circle" class="menu-glyph" aria-hidden="true" focusable="false"><use :href="iconSheet + $el.parentElement.dataset.menuIcon"></use></svg>
                <span x-show="!mini" class="text-sm truncate flex-1">Chat / Inbox</span>
                <span x-show="adminChatUnread > 0 && !mini" x-cloak x-text="adminChatUnread > 99 ? '99+' : adminChatUnread"
                      class="ml-auto inline-flex min-w-[1.25rem] h-5 items-center justify-center rounded-full bg-rose-500 px-1.5 text-[10px] font-black text-white shadow-sm shadow-rose-500/30"></span>
                <span x-show="adminChatUnread > 0 && mini" x-cloak
                      class="absolute right-2 top-1.5 h-2.5 w-2.5 rounded-full bg-rose-500 ring-2 ring-white dark:ring-slate-900"></span>
            </a>
            @endif

            {{-- Tagihan SPP: siswa & orang tua --}}
            @if($modulOn('keuangan') && (auth()->user()?->siswa || auth()->user()?->access === 'orangtua'))
            <a href="{{ route('keuangan.tagihan.index') }}" aria-label="Tagihan SPP" data-tip="Tagihan SPP" class="nav-link flex items-center px-3 py-2.5 {{ request()->routeIs('keuangan.tagihan.*') ? 'active' : '' }}" :class="mini ? 'justify-center' : 'gap-3'">
                <svg data-menu-icon="wallet" class="menu-glyph" aria-hidden="true" focusable="false"><use :href="iconSheet + $el.parentElement.dataset.menuIcon"></use></svg>
                <span x-show="!mini" class="text-sm truncate">Tagihan SPP</span>
            </a>
            @endif

            {{-- Pantau Lokasi: orang tua (anaknya) — riwayat titik absen QR --}}
            @if($modulOn('absensi') && $access === 'orangtua' && \App\Support\PantauLokasi::menuTampil() && \App\Support\PantauLokasi::canAccess(auth()->user()))
            <a href="{{ route('pantau-lokasi.index') }}" aria-label="Pantau Lokasi" data-tip="Pantau Lokasi" class="nav-link flex items-center px-3 py-2.5 {{ request()->routeIs('pantau-lokasi.*') ? 'active' : '' }}" :class="mini ? 'justify-center' : 'gap-3'">
                <svg data-menu-icon="map-pinned" class="menu-glyph" aria-hidden="true" focusable="false"><use :href="iconSheet + $el.parentElement.dataset.menuIcon"></use></svg>
                <span x-show="!mini" class="text-sm truncate">Pantau Lokasi</span>
            </a>
            @endif

            {{-- Grup kategori: accordion saat lebar, ikon datar saat ringkas --}}
            @foreach($groups as $gk => $g)
            @php
                [$glabel, $gicon, $gitems] = $g;
                $primaryItems = $gitems['primary'] ?? [];
                $moreItems = $gitems['more'] ?? [];
            @endphp

            {{-- Mode lebar: tombol grup + submenu collapsible --}}
            <div x-show="!mini" class="pt-1">
                <button type="button" @click="toggleGroup('{{ $gk }}')"
                        class="nav-group w-full flex items-center gap-3 px-3 py-2.5 {{ in_array($gk, $activeGroups, true) ? 'has-active' : '' }}">
                    <svg data-menu-icon="{{ $gicon }}" class="menu-glyph" aria-hidden="true" focusable="false"><use :href="iconSheet + $el.parentElement.dataset.menuIcon"></use></svg>
                    <span class="text-sm font-semibold truncate flex-1 text-left">{{ $glabel }}</span>
                    <span class="flex-shrink-0 transition-transform duration-200 inline-block" :class="openGroup==='{{ $gk }}' ? 'rotate-180' : ''">
                        <i data-lucide="chevron-down" class="w-4 h-4 flex-shrink-0"></i>
                    </span>
                </button>
                <div x-show="openGroup==='{{ $gk }}'" x-collapse class="nav-submenu ml-[22px] pl-2.5 mt-0.5 space-y-0.5">
                    @foreach($primaryItems as $it)
                    @php [$iroute, $ipatterns, $iicon, $ilabel] = $it; @endphp
                    <div class="nav-sublink-wrap flex items-center gap-0.5 pr-1">
                        <a href="{{ route($iroute, $it[4] ?? []) }}" data-nav-route="{{ $iroute }}" class="nav-link nav-sublink flex items-center gap-2.5 px-3 py-2 {{ request()->routeIs(...$ipatterns) ? 'active' : '' }}">
                            <svg data-menu-icon="{{ $iicon }}" class="menu-glyph" aria-hidden="true" focusable="false"><use :href="iconSheet + $el.parentElement.dataset.menuIcon"></use></svg>
                            <span class="text-[13px] leading-snug">{{ $ilabel }}</span>
                        </a>
                        <button type="button"
                                @click.stop="toggleNavFavorite('{{ $iroute }}')"
                                class="nav-fav-btn"
                                :class="isNavFavorite('{{ $iroute }}') ? 'is-fav' : ''"
                                :title="isNavFavorite('{{ $iroute }}') ? 'Hapus dari favorit' : 'Tambah ke favorit'"
                                :aria-label="isNavFavorite('{{ $iroute }}') ? 'Hapus dari favorit' : 'Tambah ke favorit'">
                            <i data-lucide="star" class="w-3 h-3" :class="isNavFavorite('{{ $iroute }}') ? 'fill-current' : ''"></i>
                        </button>
                    </div>
                    @endforeach
                    @if(count($moreItems) > 0)
                    <button type="button" @click="toggleNavExpand('{{ $gk }}')" class="nav-sublink-more flex items-center gap-1.5">
                        <i data-lucide="chevron-down" class="w-3.5 h-3.5 transition-transform duration-200" :class="isNavExpanded('{{ $gk }}') ? 'rotate-180' : ''"></i>
                        <span x-text="isNavExpanded('{{ $gk }}') ? 'Sembunyikan' : '{{ $gitems['moreLabel'] ?? 'Semua' }}'"></span>
                    </button>
                    <div x-show="isNavExpanded('{{ $gk }}')" x-collapse class="space-y-0.5">
                            @foreach($moreItems as $it)
                            @php [$iroute, $ipatterns, $iicon, $ilabel] = $it; @endphp
                            <div class="nav-sublink-wrap flex items-center gap-0.5 pr-1">
                                <a href="{{ route($iroute, $it[4] ?? []) }}" data-nav-route="{{ $iroute }}" class="nav-link nav-sublink flex items-center gap-2.5 px-3 py-2 {{ request()->routeIs(...$ipatterns) ? 'active' : '' }}">
                                    <svg data-menu-icon="{{ $iicon }}" class="menu-glyph" aria-hidden="true" focusable="false"><use :href="iconSheet + $el.parentElement.dataset.menuIcon"></use></svg>
                                    <span class="text-[13px] leading-snug">{{ $ilabel }}</span>
                                </a>
                                <button type="button"
                                        @click.stop="toggleNavFavorite('{{ $iroute }}')"
                                        class="nav-fav-btn"
                                        :class="isNavFavorite('{{ $iroute }}') ? 'is-fav' : ''"
                                        :title="isNavFavorite('{{ $iroute }}') ? 'Hapus dari favorit' : 'Tambah ke favorit'"
                                        :aria-label="isNavFavorite('{{ $iroute }}') ? 'Hapus dari favorit' : 'Tambah ke favorit'">
                                    <i data-lucide="star" class="w-3 h-3" :class="isNavFavorite('{{ $iroute }}') ? 'fill-current' : ''"></i>
                                </button>
                            </div>
                            @endforeach
                    </div>
                    @endif
                </div>
            </div>

            {{-- Mode ringkas (icon-only): anak grup jadi ikon datar langsung --}}
            <div x-show="mini" x-cloak class="space-y-0.5 pt-1">
                @foreach(array_merge($primaryItems, $moreItems) as $it)
                @php [$iroute, $ipatterns, $iicon, $ilabel] = $it; @endphp
                <a href="{{ route($iroute, $it[4] ?? []) }}" data-nav-route="{{ $iroute }}" aria-label="{{ $ilabel }}" data-tip="{{ $ilabel }}" class="nav-link flex items-center justify-center px-3 py-2.5 {{ request()->routeIs(...$ipatterns) ? 'active' : '' }}">
                    <svg data-menu-icon="{{ $iicon }}" class="menu-glyph" aria-hidden="true" focusable="false"><use :href="iconSheet + $el.parentElement.dataset.menuIcon"></use></svg>
                </a>
                @endforeach
            </div>
            @endforeach

            {{-- Bantuan: panduan pemakaian dan kanal feedback pengguna --}}
            <div x-show="!mini" class="mt-2 pt-2 border-t border-black/10 dark:border-white/10">
                <button type="button" @click="toggleGroup('bantuan')"
                        class="nav-group w-full flex items-center gap-3 px-3 py-2.5 {{ in_array('bantuan', $activeGroups, true) ? 'has-active' : '' }}">
                    <svg data-menu-icon="life-buoy" class="menu-glyph" aria-hidden="true" focusable="false"><use :href="iconSheet + $el.parentElement.dataset.menuIcon"></use></svg>
                    <span class="text-sm font-semibold truncate flex-1 text-left">Bantuan</span>
                    <span class="flex-shrink-0 transition-transform duration-200 inline-block" :class="openGroup==='bantuan' ? 'rotate-180' : ''">
                        <i data-lucide="chevron-down" class="w-4 h-4 flex-shrink-0"></i>
                    </span>
                </button>
                <div x-show="openGroup==='bantuan'" x-collapse class="nav-submenu ml-[22px] pl-2.5 mt-0.5 space-y-0.5">
                    <a href="{{ route('pembaruan.riwayat') }}" class="nav-link nav-sublink flex items-center gap-2.5 px-3 py-2 {{ request()->routeIs('pembaruan.riwayat') ? 'active' : '' }}">
                        <svg data-menu-icon="sparkles" class="menu-glyph" aria-hidden="true" focusable="false"><use :href="iconSheet + $el.parentElement.dataset.menuIcon"></use></svg>
                        <span class="text-[13px] truncate">Info Pembaruan</span>
                    </a>
                    <a href="{{ route('panduan.visual') }}" class="nav-link nav-sublink flex items-center gap-2.5 px-3 py-2 {{ request()->routeIs('panduan.*') ? 'active' : '' }}">
                        <svg data-menu-icon="book-open-check" class="menu-glyph" aria-hidden="true" focusable="false"><use :href="iconSheet + $el.parentElement.dataset.menuIcon"></use></svg>
                        <span class="text-[13px] truncate">Panduan Visual</span>
                    </a>
                    <a href="{{ route('feedback.index') }}" class="nav-link nav-sublink relative flex items-center gap-2.5 px-3 py-2 {{ request()->routeIs('feedback.*') ? 'active' : '' }}">
                        <svg data-menu-icon="message-square-heart" class="menu-glyph" aria-hidden="true" focusable="false"><use :href="iconSheet + $el.parentElement.dataset.menuIcon"></use></svg>
                        <span class="text-[13px] truncate flex-1">Saran & Masukan</span>
                        @if($canManageFeedback)
                        <span x-show="feedbackUnread > 0 && !mini" x-cloak x-text="feedbackUnread > 99 ? '99+' : feedbackUnread"
                              :aria-label="feedbackUnread + ' masukan baru'"
                              class="ml-auto inline-flex min-w-[1.25rem] h-5 items-center justify-center rounded-full bg-rose-500 px-1.5 text-[10px] font-black text-white shadow-sm shadow-rose-500/30"></span>
                        <span x-show="feedbackUnread > 0 && mini" x-cloak
                              :aria-label="feedbackUnread + ' masukan baru'"
                              class="absolute right-2 top-1.5 h-2.5 w-2.5 rounded-full bg-rose-500 ring-2 ring-white dark:ring-slate-900"></span>
                        @endif
                    </a>
                </div>
            </div>
            <div x-show="mini" x-cloak class="mt-2 pt-2 border-t border-black/10 dark:border-white/10 space-y-0.5">
                <a href="{{ route('pembaruan.riwayat') }}" aria-label="Info Pembaruan" data-tip="Info Pembaruan" class="nav-link flex items-center justify-center px-3 py-2.5 {{ request()->routeIs('pembaruan.riwayat') ? 'active' : '' }}">
                    <svg data-menu-icon="sparkles" class="menu-glyph" aria-hidden="true" focusable="false"><use :href="iconSheet + $el.parentElement.dataset.menuIcon"></use></svg>
                </a>
                <a href="{{ route('panduan.visual') }}" aria-label="Panduan Visual" data-tip="Panduan Visual" class="nav-link flex items-center justify-center px-3 py-2.5 {{ request()->routeIs('panduan.*') ? 'active' : '' }}">
                    <svg data-menu-icon="book-open-check" class="menu-glyph" aria-hidden="true" focusable="false"><use :href="iconSheet + $el.parentElement.dataset.menuIcon"></use></svg>
                </a>
                <a href="{{ route('feedback.index') }}" aria-label="Saran & Masukan" data-tip="Saran & Masukan" class="nav-link relative flex items-center justify-center px-3 py-2.5 {{ request()->routeIs('feedback.*') ? 'active' : '' }}">
                    <svg data-menu-icon="message-square-heart" class="menu-glyph" aria-hidden="true" focusable="false"><use :href="iconSheet + $el.parentElement.dataset.menuIcon"></use></svg>
                    @if($canManageFeedback)
                    <span x-show="feedbackUnread > 0" x-cloak
                          :aria-label="feedbackUnread + ' masukan baru'"
                          class="absolute right-2 top-1.5 h-2.5 w-2.5 rounded-full bg-rose-500 ring-2 ring-white dark:ring-slate-900"></span>
                    @endif
                </a>
            </div>
            @endif
        </nav>

        <button type="button"
                class="sidebar-resize-handle"
                x-show="!mini && !isMobile"
                @pointerdown.prevent="startSidebarResize($event)"
                @dblclick.prevent="toggleCollapse()"
                title="Seret untuk mengubah lebar menu. Klik dua kali untuk ciutkan."></button>

    </aside>
    @endunless

    {{-- ============ MAIN ============ --}}
    <div class="sims-main flex-1 flex flex-col min-w-0 overflow-hidden min-h-0{{ $isPanduanPage ? ' panduan-layout-host' : '' }}">

        @unless($kioskChrome)
        <header class="sims-app-header h-16 flex items-center justify-between px-5 md:px-7 flex-shrink-0 gap-4 z-30">
            <div class="flex items-center gap-3 min-w-0 flex-1">
                <button @click="mobileOpen=!mobileOpen" class="lg:hidden grid place-items-center w-9 h-9 rounded-xl hover:bg-black/5 text-slate-500 flex-shrink-0"><i data-lucide="menu" class="w-5 h-5"></i></button>
                <button @click="toggleCollapse()" class="hidden lg:grid place-items-center w-9 h-9 rounded-xl hover:bg-black/5 text-slate-400 flex-shrink-0"><i data-lucide="panel-left" class="w-[18px] h-[18px]"></i></button>
                {{-- Search --}}
                @if(!(\App\Support\ModeUjian::aktif() && auth()->user()?->access === 'siswa'))
                @include('partials.spotlight')
                @endif
            </div>

            <div class="flex items-center gap-1.5 flex-shrink-0">
                {{-- Personalisasi tampilan tidak tersedia bagi siswa saat Mode Ujian (rute profil dikunci). --}}
                @if(!(\App\Support\ModeUjian::aktif() && auth()->user()?->access === 'siswa'))
                <a href="{{ route('profile.preference') }}" class="sims-studio-link grid place-items-center w-9 h-9 rounded-xl text-slate-500 dark:text-slate-300" aria-label="Tema dan wallpaper" title="Tema dan wallpaper"><i data-lucide="palette" class="w-5 h-5"></i></a>
                {{-- Toggle gaya tampilan (Soft <-> Analyzer) --}}
                <button @click="toggleStyle()" class="grid place-items-center w-9 h-9 rounded-xl hover:bg-black/5 text-slate-500 dark:text-slate-400 transition" :title="'Gaya: '+(uiStyle==='soft'?'Soft':'Analyzer')+' (klik untuk ganti)'">
                    <i data-lucide="layout-template" class="w-[18px] h-[18px]" x-show="uiStyle==='soft'"></i>
                    <i data-lucide="layout-dashboard" class="w-[18px] h-[18px]" x-show="uiStyle==='corporate'"></i>
                </button>
                @endif
                <button @click="toggleDark()" class="grid place-items-center w-9 h-9 rounded-xl hover:bg-black/5 text-slate-500 dark:text-slate-400 transition" title="Mode gelap/terang">
                    <i data-lucide="moon" class="w-[18px] h-[18px]" x-show="!darkMode"></i>
                    <i data-lucide="sun" class="w-[18px] h-[18px]" x-show="darkMode"></i>
                </button>

                {{-- Dropdown Notifikasi --}}
                @if(!(\App\Support\ModeUjian::aktif() && auth()->user()?->access === 'siswa'))
                <div class="relative" x-data="notificationDropdown()" @keydown.escape.window="nOpen=false">
                    <button type="button" @click="nOpen=!nOpen; if (nOpen && {{ $halamanSurvei ? 'true' : 'false' }}) fetchNotifications()" class="relative grid place-items-center w-9 h-9 rounded-xl hover:bg-black/5 text-slate-500 dark:text-slate-400 transition" title="Notifikasi">
                        <i data-lucide="bell" class="w-[18px] h-[18px]"></i>
                        <template x-if="unreadCount > 0">
                            <span class="absolute -top-1 -right-1 w-4 h-4 bg-rose-500 text-white rounded-full text-[9px] font-bold grid place-items-center leading-none" x-text="unreadCount"></span>
                        </template>
                    </button>

                    <div x-show="nOpen" style="display:none" @click.away="nOpen=false"
                         x-transition:enter="transition ease-out duration-150" x-transition:enter-start="opacity-0 -translate-y-1" x-transition:enter-end="opacity-100 translate-y-0"
                         class="absolute -right-12 sm:right-0 mt-2 w-80 max-w-[calc(100vw-1.5rem)] rounded-2xl bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 shadow-xl py-2 z-50">
                        
                        <div class="px-4 py-2 flex items-center justify-between border-b border-slate-100 dark:border-slate-700">
                            <div class="flex items-center gap-1.5">
                                <span class="font-bold text-sm text-slate-700 dark:text-slate-100">Notifikasi</span>
                                <button type="button" @click="toggleSound()" :title="soundOn ? 'Suara notifikasi: aktif' : 'Suara notifikasi: nonaktif'" class="grid place-items-center w-6 h-6 rounded-lg hover:bg-black/5 text-slate-400">
                                    <i :data-lucide="soundOn ? 'volume-2' : 'volume-x'" class="w-3.5 h-3.5"></i>
                                </button>
                            </div>
                            <template x-if="unreadCount > 0">
                                <button type="button" @click="markAllAsRead()" class="text-xs font-semibold text-primary hover:underline transition" style="color:var(--cp)">Tandai semua dibaca</button>
                            </template>
                        </div>
                        
                        <div class="max-h-72 overflow-y-auto divide-y divide-slate-100 dark:divide-slate-700">
                            <template x-for="n in notifications" :key="n.id">
                                <div class="px-4 py-3 hover:bg-slate-50 dark:hover:bg-slate-700/50 transition cursor-pointer flex gap-3"
                                     :class="!n.read_at ? 'bg-slate-50/40 dark:bg-slate-700/20' : ''"
                                     @click="clickNotification(n)">
                                    <div class="w-8 h-8 rounded-full flex-shrink-0 grid place-items-center text-white"
                                         :style="{ background: notifColor(n) }">
                                        <i :data-lucide="notifIcon(n)" class="w-4 h-4"></i>
                                    </div>
                                    <div class="min-w-0 flex-1">
                                        <template x-if="n.data.judul || n.data.title">
                                            <p class="text-xs font-bold text-slate-800 dark:text-slate-100 leading-normal" x-text="n.data.judul || n.data.title"></p>
                                        </template>
                                        <p class="text-xs text-slate-700 dark:text-slate-200 leading-normal" x-text="notifText(n)"></p>
                                        <p class="text-[10px] text-slate-400 mt-1" x-text="n.time_ago"></p>
                                    </div>
                                </div>
                            </template>
                            
                            <template x-if="notifications.length === 0">
                                <div class="px-4 py-8 text-center text-slate-400 text-xs italic">Tidak ada notifikasi.</div>
                            </template>
                        </div>
                    </div>
                </div>
                @endif

                <div class="w-px h-6 bg-slate-200 dark:bg-slate-700 mx-1.5"></div>
                @php
                    $akunNama = auth()->user() ? auth()->user()->displayName() : 'User';
                    $akunDepan = \Illuminate\Support\Str::of($akunNama)->explode(' ')->first();
                    $akunInisial = auth()->user() ? auth()->user()->initial() : 'U';
                @endphp
                {{-- Dropdown profil / akun --}}
                <div class="relative" x-data="{ pOpen:false }" @keydown.escape.window="pOpen=false">
                    <button type="button" @click="pOpen=!pOpen" class="flex items-center gap-2 rounded-full pl-2.5 pr-1 py-1 hover:bg-black/5 transition">
                        <span class="hidden sm:block text-sm font-semibold text-slate-600 dark:text-slate-300 max-w-[120px] truncate">{{ $akunDepan }}</span>
                        <span class="w-9 h-9 rounded-full ring-2 ring-white shadow overflow-hidden grid place-items-center text-white text-sm font-bold flex-shrink-0" style="background:linear-gradient(135deg,var(--cp),var(--ca))">
                            @if($myFace)<img src="{{ $myFace }}" class="w-full h-full object-cover" alt="profil">@else{{ $akunInisial }}@endif
                        </span>
                        <span class="hidden sm:block transition-transform duration-200" :class="pOpen ? 'rotate-180' : ''">
                            <i data-lucide="chevron-down" class="w-4 h-4 text-slate-400"></i>
                        </span>
                    </button>

                    <div x-show="pOpen" style="display:none" @click.away="pOpen=false"
                         x-transition:enter="transition ease-out duration-150" x-transition:enter-start="opacity-0 -translate-y-1" x-transition:enter-end="opacity-100 translate-y-0"
                         class="absolute right-0 mt-2 w-60 max-w-[calc(100vw-1.5rem)] rounded-2xl bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 shadow-xl py-2 z-50">
                        {{-- Identitas --}}
                        <div class="px-4 py-2.5 flex items-center gap-3 border-b border-slate-100 dark:border-slate-700">
                            <span class="w-10 h-10 rounded-full overflow-hidden grid place-items-center text-white font-bold flex-shrink-0" style="background:linear-gradient(135deg,var(--cp),var(--ca))">
                                @if($myFace)<img src="{{ $myFace }}" class="w-full h-full object-cover" alt="profil">@else{{ $akunInisial }}@endif
                            </span>
                            <div class="min-w-0">
                                <p class="text-sm font-bold text-slate-700 dark:text-slate-100 truncate">{{ $akunNama }}</p>
                                <p class="text-[11px] capitalize text-slate-400">{{ auth()->user()?->access }}</p>
                            </div>
                        </div>
                        <a href="{{ route('profile.index') }}" class="flex items-center gap-3 px-4 py-2.5 text-sm text-slate-600 dark:text-slate-300 hover:bg-slate-50 dark:hover:bg-slate-700/50 transition"><i data-lucide="user-round" class="w-4 h-4"></i> Profil</a>
                        <a href="{{ route('profile.preference') }}" class="flex items-center gap-3 px-4 py-2.5 text-sm text-slate-600 dark:text-slate-300 hover:bg-slate-50 dark:hover:bg-slate-700/50 transition"><i data-lucide="palette" class="w-4 h-4"></i> Tampilan</a>
                        @if($myFace)
                        <button type="button" @click="avatarZoom=true; pOpen=false" class="w-full flex items-center gap-3 px-4 py-2.5 text-sm text-slate-600 dark:text-slate-300 hover:bg-slate-50 dark:hover:bg-slate-700/50 transition"><i data-lucide="image" class="w-4 h-4"></i> Lihat Foto</button>
                        @endif
                        <div class="border-t border-slate-100 dark:border-slate-700 my-1"></div>
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button type="submit" class="w-full flex items-center gap-3 px-4 py-2.5 text-sm font-semibold text-rose-600 hover:bg-rose-50 dark:hover:bg-rose-900/20 transition"><i data-lucide="log-out" class="w-4 h-4"></i> Keluar</button>
                        </form>
                    </div>
                </div>
            </div>
        </header>

        @endunless

        @unless($kioskChrome || $isPanduanPage || $ujianRingan)
        {{-- Breadcrumb strip --}}
        <div class="px-4 md:px-7 pb-1 hidden md:flex items-center gap-1.5 text-xs text-slate-400 flex-shrink-0">
            <a href="{{ route('dashboard') }}" class="hover:text-slate-600 grid place-items-center"><i data-lucide="home" class="w-3.5 h-3.5"></i></a>
            @isset($breadcrumbs)
                @foreach($breadcrumbs as $bc)
                    <i data-lucide="chevron-right" class="w-3 h-3"></i>
                    @if(!$loop->last)<a href="{{ $bc['url'] }}" class="hover:text-slate-600 truncate">{{ $bc['label'] }}</a>
                    @else<span class="text-slate-600 dark:text-slate-300 font-semibold truncate">{{ $bc['label'] }}</span>@endif
                @endforeach
            @else
                <i data-lucide="chevron-right" class="w-3 h-3"></i>
                <span class="text-slate-600 dark:text-slate-300 font-semibold truncate">@yield('title', 'Dashboard')</span>
            @endisset
        </div>
        @endunless

        <main @class([
            'flex-1 flex flex-col min-h-0',
            'overflow-y-auto px-5 md:px-7 py-4' => ! $isPanduanPage,
            'overflow-hidden p-0' => $isPanduanPage,
        ])>
            @unless($isPanduanPage)
            @include('partials.langganan-banner')
            @endunless
            <div @class([
                'anim-fade' => $animasiFadeAktif,
                'flex-1',
                'min-h-0 flex flex-col' => $isPanduanPage,
            ])>@yield('content')</div>
            {{-- Footer — selalu menempel di bawah berkat mt-auto (konten flex-1 mendorongnya turun) --}}
            @unless(View::hasSection('hide_page_footer') || $diAplikasiAndroid)
            <footer class="mt-auto pt-4 border-t border-slate-200/70 dark:border-slate-700/60 text-center text-xs text-slate-400">
                &copy; {{ date('Y') }} <span class="font-semibold text-slate-500 dark:text-slate-400">{{ $namaSekolah ?? 'Edutive' }}</span>. Seluruh hak cipta dilindungi.
            </footer>
            @endunless
        </main>
        @include('partials.theme-dock')
    </div>
</div>

        {{-- SIMS-NET System Ticker Bar (Integrated for all roles, displaying real dashboard statistics) — disembunyikan di mode kiosk, mode ujian, atau jika dinonaktifkan di pengaturan --}}
        {{-- Ticker & polling-nya (/dashboard/ticker-stats tiap 60 dtk, ±16 query) tak dipakai di halaman ujian siswa ($ujianRingan). --}}
        @unless($kioskChrome || \App\Support\ModeUjian::aktif() || !$tickerBawahAktif || $ujianRingan)
            @include('partials.sims-net')
            <script src="{{ asset('js/sims-net.js') }}?v={{ filemtime(public_path('js/sims-net.js')) }}"></script>
        @endunless
</div>

@if($myFace)
{{-- Lightbox foto profil (klik avatar untuk membuka) --}}
<div x-show="avatarZoom" x-cloak @click="avatarZoom=false" @keydown.escape.window="avatarZoom=false" class="fixed inset-0 z-[10000] flex items-center justify-center p-6" style="display:none; background:rgba(15,12,10,.78); backdrop-filter:blur(6px)">
    <div class="text-center" @click.stop>
        <img src="{{ $myFace }}" class="max-h-[78vh] max-w-[92vw] rounded-3xl shadow-2xl ring-4 ring-white/15" alt="Foto profil">
        <p class="text-white/70 text-xs mt-3">Klik di mana saja untuk menutup</p>
    </div>
</div>
@endif

{{-- Toasts --}}
@php
    // Satu sistem notifikasi: dukung dua konvensi key flash —
    // 'success'/'error' (umum SIMS) & 'sukses'/'gagal' (modul Sarpras).
    // Hanya tampil bila benar-benar ADA teks (cegah toast judul tanpa keterangan).
    $toastSukses = trim((string) (session('success') ?? session('sukses') ?? ''));
    $toastGagal  = trim((string) (session('error') ?? session('gagal') ?? ''));
    // Khusus pemberitahuan Mode Ujian; flash 'info' umum sudah ditampilkan inline oleh halaman masing-masing.
    $toastInfo   = trim((string) (session('info_mode_ujian') ?? ''));
@endphp
<div class="fixed bottom-14 right-6 z-[9999] space-y-2" id="toastWrap">
    @if($toastSukses !== '')
    <div class="toast-item card !rounded-2xl border-l-4 !border-l-emerald-500 px-4 py-3 flex items-start gap-3 min-w-[290px] max-w-md shadow-xl" style="animation:slideToast .35s both">
        <div class="w-8 h-8 rounded-xl bg-emerald-100 dark:bg-emerald-900 grid place-items-center flex-shrink-0"><i data-lucide="check" class="w-4 h-4 text-emerald-600"></i></div>
        <div class="flex-1 min-w-0"><p class="font-bold text-sm text-slate-800 dark:text-slate-100">Berhasil</p><p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5 break-words">{{ $toastSukses }}</p></div>
        <button onclick="this.closest('.toast-item').remove()" class="text-slate-300 hover:text-slate-500"><i data-lucide="x" class="w-4 h-4"></i></button>
    </div>
    @endif
    @if($toastInfo !== '')
    <div class="toast-item card !rounded-2xl border-l-4 !border-l-amber-500 px-4 py-3 flex items-start gap-3 min-w-[290px] max-w-md shadow-xl" style="animation:slideToast .35s both" role="status">
        <div class="w-8 h-8 rounded-xl bg-amber-100 dark:bg-amber-900 grid place-items-center flex-shrink-0"><i data-lucide="info" class="w-4 h-4 text-amber-600"></i></div>
        <div class="flex-1 min-w-0"><p class="font-bold text-sm text-slate-800 dark:text-slate-100">Informasi</p><p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5 break-words">{{ $toastInfo }}</p></div>
        <button onclick="this.closest('.toast-item').remove()" class="text-slate-300 hover:text-slate-500"><i data-lucide="x" class="w-4 h-4"></i></button>
    </div>
    @endif
    @if($toastGagal !== '' || $errors->any())
    <div class="toast-item card !rounded-2xl border-l-4 !border-l-rose-500 px-4 py-3 flex items-start gap-3 min-w-[290px] max-w-md shadow-xl" style="animation:slideToast .35s both">
        <div class="w-8 h-8 rounded-xl bg-rose-100 dark:bg-rose-900 grid place-items-center flex-shrink-0"><i data-lucide="alert-triangle" class="w-4 h-4 text-rose-600"></i></div>
        <div class="flex-1 min-w-0"><p class="font-bold text-sm text-slate-800 dark:text-slate-100">Terjadi Kesalahan</p>
            <div class="text-xs text-slate-500 dark:text-slate-400 mt-0.5 space-y-0.5">@if($toastGagal !== '')<p>{{ $toastGagal }}</p>@endif @foreach($errors->all() as $err)<p>{{ $err }}</p>@endforeach</div>
        </div>
        <button onclick="this.closest('.toast-item').remove()" class="text-slate-300 hover:text-slate-500"><i data-lucide="x" class="w-4 h-4"></i></button>
    </div>
    @endif
</div>

@if(\App\Support\ModulAktif::aktif('chatbot') && in_array($access, ['siswa', 'orangtua']) && !$kioskChrome && !$ujianRingan && !request()->routeIs('ujian.siswa.gate', 'ujian.siswa.start', 'ujian.siswa.kerjakan'))
{{-- ─── Floating Asisten Sekolah ─────────────────────────────────────────────
     Bola mengambang khusus SISWA & ORANG TUA untuk menghubungi admin manusia
     (handoff). Staf & admin memakai widget AsistenAI, bukan ini — agar tiap
     pengguna hanya melihat SATU bola sesuai kebutuhannya. Klik membuka panel
     chat yang meng-embed /chatbot via iframe; panel mengirim 'chatfab:close'
     lewat postMessage saat tombol tutup di dalam widget ditekan. --}}
<div x-data="chatFab()" x-cloak class="fixed bottom-11 right-4 z-[9990] flex flex-col items-end gap-3 print:hidden">
    {{-- Panel chat --}}
    <div x-show="open" x-cloak
         x-transition:enter="transition ease-out duration-200"
         x-transition:enter-start="opacity-0 translate-y-3 scale-95"
         x-transition:enter-end="opacity-100 translate-y-0 scale-100"
         x-transition:leave="transition ease-in duration-150"
         x-transition:leave-start="opacity-100 translate-y-0 scale-100"
         x-transition:leave-end="opacity-0 translate-y-3 scale-95"
         class="fixed inset-0 z-[9990] w-full h-full h-[100dvh] origin-bottom-right overflow-hidden bg-white dark:bg-slate-900
                sm:static sm:inset-auto sm:w-[380px] sm:h-[600px] sm:max-h-[80vh] sm:rounded-2xl sm:shadow-2xl sm:ring-1 sm:ring-slate-200 sm:dark:ring-slate-700">
        <iframe x-ref="frame" :src="loaded ? src : 'about:blank'"
                class="w-full h-full border-0" title="Asisten Sekolah"></iframe>
    </div>

    {{-- Bola pemicu (disembunyikan di mobile saat panel terbuka karena widget tampil fullscreen) --}}
    <button type="button" @click="toggle()" :aria-expanded="open"
            :class="open ? 'hidden sm:grid' : 'grid'"
            class="relative h-12 w-12 rounded-full bg-gradient-to-br from-primary to-primary-700 text-white shadow-lg shadow-primary/30 place-items-center hover:scale-105 active:scale-95 transition focus:outline-none focus:ring-4 focus:ring-primary/40"
            title="Asisten Sekolah">
        {{-- Ikon chat (saat tertutup) — Lucide message-circle-more, seimbang & ter-center --}}
        <svg x-show="!open" x-cloak class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
            <path d="M7.9 20A9 9 0 1 0 4 16.1L2 22Z"/>
            <path d="M8 12h.01"/><path d="M12 12h.01"/><path d="M16 12h.01"/>
        </svg>
        {{-- Ikon tutup (saat terbuka) --}}
        <svg x-show="open" x-cloak class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
            <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/>
        </svg>
        {{-- Badge jumlah pesan belum dibaca (hanya saat panel tertutup) --}}
        <span x-show="!open && unread > 0" x-cloak x-text="unread > 9 ? '9+' : unread"
              class="absolute -top-0.5 -right-0.5 min-w-[20px] h-5 px-1 rounded-full bg-rose-500 text-white text-[11px] font-bold grid place-items-center ring-2 ring-white shadow"></span>
    </button>
</div>
<script>
    function chatFab() {
        return {
            open: false,
            loaded: false,
            unread: 0,
            src: '{{ route('chatbot.show') }}',
            unreadUrl: '{{ route('chatbot.unread') }}',
            toggle() {
                this.open = !this.open;
                if (this.open) {
                    this.loaded = true;   // lazy-load iframe sekali saja
                    this.unread = 0;      // membuka panel = menandai sudah dilihat
                } else {
                    this.poll();          // segarkan badge saat ditutup
                }
            },
            async poll() {
                if (this.open) return;    // saat terbuka, widget mengurus state-nya sendiri
                try {
                    const r = await fetch(this.unreadUrl, { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
                    if (r.ok) { const d = await r.json(); this.unread = d.unread || 0; }
                } catch (_) { /* offline sesaat → biarkan badge apa adanya */ }
            },
            init() {
                // Widget (di dalam iframe) menekan tombol tutup → postMessage ke parent.
                window.addEventListener('message', (e) => {
                    if (e.data === 'chatfab:close') { this.open = false; this.poll(); }
                });
                // Tak polling sendiri lagi — badge numpang di response gabungan bel notifikasi
                // (NotificationController::badgesLainnya()), dikirim lewat event 'notif-updated'.
                // poll() manual TETAP dipakai saat panel ditutup (di atas) — itu aksi user, bukan
                // polling berkala, jadi tak ikut Performa Server.
                window.addEventListener('notif-updated', (e) => {
                    if (this.open) return; // saat terbuka, widget mengurus state-nya sendiri
                    if (window.simsPollingNonaktif('badge_chatbot')) return;
                    this.unread = Number(e.detail?.chatbotUnread || 0);
                });
            },
        }
    }
</script>
@endif

{{-- Widget AsistenAI (Fase 2) — hanya untuk peran yang diizinkan route ai.chat.* (staf/admin).
     Siswa & orang tua memakai "Asisten Sekolah" (handoff). Sebelumnya tampil ke siswa/ortu padahal
     route menolak mereka (403) -> widget rusak; Google Play menolak aplikasi dengan fitur tak berfungsi.
     Tidak tampil di halaman ujian siswa (gerbang/kerjakan/terkunci) walau Mode Ujian global mati (temuan L-2). --}}
@if(in_array($access, \App\Support\LaporanAi::PERAN_WIDGET, true) && !($isScanKioskSurface ?? false) && !$kioskChrome && !$ujianRingan
    && !request()->routeIs('ujian.siswa.gate', 'ujian.siswa.start', 'ujian.siswa.kerjakan'))
@include('partials.ai-assistant')
@endif

{{-- Popup "Apa yang Baru" tak boleh muncul menimpa layar ujian siswa. --}}
@unless($ujianRingan)
@include('partials.whats-new-modal')
@endunless

<script>
    function appShell() {
        return {
            collapsed: localStorage.getItem('sb_collapsed') === '1',
            sidebarWidth: Math.min(360, Math.max(220, parseInt(localStorage.getItem('sb_width') || '258', 10) || 258)),
            mobileOpen: false,
            isMobile: window.matchMedia('(max-width: 1023px)').matches,
            // "mini" = sidebar ikon-only. Hanya berlaku di desktop; di mobile selalu full.
            get mini(){ return this.collapsed && !this.isMobile; },
            get sidebarStyle(){ return (!this.mini && !this.isMobile) ? 'width:' + this.sidebarWidth + 'px' : ''; },
            avatarZoom: false,
            // Kalau halaman aktif cocok di >1 grup (mis. poin.siswa.index dipakai bareng oleh
            // grup "Poin & Aturan" dan "Wali Kelas" utk user yg punya kedua peran), utamakan
            // grup yang terakhir dibuka manual (localStorage) SELAMA grup itu tetap salah satu
            // yang valid utk halaman ini — supaya klik link di dalam Wali Kelas tidak "meloncat"
            // ke Poin & Aturan begitu saja. Kalau tak ada localStorage yg cocok, pakai match pertama.
            openGroup: (() => {
                const matches = @json($activeGroups ?? []);
                const stored = localStorage.getItem('sb_group');
                if (stored && matches.includes(stored)) return stored;
                return matches[0] || '';
            })(),
            navRegistry: @json($navRegistry),
            navPinnedRoutes: @json($navPinnedRoutes ?? []),
            // Buka/tutup section "Navigasi"/"Favorit"/"Baru dibuka" — default semua terbuka
            // (perilaku lama), diingat per-browser lewat localStorage spt openGroup di atas.
            navSectionOpen: (() => {
                const defaults = { nav: true, fav: true, recent: true };
                try {
                    const stored = JSON.parse(localStorage.getItem('sims_nav_section_open') || 'null');
                    return stored ? { ...defaults, ...stored } : defaults;
                } catch (_) { return defaults; }
            })(),
            navSearchQuery: '',
            navSearchCatalog: @json($navSearchItems ?? []),
            navFavorites: [],
            navRecent: [],
            navDockRecent: [],
            dockFavoriteRoutes: [],
            dockVisible: localStorage.getItem('sims_dock_visible') !== '0',
            dockCustomOrder: (() => {
                try {
                    const val = JSON.parse(localStorage.getItem('sims_dock_order') || '[]');
                    return Array.isArray(val) ? val : [];
                } catch (_) { return []; }
            })(),
            dockDragSource: null,
            dockDragOverRoute: null,
            dockJustDragged: false,
            currentRoute: @json(Route::currentRouteName()),
            navExpanded: Object.assign(@json($navExpandedDefaults), (() => { try { return JSON.parse(localStorage.getItem('sims_nav_expanded') || '{}'); } catch (_) { return {}; } })()),
            toggleGroup(g){ this.openGroup = (this.openGroup === g ? '' : g); localStorage.setItem('sb_group', this.openGroup); this.$nextTick(()=>lucide.createIcons()); },
            toggleNavSection(key){ this.navSectionOpen[key] = !this.navSectionOpen[key]; localStorage.setItem('sims_nav_section_open', JSON.stringify(this.navSectionOpen)); this.$nextTick(()=>lucide.createIcons()); },
            darkMode: (localStorage.getItem('theme_mode') ?? '{{ $pref->theme_mode ?? 'light' }}') === 'dark',
            uiStyle: '{{ $pref->ui_style ?? 'soft' }}',
            adminChatUnread: 0,
            pengumumanUnread: 0,
            grupUnread: 0,
            feedbackUnread: {{ (int) $feedbackUnreadCount }},
            toggleCollapse(){ this.collapsed=!this.collapsed; localStorage.setItem('sb_collapsed', this.collapsed?'1':'0'); this.$nextTick(()=>lucide.createIcons()); },
            startSidebarResize(e){
                if (this.isMobile) return;
                this.collapsed = false;
                localStorage.setItem('sb_collapsed', '0');
                const startX = e.clientX;
                const startW = this.sidebarWidth;
                const move = (ev) => {
                    const next = Math.min(360, Math.max(220, startW + ev.clientX - startX));
                    this.sidebarWidth = next;
                };
                const up = () => {
                    localStorage.setItem('sb_width', String(this.sidebarWidth));
                    document.body.style.cursor = '';
                    document.body.style.userSelect = '';
                    window.removeEventListener('pointermove', move);
                    window.removeEventListener('pointerup', up);
                };
                document.body.style.cursor = 'col-resize';
                document.body.style.userSelect = 'none';
                window.addEventListener('pointermove', move);
                window.addEventListener('pointerup', up, { once:true });
            },
            toggleDark(){ this.darkMode=!this.darkMode; localStorage.setItem('theme_mode', this.darkMode?'dark':'light'); },
            toggleStyle(){
                this.uiStyle = this.uiStyle === 'soft' ? 'corporate' : 'soft';
                setStyle(this.uiStyle);
                fetch('{{ route('profile.style') }}', { method:'POST', headers:{ 'Content-Type':'application/json','X-CSRF-TOKEN':$('meta[name=csrf-token]').attr('content') }, body: JSON.stringify({ ui_style: this.uiStyle }) })
                    .then(()=> showToast('Gaya: ' + (this.uiStyle==='soft'?'Soft':'Analyzer')));
                this.$nextTick(()=>lucide.createIcons());
            },
            init(){
                const mq = window.matchMedia('(max-width: 1023px)');
                const sync = () => { this.isMobile = mq.matches; if (this.isMobile) this.mobileOpen = false; };
                mq.addEventListener ? mq.addEventListener('change', sync) : mq.addListener(sync);
                this.initNavTips();
                this.initNavPersonalization();
                this.initAdminChatBadge();
                this.initFeedbackBadge();
                this.initGrupBadge();
                // Badge menu Pengumuman disuplai dari poll dropdown notifikasi
                // (tanpa polling tambahan) via event 'notif-updated'.
                window.addEventListener('notif-updated', (e) => {
                    this.pengumumanUnread = Number(e.detail?.unreadPengumuman || 0);
                });
                this.$nextTick(()=>lucide.createIcons());
            },
            // Badge chat-admin/masukan/grup: dulu tiap satu poll sendiri (fetch + interval
            // terpisah, nembak bersamaan tiap halaman dimuat). Sekarang numpang di SATU
            // response gabungan yg sama dgn bel notifikasi (NotificationController::
            // badgesLainnya()) — komponen ini jadi murni pendengar event 'notif-updated',
            // tak polling sendiri lagi sama sekali.
            initAdminChatBadge(){
                @if($isAdmin)
                window.addEventListener('notif-updated', (e) => {
                    if (window.simsPollingNonaktif('badge_chat_admin')) return;
                    this.adminChatUnread = Number(e.detail?.adminChatUnread || 0);
                });
                @endif
            },
            initFeedbackBadge(){
                @if($canManageFeedback)
                window.addEventListener('notif-updated', (e) => {
                    if (window.simsPollingNonaktif('badge_masukan')) return;
                    this.feedbackUnread = Number(e.detail?.feedbackUnread || 0);
                });
                @endif
            },
            initGrupBadge(){
                @if($modulOn('grup_chat') && $grupChatTampil)
                window.addEventListener('notif-updated', (e) => {
                    if (window.simsPollingNonaktif('badge_grup')) return;
                    this.grupUnread = Number(e.detail?.grupUnread || 0);
                });
                @endif
            },
            // Tooltip melayang utk ikon sidebar saat mode mini (anti-terpotong overflow).
            initNavTips(){
                let tip;
                const sel = '.sidebar a[data-tip], .sidebar button[data-tip]';
                const hide = () => { if (tip) tip.classList.remove('show'); };
                const show = (el) => {
                    const aside = el.closest('aside');
                    if (!aside || aside.offsetWidth > 120) { hide(); return; }   // hanya saat sidebar ikon
                    if (!tip) { tip = document.createElement('div'); tip.className = 'sb-tip'; document.body.appendChild(tip); }
                    tip.textContent = el.getAttribute('data-tip');
                    const r = el.getBoundingClientRect();
                    tip.style.top  = (r.top + r.height / 2) + 'px';
                    tip.style.left = (r.right + 12) + 'px';
                    tip.classList.add('show');
                };
                document.addEventListener('mouseover', (e) => { const el = e.target.closest(sel); if (el) show(el); });
                document.addEventListener('mouseout',  (e) => { if (e.target.closest(sel)) hide(); });
                document.addEventListener('click',     (e) => { if (e.target.closest(sel)) hide(); });
            },
            readNavRoutes(key, legacy){
                try {
                    const value = JSON.parse(localStorage.getItem(key) || localStorage.getItem(legacy) || '[]');
                    if (!Array.isArray(value)) return [];
                    return [...new Set(value)].filter(route => typeof route === 'string' && Object.prototype.hasOwnProperty.call(this.navRegistry, route));
                } catch (_) { return []; }
            },
            loadNavFavorites(){
                const routes = this.readNavRoutes('sims_nav_favorites', 'sb_favorites').slice(0, 10);
                this.dockFavoriteRoutes = routes;
                this.navFavorites = routes.filter(r => !(this.navPinnedRoutes || []).includes(r)).map(r => this.navRegistry[r]);
            },
            loadNavRecent(){
                const routes = this.readNavRoutes('sims_nav_recent', 'sb_recent').slice(0, 5);
                this.navDockRecent = routes.map(r => this.navRegistry[r]);
                this.navRecent = routes.filter(r => !(this.navPinnedRoutes || []).includes(r)).map(r => this.navRegistry[r]).slice(0, 5);
            },
            dockItems(){
                const allRoutes = [...new Set([...this.dockFavoriteRoutes, ...this.navDockRecent.map(item => item.route)])]
                    .filter(route => Object.prototype.hasOwnProperty.call(this.navRegistry, route));
                if (this.dockCustomOrder && this.dockCustomOrder.length) {
                    allRoutes.sort((a, b) => {
                        const idxA = this.dockCustomOrder.indexOf(a);
                        const idxB = this.dockCustomOrder.indexOf(b);
                        if (idxA !== -1 && idxB !== -1) return idxA - idxB;
                        if (idxA !== -1) return -1;
                        if (idxB !== -1) return 1;
                        return 0;
                    });
                }
                return allRoutes.slice(0, 5).map(route => this.navRegistry[route]);
            },
            onDockDragStart(e, route){
                this.dockDragSource = route;
                this.dockJustDragged = true;
                try {
                    e.dataTransfer.effectAllowed = 'move';
                    e.dataTransfer.setData('text/plain', route);
                } catch (_) {}
            },
            onDockDragOver(e, route){
                if (this.dockDragSource && this.dockDragSource !== route) {
                    try { e.dataTransfer.dropEffect = 'move'; } catch (_) {}
                    this.dockDragOverRoute = route;
                }
            },
            onDockDragLeave(e, route){
                if (e.currentTarget && e.relatedTarget && e.currentTarget.contains(e.relatedTarget)) {
                    return;
                }
                if (this.dockDragOverRoute === route) {
                    this.dockDragOverRoute = null;
                }
            },
            onDockDragEnd(e){
                this.dockDragSource = null;
                this.dockDragOverRoute = null;
                setTimeout(() => { this.dockJustDragged = false; }, 150);
            },
            onDockDrop(e, targetRoute){
                const sourceRoute = this.dockDragSource || (e.dataTransfer ? e.dataTransfer.getData('text/plain') : null);
                this.dockDragSource = null;
                this.dockDragOverRoute = null;
                setTimeout(() => { this.dockJustDragged = false; }, 150);
                if (!sourceRoute || sourceRoute === targetRoute) return;
                this.reorderDockItems(sourceRoute, targetRoute);
            },
            onDockDropContainer(e){
                if (e.target !== e.currentTarget) return;
                const sourceRoute = this.dockDragSource || (e.dataTransfer ? e.dataTransfer.getData('text/plain') : null);
                this.dockDragSource = null;
                this.dockDragOverRoute = null;
                setTimeout(() => { this.dockJustDragged = false; }, 150);
                if (!sourceRoute) return;
                const currentRoutes = this.dockItems().map(item => item.route);
                const sourceIdx = currentRoutes.indexOf(sourceRoute);
                if (sourceIdx === -1 || sourceIdx === currentRoutes.length - 1) return;
                currentRoutes.splice(sourceIdx, 1);
                currentRoutes.push(sourceRoute);
                this.dockCustomOrder = currentRoutes;
                try { localStorage.setItem('sims_dock_order', JSON.stringify(currentRoutes)); } catch (_) {}
                this.$nextTick(() => { if (window.lucide) window.lucide.createIcons(); });
            },
            reorderDockItems(sourceRoute, targetRoute){
                const currentRoutes = this.dockItems().map(item => item.route);
                const sourceIdx = currentRoutes.indexOf(sourceRoute);
                const targetIdx = currentRoutes.indexOf(targetRoute);
                if (sourceIdx === -1 || targetIdx === -1 || sourceIdx === targetIdx) return;
                currentRoutes.splice(sourceIdx, 1);
                currentRoutes.splice(targetIdx, 0, sourceRoute);
                const newOrder = [...new Set([...currentRoutes, ...(this.dockCustomOrder || [])])];
                this.dockCustomOrder = newOrder;
                try { localStorage.setItem('sims_dock_order', JSON.stringify(newOrder)); } catch (_) {}
                this.$nextTick(() => { if (window.lucide) window.lucide.createIcons(); });
            },
            isNavActive(item){
                if (!item || !this.currentRoute) return false;
                const patterns = item.patterns || [item.route];
                return patterns.some(p => {
                    if (p.endsWith('.*')) {
                        const base = p.slice(0, -2);
                        return this.currentRoute === base || this.currentRoute.startsWith(base + '.');
                    }
                    return this.currentRoute === p;
                });
            },
            isNavFavorite(route){ return this.dockFavoriteRoutes.includes(route); },
            toggleNavFavorite(route){
                if (!Object.prototype.hasOwnProperty.call(this.navRegistry, route)) return;
                let routes = this.readNavRoutes('sims_nav_favorites', 'sb_favorites').slice(0, 10);
                if (routes.includes(route)) routes = routes.filter(r => r !== route);
                else {
                    if (routes.length >= 10) { if (window.showToast) window.showToast('Maksimal 10 favorit. Lepas satu bintang terlebih dahulu.', 'error'); return; }
                    routes.push(route);
                }
                try { localStorage.setItem('sims_nav_favorites', JSON.stringify(routes)); }
                catch (_) { if (window.showToast) window.showToast('Favorit tidak dapat disimpan di browser ini.', 'error'); return; }
                this.loadNavFavorites();
                this.$nextTick(() => { if (window.lucide) window.lucide.createIcons(); });
            },
            toggleDockVisibility(){
                this.dockVisible = !this.dockVisible;
                try { localStorage.setItem('sims_dock_visible', this.dockVisible ? '1' : '0'); } catch (_) {}
                this.$nextTick(() => { if (window.lucide) window.lucide.createIcons(); });
            },
            removeDockItem(route){
                if (!route) return;
                let recent = this.readNavRoutes('sims_nav_recent', 'sb_recent').filter(r => r !== route);
                try { localStorage.setItem('sims_nav_recent', JSON.stringify(recent)); } catch (_) {}
                let favs = this.readNavRoutes('sims_nav_favorites', 'sb_favorites').filter(r => r !== route);
                try { localStorage.setItem('sims_nav_favorites', JSON.stringify(favs)); } catch (_) {}
                if (Array.isArray(this.dockCustomOrder)) {
                    this.dockCustomOrder = this.dockCustomOrder.filter(r => r !== route);
                    try { localStorage.setItem('sims_dock_order', JSON.stringify(this.dockCustomOrder)); } catch (_) {}
                }
                this.loadNavFavorites();
                this.loadNavRecent();
                if (window.showToast) window.showToast('Halaman dihapus dari riwayat', 'info');
                this.$nextTick(() => { if (window.lucide) window.lucide.createIcons(); });
            },
            toggleNavExpand(key){
                this.navExpanded[key] = !this.navExpanded[key];
                localStorage.setItem('sims_nav_expanded', JSON.stringify(this.navExpanded));
                this.$nextTick(() => lucide.createIcons());
            },
            isNavExpanded(key){ return !!this.navExpanded[key]; },
            navSearchResults(){
                const q = (this.navSearchQuery || '').trim().toLowerCase();
                if (!q) return [];
                return this.navSearchCatalog.filter(item => {
                    const label = (item.label || '').toLowerCase();
                    const group = (item.group || '').toLowerCase();
                    return label.includes(q) || group.includes(q);
                }).slice(0, 12);
            },
            pushNavRecent(route){
                if (!route || !Object.prototype.hasOwnProperty.call(this.navRegistry, route)) return;
                const recent = [route, ...this.readNavRoutes('sims_nav_recent', 'sb_recent').filter(r => r !== route)].slice(0, 5);
                try { localStorage.setItem('sims_nav_recent', JSON.stringify(recent)); } catch (_) { return; }
                this.loadNavRecent();
            },
            initNavPersonalization(){
                this.loadNavFavorites();
                this.loadNavRecent();
                const current = Object.values(this.navRegistry).find(item => this.isNavActive(item));
                if (current) this.pushNavRecent(current.route);
                const nav = document.querySelector('.sidebar nav');
                if (!nav) return;
                nav.addEventListener('click', (e) => {
                    const link = e.target.closest('a[data-nav-route]');
                    if (!link) return;
                    const route = link.getAttribute('data-nav-route');
                    this.pushNavRecent(route);
                    if (this.isMobile) this.mobileOpen = false;
                    this.$nextTick(() => lucide.createIcons());
                });
            }
        }
    }
    function notificationDropdown() {
        return {
            nOpen: false,
            notifications: [],
            unreadCount: 0,
            prevUnread: null,          // null = belum pernah fetch (hindari bunyi saat load awal)
            soundOn: true,
            audio: null,
            loadingNotifications: false,
            init() {
                // Preferensi suara per-perangkat (localStorage), default aktif.
                this.soundOn = localStorage.getItem('notifSound') !== 'off';
                // File suara TIDAK dimuat di sini lagi — dulu diunduh (41 kB) di SETIAP halaman
                // walau jarang sekali berbunyi. Kini baru dimuat saat pertama kali perlu berbunyi
                // (lihat playSound()).
                @unless($halamanSurvei || $kioskChrome || !auth()->check())
                // Performa Server: tahan juga fetch PERTAMA ini (bukan cuma pengulangannya) —
                // inilah yg justru tembak tepat di detik-detik rawan (banyak orang login
                // bersamaan), jauh sebelum interval sempat jalan. Mematikan 'notifikasi' ikut
                // membekukan 4 badge yg numpang response ini (lihat App\Support\PollingWidget).
                if (!window.simsPollingNonaktif('notifikasi')) this.fetchNotifications();
                if (!window.simsPollingNonaktif('notifikasi')) {
                    if (window.simsFirebase) {
                        window.simsFirebase.onReady(fb => {
                            const triggerRef = fb.getRef(`users/{{ auth()->user()?->uuid ?? '' }}/sync_trigger`);
                            fb.onValue(triggerRef, (snapshot) => {
                                if (snapshot.exists()) {
                                    this.fetchNotifications();
                                }
                            });
                        });
                    }
                }
                @endunless
            },
            async fetchNotifications() {
                if (document.hidden || this.loadingNotifications) return;
                this.loadingNotifications = true;
                try {
                    // Accept JSON: kalau ditolak (mis. halaman lama yg masih terbuka saat Mode Ujian
                    // diaktifkan), server cukup membalas 403 JSON kecil — tanpa header ini server
                    // mengalihkan (302) ke /ujian/saya & fetch ikut merender SATU HALAMAN PENUH.
                    let response = await fetch('{{ route('notifications.json') }}', {
                        headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    });
                    if (response.ok) {
                        let data = await response.json();
                        this.notifications = data.notifications;
                        // Bunyikan ringtone bila jumlah belum-dibaca bertambah
                        // (bukan pada muat pertama, dan hanya bila suara aktif).
                        if (this.prevUnread !== null && data.unreadCount > this.prevUnread) {
                            this.playSound();
                        }
                        this.prevUnread = data.unreadCount;
                        this.unreadCount = data.unreadCount;
                        // Umpankan hitung pengumuman + badge grup/chatbot/chat-admin/masukan ke
                        // widget masing2 — respons ini SATU2NYA yg dipoll skrg, gantikan 4 fetch
                        // terpisah yg dulu nembak bersamaan tiap halaman dimuat & tiap interval
                        // (lihat NotificationController::badgesLainnya()). Widget yg tak relevan
                        // utk role user ini tak pernah pasang listener-nya, jadi angka 0 default
                        // di sini aman diabaikan.
                        window.dispatchEvent(new CustomEvent('notif-updated', {
                            detail: {
                                unreadPengumuman: Number(data.unreadPengumuman || 0),
                                grupUnread: Number(data.grupUnread || 0),
                                chatbotUnread: Number(data.chatbotUnread || 0),
                                adminChatUnread: Number(data.adminChatUnread || 0),
                                feedbackUnread: Number(data.feedbackUnread || 0),
                            }
                        }));
                        this.$nextTick(() => {
                            if (window.lucide) window.lucide.createIcons();
                        });
                    }
                } catch (e) {
                    console.error("Error fetching notifications:", e);
                } finally {
                    this.loadingNotifications = false;
                }
            },
            playSound() {
                if (!this.soundOn) return;
                if (!this.audio) {
                    try {
                        this.audio = new Audio('{{ asset('sounds/notif-sims.wav') }}');
                        this.audio.volume = 0.6;
                    } catch (_) { this.audio = null; return; }
                }
                try {
                    this.audio.currentTime = 0;
                    // Autoplay bisa ditolak sebelum ada interaksi user → abaikan diam-diam.
                    this.audio.play().catch(() => {});
                } catch (_) { /* noop */ }
            },
            toggleSound() {
                this.soundOn = !this.soundOn;
                localStorage.setItem('notifSound', this.soundOn ? 'on' : 'off');
                if (this.soundOn) this.playSound();   // umpan balik + "buka kunci" autoplay
                this.$nextTick(() => { if (window.lucide) window.lucide.createIcons(); });
            },
            async clickNotification(n) {
                if (!n.read_at) {
                    try {
                        await fetch(`/notifications/${n.id}/read`, {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content')
                            }
                        });
                    } catch (e) {
                        console.error(e);
                    }
                }
                
                // Arahkan ke URL target sesuai tipe notifikasi
                if (n.data.type === 'pengumuman') {
                    window.location.href = `/pengumuman/${n.data.pengumuman_id}`;
                } else if (n.data.type === 'forum_reply') {
                    window.location.href = `/forum/${n.data.topic_slug}#c-${n.data.comment_id}`;
                } else if (n.data.type === 'classroom_comment') {
                    let url = `/ruang-kelas/${n.data.commentable_type}/${n.data.commentable_id}`;
                    if (n.data.classroom_id) {
                        url += `?class=${n.data.classroom_id}`;
                    }
                    window.location.href = `${url}#c-${n.data.comment_id}`;
                } else if (n.data.type === 'absensi_siswa') {
                    window.location.href = n.data.url || '/dashboard';
                } else if (n.data.type === 'chatbot_inbox') {
                    if (!{{ $isAdmin ? 'true' : 'false' }}) return;
                    window.location.href = n.data.url || '/chatbot/admin/inbox';
                } else if (n.data.type === 'chatbot_admin_reply') {
                    window.location.href = n.data.url || '/chatbot';
                } else if (n.data.url) {
                    window.location.href = n.data.url;   // notifikasi umum (mis. Sarpras)
                }
            },
            // Teks/ikon/warna toleran ke berbagai bentuk notifikasi
            notifText(n) {
                const d = n.data || {};
                return d.message || d.pesan || (d.judul ? '' : 'Notifikasi baru');
            },
            notifIcon(n) {
                const t = (n.data || {}).type;
                if (t === 'pengumuman') return 'megaphone';
                if (t === 'absensi_siswa') return 'clipboard-check';
                if (t === 'forum_reply') return 'messages-square';
                 if (t === 'classroom_comment') return 'graduation-cap';
                 if (t === 'chatbot_inbox' || t === 'chatbot_admin_reply' || t === 'private_chat') return 'message-circle';
                return (n.data && (n.data.url || n.data.laporan_id)) ? 'bell' : 'bell';
            },
            notifColor(n) {
                const t = (n.data || {}).type;
                 if (t === 'pengumuman' || t === 'forum_reply' || t === 'private_chat') return 'var(--cp)';
                return 'var(--ca)';
            },
            async markAllAsRead() {
                try {
                    let response = await fetch('{{ route('notifications.readAll') }}', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content')
                        }
                    });
                    if (response.ok) {
                        this.fetchNotifications();
                    }
                } catch (e) {
                    console.error(e);
                }
            }
        }
    }
    // Registrasi token FCM dari Android (WebView memanggil ini setelah login).
    // Pola fetch()+CSRF SAMA seperti simpan tata letak dashboard — tanpa mekanisme baru.
    window.registerFcmToken = function(token, deviceType) {
        if (!token) return;
        // Toggle "Pendaftaran HP untuk Push Notification" di Pengaturan → Performa Server
        // (App\Support\PollingWidget 'fcm_token'); otomatis nonaktif saat Mode Ujian. Dicek DI
        // SINI (bukan cuma di syncAndroidFcmToken) krn aplikasi Android juga bisa memanggil
        // fungsi ini langsung setelah login. Dulu saat Mode Ujian server menolak (403) & halaman
        // mencoba lagi 3x per halaman — ±23% seluruh request PHP di log produksi 26-11-2026.
        if (window.simsPollingNonaktif && window.simsPollingNonaktif('fcm_token')) return;
        if (sessionStorage.getItem('fcm_token_registered') === token) return;
        const meta = document.querySelector('meta[name="csrf-token"]');
        if (!meta || !meta.content) return;
        if (window.__mwFcmRegisterInFlight) return;
        window.__mwFcmRegisterInFlight = true;
        fetch('{{ route('notifications.fcmToken.store') }}', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': meta.content,
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
            credentials: 'same-origin',
            body: JSON.stringify({ token: token, device_type: deviceType || 'android' }),
        }).then(function (r) {
            return r.text().then(function (text) {
                window.__mwFcmRegisterInFlight = false;
                var j = null;
                try { j = text ? JSON.parse(text) : null; } catch (eParse) {}
                if (r.ok && j && j.ok === true) {
                    sessionStorage.setItem('fcm_token_registered', token);
                    if (window.AndroidFcm && typeof AndroidFcm.onTokenRegistered === 'function') {
                        AndroidFcm.onTokenRegistered();
                    }
                } else if (window.AndroidFcm && typeof AndroidFcm.onRegisterResult === 'function') {
                    AndroidFcm.onRegisterResult(0, r.status, (text || '').substring(0, 120));
                }
            });
        }).catch(function (e) {
            window.__mwFcmRegisterInFlight = false;
            console.error('registerFcmToken gagal:', e);
        });
    };
    // WebView Android: setelah login, minta token dari native lalu simpan ke user_fcm_tokens
    // untuk user yang sedang login (termasuk saat ganti akun).
    (function syncAndroidFcmToken() {
        function run() {
            if (!window.AndroidFcm || typeof AndroidFcm.getToken !== 'function') return;
            var token = '';
            try { token = AndroidFcm.getToken() || ''; } catch (e) { return; }
            if (token) window.registerFcmToken(token, 'android');
        }
        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', run);
        } else {
            run();
        }
        setTimeout(run, 1500);
        setTimeout(run, 4000);
        // Saat logout, bersihkan flag di Android + hapus baris token user ini.
        document.querySelectorAll('form[action*="logout"]').forEach(function (form) {
            form.addEventListener('submit', function () {
                sessionStorage.removeItem('fcm_token_registered');
                // Hapus sesi Firebase tab ini (blok Firebase di bawah menyimpannya di sessionStorage
                // agar dipakai ulang antar-halaman) — siswa berikutnya di perangkat yg sama tak
                // boleh mewarisi sesi ini. Sinkron (bukan signOut() async) krn halaman langsung pindah.
                try {
                    Object.keys(sessionStorage).filter(function (k) { return k.indexOf('firebase:') === 0; })
                        .forEach(function (k) { sessionStorage.removeItem(k); });
                } catch (eFb) {}
                var token = '';
                try {
                    if (window.AndroidFcm && typeof AndroidFcm.getToken === 'function') {
                        token = AndroidFcm.getToken() || '';
                    }
                } catch (e) {}
                var meta = document.querySelector('meta[name="csrf-token"]');
                if (token && meta && meta.content) {
                    try {
                        fetch('{{ route('notifications.fcmToken.destroy') }}', {
                            method: 'DELETE',
                            headers: {
                                'Content-Type': 'application/json',
                                'X-CSRF-TOKEN': meta.content,
                                'Accept': 'application/json',
                                'X-Requested-With': 'XMLHttpRequest',
                            },
                            credentials: 'same-origin',
                            body: JSON.stringify({ token: token }),
                            keepalive: true,
                        });
                    } catch (e2) {}
                }
                try {
                    if (window.AndroidFcm && typeof AndroidFcm.onLoggedOut === 'function') {
                        AndroidFcm.onLoggedOut();
                    }
                } catch (e3) {}
            });
        });
    })();
    jconfirm.defaults = { theme:'material', animation:'scale', closeIcon:true, backgroundDismiss:true, useBootstrap:false, boxWidth:'420px' };
    window.confirmDelete = function(form){ $.confirm({ title:'Hapus data ini?', content:'Tindakan ini permanen dan tidak dapat dibatalkan.', type:'red', icon:'', buttons:{ hapus:{ text:'Ya, Hapus', btnClass:'btn-red', keys:['enter'], action:function(){ form.submit(); } }, batal:{ text:'Batal' } } }); return false; };
    window.confirmAction = function(form, msg, color){ $.confirm({ title:'Konfirmasi', content: msg || 'Lanjutkan?', type: color || 'orange', buttons:{ ya:{ text:'Ya, Lanjutkan', btnClass:'btn-blue', keys:['enter'], action:function(){ form.submit(); } }, batal:{ text:'Batal' } } }); return false; };
    window.showToast = function(msg, type='success'){
        const colors = { success:['#10b981','check'], error:['#ef4444','alert-triangle'], info:['#3b82f6','info'] };
        const [bg, icon] = colors[type] || colors.success;
        const el = document.createElement('div');
        el.className = 'card !rounded-2xl px-4 py-3 flex items-center gap-3 min-w-[260px] shadow-xl';
        el.style.cssText = 'animation:slideToast .35s both; border-left:4px solid '+bg;
        el.innerHTML = `<i data-lucide="${icon}" class="w-5 h-5" style="color:${bg}"></i><span class="text-sm font-semibold text-slate-700 dark:text-slate-200">${msg}</span>`;
        document.getElementById('toastWrap').appendChild(el); lucide.createIcons();
        setTimeout(()=>{ el.style.transition='opacity .3s, transform .3s'; el.style.opacity='0'; el.style.transform='translateX(40px)'; setTimeout(()=>el.remove(),300); }, 3500);
    };
    setTimeout(()=>document.querySelectorAll('#toastWrap .toast-item').forEach(t=>{ t.style.transition='opacity .3s,transform .3s'; t.style.opacity='0'; t.style.transform='translateX(40px)'; setTimeout(()=>t.remove(),300); }), 5000);
    // ===== Motif background switcher =====
    window.setMotif = function(name){
        document.querySelectorAll('.motif-set').forEach(el => el.classList.toggle('on', el.dataset.motif === name));
        document.body.dataset.motif = name;
    };
    // ===== UI style switcher (soft <-> corporate) =====
    window.setStyle = function(name){ document.body.dataset.style = name; };
    document.addEventListener('DOMContentLoaded', ()=>{
        setMotif(document.body.dataset.motif || 'botanical');
        lucide.createIcons();

        @if(session()->has('reset_account'))
        @php $ra = session('reset_account'); @endphp
        $.confirm({
            title: '🔑 Password Berhasil Direset',
            content: `
                <div class="space-y-3.5 text-left text-slate-600 dark:text-slate-300">
                    <p class="text-sm">Berikut kredensial baru untuk <strong>{{ $ra['name'] ?? '' }}</strong> ({{ $ra['role'] ?? '' }}):</p>
                    <div class="p-3.5 rounded-xl bg-slate-50 dark:bg-slate-900 border border-slate-200/60 dark:border-slate-800 space-y-2">
                        <div class="flex items-center justify-between text-xs">
                            <span class="text-slate-400">Username</span>
                            <span class="font-mono font-bold text-slate-700 dark:text-slate-200 select-all">{{ $ra['username'] ?? '' }}</span>
                        </div>
                        <div class="flex items-center justify-between text-xs">
                            <span class="text-slate-400">Password Baru</span>
                            <span class="font-mono font-bold text-amber-600 dark:text-amber-400 select-all">{{ $ra['password'] ?? '' }}</span>
                        </div>
                    </div>
                    <p class="text-[11px] text-slate-400 font-medium">💡 Anda dapat menyalin kredensial di atas dengan mengklik tombol di bawah ini.</p>
                </div>
            `,
            buttons: {
                copy: {
                    text: '📋 Salin Kredensial',
                    btnClass: 'btn-blue',
                    action: function() {
                        const text = "Username: {{ $ra['username'] ?? '' }}\nPassword: {{ $ra['password'] ?? '' }}";
                        navigator.clipboard.writeText(text).then(() => {
                            showToast('Kredensial berhasil disalin!');
                        });
                        return false;
                    }
                },
                tutup: {
                    text: 'Tutup',
                    btnClass: 'btn-default'
                }
            }
        });
        @endif
    });
</script>

{{-- Global Loading Spinner --}}
<div id="global-loading-spinner" class="fixed inset-0 bg-slate-900/40 backdrop-blur-sm z-[9999] flex items-center justify-center hidden" x-cloak>
    <div class="bg-white dark:bg-slate-800 p-6 rounded-2xl shadow-xl flex flex-col items-center gap-3">
        <svg class="animate-spin h-10 w-10 text-primary" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" style="color:var(--cp)">
            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
        </svg>
        <span class="text-sm font-semibold text-slate-700 dark:text-slate-200">Sedang memproses...</span>
    </div>
</div>

<script>
    function showGlobalSpinner() {
        const spinner = document.getElementById('global-loading-spinner');
        if (spinner) spinner.classList.remove('hidden');
    }
    function hideGlobalSpinner() {
        const spinner = document.getElementById('global-loading-spinner');
        if (spinner) spinner.classList.add('hidden');
    }

    // Tampilkan spinner loading secara otomatis saat form submit non-AJAX dilakukan
    window.addEventListener('submit', function(e) {
        setTimeout(() => {
            if (!e.defaultPrevented) {
                showGlobalSpinner();
            }
        }, 0);
    });

    @if($tickerBawahAktif && !$kioskChrome && !\App\Support\ModeUjian::aktif() && !$ujianRingan)
    // Realtime update for footer ticker statistics from the database
    document.addEventListener('DOMContentLoaded', () => {
        const tickerValues = Array.from(document.querySelectorAll('[data-sims-ticker] [class*="ticker-val-"]'));
        if (!tickerValues.length) return;

        const stopTickerPolling = () => {
            if (typeof window.simsStopPoll === 'function') {
                window.simsStopPoll('footer-ticker');
            } else if (window.simsPollTimers && window.simsPollTimers.has('footer-ticker')) {
                clearInterval(window.simsPollTimers.get('footer-ticker'));
                window.simsPollTimers.delete('footer-ticker');
            }
            const ticker = document.querySelector('[data-sims-ticker]');
            if (ticker) ticker.style.display = 'none';
        };

        const updateTickerStats = async () => {
            if (document.querySelector('[data-sims-ticker]')?.dataset.paused === 'true') return;
            try {
                const response = await fetch('{{ route('dashboard.ticker-stats') }}', {
                    headers: {
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest'
                    }
                });

                // Jika sesi kadaluarsa atau logout (401 / 419), matikan polling seketika
                if (response.status === 401 || response.status === 419) {
                    stopTickerPolling();
                    return;
                }

                // Siswa saat Mode Ujian aktif: EnforceModeUjian membalas 403 {redirect: /ujian/saya}.
                // Dulu diabaikan → siswa yg diam di satu halaman (mis. kamera Absen QR menyala) tetap
                // di sana sampai pindah halaman sendiri. Kini langsung dibawa ke ruang ujian
                // (di aplikasi Android URL ini membuka browser ujian terkunci & menutup kamera).
                if (response.status === 403) {
                    const info = await response.json().catch(() => null);
                    if (info && info.redirect) {
                        stopTickerPolling();
                        window.location.replace(info.redirect);
                    }
                    return;
                }

                if (response.ok) {
                    const data = await response.json();
                    if (data.mode_ujian || data.stopped || data.auth === false) {
                        // Mode Ujian dinyalakan setelah tab ini dibuka atau sesi habis: hentikan polling & sembunyikan ticker.
                        stopTickerPolling();
                        return;
                    }

                    // Reuse DOM references; write only values that changed.
                    tickerValues.forEach(el => {
                        const key = Array.from(el.classList).find(name => name.startsWith('ticker-val-')).slice(11);
                        if (!Object.prototype.hasOwnProperty.call(data, key)) return;
                        const value = String(data[key] ?? '');
                        if (el.textContent !== value) el.textContent = value;
                    });
                }
            } catch (_) {
                // Jaringan terputus sesaat: diamkan agar tidak mengotori konsol browser
            }
        };

        // Ticker cache TTL is 60s; one keyed timer, paused in hidden tabs.
        window.simsPollInterval(updateTickerStats, 60000, 'ticker', 'footer-ticker');
    });
    @endif

    @if(auth()->user()?->access === 'siswa' && !$kioskChrome && !\App\Support\ModeUjian::aktif() && !$ujianRingan)
    // Penjaga Mode Ujian untuk siswa: begitu admin menyalakan Mode Ujian, siswa yg sedang diam di
    // halaman mana pun (termasuk kamera Absen QR) langsung dibawa ke /ujian/saya — tanpa menunggu
    // ia pindah halaman. Bila ticker SIMS-NET sedang polling, ticker yg menangani (tak ada request
    // ganda); kalau ticker dimatikan/dijeda, cek ringan ini (0 query statistik) yg berjalan.
    // kode null: tak boleh dimatikan lewat Performa Server. Saat aplikasi kembali dibuka
    // (visibilitychange) pengecekan langsung jalan.
    document.addEventListener('DOMContentLoaded', () => {
        const cekModeUjian = async () => {
            const ticker = document.querySelector('[data-sims-ticker]');
            if (window.simsPollTimers && window.simsPollTimers.has('footer-ticker') && ticker?.dataset.paused !== 'true') return;
            try {
                const r = await fetch('{{ route('mode-ujian.cek') }}', {
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                });
                if (r.status !== 403) return;
                const info = await r.json().catch(() => null);
                if (info && info.redirect) {
                    if (typeof window.simsStopPoll === 'function') window.simsStopPoll('mode-ujian-siswa');
                    window.location.replace(info.redirect);
                }
            } catch (_) { /* jaringan putus sesaat: coba lagi di putaran berikutnya */ }
        };
        window.simsPollInterval(cekModeUjian, 60000, null, 'mode-ujian-siswa');
    });
    @endif
</script>


{{-- Toggle "Firebase Realtime" di Pengaturan → Performa Server (PollingWidget 'firebase_realtime',
     otomatis nonaktif saat Mode Ujian). Kalau mati, blok ini TIDAK dirender sama sekali: SDK
     Firebase tak diunduh & firebase/custom-token tak dipanggil; fitur yg memakai
     window.simsFirebase sudah memeriksa keberadaannya lebih dulu. --}}
@if(!$halamanSurvei && !\App\Support\ModeUjian::aktif() && \App\Support\PollingWidget::aktif('firebase_realtime') && config('services.firebase.api_key') && config('services.firebase.database_url'))
{{-- Firebase JS SDK & Realtime Database Initialization --}}
<script>
    // Sediakan helper global secara sinkron agar Alpine.js bisa mendaftar callback lebih awal
    window.simsFirebase = {
        db: null,
        getRef: null, 
        onValue: null, onChildAdded: null, onChildChanged: null, onChildRemoved: null, query: null, limitToLast: null,
        ready: false,
        callbacks: [],
        onReady: function(cb) {
            if (this.ready) cb(this);
            else this.callbacks.push(cb);
        }
    };
</script>
<script type="module">
    import { initializeApp } from "https://www.gstatic.com/firebasejs/10.9.0/firebase-app.js";
    import { getDatabase, ref, onValue, onChildAdded, onChildChanged, onChildRemoved, query, limitToLast } from "https://www.gstatic.com/firebasejs/10.9.0/firebase-database.js";
    import { initializeAuth, browserSessionPersistence, signInWithCustomToken, signOut, onAuthStateChanged } from "https://www.gstatic.com/firebasejs/10.9.0/firebase-auth.js";

    const firebaseConfig = {
        apiKey: "{{ config('services.firebase.api_key') }}",
        authDomain: "{{ config('services.firebase.project_id') }}.firebaseapp.com",
        databaseURL: "{{ config('services.firebase.database_url') }}",
        projectId: "{{ config('services.firebase.project_id') }}",
        appId: "{{ config('services.firebase.app_id') }}"
    };

    // Identitas yg HARUS dimiliki sesi Firebase di halaman ini — sama persis dgn isi custom token
    // dari FirebaseController::getToken() (uid = uuid user, klaim role & school_id).
    const identitasDiharapkan = {
        uid: @json(auth()->user()?->uuid),
        role: @json(auth()->user()?->access ?? 'siswa'),
        school_id: @json(auth()->user()?->getRawOriginal('school_id') ?: 'default'),
    };

    // Bersihkan SEKALI sisa sesi Firebase dari kode lama: getAuth() dulu menyimpannya PERMANEN di
    // IndexedDB/localStorage (bertahan walau browser ditutup) — di komputer lab yg dipakai
    // bergantian, sisa itu tak boleh tertinggal walau kini sudah tak dipakai lagi.
    try {
        if (!localStorage.getItem('sims_fb_sesi_v2')) {
            if (window.indexedDB) indexedDB.deleteDatabase('firebaseLocalStorageDb');
            Object.keys(localStorage).filter(k => k.startsWith('firebase:')).forEach(k => localStorage.removeItem(k));
            localStorage.setItem('sims_fb_sesi_v2', '1');
        }
    } catch (_) {}

    try {
        const app = initializeApp(firebaseConfig);
        const database = getDatabase(app);
        // initializeAuth (bukan getAuth): getAuth() memasang popupRedirectResolver yg memuat
        // iframe Google (api.js, gapi, iframe.js ±130 kB + getProjectConfig) di SETIAP halaman —
        // padahal itu cuma utk login popup/redirect akun Google; aplikasi ini memakai custom token.
        // Persistence sessionStorage: sesi Firebase dipakai ulang antar-halaman di tab/aplikasi
        // yg sama (custom-token cukup diminta SEKALI, bukan tiap halaman = −1 request PHP per
        // halaman), dan otomatis hilang saat tab/aplikasi ditutup.
        const auth = initializeAuth(app, { persistence: browserSessionPersistence });

        // Isi helper dengan instance asli (menggunakan closure untuk hindari masalah scope 'this')
        window.simsFirebase.db = database;
        window.simsFirebase.getRef = (path) => ref(database, path);
        window.simsFirebase.onValue = (r, cb) => onValue(r, cb);
        window.simsFirebase.onChildAdded = (r, cb) => onChildAdded(r, cb);
        window.simsFirebase.onChildChanged = (r, cb) => onChildChanged(r, cb);
        window.simsFirebase.onChildRemoved = (r, cb) => onChildRemoved(r, cb);
        window.simsFirebase.query = (...args) => query(...args);
        window.simsFirebase.limitToLast = (n) => limitToLast(n);

        const siapkan = () => {
            window.simsFirebase.ready = true;
            const antrean = window.simsFirebase.callbacks;
            window.simsFirebase.callbacks = [];
            antrean.forEach(cb => cb(window.simsFirebase));
        };

        // Autentikasi dengan token dari Laravel — HANYA bila belum ada sesi yg cocok.
        const mintaTokenLaluMasuk = () => fetch("{{ route('firebase.token') }}", {
            method: 'POST',
            headers: {
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content'),
                'Accept': 'application/json'
            }
        })
        .then(res => res.json())
        .then(data => {
            if (!data.token) return;
            return signInWithCustomToken(auth, data.token).then(siapkan);
        })
        .catch(e => console.error("Firebase auth error:", e));

        // Tunggu sesi tersimpan (sessionStorage) selesai dipulihkan, lalu putuskan.
        const tungguStatusLogin = () => auth.authStateReady
            ? auth.authStateReady()
            : new Promise(selesai => { const lepas = onAuthStateChanged(auth, () => { lepas(); selesai(); }); });

        tungguStatusLogin().then(async () => {
            const u = auth.currentUser;
            if (u && u.uid === identitasDiharapkan.uid) {
                try {
                    // Klaim dibaca dari token yg tersimpan (tanpa ke server, kecuali token sudah kedaluwarsa).
                    const { claims } = await u.getIdTokenResult();
                    if (claims.role === identitasDiharapkan.role && String(claims.school_id) === String(identitasDiharapkan.school_id)) {
                        siapkan();   // sesi lama masih sah utk user ini → tak perlu custom-token lagi
                        return;
                    }
                } catch (_) { /* token tak bisa dibaca → login ulang di bawah */ }
            }
            // Sesi milik user lain (mis. komputer lab dipakai bergantian) / peran berubah / belum ada.
            if (u) { try { await signOut(auth); } catch (_) {} }
            await mintaTokenLaluMasuk();
        });
    } catch (e) {
        console.error("Firebase init error:", e);
    }
</script>
@endif

@stack('scripts')
</body>
</html>

