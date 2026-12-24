# Panel Menu Dashboard HP — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Panel "Menu" bergambar (gambar ikon ☰ per tema dashboard) di bawah kartu sapaan dashboard HP, dengan 3 cara tampil yang dipilih pengguna dan disimpan di akun.

**Architecture:** Panel = partial Blade + komponen Alpine yang membaca `navRegistry` & `dockFavoriteRoutes` dari `appShell()` (scope `<html>`), jadi isi selalu sama dengan ☰ dan nol query tambahan. Gambar = sprite `public/images/sidebar/{tema}.svg` yang sudah dipakai ☰. Pilihan cara tampil disimpan di kolom baru `user_preferences.menu_tampilan` lewat PATCH JSON, pola `updateDashboardTheme`.

**Tech Stack:** Laravel 12, Blade, Alpine 3.14 (CDN, defer), Tailwind CDN, PHPUnit.

**Spec:** `docs/superpowers/specs/2026-12-20-kartu-menu-dashboard-hp-design.md` (v2, Gambar direvisi 21 Des)

## Global Constraints
- Hanya layar < 1024 px (`lg:hidden`); laptop tidak berubah.
- Bahasa UI Indonesia. Konfirmasi pakai jquery-confirm bila perlu (di fitur ini tidak ada konfirmasi).
- Alpine: `x-model`/tombol, bukan `:checked`; tanpa `required` di field ter-`x-show`; tanpa checkbox `sr-only`; `:key` x-for unik (pakai `route`); jangan `x-init="init()"` bila komponen punya `init()`.
- Komponen Alpine didefinisikan di `<script>` inline (bukan file `defer`), karena Alpine CDN dimuat `defer` di `<head>`.
- Jangan commit/push. Migrasi lokal boleh (disetujui FL); produksi dijalankan FL.
- Nilai sah `menu_tampilan`: `folder`, `favorit`, `semua`; `null` = `favorit`.

## Review Focus
1. Mode Ujian aktif untuk siswa → panel tidak dirender sama sekali (server-side), bukan hanya disembunyikan JS.
2. Pengguna tanpa baris `user_preferences` menyimpan cara tampil → baris dibuat dengan default lengkap, bukan baris setengah kosong.
3. Favorit di localStorage berisi rute yang tak ada lagi di ☰ (modul dimatikan) → diabaikan, slot diisi bawaan.
4. Label kembar ber-akhiran " · Grup" di dalam panel folder → akhiran grup dibuang agar ringkas.
5. Ganti tema dashboard tanpa muat ulang → gambar panel ikut berganti (event `sims-theme-changed`).

---

### Task 1: Simpan cara tampil di akun

**Files:**
- Create: `database/migrations/2026_12_21_000001_add_menu_tampilan_to_user_preferences.php`
- Modify: `app/Models/UserPreference.php` (fillable + `const MENU_TAMPILAN = ['folder','favorit','semua']`)
- Modify: `app/Http/Controllers/ProfileController.php` (`updateMenuTampilan(Request $request): JsonResponse`)
- Modify: `routes/web.php` (`Route::patch('/profile/tampilan/menu', 'updateMenuTampilan')->name('profile.preference.menu-tampilan')` di grup ProfileController)
- Test: `tests/Feature/MenuHpTest.php`

**Interfaces:**
- Produces: route `profile.preference.menu-tampilan` (PATCH JSON `{menu_tampilan}` → `{success:true, menu_tampilan}`), `UserPreference::MENU_TAMPILAN`.

- [ ] Tes: `test_pengguna_menyimpan_cara_tampil_menu` (PATCH `semua` → 200, DB `menu_tampilan=semua`, kolom lain akun tak berubah, `user_uuid` dari body diabaikan), `test_cara_tampil_tak_dikenal_ditolak` (`grid` → 422 `menu_tampilan`), `test_pengguna_tanpa_preferensi_dapat_baris_default` (baris baru berisi `dashboard_theme=windows11`).
- [ ] Jalankan → gagal (route tidak ada).
- [ ] Migrasi: `string('menu_tampilan', 10)->nullable()->after('dashboard_theme')`, dengan guard `hasColumn` seperti migrasi `dashboard_theme`. Controller: validasi `required|in:folder,favorit,semua`, `firstOrNew` + `defaults()` bila baru, `fill`, `save`.
- [ ] `php artisan migrate` lokal, jalankan tes → lulus.

