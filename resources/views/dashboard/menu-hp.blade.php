{{--
    Panel "Menu" dashboard semua peran (HP & laptop). Isinya dibaca di browser dari daftar menu ☰ milik appShell()
    (navRegistry + favorit ⭐), jadi selalu sama dengan ☰ dan tanpa query tambahan. Gambar = sprite
    ikon ☰ untuk tema dashboard aktif (public/images/sidebar/{tema}.svg). Lihat App\Support\MenuHp.
    Di laptop "Lainnya" membentangkan semua ikon di panel (sidebar sudah terlihat).
    Panel selebar ≥ 600px (tablet/laptop): 8 ikon sebaris.
    Siswa saat Mode Ujian: panel tidak dirender.
--}}
@unless(\App\Support\ModeUjian::aktif() && $access === 'siswa')
@php
    $menuHpMode = in_array($pref?->menu_tampilan, \App\Models\UserPreference::MENU_TAMPILAN, true) ? $pref->menu_tampilan : 'favorit';
@endphp
@once
@push('styles')
<style>
.menu-hp, .menu-hp-layer { --menu-hp-ink:#1f2937; }
body[data-ui-theme="macos"] :is(.menu-hp, .menu-hp-layer) { --menu-hp-ink:#a84124; }
body[data-ui-theme="fluent"] :is(.menu-hp, .menu-hp-layer) { --menu-hp-ink:#135e99; }
body[data-ui-theme="macos-minimal"] :is(.menu-hp, .menu-hp-layer) { --menu-hp-ink:#206a48; }
body[data-ui-theme="bento"] :is(.menu-hp, .menu-hp-layer) { --menu-hp-ink:#79421e; }
.dark :is(.menu-hp, .menu-hp-layer) { --menu-hp-ink:#e2e8f0; }
.dark body[data-ui-theme="macos"] :is(.menu-hp, .menu-hp-layer) { --menu-hp-ink:#ffb695; }
.dark body[data-ui-theme="fluent"] :is(.menu-hp, .menu-hp-layer) { --menu-hp-ink:#80dafe; }
.dark body[data-ui-theme="macos-minimal"] :is(.menu-hp, .menu-hp-layer) { --menu-hp-ink:#94e2b8; }
.dark body[data-ui-theme="bento"] :is(.menu-hp, .menu-hp-layer) { --menu-hp-ink:#f9ca88; }

.menu-hp { container-type:inline-size; min-width:0; background:#fff; border:1px solid #e6ebf2; border-radius:18px; padding:12px 6px 12px; box-shadow:0 1px 3px rgba(15,23,42,.06); }
.dark .menu-hp { background:#0f172a; border-color:#1e293b; }
.menu-hp-head { display:flex; align-items:center; justify-content:space-between; padding:0 8px 10px; }
.menu-hp-head h2 { font-size:15px; font-weight:800; color:#0f172a; }
.dark .menu-hp-head h2 { color:#f1f5f9; }
.menu-hp-atur { display:inline-flex; align-items:center; gap:5px; min-height:32px; padding:4px 12px; border-radius:999px; font-size:12px; font-weight:700; background:#eef2f7; color:#334155; }
.dark .menu-hp-atur { background:#1e293b; color:#cbd5e1; }
.menu-hp-grid { display:grid; grid-template-columns:repeat(4,minmax(0,1fr)); gap:14px 4px; }
.menu-hp-item { display:flex; flex-direction:column; align-items:center; gap:6px; width:100%; padding:2px 0; border-radius:12px; text-align:center; color:#0f172a; -webkit-tap-highlight-color:transparent; }
.menu-hp-item:focus-visible { outline:2px solid var(--cp); outline-offset:2px; }
.menu-hp-item:active { background:color-mix(in srgb, var(--cp) 8%, transparent); }
.dark .menu-hp-item { color:#e2e8f0; }
.menu-hp-img { width:44px; height:44px; flex:none; color:var(--menu-hp-ink); }
.menu-hp-label { font-size:10px; font-weight:700; line-height:1.25; min-height:2.5em; display:-webkit-box; -webkit-line-clamp:2; -webkit-box-orient:vertical; overflow:hidden; overflow-wrap:anywhere; hyphens:auto; }
.menu-hp-label.is-grup { min-height:0; }
.menu-hp-sub { display:block; margin-top:-4px; font-size:9.5px; font-weight:600; color:#64748b; }
.dark .menu-hp-sub { color:#94a3b8; }
.menu-hp-folder { width:44px; height:44px; flex:none; display:grid; grid-template-columns:1fr 1fr; place-items:center; gap:1px; padding:4px; border-radius:12px; background:#eef2f7; }
.dark .menu-hp-folder { background:#1e293b; }
.menu-hp-folder svg { width:17px; height:17px; color:var(--menu-hp-ink); }
.menu-hp-layer { position:fixed; inset:0; z-index:9995; /* di atas tombol AI (9992), di bawah toast (9999) */ display:flex; background:rgba(15,23,42,.45); }
.menu-hp-layer.is-folder { align-items:center; justify-content:center; padding:16px; }
.menu-hp-layer.is-sheet { align-items:flex-end; }
.menu-hp-box { width:100%; max-width:420px; max-height:80vh; overflow-y:auto; background:#fff; color:#0f172a; border-radius:20px; padding:14px 8px 16px; box-shadow:0 18px 40px rgba(15,23,42,.25); }
.menu-hp-layer.is-sheet .menu-hp-box { max-width:none; border-radius:20px 20px 0 0; padding:10px 16px calc(18px + env(safe-area-inset-bottom)); }
.dark .menu-hp-box { background:#0f172a; color:#e2e8f0; }
.menu-hp-box h3 { font-size:15px; font-weight:800; }
.menu-hp-close { display:grid; place-items:center; width:36px; height:36px; border-radius:999px; background:#eef2f7; color:#334155; font-size:20px; line-height:1; }
.dark .menu-hp-close { background:#1e293b; color:#cbd5e1; }
.menu-hp-opsi { display:flex; align-items:center; gap:12px; width:100%; min-height:56px; padding:10px 12px; border-radius:14px; border:1.5px solid #e2e8f0; text-align:left; }
.menu-hp-opsi.is-on { border-color:var(--cp); background:color-mix(in srgb, var(--cp) 8%, transparent); }
.dark .menu-hp-opsi { border-color:#334155; }
.dark .menu-hp-opsi.is-on { border-color:var(--cp); }
.menu-hp-opsi svg { width:32px; height:32px; flex:none; color:var(--menu-hp-ink); }
.menu-hp-opsi b { display:block; font-size:13.5px; }
.menu-hp-opsi small { display:block; font-size:11.5px; color:#64748b; }
.dark .menu-hp-opsi small { color:#94a3b8; }
/* Panel lebar (tablet/laptop): 8 ikon sebaris. Kotak folder (di luar panel) tetap 4 kolom. */
@container (min-width: 600px) {
    .menu-hp-grid { grid-template-columns:repeat(8,minmax(0,1fr)); }
}
/* Laptop: "Cara tampil menu" jadi dialog di tengah, bukan lembar dari bawah. */
@media (min-width: 1024px) {
    .menu-hp-layer.is-sheet { align-items:center; justify-content:center; padding:16px; }
    .menu-hp-layer.is-sheet .menu-hp-box { max-width:440px; border-radius:20px; padding:14px 16px 18px; }
}
</style>
@endpush
<script>
window.menuHp = () => ({
    menuMode: 'favorit', menuTema: document.body.dataset.uiTheme, menuFolder: null, menuAtur: false, menuLuas: false,
    menuPending: '', menuError: '', menuBawaan: [], menuKecuali: [], menuSaveUrl: '', menuIconBase: '',
    init() {
        const d = this.$root.dataset;
        this.menuMode = d.mode; this.menuSaveUrl = d.saveUrl; this.menuIconBase = d.iconBase;
        try { this.menuBawaan = JSON.parse(d.bawaan || '[]'); this.menuKecuali = JSON.parse(d.kecuali || '[]'); } catch (_) {}
    },
    get menuSheet() {
        const tema = ['windows11', 'macos', 'fluent', 'macos-minimal', 'bento'].includes(this.menuTema) ? this.menuTema : 'windows11';
        return this.menuIconBase + '/' + tema + '.svg?v=1#';
    },
    get menuItems() {
        return Object.values(this.navRegistry || {}).filter(it => it && it.url && !this.menuKecuali.includes(it.route));
    },
    // Favorit ⭐ (urut) → daftar bawaan peran → sisa ☰; rute yang tak ada di ☰ orang itu dilewati.
    menuPilihan(batas) {
        const ada = new Map(this.menuItems.map(it => [it.route, it]));
        const hasil = [];
        for (const r of [...(this.dockFavoriteRoutes || []), ...this.menuBawaan, ...ada.keys()]) {
            if (hasil.length >= batas) break;
            if (ada.has(r) && !hasil.includes(ada.get(r))) hasil.push(ada.get(r));
        }
        return hasil;
    },
    get menuTampil() {
        const satu = it => ({ key: 'r:' + it.route, item: it, label: it.label });
        // ☰ menambah " · Grup" pada label kembar; di panel akhiran itu dibuang kecuali
        // dua menu yang tampil bersamaan memang bernama sama.
        const ringkas = list => {
            const dasar = list.map(e => this.menuLabel(e.item, e.item.group));
            return list.map((e, i) => (dasar.indexOf(dasar[i]) === dasar.lastIndexOf(dasar[i]) ? { ...e, label: dasar[i] } : e));
        };
        if (this.menuMode === 'semua') return ringkas(this.menuItems.map(satu));
        if (this.menuMode === 'folder') {
            const daftar = [], posisi = {};
            for (const it of this.menuItems) {
                if (!it.group) { daftar.push(satu(it)); continue; }
                if (!(it.group in posisi)) { posisi[it.group] = daftar.length; daftar.push({ key: 'g:' + it.group, label: it.group, isi: [] }); }
                daftar[posisi[it.group]].isi.push(it);
            }
            const hasil = daftar.map(e => (e.isi && e.isi.length === 1 ? satu(e.isi[0]) : e));
            const biasa = new Map(ringkas(hasil.filter(e => e.item)).map(e => [e.key, e]));
            return hasil.map(e => (e.item ? biasa.get(e.key) : e));
        }
        if (this.menuItems.length <= 8) return ringkas(this.menuPilihan(8).map(satu));
        // Laptop: "Lainnya" membentangkan semua menu (favorit dulu) di panel.
        if (this.menuLuas) {
            const urut = [...this.menuPilihan(7), ...this.menuItems];
            return [...ringkas(urut.filter((it, i) => urut.indexOf(it) === i).map(satu)), { key: 'sedikit', sedikit: true }];
        }
        return [...ringkas(this.menuPilihan(7).map(satu)), { key: 'lainnya', lainnya: true }];
    },
    // Di dalam folder, akhiran " · Grup" (pembeda label kembar) tak perlu.
    menuLabel(it, grup) {
        return grup && it.label.endsWith(' · ' + grup) ? it.label.slice(0, -(grup.length + 3)) : it.label;
    },
    menuLayarLebar() { return window.matchMedia('(min-width: 1024px)').matches; },
    // HP: buka menu ☰. Laptop: sidebar sudah terlihat, jadi semua menu dibentangkan di panel.
    menuLainnya() { if (this.menuLayarLebar()) { this.menuLuas = true; return; } this.bukaMenuUtama(); },
    bukaMenuUtama() {
        this.menuAtur = false; this.menuFolder = null;
        if (!this.menuLayarLebar()) { this.mobileOpen = true; return; }
        if (this.collapsed && typeof this.toggleCollapse === 'function') this.toggleCollapse();
    },
    async simpanMenuMode(mode) {
        if (this.menuPending || mode === this.menuMode) return;
        const lama = this.menuMode;
        this.menuMode = mode; this.menuPending = mode; this.menuError = '';
        try {
            const res = await fetch(this.menuSaveUrl, {
                method: 'PATCH',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content },
                body: JSON.stringify({ menu_tampilan: mode }),
            });
            const hasil = await res.json();
            if (!res.ok || hasil.success !== true || hasil.menu_tampilan !== mode) throw new Error();
            this.menuAtur = false;
        } catch (_) {
            this.menuMode = lama;
            this.menuError = 'Pilihan belum tersimpan. Coba lagi.';
        } finally {
            this.menuPending = '';
        }
    },
});
</script>
@endonce
<section x-data="menuHp()" x-show="menuItems.length >= 2" x-cloak data-menu-hp aria-labelledby="menu-hp-judul"
         data-mode="{{ $menuHpMode }}"
         data-save-url="{{ route('profile.preference.menu-tampilan') }}"
         data-icon-base="{{ parse_url(asset('images/sidebar'), PHP_URL_PATH) }}"
         data-bawaan="{{ json_encode(\App\Support\MenuHp::bawaanUntuk($access)) }}"
         data-kecuali="{{ json_encode(\App\Support\MenuHp::DIKECUALIKAN) }}"
         @sims-theme-changed.window="menuTema = document.body.dataset.uiTheme"
         @keydown.escape.window="menuFolder = null; menuAtur = false"
         class="menu-hp mb-5">
    <div class="menu-hp-head">
        <h2 id="menu-hp-judul">Menu</h2>
        <span class="ml-auto mr-2" x-show="menuLuas && menuMode === 'favorit'" x-cloak>
            <button type="button" class="menu-hp-atur" @click="menuLuas = false">Lebih sedikit</button>
        </span>
        <button type="button" class="menu-hp-atur" @click="menuError = ''; menuAtur = true" aria-haspopup="dialog">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><path d="M4 6h10M18 6h2M4 12h4M12 12h8M4 18h12M20 18h0"/><circle cx="16" cy="6" r="2"/><circle cx="10" cy="12" r="2"/><circle cx="18" cy="18" r="2"/></svg>
            Atur
        </button>
    </div>

    <div class="menu-hp-grid">
        <template x-for="e in menuTampil" :key="e.key">
            <div class="min-w-0">
                <template x-if="e.item">
                    <a :href="e.item.url" class="menu-hp-item">
                        <svg class="menu-hp-img" aria-hidden="true" focusable="false"><use :href="menuSheet + e.item.icon"></use></svg>
                        <span class="menu-hp-label" x-text="e.label"></span>
                    </a>
                </template>
                <template x-if="e.isi">
                    <button type="button" class="menu-hp-item" @click="menuFolder = e" aria-haspopup="dialog" :aria-label="e.label + ', ' + e.isi.length + ' menu'">
                        <span class="menu-hp-folder" aria-hidden="true">
                            <template x-for="m in e.isi.slice(0, 4)" :key="m.route">
                                <svg focusable="false"><use :href="menuSheet + m.icon"></use></svg>
                            </template>
                        </span>
                        <span class="menu-hp-label is-grup" x-text="e.label"></span>
                        <span class="menu-hp-sub" x-text="e.isi.length + ' menu'"></span>
                    </button>
                </template>
                <template x-if="e.lainnya">
                    <button type="button" class="menu-hp-item" @click="menuLainnya()">
                        <svg class="menu-hp-img" aria-hidden="true" focusable="false"><use :href="menuSheet + 'sliders-horizontal'"></use></svg>
                        <span class="menu-hp-label">Lainnya</span>
                    </button>
                </template>
                <template x-if="e.sedikit">
                    <button type="button" class="menu-hp-item" @click="menuLuas = false">
                        <svg class="menu-hp-img" aria-hidden="true" focusable="false"><use :href="menuSheet + 'layout-dashboard'"></use></svg>
                        <span class="menu-hp-label">Lebih sedikit</span>
                    </button>
                </template>
            </div>
        </template>
    </div>

    <template x-teleport="body">
        <div x-show="menuFolder" x-cloak class="menu-hp-layer is-folder" @click.self="menuFolder = null">
            <div class="menu-hp-box" role="dialog" aria-modal="true" aria-labelledby="menu-hp-folder-judul">
                <div class="flex items-center justify-between px-2 pb-3">
                    <h3 id="menu-hp-folder-judul" x-text="menuFolder ? menuFolder.label : ''"></h3>
                    <button type="button" class="menu-hp-close" @click="menuFolder = null" aria-label="Tutup">&times;</button>
                </div>
                <div class="menu-hp-grid">
                    <template x-for="it in (menuFolder ? menuFolder.isi : [])" :key="it.route">
                        <a :href="it.url" class="menu-hp-item">
                            <svg class="menu-hp-img" aria-hidden="true" focusable="false"><use :href="menuSheet + it.icon"></use></svg>
                            <span class="menu-hp-label" x-text="menuLabel(it, menuFolder.label)"></span>
                        </a>
                    </template>
                </div>
            </div>
        </div>
    </template>

    <template x-teleport="body">
        <div x-show="menuAtur" x-cloak class="menu-hp-layer is-sheet" @click.self="menuAtur = false">
            <div class="menu-hp-box" role="dialog" aria-modal="true" aria-labelledby="menu-hp-atur-judul">
                <div class="mx-auto mb-3 h-1.5 w-10 rounded-full bg-slate-300 dark:bg-slate-600 lg:hidden" aria-hidden="true"></div>
                <div class="flex items-center justify-between pb-3">
                    <h3 id="menu-hp-atur-judul">Cara tampil menu</h3>
                    <button type="button" class="menu-hp-close" @click="menuAtur = false" aria-label="Tutup">&times;</button>
                </div>
                <div class="space-y-2">
                    <button type="button" class="menu-hp-opsi" :class="{ 'is-on': menuMode === 'favorit' }" :aria-pressed="menuMode === 'favorit'" :disabled="Boolean(menuPending)" @click="simpanMenuMode('favorit')">
                        <svg aria-hidden="true" focusable="false"><use :href="menuSheet + 'award'"></use></svg>
                        <span><b>7 Favorit + Lainnya</b><small>Menu bertanda ⭐ tampil dulu, sisanya lewat "Lainnya".</small></span>
                    </button>
                    <button type="button" class="menu-hp-opsi" :class="{ 'is-on': menuMode === 'folder' }" :aria-pressed="menuMode === 'folder'" :disabled="Boolean(menuPending)" @click="simpanMenuMode('folder')">
                        <svg aria-hidden="true" focusable="false"><use :href="menuSheet + 'folder-check'"></use></svg>
                        <span><b>Folder per grup</b><small>Satu ikon per grup menu; ketuk untuk membuka isinya.</small></span>
                    </button>
                    <button type="button" class="menu-hp-opsi" :class="{ 'is-on': menuMode === 'semua' }" :aria-pressed="menuMode === 'semua'" :disabled="Boolean(menuPending)" @click="simpanMenuMode('semua')">
                        <svg aria-hidden="true" focusable="false"><use :href="menuSheet + 'layout-dashboard'"></use></svg>
                        <span><b>Semua ikon</b><small>Semua menu berjajar, urutan sama dengan menu ☰.</small></span>
                    </button>
                </div>
                <p role="status" class="mt-2 text-xs font-medium text-emerald-700 dark:text-emerald-300" x-show="menuPending">Menyimpan pilihan…</p>
                <p role="alert" class="mt-2 text-xs font-medium text-rose-700 dark:text-rose-300" x-show="menuError" x-text="menuError"></p>
                <div class="mt-4 flex items-center gap-3 rounded-2xl bg-amber-50 p-3 text-xs text-amber-900 dark:bg-amber-500/10 dark:text-amber-200">
                    <span class="flex-1">Pilih 7 menu favorit dengan menandai ⭐ di menu ☰.</span>
                    <button type="button" class="shrink-0 rounded-full bg-white px-3 py-2 font-bold text-slate-800 shadow-sm dark:bg-slate-800 dark:text-slate-100" @click="bukaMenuUtama()">Buka menu ☰</button>
                </div>
            </div>
        </div>
    </template>
</section>
@endunless