### Task 2: Daftar bawaan & pengecualian

**Files:**
- Create: `app/Support/MenuHp.php`
- Test: `tests/Feature/MenuHpTest.php`

**Interfaces:**
- Produces: `MenuHp::DIKECUALIKAN` (list rute: `dashboard, pembaruan.riwayat, panduan.visual, feedback.index, profile.preference, app.download`), `MenuHp::bawaanUntuk(string $access): array` (list rute urut sesuai spec, poin dan p3 sama-sama dicantumkan; peran tak dikenal → `[]`).

- [ ] Tes: `test_semua_rute_bawaan_terdaftar` (setiap rute di semua daftar `Route::has`), `test_bawaan_siswa_berurutan` (diawali `absen.qr, ujian.siswa.index, nilai.self`).
- [ ] Implementasi peta peran → rute dari spec (siswa, orangtua, guru/walikelas/humas, kurikulum, kesiswaan, sarpras, kepala, superadmin/admin, tendik/bendahara).

### Task 3: Panel Menu (partial + Alpine)

**Files:**
- Create: `resources/views/dashboard/menu-hp.blade.php`
- Modify: `resources/views/dashboard.blade.php` (include setelah `partials.dash-greeting` di 3 cabang)
- Test: `tests/Feature/MenuHpTest.php`

**Interfaces:**
- Consumes: `navRegistry`, `dockFavoriteRoutes`, `mobileOpen` (appShell); `MenuHp`; route Task 1.
- Produces: `window.menuHp()` komponen; root `[data-menu-hp]` dengan `data-mode`, `data-save-url`, `data-icon-base`, `data-bawaan` (JSON), `data-kecuali` (JSON).

Perilaku: `items` = registry tanpa pengecualian. `< 2` item → panel `x-show` false. Mode `favorit`: favorit (urut, maks 7) → bawaan → sisa registry, 7 + "Lainnya" (buka ☰: `mobileOpen = true`). Mode `semua`: semua item. Mode `folder`: kelompok per `group` (urut kemunculan), grup 1 item & item tanpa grup = ikon biasa; ketuk folder → overlay (klik luar/Escape menutup). Gambar `<use :href="sheet + icon">`, `sheet` dari `document.body.dataset.uiTheme` + `@sims-theme-changed.window`. Lembar "Atur" dari bawah: 3 tombol, simpan PATCH; gagal → kembalikan pilihan lama + pesan.

- [ ] Tes: dashboard siswa/guru/admin memuat `data-menu-hp` + `data-mode` sesuai tersimpan (default `favorit`); siswa saat Mode Ujian aktif tidak memuat `data-menu-hp`; `DashboardQueryBudgetTest` tetap lulus.
- [ ] Implementasi partial + CSS (panel putih/gelap, grid 4 kolom, gambar 46 px, judul 10 px 2 baris, warna garis per tema mengikuti `--menu-ink` ☰).

### Task 4: Penyesuaian dashboard HP

**Files:**
- Modify: `resources/views/partials/dash-greeting.blade.php` (`object-position:68% center` → `center` di container ≤459px)
- Modify: `resources/views/dashboard.blade.php` (`'quicklinks' => 'col-span-12 hidden lg:block'`)

- [ ] Tes: dashboard admin memuat `hidden lg:block` pada blok quicklinks.

### Task 5: Verifikasi browser
- [ ] Lebar 360 & 320 px: 3 mode, folder overlay, Atur tersimpan & tetap setelah reload, 5 tema, mode gelap; laptop tidak berubah; konsol bersih.
