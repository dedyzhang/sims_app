@extends('layouts.app')
@section('title', $ujian->judul)

@php
    $initJawaban = [];
    $waktuJawabServer = []; // soal => ms dijawab di server (anti-konflik #14: buang salinan lokal yg lebih lama)
    foreach ($soalTampil as $s) {
        $j = $jawabanTersimpan->get($s['uuid']);
        if ($j?->dijawab_pada) {
            $waktuJawabServer[$s['uuid']] = $j->dijawab_pada->getTimestampMs();
        }
        $initJawaban[$s['uuid']] = match ($s['tipe']) {
            'mcq', 'true_false' => $j->id_opsi_dipilih ?? null,
            'mcq_complex' => $j->opsi_dipilih_multi ?? [],
            'match' => $j->jawaban_pasangan ?? [],
            'essay' => $j->jawaban_esai ?? '',
            default => null,
        };
    }
@endphp

@section('content')
<div id="ujian-root" class="max-w-2xl mx-auto pb-24"
     x-data="ujianKerjakan({
        attemptUuid: {{ Js::from($attempt->uuid) }},
        soal: {{ Js::from($soalTampil) }},
        jawabanAwal: {{ Js::from($initJawaban) }},
        waktuJawabServer: {{ Js::from((object) $waktuJawabServer) }},
        batasWaktu: {{ Js::from($attempt->batas_waktu_pada?->toIso8601String()) }},
        waktuServer: {{ \App\Http\Controllers\UjianSiswaController::waktuServerMs() }},
        urlJawab: {{ Js::from(route('ujian.siswa.jawab', [$ujian, $attempt])) }},
        urlSinkronBatch: {{ Js::from(route('ujian.siswa.sinkronBatch', [$ujian, $attempt])) }},
        urlStatus: {{ Js::from(route('ujian.siswa.status', [$ujian, $attempt])) }},
        urlKeluar: {{ Js::from(route('ujian.siswa.keluar', [$ujian, $attempt])) }},
        urlSubmit: {{ Js::from(route('ujian.siswa.submit', [$ujian, $attempt])) }},
        urlHasil: {{ Js::from(route('ujian.siswa.hasil', [$ujian, $attempt])) }},
        urlTerkunci: {{ Js::from(route('ujian.siswa.gate', $ujian)) }},
        perangkatToken: {{ Js::from($perangkatToken) }},
        versiJawaban: {{ (int) $versiJawaban }},
        satuArah: {{ Js::from((bool) ($satuArah ?? false)) }},
        nomorSoal: {{ (int) ($nomorSoal ?? 1) }},
        totalSoal: {{ (int) ($totalSoal ?? count($soalTampil)) }},
        urlLanjut: {{ Js::from(route('ujian.siswa.lanjut', [$ujian, $attempt])) }},
        klienTerkunci: {{ Js::from((bool) ($klienTerkunci ?? false)) }},
        urlShell: {{ Js::from(route('ujian.siswa.shell', [$ujian, $attempt])) }},
        urlSeb: {{ Js::from(route('ujian.siswa.seb', [$ujian, $attempt])) }},
     })"
     {{-- Sengaja TANPA x-init="init()": Alpine sudah memanggil init() otomatis. Dulu keduanya ada →
          init() jalan 2x → hitung mundur & listener (kirim jawaban saat pindah tab/tutup) dobel. --}}
     @copy.prevent @cut.prevent @paste.prevent @contextmenu.prevent
>
    {{-- Overlay: wajib layar penuh sebelum mulai (gesture langsung dari klik). Disembunyikan
         juga saat sudah terkunci ATAU sedang mengumpulkan ÃƒÆ’Ã‚Â¢ÃƒÂ¢Ã¢â‚¬Å¡Ã‚Â¬ÃƒÂ¢Ã¢â€šÂ¬Ã‚Â kalau tidak, overlay ini & overlay
         "Ujian Terkunci"/"Mengumpulkan" di bawah bisa tampil bersamaan bertumpuk (semuanya
         fixed inset-0, teks jadi bertabrakan) ÃƒÆ’Ã‚Â¢ÃƒÂ¢Ã¢â‚¬Å¡Ã‚Â¬ÃƒÂ¢Ã¢â€šÂ¬Ã‚Â exitFullscreen() saat submit bikin fsActive
         balik false persis di titik ini. --}}
    <div x-show="!fsActive && !terkunci && !mengumpulkan" x-cloak class="fixed inset-0 z-[9999] bg-slate-900/95 flex items-center justify-center p-6 text-center">
        <div class="max-w-sm space-y-4">
            <i data-lucide="maximize" class="w-14 h-14 text-primary mx-auto"></i>
            <h2 class="text-white text-lg font-bold m-0">Mode Ujian - Layar Penuh</h2>
            <p class="text-slate-300 text-sm m-0 leading-relaxed">Ketuk tombol di bawah untuk masuk layar penuh dan memulai pengerjaan. Waktu sudah berjalan.</p>
            <button type="button" @click="masukLayarPenuh()" class="btn-primary px-6 py-3 rounded-xl text-sm font-bold inline-flex items-center gap-2">
                <i data-lucide="maximize" class="w-4 h-4"></i> Masuk Layar Penuh
            </button>
            {{-- Temuan uji 10 (keputusan FL final): tanpa layar penuh TIDAK bisa memulai ujian di
                 kebijakan apa pun. Jalan pintas HANYA utk klien terkunci yg diverifikasi server
                 (Exam Key shell Android / BEK Safe Exam Browser) — cfg.klienTerkunci dari server. --}}
            <button type="button" x-show="bolehTanpaLayarPenuh()" x-cloak @click="lanjutTanpaLayarPenuh()" class="block mx-auto text-xs text-slate-400 hover:text-slate-200 underline">
                Lanjutkan di aplikasi ujian
            </button>
            <p x-show="!fsDidukung && !bolehTanpaLayarPenuh()" x-cloak class="text-amber-300 text-xs m-0 leading-relaxed" x-text="adaShell ? 'Memverifikasi aplikasi ujian...' : ''"></p>
            <p x-show="!fsDidukung && !bolehTanpaLayarPenuh() && !adaShell" x-cloak class="text-amber-300 text-xs m-0 leading-relaxed">
                Perangkat ini tidak bisa masuk layar penuh, jadi ujian tidak bisa dimulai di sini. Gunakan aplikasi ujian SIMS (Android), Safe Exam Browser (iPhone/iPad), atau laptop/komputer dengan layar penuh.
            </p>
        </div>
    </div>

    {{-- Header: countdown + status simpan --}}
    <div class="sticky top-0 z-30 bg-white dark:bg-slate-800 border-b border-slate-100 dark:border-slate-700 px-4 py-3 -mx-4 mb-4 flex items-center justify-between gap-3">
        <div class="min-w-0">
            <p class="text-xs text-slate-400 truncate">{{ $ujian->judul }}</p>
            <p class="text-[11px]" x-show="simpanStatus" x-text="simpanStatus" :class="simpanError ? 'text-rose-500' : 'text-emerald-500'"></p>
            {{-- Jam perangkat beda ≥2 menit dari server: beri tahu (pengawas bisa membetulkan jamnya). Sisa waktu tetap benar. --}}
            <p class="text-[11px] text-amber-600 dark:text-amber-400" x-show="selisihJamMenit >= 2" x-cloak
               x-text="'Jam perangkat tidak sesuai (selisih ' + selisihJamMenit + ' menit) — sisa waktu mengikuti jam server'"></p>
        </div>
        <div class="flex items-center gap-1.5 font-mono font-bold text-sm px-3 py-1.5 rounded-lg flex-shrink-0"
             :class="sisaDetik <= 60 ? 'bg-rose-100 dark:bg-rose-950/40 text-rose-600' : 'bg-slate-100 dark:bg-slate-700 text-slate-700 dark:text-slate-200'">
            <i data-lucide="timer" class="w-4 h-4"></i>
            <span x-text="formatWaktu(sisaDetik)"></span>
        </div>
    </div>

    {{-- Navigator nomor soal (tidak ada di mode satu arah: soal yg dilewati terkunci di server) --}}
    <p x-show="satuArah" x-cloak class="text-xs text-amber-600 dark:text-amber-400 mb-3">
        Navigasi satu arah: setelah menekan "Berikutnya", soal ini tidak bisa dibuka atau diubah lagi.
    </p>
    <div x-show="!satuArah" class="flex flex-wrap gap-1.5 mb-4">
        <template x-for="(s, i) in soal" :key="s.uuid">
            <button type="button" @click="pindah(i)"
                    class="w-8 h-8 rounded-lg text-xs font-bold flex-shrink-0 border"
                    :class="{
                        'bg-primary text-white border-primary': i === idx,
                        'bg-emerald-100 dark:bg-emerald-900 text-emerald-700 dark:text-emerald-300 border-emerald-200 dark:border-emerald-700': i !== idx && sudahDijawab(s),
                        'bg-white dark:bg-slate-800 text-slate-500 border-slate-200 dark:border-slate-600': i !== idx && !sudahDijawab(s),
                    }" x-text="i + 1"></button>
        </template>
    </div>

    {{-- Soal aktif --}}
    <template x-for="(s, i) in soal" :key="'panel-'+s.uuid">
        <div x-show="i === idx" x-cloak class="card p-5 space-y-4">
            <div class="flex items-center justify-between">
                <p class="text-xs text-slate-400">Soal <span x-text="satuArah ? nomor : i+1"></span> dari <span x-text="satuArah ? total : soal.length"></span> - <span x-text="s.poin"></span> poin</p>
            </div>
            <div class="text-sm font-medium text-slate-800 dark:text-slate-100 ujian-rich-body" x-html="s.teks_soal"></div>

            {{-- mcq / true_false --}}
            <div x-show="s.tipe==='mcq' || s.tipe==='true_false'" x-cloak class="space-y-2">
                <template x-for="o in (s.opsi||[])" :key="o.uuid">
                    <label class="flex items-center gap-2.5 p-3 rounded-xl border cursor-pointer"
                           :class="jawaban[s.uuid]===o.uuid ? 'border-primary bg-primary/5' : 'border-slate-200 dark:border-slate-600'">
                        <input type="radio" :name="'opt-'+s.uuid" :checked="jawaban[s.uuid]===o.uuid"
                               @change="jawaban[s.uuid] = o.uuid; tandaiBerubah(s.uuid)" class="text-primary focus:ring-primary flex-shrink-0">
                        <span class="text-sm ujian-rich-body flex-1 break-words min-w-0" x-html="o.teks"></span>
                    </label>
                </template>
            </div>

            {{-- mcq_complex --}}
            <div x-show="s.tipe==='mcq_complex'" x-cloak class="space-y-2">
                <p class="text-xs text-amber-600 dark:text-amber-400">Bisa lebih dari satu jawaban benar.</p>
                <template x-for="o in (s.opsi||[])" :key="o.uuid">
                    <label class="flex items-center gap-2.5 p-3 rounded-xl border cursor-pointer"
                           :class="(jawaban[s.uuid]||[]).includes(o.uuid) ? 'border-primary bg-primary/5' : 'border-slate-200 dark:border-slate-600'">
                        <input type="checkbox" :checked="(jawaban[s.uuid]||[]).includes(o.uuid)"
                               @change="toggleMulti(s.uuid, o.uuid, $event)"
                               class="w-5 h-5 rounded-md border-2 border-slate-300 dark:border-slate-600 text-primary focus:ring-2 focus:ring-primary/30 transition cursor-pointer flex-shrink-0">
                        <span class="text-sm ujian-rich-body break-words min-w-0 flex-1" x-html="o.teks"></span>
                    </label>
                </template>
            </div>

            {{-- match: kiri/kanan bisa berisi rumus (rich HTML dari TinyMCE), jadi TIDAK bisa
                 dirender pakai <select><option> biasa (formula/gambar tak muncul di dalam
                 option). Kanan ditampilkan sbg kartu pilihan yg diklik per baris kiri. Chip
                 kanan full-width bertumpuk di mobile (tap target lebih besar), wrap spt semula
                 di layar lebar (sm+). --}}
            <div x-show="s.tipe==='match'" x-cloak class="space-y-3">
                <template x-for="(kiri, ki) in (s.kiri||[])" :key="'m-'+s.uuid+'-'+ki">
                    <div class="p-3 rounded-xl border border-slate-200 dark:border-slate-600 space-y-2">
                        <div class="text-sm ujian-rich-body break-words bg-slate-50 dark:bg-slate-700/50 rounded-lg p-2.5" x-html="kiri"></div>
                        <div class="flex flex-col gap-2 sm:flex-row sm:flex-wrap">
                            <template x-for="(kanan, kj) in (s.kanan_acak||[])" :key="'m-'+s.uuid+'-'+ki+'-opt-'+kj">
                                <button type="button" @click="setPasangan(s.uuid, kiri, (jawaban[s.uuid]||{})[kiri]===kanan ? '' : kanan)"
                                        :class="(jawaban[s.uuid]||{})[kiri]===kanan ? 'border-primary bg-primary/10' : 'border-slate-200 dark:border-slate-600'"
                                        class="flex items-center gap-2 text-xs px-3 py-2 rounded-lg border ujian-rich-body text-left">
                                    <span class="w-5 h-5 rounded-full bg-slate-100 dark:bg-slate-700 text-slate-500 dark:text-slate-300 flex items-center justify-center text-[10px] font-bold flex-shrink-0" x-text="String.fromCharCode(65 + kj)"></span>
                                    <span class="break-words min-w-0" x-html="kanan"></span>
                                </button>
                            </template>
                        </div>
                    </div>
                </template>
            </div>

            {{-- essay --}}
            <div x-show="s.tipe==='essay'" x-cloak>
                <textarea rows="6" class="form-input" placeholder="Tulis jawaban Anda di sini..."
                          x-model="jawaban[s.uuid]" @input="tandaiBerubah(s.uuid)"></textarea>
            </div>

            <div class="flex items-center justify-between pt-2">
                <button type="button" x-show="!satuArah" @click="pindah(idx-1)" :disabled="idx===0" class="px-4 py-2 rounded-xl text-xs font-semibold border border-slate-200 dark:border-slate-600 disabled:opacity-30">&larr; Sebelumnya</button>
                <span x-show="satuArah"></span>
                <button type="button" x-show="satuArah ? nomor < total : idx < soal.length-1" @click="satuArah ? lanjutSatuArah() : pindah(idx+1)" class="px-4 py-2 rounded-xl text-xs font-semibold border border-slate-200 dark:border-slate-600">Berikutnya &rarr;</button>
                <button type="button" x-show="satuArah ? nomor >= total : idx === soal.length-1" @click="konfirmasiSubmit()" class="px-5 py-2 rounded-xl text-xs font-bold bg-rose-600 text-white hover:bg-rose-700">Kumpulkan Ujian</button>
            </div>
        </div>
    </template>

    {{-- Overlay mengumpulkan (submit normal/otomatis) ÃƒÆ’Ã‚Â¢ÃƒÂ¢Ã¢â‚¬Å¡Ã‚Â¬ÃƒÂ¢Ã¢â€šÂ¬Ã‚Â SENGAJA state TERPISAH dari
         "terkunci" (pelanggaran). Sebelumnya kumpulkan() reuse kunci() yg sama dgn
         pelanggaran fullscreen/tab, jadi siswa yg menekan "Kumpulkan Ujian" secara SAH
         sempat melihat overlay "Ujian Terkunci ÃƒÆ’Ã‚Â¢ÃƒÂ¢Ã¢â‚¬Å¡Ã‚Â¬ÃƒÂ¢Ã¢â€šÂ¬Ã‚Â Anda keluar dari layar penuh..." yg
         menakutkan & salah konteks (makin kentara kalau fetch submit-nya agak lambat). --}}
    <div x-show="mengumpulkan" x-cloak class="fixed inset-0 z-[9999] bg-slate-900/95 flex items-center justify-center p-6 text-center">
        <div class="max-w-sm space-y-4">
            <i data-lucide="loader-circle" class="w-14 h-14 text-primary mx-auto animate-spin"></i>
            <h2 class="text-white text-lg font-bold m-0">Mengumpulkan Ujian...</h2>
            <p class="text-slate-300 text-sm m-0 leading-relaxed" x-text="mengumpulkanOtomatis ? 'Waktu ujian sudah habis - jawaban Anda sedang dikumpulkan otomatis.' : 'Mohon tunggu sebentar, jangan tutup halaman ini.'"></p>
            {{-- Pesan coba-ulang otomatis saat server padat (lihat jadwalkanKumpulUlang()) --}}
            <p x-show="pesanKumpul" x-text="pesanKumpul" class="text-amber-300 text-xs m-0 leading-relaxed"></p>
        </div>
    </div>

    {{-- Overlay loading 1.5 detik tiap perpindahan/menjawab (sesuai request) --}}
    <div x-show="loadingBlock" x-cloak class="fixed inset-0 z-[99999] bg-slate-900/50 flex items-center justify-center p-6 text-center backdrop-blur-sm">
        <div class="bg-white dark:bg-slate-800 p-6 rounded-2xl shadow-xl flex flex-col items-center gap-3">
            <i data-lucide="loader-circle" class="w-10 h-10 text-primary animate-spin"></i>
            <p class="text-slate-600 dark:text-slate-300 text-sm font-semibold m-0">Memproses...</p>
        </div>
    </div>

    {{-- Overlay terkunci (client-side, cadangan sebelum reload) --}}
    {{-- Dialihkan: perangkat ini bukan perangkat aktif (dibuka di HP/laptop lain). --}}
    <div x-show="perangkatLain" x-cloak class="fixed inset-0 z-[9999] bg-slate-900/95 flex items-center justify-center p-6 text-center">
        <div class="max-w-sm space-y-4">
            <i data-lucide="monitor-x" class="w-14 h-14 text-amber-400 mx-auto"></i>
            <h2 class="text-white text-lg font-bold m-0">Ujian Dibuka di Perangkat Lain</h2>
            <p class="text-slate-300 text-sm m-0 leading-relaxed">Ujian ini sedang dikerjakan dari perangkat lain, sehingga halaman ini tidak bisa lagi dipakai untuk menjawab. Jawaban yang sudah tersimpan di server tetap aman. Hubungi pengawas jika ini tidak sesuai.</p>
        </div>
    </div>

    <div x-show="terkunci && !perangkatLain" x-cloak class="fixed inset-0 z-[9999] bg-slate-900/95 flex items-center justify-center p-6 text-center">
        <div class="max-w-sm space-y-4">
            <div class="relative inline-block mx-auto">
                <span class="absolute -inset-2 rounded-full bg-rose-500/30 animate-ping"></span>
                <i data-lucide="lock" class="w-14 h-14 text-rose-400 relative mx-auto"></i>
            </div>
            <h2 class="text-white text-lg font-bold m-0">Ujian Terkunci</h2>
            <p class="text-slate-300 text-sm m-0 leading-relaxed">Anda keluar dari layar penuh atau berpindah tab. Hubungi guru/panitia. Halaman ini lanjut otomatis setelah kunci dibuka.</p>
            <button type="button" @click="window.location.reload()" class="btn-primary px-6 py-3 rounded-xl text-sm font-bold mt-4">
                Muat Ulang Halaman
            </button>
        </div>
    </div>
</div>
@endsection

@push('styles')
<style>
    .ujian-rich-body {
        font-family: 'Plus Jakarta Sans', 'Inter', system-ui, -apple-system, sans-serif !important;
        line-height: 1.6;
        overflow-wrap: break-word;
        word-wrap: break-word;
        tab-size: 2;
        -moz-tab-size: 2;
    }
    .ujian-rich-body * {
        font-family: inherit !important;
    }
    .ujian-rich-body pre { white-space: pre-wrap; word-wrap: break-word; }
    .ujian-rich-body p, .ujian-rich-body span { max-width: 100%; }
    .ujian-rich-body p,
    .ujian-rich-body div,
    .ujian-rich-body span:not(.math-svg) {
        margin-left: 0 !important;
        margin-right: 0 !important;
        padding-left: 0 !important;
        padding-right: 0 !important;
        text-indent: 0 !important;
    }
    .ujian-rich-body p { margin: 0 0 .5em; }
    .ujian-rich-body p:last-child { margin-bottom: 0; }
    .ujian-rich-body ul {
        list-style-type: disc !important;
        margin: 0.5em 0 0.5em 1.5em !important;
        padding-left: 0.5em !important;
    }
    .ujian-rich-body ol {
        list-style-type: decimal !important;
        margin: 0.5em 0 0.5em 1.5em !important;
        padding-left: 0.5em !important;
    }
    .ujian-rich-body ol[type="A"], .ujian-rich-body ol.list-alpha-upper { list-style-type: upper-alpha !important; }
    .ujian-rich-body ol[type="a"], .ujian-rich-body ol.list-alpha-lower { list-style-type: lower-alpha !important; }
    .ujian-rich-body ol[type="I"], .ujian-rich-body ol.list-roman-upper { list-style-type: upper-roman !important; }
    .ujian-rich-body ol[type="i"], .ujian-rich-body ol.list-roman-lower { list-style-type: lower-roman !important; }
    .ujian-rich-body ol[type="1"], .ujian-rich-body ol.list-decimal { list-style-type: decimal !important; }
    .ujian-rich-body ul ul {
        list-style-type: circle !important;
        margin: 0.25em 0 0.25em 1.25em !important;
    }
    .ujian-rich-body ul ul ul {
        list-style-type: square !important;
    }
    .ujian-rich-body ol ol {
        list-style-type: lower-alpha !important;
        margin: 0.25em 0 0.25em 1.25em !important;
    }
    .ujian-rich-body ol ol ol {
        list-style-type: lower-roman !important;
    }
    .ujian-rich-body li {
        display: list-item !important;
        margin-bottom: 0.25em;
    }
    .ujian-rich-body li:last-child {
        margin-bottom: 0;
    }
    .ujian-rich-body li > p {
        margin: 0 0 0.25em;
    }
    .ujian-rich-body li > p:last-child {
        margin-bottom: 0;
    }
    .ujian-rich-body img.math-svg { display: inline-block; vertical-align: middle; }
    .ujian-rich-body img:not(.math-svg) { max-width: 100%; border-radius: 8px; margin: 6px 0; }
    .ujian-rich-body svg { display: inline-block; vertical-align: middle; }
    .ujian-rich-body .lucide,
    .ujian-rich-body svg.lucide {
        display: inline-block;
        vertical-align: -0.15em;
        width: 1.15em;
        height: 1.15em;
    }
    .ujian-rich-body i[data-lucide] {
        display: inline-block;
        vertical-align: middle;
        min-width: 1em;
        min-height: 1em;
    }
    .ujian-rich-body table { border-collapse: collapse; margin: .5em 0; }
    .ujian-rich-body table td, .ujian-rich-body table th { border: 1px solid #cbd5e1; padding: 4px 8px; }
</style>
@endpush

@push('scripts')
<script>
function getSafeStorage() {
    try {
        const testKey = '__sims_storage_test__';
        window.localStorage.setItem(testKey, testKey);
        window.localStorage.removeItem(testKey);
        return window.localStorage;
    } catch (e) {
        console.warn('localStorage tidak tersedia/dibatasi di browser ini. Beralih ke in-memory storage fallback.');
        const mem = {};
        return {
            getItem: (k) => (Object.prototype.hasOwnProperty.call(mem, k) ? mem[k] : null),
            setItem: (k, v) => { mem[k] = String(v); },
            removeItem: (k) => { delete mem[k]; },
            clear: () => { Object.keys(mem).forEach(k => delete mem[k]); }
        };
    }
}

function ujianKerjakan(cfg) {
    return {
        soal: cfg.soal,
        jawaban: cfg.jawabanAwal || {},
        satuArah: !!cfg.satuArah,
        adaShell: !!(window.SimsExamShell || window.SafeExamBrowser?.security),
        nomor: cfg.nomorSoal || 1,
        total: cfg.totalSoal || (cfg.soal || []).length,
        _sedangLanjut: false,
        _laporanKey: 'sims_lapor_' + (cfg.attemptUuid || 'default'),
        _laporanHandle: null,
        _laporanGagal: 0,
        batasWaktu: cfg.batasWaktu ? new Date(cfg.batasWaktu).getTime() : null,
        idx: 0,
        sisaDetik: 0,
        fsActive: false,
        _shellAktif: false,
        terkunci: false,
        _kunciTerkonfirmasi: false,
        _bukaKunciHandle: null,
        perangkatLain: false,
        fsDidukung: !!(document.documentElement.requestFullscreen || document.documentElement.webkitRequestFullscreen),
        mengumpulkan: false,
        mengumpulkanOtomatis: false,
        intentional: false,
        simpanStatus: 'Siap',
        simpanError: false,
        loadingBlock: false,
        _audioCtx: null,
        _storage: null,
        _storageKey: 'sims_jawaban_' + (cfg.attemptUuid || 'default'),
        _dirtyQueue: {},
        _isSyncing: false,
        _timerHandle: null,
        _syncTimer: null,
        _debounceTimer: null,
        // Saat server menjawab "sibuk" (503/429/gangguan jaringan), sinkron berikutnya ditahan
        // sampai waktu ini (ms) — jawaban tetap aman di penyimpanan HP selama menunggu.
        _syncJedaSampai: 0,
        // Jumlah gagal sinkron BERUNTUN → jeda naik bertingkat (5, 10, 20, 40… s/d 120 dtk).
        // Data log 26-11-2026: HP yg terus mencoba rapat-rapat saat diblokir membuat firewall
        // hosting memblokir IP-nya — termasuk IP WiFi sekolah yg dipakai belasan siswa lain.
        _syncGagalBeruntun: 0,
        // Server menolak sinkron secara FINAL (422: sudah dikumpulkan / waktu habis) — berhenti
        // mencoba, mengulang tak akan pernah berhasil.
        _sinkronDitutup: false,
        // Sinkron terakhir ditolak VALIDASI (422 + `errors`) — mengirim ulang data yg sama pasti
        // ditolak lagi, jadi kumpul() tak boleh menunggunya (siswa bisa terjebak tak bisa kumpul).
        _sinkronDitolakValidasi: false,
        // Siswa sudah melihat peringatan "jawaban ditolak server" & memilih tetap mengumpulkan.
        _kumpulTetap: false,
        // Sinkron terakhir menjelang waktu habis sudah dikirim (lihat tickCountdown()).
        _flushAkhirDikirim: false,
        // Sedang pindah ke hasil krn ujian ternyata sudah dikumpulkan (lihat pindahKeHasil()).
        _pindahKeHasil: false,
        _cekStatusJalan: false,
        // Kumpul otomatis (waktu habis) yg gagal: dicoba ulang dgn jeda bertingkat, BUKAN tiap
        // detik spt dulu (dulu: 1 HP sampai 201 kali "kumpul" dlm beberapa menit).
        _kumpulGagalBeruntun: 0,
        pesanKumpul: '',
        // Selisih jam server − jam perangkat (ms) & versi menitnya utk peringatan — lihat setelSelisihJam().
        _selisihJam: 0,
        selisihJamMenit: 0,

        triggerBlock() {
            this.loadingBlock = true;
            setTimeout(() => { this.loadingBlock = false; }, 1500);
        },

        /*
         * Jam perangkat siswa bisa salah (jam komputer lab / HP yg diatur manual). Dulu hitung
         * mundur = batas waktu − jam PERANGKAT, sehingga perangkat yg jamnya 1 jam kecepatan
         * melihat sisa waktu 1 jam lebih sedikit & ujiannya terkumpul otomatis lebih awal
         * (laporan FL 01-12-2026). Sekarang dipakai JAM SERVER: selisih server−perangkat dicatat
         * saat halaman dimuat & dikoreksi lagi tiap sinkron berhasil, lalu dipakai sekarang().
         */
        setelSelisihJam(waktuServerMs, saatKirim) {
            if (!Number.isFinite(waktuServerMs)) return;
            let saatTerima = Date.now();
            if (saatKirim) {
                // Titik tengah perjalanan request ≈ saat server membaca jamnya.
                saatTerima = (saatKirim + saatTerima) / 2;
            } else {
                // Halaman: pakai saat respons mulai diterima (lebih tepat dari saat skrip jalan).
                try {
                    const nav = performance.getEntriesByType && performance.getEntriesByType('navigation')[0];
                    if (nav && nav.responseStart > 0 && performance.timeOrigin) {
                        saatTerima = performance.timeOrigin + nav.responseStart;
                    }
                } catch (e) {}
            }
            this._selisihJam = waktuServerMs - saatTerima;
            this.selisihJamMenit = Math.round(Math.abs(this._selisihJam) / 60000);
        },

        sekarang() {
            // Dibulatkan: _selisihJam pecahan (performance.timeOrigin / titik tengah request) dulu
            // membuat dijawab_ms pecahan → server menolak 422 → jawaban tak pernah tersimpan.
            return Math.round(Date.now() + this._selisihJam);
        },

        // Timer sinkron batch berkala tiap 90–120 dtk (acak agar ratusan siswa tak serentak).
        // Dulu 25–30 dtk: Hostinger membatasi 20 koneksi MySQL BARU per detik per akun, dan
        // tiap sinkron = 1 koneksi baru → 600 siswa saja sudah ±20/dtk (log 30-11-2026).
        // Jawaban tetap aman: tersimpan di perangkat seketika & dikirim lengkap saat Kumpulkan,
        // pindah tab/tutup halaman, dan di 60 dtk terakhir.
        mulaiTimerSinkron() {
            clearInterval(this._syncTimer);
            const syncIntervalMs = 90000 + Math.floor(Math.random() * 30000);
            this._syncTimer = setInterval(() => {
                if (Object.keys(this._dirtyQueue).length > 0) {
                    this.flushPendingAnswers();
                }
            }, syncIntervalMs);
        },
        
        _statusHandle: null,
        // Versi jawaban terakhir yg diketahui klien (dari server). Heartbeat yg lebih besar berarti
        // ada perangkat lain yg menyimpan jawaban -> halaman dimuat ulang utk menarik jawaban server.
        _versiTerakhir: 0,
        _hbHandle: null,
        _blurHandle: null,
        _csrf: document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '',

        renderIcons() {
            if (window.lucide && typeof window.lucide.createIcons === 'function') {
                window.lucide.createIcons();
            } else {
                let attempts = 0;
                const interval = setInterval(() => {
                    attempts++;
                    if (window.lucide && typeof window.lucide.createIcons === 'function') {
                        window.lucide.createIcons();
                        clearInterval(interval);
                    } else if (attempts > 20) {
                        clearInterval(interval);
                    }
                }, 100);
            }
        },

        init() {
            this._storage = getSafeStorage();

            // Server = sumber kebenaran (anti-konflik #14). Dari penyimpanan perangkat HANYA jawaban
            // yg BELUM terkirim (dirty queue) yg dipulihkan — jawaban server tak pernah ditimpa salinan
            // lokal yg basi. Sinkron berikutnya tetap menolak jawaban yg lebih lama dari server.
            this._versiTerakhir = cfg.versiJawaban || 0;
            try {
                const raw = this._storage.getItem(this._storageKey);
                const tertunda = raw ? JSON.parse(raw) : null;
                if (tertunda && typeof tertunda === 'object') {
                    Object.keys(tertunda).forEach((soalUuid) => {
                        const p = tertunda[soalUuid];
                        if (!p || p.id_soal !== soalUuid) return;
                        // Server punya jawaban yg LEBIH BARU (mis. dari perangkat lain) -> salinan lokal
                        // dibuang, jawaban server yg tampil. Tanpa stempel waktu: biarkan server memutuskan.
                        const msServer = (cfg.waktuJawabServer || {})[soalUuid];
                        if (msServer && typeof p.dijawab_ms === 'number' && msServer > p.dijawab_ms) return;
                        this._dirtyQueue[soalUuid] = p;
                        if (p.id_opsi_dipilih !== undefined) this.jawaban[soalUuid] = p.id_opsi_dipilih;
                        if (p.opsi_dipilih_multi !== undefined) this.jawaban[soalUuid] = p.opsi_dipilih_multi;
                        if (p.jawaban_pasangan !== undefined) this.jawaban[soalUuid] = p.jawaban_pasangan;
                        if (p.jawaban_esai !== undefined) this.jawaban[soalUuid] = p.jawaban_esai;
                    });
                }
            } catch (e) {}

            this.setelSelisihJam(cfg.waktuServer, null);

            // Dibuka di shell Android tapi belum memegang Exam Key (ujian kebijakan 'bebas' tak lewat
            // gerbang): handshake lalu muat ulang agar server mengirim cfg.klienTerkunci.
            if (window.SimsExamShell && !cfg.klienTerkunci) {
                const sh = window.SimsExamShell;
                fetch(cfg.urlShell, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': this._csrf },
                    body: JSON.stringify({ device_id: String(sh.deviceId || ''), app_version: Number(sh.appVersion || 0), flavor: String(sh.flavor || ''), integritas: Array.isArray(sh.integritas) ? sh.integritas : [] }),
                }).then((r) => { if (r.ok) window.location.reload(); }).catch(() => {});
            }
            // Dibuka di Safe Exam Browser (iPhone/iPad/laptop) tanpa Exam Key: kirim bukti BEK
            // (SafeExamBrowser.security.browserExamKey); server menerbitkan Exam Key flavor 'seb'.
            const seb = window.SafeExamBrowser?.security;
            if (!window.SimsExamShell && seb && !cfg.klienTerkunci) {
                const kirimSeb = () => fetch(cfg.urlSeb, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': this._csrf },
                    body: JSON.stringify({ bukti_seb: String(seb.browserExamKey || '') }),
                }).then((r) => { if (r.ok) window.location.reload(); }).catch(() => {});
                if (seb.browserExamKey) kirimSeb(); else if (seb.updateKeys) seb.updateKeys(kirimSeb);
            }

            // Laporan pelanggaran yg BELUM dikonfirmasi server (jaringan putus / app ditutup):
            // kunci tampilan seketika & kirim ulang sampai server mengonfirmasi.
            try {
                const tertunda = JSON.parse(this._storage.getItem(this._laporanKey) || 'null');
                if (tertunda && tertunda.tipe) {
                    this.kunci();
                    this.kirimLaporan(tertunda.tipe);
                }
            } catch (e) {}
            // Shell Android (disuntik via WebViewCompat.addDocumentStartJavaScript) mengirim event
            // 'sims-exam-shell' {detail:{tipe}} utk pelanggaran yg hanya diketahui native.
            // Kontrak shell Android: halaman menyediakan window.SimsExamPage HANYA bila server sudah
            // memverifikasi Exam Key (cfg.klienTerkunci). Shell memanggil activate() setelah pin layar
            // aktif; sejak itu detektor web (blur/visibility/fullscreen) diserahkan ke shell native.
            if (window.SimsExamShell && cfg.klienTerkunci) {
                window.SimsExamPage = Object.freeze({
                    attempt: cfg.attemptUuid,
                    activate: () => { this._shellAktif = true; this.intentional = false; this.fsActive = true; },
                    suspend: () => { if (this._shellAktif) this.kunci(); },
                });
            }
            window.addEventListener('sims-exam-shell', (e) => {
                const tipe = e && e.detail && e.detail.tipe;
                if (['keluar_aplikasi', 'layar_terbagi', 'aplikasi_melayang', 'pin_dilepas'].includes(tipe)) this.laporKeluar(tipe);
            });
            window.addEventListener('online', () => {
                if (this._storage.getItem(this._laporanKey)) {
                    try { this.kirimLaporan(JSON.parse(this._storage.getItem(this._laporanKey)).tipe); } catch (e) {}
                }
            });

            this.pasangDeteksiTambahan();
            this.mulaiHeartbeat();
            this.tickCountdown();
            this._timerHandle = setInterval(() => this.tickCountdown(), 1000);
            this.mulaiTimerSinkron();

            const syncFs = () => {
                const on = !!(document.fullscreenElement || document.webkitFullscreenElement);
                this.fsActive = on;
                if (!on && !this.intentional && this.fsDidukung) this.laporKeluar('keluar_fullscreen');
                this.$nextTick(() => this.renderIcons());
            };
            document.addEventListener('fullscreenchange', syncFs);
            document.addEventListener('webkitfullscreenchange', syncFs);
            document.addEventListener('visibilitychange', () => {
                if (document.hidden && !this.intentional && this.fsActive) {
                    this.laporKeluar('ganti_tab');
                }
                // Kirim jawaban tertunda di background saat tab diminimalkan
                if (document.hidden && Object.keys(this._dirtyQueue).length > 0) {
                    this.flushPendingAnswersBeacon();
                }
            });

            window.addEventListener('beforeunload', () => {
                if (Object.keys(this._dirtyQueue).length > 0) {
                    this.flushPendingAnswersBeacon();
                }
            });

            // Halaman soal dipulihkan dari cache Back/Forward browser (bfcache) — mis. siswa menekan
            // Back setelah Selesai (laporan FL 05-12-2026). Tanya status ke server SEKALI: sudah
            // dikumpulkan → pindah ke hasil. Masih dikerjakan → lanjut spt biasa (state & jawaban
            // yg belum terkirim di memori tetap utuh, makanya TIDAK reload).
            // Integrasi 10-12-2026: penanganan bfcache disatukan di listener 'pageshow' bagian
            // pelanggaran (muat ulang → server mengalihkan ke hasil bila sudah dikumpulkan; jawaban
            // yg belum terkirim aman di _dirtyQueue/localStorage). cekStatusSetelahKembali() tetap
            // tersedia sbg cadangan bila reload gagal.

            // Auto-unlock audio saat interaksi pertama siswa agar alarm berbunyi tanpa tertahan browser
            const unlockAudio = () => {
                try {
                    const AudioCtx = window.AudioContext || window.webkitAudioContext;
                    if (AudioCtx && !this._audioCtx) {
                        this._audioCtx = new AudioCtx();
                    }
                    if (this._audioCtx && this._audioCtx.state === 'suspended') {
                        this._audioCtx.resume();
                    }
                } catch (e) {}
            };
            document.addEventListener('click', unlockAudio, { once: true });
            document.addEventListener('touchstart', unlockAudio, { once: true });
            document.addEventListener('keydown', unlockAudio, { once: true });

            this.renderIcons();
            this.$nextTick(() => this.renderIcons());
        },

        masukLayarPenuh() {
            try {
                const AudioCtx = window.AudioContext || window.webkitAudioContext;
                if (AudioCtx && !this._audioCtx) this._audioCtx = new AudioCtx();
                if (this._audioCtx && this._audioCtx.state === 'suspended') this._audioCtx.resume();
            } catch (e) {}
            const el = document.documentElement;
            const req = el.requestFullscreen || el.webkitRequestFullscreen;
            if (req) {
                Promise.resolve(req.call(el)).then(() => { this.fsActive = true; }).catch(() => {});
            } else {
                this.fsActive = true; // browser tanpa Fullscreen API (fallback jujur, bukan proteksi penuh)
            }
        },

        // Sebagian HP siswa gagal/menolak Fullscreen API (requestFullscreen() reject diam2,
        // lihat catch() di atas) ÃƒÆ’Ã‚Â¢ÃƒÂ¢Ã¢â‚¬Å¡Ã‚Â¬ÃƒÂ¢Ã¢â€šÂ¬Ã‚Â tanpa jalan keluar ini siswa tsb terjebak permanen di
        // overlay ini, tak pernah bisa mulai ujian sama sekali. `intentional` dipasang SEBELUM
        // fsActive=true supaya syncFs() (yg jalan lewat event fullscreenchange kalau memang
        // sempat browser sempat masuk fullscreen sebentar lalu gagal) tak salah lapor
        // "keluar_fullscreen" akibat aksi ini sendiri.
        // Hanya klien terkunci yg DIVERIFIKASI SERVER (Exam Key / BEK) — window.SimsExamShell saja
        // tidak cukup krn bisa dipalsukan; shell tanpa key menjalankan handshake dulu (init).
        // terkunci yg diverifikasi server (cfg.klienTerkunci, mis. Safe Exam Browser).
        bolehTanpaLayarPenuh() {
            return !!cfg.klienTerkunci;
        },

        lanjutTanpaLayarPenuh() {
            if (!this.bolehTanpaLayarPenuh()) return;
            this.intentional = true;
            this.fsActive = true;
            this.$nextTick(() => {
                this.intentional = false;
                this.renderIcons();
            });
        },

        formatWaktu(detik) {
            detik = Math.max(0, detik);
            const j = Math.floor(detik / 3600);
            const m = Math.floor((detik % 3600) / 60);
            const s = Math.floor(detik % 60);
            const pad = (n) => String(n).padStart(2, '0');
            return j > 0 ? `${j}:${pad(m)}:${pad(s)}` : `${pad(m)}:${pad(s)}`;
        },

        tickCountdown() {
            if (!this.batasWaktu) return;
            this.sisaDetik = Math.max(0, Math.round((this.batasWaktu - this.sekarang()) / 1000));
            // Kirim jawaban tertunda SEBELUM waktu habis: begitu lewat batas waktu, server menolak
            // sinkron (422 "Waktu ujian sudah habis"), jadi jawaban terakhir harus sudah terkirim.
            if (this.sisaDetik > 0 && this.sisaDetik <= 5 && !this._flushAkhirDikirim && Object.keys(this._dirtyQueue).length > 0) {
                this._flushAkhirDikirim = true;
                this.flushPendingAnswers(true);
            }
            if (this.sisaDetik <= 0 && !this.terkunci && !this.mengumpulkan) {
                this.intentional = true;
                this.mengumpulkan = true;
                // Jeda acak halus 100ms - 2000ms saat auto-submit waktu habis
                // agar ratusan siswa tidak menembak server di detik yang persis sama
                const autoSubmitJitter = Math.floor(Math.random() * 1900) + 100;
                setTimeout(() => {
                    this.kumpulkan(true);
                }, autoSubmitJitter);
            }
        },
        pindah(i) {
            if (i < 0 || i >= this.soal.length) return;
            this.idx = i;
            this.triggerBlock();
            this.$nextTick(() => this.renderIcons());
        },

        /**
         * Mode satu arah (temuan uji 01): kirim jawaban soal aktif + maju di server (atomik).
         * Server mengembalikan soal berikutnya; soal sebelumnya tak pernah ada lagi di halaman.
         */
        async lanjutSatuArah() {
            if (this._sedangLanjut || this.terkunci || this.perangkatLain) return;
            const s = this.soal[this.idx];
            if (!s) return;
            this._sedangLanjut = true;
            this.loadingBlock = true;
            const payload = this.buildPayload(s.uuid);
            let res = null;
            try {
                res = await fetch(cfg.urlLanjut, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': this._csrf, 'X-Perangkat-Token': cfg.perangkatToken },
                    body: JSON.stringify({ dari: this.nomor - 1, jawaban: payload }),
                });
            } catch (e) { res = null; }
            this._sedangLanjut = false;
            this.loadingBlock = false;

            if (res && res.ok) {
                const d = await res.json().catch(() => null);
                if (!d || !d.soal) { window.location.reload(); return; }
                delete this._dirtyQueue[s.uuid];
                this.simpanDirtyLokal();
                if (typeof d.versi === 'number') this._versiTerakhir = d.versi;
                this.soal = [d.soal];
                this.idx = 0;
                this.nomor = d.nomor;
                this.total = d.total;
                this.jawaban[d.soal.uuid] = this.nilaiJawabanServer(d.soal, d.jawaban);
                this.simpanStatus = 'Tersimpan';
                this.simpanError = false;
                this.$nextTick(() => this.renderIcons());
                return;
            }
            if (res && res.status === 409) {
                const d = await res.json().catch(() => ({}));
                if (d.perangkat_lain) { this.dialihkan(); return; }
            }
            if (res && res.status === 403) {
                const d = await res.json().catch(() => ({}));
                if ((d.message || '').toLowerCase().includes('terkunci')) { this.kunci(); return; }
            }
            if (res && res.status === 422) { window.location.reload(); return; }
            $.alert({ title: 'Belum Bisa Lanjut', content: 'Koneksi ke server terganggu. Jawaban soal ini aman di perangkat. Periksa koneksi lalu tekan "Berikutnya" lagi.', type: 'orange' });
        },

        nilaiJawabanServer(soal, j) {
            if (soal.tipe === 'mcq' || soal.tipe === 'true_false') return j ? (j.id_opsi_dipilih ?? null) : null;
            if (soal.tipe === 'mcq_complex') return j ? (j.opsi_dipilih_multi ?? []) : [];
            if (soal.tipe === 'match') return j ? (j.jawaban_pasangan ?? {}) : {};
            if (soal.tipe === 'essay') return j ? (j.jawaban_esai ?? '') : '';
            return null;
        },

        sudahDijawab(s) {
            const j = this.jawaban[s.uuid];
            if (s.tipe === 'mcq_complex') return Array.isArray(j) && j.length > 0;
            if (s.tipe === 'match') return j && Object.keys(j).length > 0;
            return !!j;
        },

        toggleMulti(soalUuid, opsiUuid, event) {
            let arr = [...(this.jawaban[soalUuid] || [])];
            const s = this.soal.find(x => x.uuid === soalUuid);
            const totalOpsi = (s && s.opsi) ? s.opsi.length : 0;

            if (arr.includes(opsiUuid)) {
                arr = arr.filter(x => x !== opsiUuid);
                this.jawaban[soalUuid] = arr;
                this.tandaiBerubah(soalUuid);
            } else {
                // Cegah memilih seluruh opsi yang ada (maksimal N - 1 opsi)
                // Siswa tidak tahu jumlah kunci benar, namun dicegah memborong seluruh pilihan
                if (totalOpsi > 1 && arr.length >= totalOpsi - 1) {
                    if (event && event.target) {
                        event.target.checked = false;
                    }
                    if (window.$ && $.alert) {
                        $.alert({
                            title: 'Batas Pilihan',
                            content: 'Pada pilihan ganda kompleks, Anda tidak boleh memilih seluruh opsi yang ada. Minimal sisakan 1 opsi tidak dipilih.',
                            type: 'orange'
                        });
                    }
                    return;
                }
                arr.push(opsiUuid);
                this.jawaban[soalUuid] = arr;
                this.tandaiBerubah(soalUuid);
            }
        },

        setPasangan(soalUuid, kiri, kanan) {
            let current = { ...(this.jawaban[soalUuid] || {}) };
            if (kanan) current[kiri] = kanan; else delete current[kiri];
            this.jawaban[soalUuid] = current;
            this.tandaiBerubah(soalUuid);
        },

        buildPayload(soalUuid) {
            const s = this.soal.find(x => x.uuid === soalUuid);
            if (!s) return null;
            const payload = { id_soal: soalUuid };
            if (s.tipe === 'mcq' || s.tipe === 'true_false') payload.id_opsi_dipilih = this.jawaban[soalUuid] || null;
            if (s.tipe === 'mcq_complex') payload.opsi_dipilih_multi = this.jawaban[soalUuid] || [];
            if (s.tipe === 'match') payload.jawaban_pasangan = this.jawaban[soalUuid] || {};
            if (s.tipe === 'essay') payload.jawaban_esai = this.jawaban[soalUuid] || '';
            return payload;
        },

        tandaiBerubah(soalUuid) {
            // 1. Masukkan ke dirty queue (dengan waktu jawab lokal, dikoreksi jam server)
            const payload = this.buildPayload(soalUuid);
            if (payload) {
                payload.dijawab_ms = this.sekarang();
                this._dirtyQueue[soalUuid] = payload;
                this.simpanStatus = 'Tersimpan di perangkat';
                this.simpanError = false;
            }
            // 2. Simpan HANYA jawaban yg belum terkirim ke penyimpanan perangkat (0ms)
            this.simpanDirtyLokal();

            // 3. Debounce sync: jika siswa diam selama 60 detik setelah menjawab, sinkronkan ke
            //    server (dulu 15 dtk, sebelumnya 5 dtk). Siswa yg terus menjawab tersinkron lewat
            //    timer berkala 90–120 dtk. Jawaban SUDAH aman di penyimpanan HP sejak langkah 1, dan
            //    tetap dikirim saat kumpul / pindah tab / tutup halaman — jeda panjang ini memangkas
            //    koneksi DB baru per detik (batas hosting 20/dtk) saat ratusan siswa bersamaan.
            //    Di 60 detik terakhir jedanya dipendekkan jadi 2 dtk supaya jawaban terakhir sempat
            //    terkirim sebelum batas waktu (setelah itu server menolak sinkron).
            if (this._debounceTimer) clearTimeout(this._debounceTimer);
            const tundaSinkron = (this.sisaDetik > 0 && this.sisaDetik <= 60) ? 2000 : 60000;
            this._debounceTimer = setTimeout(() => {
                this.flushPendingAnswers();
            }, tundaSinkron);
        },

        /** Antrean lama di perangkat bisa memuat dijawab_ms pecahan (versi sebelum perbaikan) — bulatkan saat kirim. */
        payloadKirim(item) {
            if (item && typeof item.dijawab_ms === 'number') return { ...item, dijawab_ms: Math.round(item.dijawab_ms) };
            return item;
        },

        async flushPendingAnswers(forceWait = false, maksPercobaan = null) {
            if (this.terkunci || this._sinkronDitutup) return;
            const keys = Object.keys(this._dirtyQueue);
            if (keys.length === 0) return;

            // Server baru saja bilang sibuk → jangan ditembak lagi sebelum jedanya lewat
            // (kecuali saat kumpul/forceWait). Timer berkala & debounce akan mencoba lagi nanti.
            if (!forceWait && this._syncJedaSampai && Date.now() < this._syncJedaSampai) return;

            if (this._isSyncing && !forceWait) return;
            this._isSyncing = true;

            const itemsToSend = keys.map(k => this.payloadKirim(this._dirtyQueue[k]));

            // Sinkron biasa cukup 1x percobaan — kalau gagal, TIDAK diulang rapat-rapat (dulu
            // 3x dgn jeda 0,35/0,7 dtk = makin membebani server yg sedang penuh); cukup tunggu
            // jeda acak lalu biarkan timer berkala mencoba lagi. Saat kumpul (forceWait) tetap
            // dicoba s/d 3x krn siswa sedang menunggu hasilnya — kecuali pemanggil membatasi
            // (kumpul otomatis yg sedang DIULANG: 1x per putaran, jedanya sudah bertingkat).
            const maxPercobaan = maksPercobaan ?? (forceWait ? 3 : 1);
            let success = false;
            for (let attempt = 0; attempt < maxPercobaan; attempt++) {
                let res = null;
                const saatKirim = Date.now();
                try {
                    res = await fetch(cfg.urlSinkronBatch, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': this._csrf,
                            'X-Perangkat-Token': cfg.perangkatToken,
                        },
                        body: JSON.stringify({ jawaban: itemsToSend }),
                    });
                } catch (e) {
                    res = null; // gangguan jaringan
                }

                if (res && res.ok) {
                    let ditolak = [];
                    // Koreksi ulang selisih jam perangkat dari jam server (lihat setelSelisihJam()).
                    try {
                        const data = await res.clone().json();
                        if (data && data.waktu_server) this.setelSelisihJam(data.waktu_server, saatKirim);
                        if (data && typeof data.versi === 'number') this._versiTerakhir = data.versi;
                        if (data && Array.isArray(data.ditolak)) ditolak = data.ditolak;
                    } catch (e) {}
                    keys.forEach(k => {
                        if (this._dirtyQueue[k] && this._dirtyQueue[k].id_soal === k) {
                            delete this._dirtyQueue[k];
                        }
                    });
                    // Jawaban basi ditolak server (#14): tampilkan jawaban server, JANGAN kirim ulang.
                    this.terapkanJawabanServer(ditolak);
                    this.simpanDirtyLokal();
                    this.simpanStatus = 'Tersimpan';
                    this.simpanError = false;
                    this._syncJedaSampai = 0;
                    this._syncGagalBeruntun = 0;
                    this._sinkronDitolakValidasi = false;
                    success = true;
                    break;
                }

                // 422 dari abort() server = penolakan FINAL ("Ujian ini sudah dikumpulkan" /
                // "Waktu ujian sudah habis") → berhenti total, mengulang tak akan pernah berhasil.
                // (422 validasi membawa `errors` — itu bukan penolakan final, cukup tak diulang kali ini.)
                if (res && res.status === 409) {
                    const errData = await res.clone().json().catch(() => ({}));
                    if (errData.perangkat_lain) { this.dialihkan(); this._isSyncing = false; return; }
                }

                if (res && res.status === 422) {
                    const errData = await res.clone().json().catch(() => ({}));
                    if (errData.sudah_dikumpulkan) {
                        // Halaman soal lama (dibuka lagi lewat Back) — ujiannya sudah terkumpul.
                        this._isSyncing = false;
                        this.pindahKeHasil(errData.redirect);
                        return;
                    }
                    // Mode satu arah: jawaban utk soal yg sudah dilewati ditolak FINAL → buang dari
                    // antrean (sisanya dikirim lagi di sinkron berikutnya), jangan tutup sinkron.
                    if (Array.isArray(errData.soal_terkunci)) {
                        errData.soal_terkunci.forEach(k => { delete this._dirtyQueue[k]; });
                        this.simpanDirtyLokal();
                        break;
                    }
                    if (!errData.errors) {
                        this._sinkronDitutup = true;
                    } else {
                        this._sinkronDitolakValidasi = true;
                    }
                    break;
                }

                if (res && res.status === 403) {
                    const isJson = res.headers.get('content-type')?.includes('application/json');
                    if (isJson) {
                        try {
                            const errData = await res.clone().json();
                            if (errData && errData.message && errData.message.toLowerCase().includes('terkunci')) {
                                this.kunci();
                                this._isSyncing = false;
                                return;
                            }
                        } catch (err) {}
                    }
                }

                // Gagal (sibuk/diblokir/limit/jaringan): tahan sinkron berikutnya dgn jeda yg NAIK
                // tiap gagal beruntun (5, 10, 20, 40, 80, maks 120 dtk) — minimal sebesar Retry-After
                // dari server — + acak 0–10 dtk supaya ratusan HP tak serempak mencoba lagi.
                this._syncGagalBeruntun++;
                const retryAfter = res ? parseInt(res.headers.get('Retry-After') || '', 10) : NaN;
                const dasar = Math.min(5000 * Math.pow(2, this._syncGagalBeruntun - 1), 120000);
                const jeda = Math.max(dasar, Number.isFinite(retryAfter) && retryAfter > 0 ? retryAfter * 1000 : 0)
                    + Math.floor(Math.random() * 10000);
                this._syncJedaSampai = Date.now() + jeda;

                if (attempt < maxPercobaan - 1) {
                    await new Promise(r => setTimeout(r, Math.min(jeda, 4000)));
                }
            }

            this._isSyncing = false;

            if (!success && this._sinkronDitolakValidasi) {
                // Ditolak VALIDASI server: jawaban TETAP di antrean & penyimpanan perangkat (tidak
                // dibuang), tapi siswa wajib tahu — kumpul() akan meminta konfirmasi.
                this.simpanStatus = 'Sebagian jawaban ditolak server — masih tersimpan di perangkat. Lapor ke pengawas.';
                this.simpanError = true;
            } else if (!success) {
                // Jawaban tetap tersimpan aman di local storage HP!
                this.simpanStatus = 'Tersimpan di perangkat (menunggu sinkron)';
                this.simpanError = false;
            }
        },

        flushPendingAnswersBeacon() {
            try {
                // Jangan menembak saat server sudah menolak final / sedang dalam jeda "sibuk"
                // (tiap ganti aplikasi/layar mati memicu ini — di HP yg sedang diblokir hosting,
                // tembakan tambahan cuma memperpanjang blokirnya).
                if (this._sinkronDitutup || Date.now() < this._syncJedaSampai) return;
                const keys = Object.keys(this._dirtyQueue);
                if (keys.length === 0) return;
                const items = keys.map(k => this.payloadKirim(this._dirtyQueue[k]));
                const payload = JSON.stringify({ jawaban: items, perangkat_token: cfg.perangkatToken });
                
                fetch(cfg.urlSinkronBatch, {
                    method: 'POST',
                    keepalive: true,
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': this._csrf,
                        'X-Perangkat-Token': cfg.perangkatToken
                    },
                    body: payload
                }).catch(() => {});
            } catch (e) {}
        },

        laporKeluar(tipe) {
            if (this.terkunci) return;
            // Di shell Android aktif, pelanggaran dideteksi & dilaporkan native (dgn event_id, antrean
            // offline); detektor web diabaikan agar dialog sistem/overlay shell tak memicu kunci palsu.
            if (this._shellAktif && !['keluar_aplikasi', 'layar_terbagi', 'aplikasi_melayang', 'pin_dilepas'].includes(tipe)) return;
            this.kunci();
            // Simpan dulu di perangkat: bila jaringan putus/halaman mati sebelum server
            // mengonfirmasi, laporan dikirim ulang (juga setelah halaman dibuka lagi).
            try { this._storage.setItem(this._laporanKey, JSON.stringify({ tipe, ms: Date.now() })); } catch (e) {}
            this.kirimLaporan(tipe);
        },

        kirimLaporan(tipe) {
            clearTimeout(this._laporanHandle);
            const payload = JSON.stringify({ tipe, perangkat_token: cfg.perangkatToken });
            const selesai = () => {
                try { this._storage.removeItem(this._laporanKey); } catch (e) {}
                this._laporanGagal = 0;
            };
            const ulangi = () => {
                this._laporanGagal++;
                const jeda = Math.min(5000 * Math.pow(2, this._laporanGagal - 1), 60000) + Math.floor(Math.random() * 3000);
                this._laporanHandle = setTimeout(() => this.kirimLaporan(tipe), jeda);
            };
            try {
                fetch(cfg.urlKeluar, {
                    method: 'POST', keepalive: true,
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': this._csrf, 'X-Perangkat-Token': cfg.perangkatToken },
                    body: payload,
                }).then((res) => {
                    // 200 = tercatat/sudah terkunci; 403/404/409/422 = final (bukan milik/perangkat lain/selesai).
                    if (res.ok || [403, 404, 409, 422].includes(res.status)) selesai(); else ulangi();
                }).catch(ulangi);
            } catch (e) {
                if (navigator.sendBeacon) {
                    navigator.sendBeacon(cfg.urlKeluar + '?_token=' + encodeURIComponent(this._csrf), new Blob([payload], { type: 'application/json' }));
                }
                ulangi();
            }
        },

        kunci() {
            if (this.terkunci) return;
            this.terkunci = true;
            // Temuan uji 02/03: soal tak boleh tetap ada di halaman setelah terkunci/dialihkan.
            this.soal = [];
            this.playAlarmSuara();
            clearInterval(this._timerHandle);
            clearInterval(this._syncTimer);
            if (this._debounceTimer) clearTimeout(this._debounceTimer);
            clearInterval(this._statusHandle);
            clearTimeout(this._hbHandle);
            if (!this.perangkatLain) this.jadwalkanCekBukaKunci();
        },

        // Overlay terkunci lanjut sendiri setelah pengawas membuka kunci (temuan L-1), seperti halaman
        // terkunci: cek status tiap 20-30 dtk (acak) hanya saat halaman terlihat. Muat ulang HANYA bila
        // server pernah mengonfirmasi kunci lalu kini terbuka, dan tak ada laporan pelanggaran tertunda
        // (kunci lokal karena laporan offline tak boleh lolos sebelum server mencatatnya).
        jadwalkanCekBukaKunci() {
            clearTimeout(this._bukaKunciHandle);
            this._bukaKunciHandle = setTimeout(() => this.cekBukaKunci(), 20000 + Math.floor(Math.random() * 10000));
        },

        async cekBukaKunci() {
            if (!this.terkunci || this.perangkatLain || this.mengumpulkan) return;
            let laporanTertunda = false;
            try { laporanTertunda = !!this._storage.getItem(this._laporanKey); } catch (e) {}
            if (document.hidden || laporanTertunda) { this.jadwalkanCekBukaKunci(); return; }
            try {
                const res = await fetch(cfg.urlStatus, {
                    cache: 'no-store',
                    headers: { 'Accept': 'application/json', 'X-Perangkat-Token': cfg.perangkatToken },
                });
                if (res.ok) {
                    const d = await res.json();
                    if (d.perangkat_aktif === false) { this.perangkatLain = true; return; }
                    if (d.status && d.status !== 'in_progress') { window.location.href = cfg.urlHasil; return; }
                    if (d.dikunci) {
                        this._kunciTerkonfirmasi = true;
                    } else if (this._kunciTerkonfirmasi) {
                        window.location.reload();
                        return;
                    }
                }
            } catch (e) {}
            this.jadwalkanCekBukaKunci();
        },

        playAlarmSuara() {
            try {
                const AudioCtx = window.AudioContext || window.webkitAudioContext;
                if (!AudioCtx) return;
                if (!this._audioCtx) {
                    this._audioCtx = new AudioCtx();
                }
                if (this._audioCtx.state === 'suspended') {
                    this._audioCtx.resume();
                }
                const now = this._audioCtx.currentTime;
                // Pola nada alarm buzzer tajam di perangkat siswa
                const freqs = [880, 587.33, 880, 587.33, 880, 587.33];
                let t = now;
                freqs.forEach((freq) => {
                    const osc = this._audioCtx.createOscillator();
                    const gain = this._audioCtx.createGain();
                    osc.type = 'sawtooth';
                    osc.frequency.setValueAtTime(freq, t);

                    gain.gain.setValueAtTime(0.001, t);
                    gain.gain.exponentialRampToValueAtTime(0.6, t + 0.03);
                    gain.gain.exponentialRampToValueAtTime(0.001, t + 0.22);

                    osc.connect(gain);
                    gain.connect(this._audioCtx.destination);

                    osc.start(t);
                    osc.stop(t + 0.24);
                    t += 0.25;
                });
            } catch (e) {
                console.warn('Gagal membunyikan alarm suara ujian:', e);
            }
        },

        konfirmasiSubmit() {
            const self = this;
            $.confirm({
                title: 'Kumpulkan Ujian?',
                content: 'Anda tidak bisa mengubah jawaban setelah ini.',
                type: 'orange',
                buttons: {
                    ya: {
                        text: 'Ya, Kumpulkan', btnClass: 'btn-blue', keys: ['enter'],
                        action: function () { self.intentional = true; self.kumpulkan(false); },
                    },
                    batal: { text: 'Batal' },
                },
            });
        },
        /**
         * Ujian ini ternyata SUDAH dikumpulkan (halaman soal lama dibuka lagi lewat Back): hentikan
         * semua timer & sinkron lalu pindah ke hasil dgn replace (tak menambah riwayat Back).
         * Salinan jawaban di perangkat SENGAJA tak dihapus — dipakai lagi bila guru membuka ulang
         * ujian ini utk siswa tsb.
         */
        pindahKeHasil(url) {
            if (this._pindahKeHasil) return;
            this._pindahKeHasil = true;
            this._sinkronDitutup = true;
            this.intentional = true; // keluar layar penuh di bawah bukan pelanggaran
            clearInterval(this._timerHandle);
            clearInterval(this._syncTimer);
            clearInterval(this._statusHandle);
            if (this._debounceTimer) clearTimeout(this._debounceTimer);
            this.simpanStatus = 'Ujian ini sudah dikumpulkan';
            if (document.fullscreenElement || document.webkitFullscreenElement) {
                try { (document.exitFullscreen || document.webkitExitFullscreen)?.call(document); } catch (e) {}
            }
            window.location.replace(url || cfg.urlHasil);
        },
        /** Dipanggil saat halaman dipulihkan dari bfcache: 1 request ringan ke status. Gagal/offline → lanjut saja (server tetap menolak jawaban utk ujian yg sudah terkumpul). */
        async cekStatusSetelahKembali() {
            // Penjaga: cegah status ditanya berulang bila pageshow terpicu lagi sebelum jawaban datang.
            if (this._cekStatusJalan) return;
            this._cekStatusJalan = true;
            try {
                const res = await fetch(cfg.urlStatus, { headers: { 'Accept': 'application/json' }, cache: 'no-store' });
                if (!res.ok) return;
                const data = await res.json();
                if (data && data.status && data.status !== 'in_progress') this.pindahKeHasil(cfg.urlHasil);
            } catch (e) {
            } finally {
                this._cekStatusJalan = false;
            }
        },
        /** Salinan di perangkat hanya memuat jawaban yg BELUM terkirim; kosong → dihapus. */
        terapkanJawabanServer(daftar) {
            if (!Array.isArray(daftar) || daftar.length === 0) return;
            daftar.forEach((j) => {
                if (!j || !j.id_soal || this._dirtyQueue[j.id_soal]) return; // siswa sudah mengubahnya lagi
                const soal = (this.soal || []).find((x) => x.uuid === j.id_soal);
                if (!soal) return;
                let nilai = null;
                if (soal.tipe === 'mcq' || soal.tipe === 'true_false') nilai = j.id_opsi_dipilih ?? null;
                else if (soal.tipe === 'mcq_complex') nilai = j.opsi_dipilih_multi ?? [];
                else if (soal.tipe === 'match') nilai = j.jawaban_pasangan ?? [];
                else if (soal.tipe === 'essay') nilai = j.jawaban_esai ?? '';
                this.jawaban[j.id_soal] = nilai;
            });
        },

        simpanDirtyLokal() {
            try {
                if (Object.keys(this._dirtyQueue).length === 0) {
                    this._storage.removeItem(this._storageKey);
                } else {
                    this._storage.setItem(this._storageKey, JSON.stringify(this._dirtyQueue));
                }
            } catch (e) {}
        },
        /** Salinan jawaban di perangkat HANYA dihapus bila semuanya sudah masuk server (FL 01-12-2026). */
        hapusSimpananLokalBilaTersinkron() {
            this.simpanDirtyLokal();
        },

        // ── Heartbeat (anti-curang #2/#4/#8/#14): tiap 10–15 dtk, hanya saat tab terlihat & belum
        //    terkunci. Respons dibaca dari cache server (tanpa query DB per heartbeat).
        mulaiHeartbeat() {
            clearTimeout(this._hbHandle);
            const loop = () => {
                this._hbHandle = setTimeout(async () => {
                    if (!document.hidden && !this.terkunci && !this.mengumpulkan && !this.perangkatLain) {
                        await this.heartbeat();
                    }
                    if (!this.terkunci && !this.perangkatLain) loop();
                }, 8000 + Math.floor(Math.random() * 3000));
            };
            loop();
            // Temuan uji 02: cek status SEKETIKA saat halaman kembali terlihat/fokus (bukan menunggu
            // giliran heartbeat) — perangkat lama yg dialihkan/terkunci langsung menutup soal.
            const cekSegera = () => {
                if (document.hidden || this.terkunci || this.mengumpulkan || this.perangkatLain) return;
                const kini = Date.now();
                if (kini - (this._cekTerakhir || 0) < 2000) return;
                this._cekTerakhir = kini;
                this.heartbeat();
            };
            document.addEventListener('visibilitychange', cekSegera);
            window.addEventListener('focus', cekSegera);
            window.addEventListener('pageshow', cekSegera);
        },

        async heartbeat() {
            try {
                const url = cfg.urlStatus + (this._tanpaFs ? '?tf=1' : '');
                const res = await fetch(url, {
                    headers: { 'Accept': 'application/json', 'X-Perangkat-Token': cfg.perangkatToken },
                });
                if (!res.ok) return;
                const d = await res.json();
                if (d.perangkat_aktif === false) { this.dialihkan(); return; }
                if (d.status && d.status !== 'in_progress') { window.location.href = cfg.urlHasil; return; }
                if (d.dikunci) { this.kunci(); return; }
                // Perangkat lain menyimpan jawaban (versi server naik) & tak ada jawaban tertunda di sini
                // -> muat ulang supaya jawaban terbaru dari server yang tampil.
                if (typeof d.versi === 'number' && d.versi > this._versiTerakhir && !this._isSyncing) {
                    if (Object.keys(this._dirtyQueue).length === 0) {
                        window.location.reload();
                    } else {
                        // Ada jawaban tertunda: kirim sekarang. Server menolak yg lebih lama dari
                        // salinannya & mengembalikan jawaban server -> tampilan diselaraskan.
                        this.flushPendingAnswers();
                    }
                }
            } catch (e) {}
        },

        dialihkan() {
            this.mengumpulkan = false;
            this.perangkatLain = true;
            this.kunci();
        },

        // ── Deteksi tambahan (#3/#7/#9/#12): hanya sinyal yg andal; banner chat TIDAK mengunci.
        sedangMengetik() {
            const el = document.activeElement;
            return !!el && (el.tagName === 'TEXTAREA' || el.tagName === 'INPUT' || el.isContentEditable);
        },

        pasangDeteksiTambahan() {
            this._tanpaFs = !this.fsDidukung;
            // Jendela kehilangan fokus (mis. aplikasi lain/split screen) — tunggu 1,5 dtk agar klik
            // elemen di dalam halaman tak terhitung.
            window.addEventListener('blur', () => {
                if (!this.fsActive || this.intentional || this.terkunci || this.mengumpulkan) return;
                clearTimeout(this._blurHandle);
                this._blurHandle = setTimeout(() => {
                    if (!document.hasFocus() && !document.hidden && !this.terkunci && !this.mengumpulkan) {
                        this.laporKeluar('blur_jendela');
                    }
                }, 1500);
            });
            window.addEventListener('focus', () => clearTimeout(this._blurHandle));

            // Viewport menyusut tajam (split screen, notification center iPhone yg menggeser
            // viewport). Perubahan karena keyboard virtual diabaikan (input sedang fokus).
            const vv = window.visualViewport;
            if (vv) {
                let dasar = vv.height;
                vv.addEventListener('resize', () => {
                    if (vv.height > dasar) dasar = vv.height;
                    if (this.sedangMengetik() || this.terkunci || this.mengumpulkan || this.intentional || !this.fsActive) return;
                    if (vv.height < dasar * 0.75) this.laporKeluar('layar_berubah');
                });
                window.addEventListener('orientationchange', () => setTimeout(() => { dasar = vv.height; }, 800));
            }

            window.addEventListener('pagehide', () => {
                if (Object.keys(this._dirtyQueue).length > 0) this.flushPendingAnswersBeacon();
                // Temuan uji 05: iPhone kadang tak memicu visibilitychange saat gestur pindah app.
                if (this.fsActive && !this.intentional && !this.terkunci && !this.mengumpulkan) this.laporKeluar('ganti_tab');
            });
            // Halaman dibekukan (Chrome Android/ChromeOS saat app lain di depan).
            document.addEventListener('freeze', () => {
                if (this.fsActive && !this.intentional && !this.terkunci && !this.mengumpulkan) this.laporKeluar('ganti_tab');
            });
            // Dipulihkan dari back-forward cache → muat ulang agar status & soal diambil dari server.
            window.addEventListener('pageshow', (e) => { if (e.persisted) window.location.reload(); });
        },
        /**
         * Penanganan gagal kumpul. Kumpul OTOMATIS (waktu habis) dulu memicu loop: gagal →
         * timer per-detik dinyalakan lagi → tickCountdown() melihat sisa 0 → kumpul lagi ~1 dtk
         * kemudian, tanpa henti + alert bertumpuk. Data log 26-11-2026: 28 HP mengirim 1.541
         * "kumpul" (1 HP sampai 201x) sampai firewall hosting memblokir IP-nya — termasuk IP WiFi
         * sekolah yg dipakai belasan siswa lain. Kini: coba ulang dgn jeda bertingkat 15→30→60
         * dtk (+acak), pesan di overlay (bukan alert bertumpuk). Server tetap menjadi jaring
         * pengaman: cron ujian:auto-submit memfinalisasi attempt yg lewat waktu tiap menit.
         */
        gagalKumpul(otomatis, judul, isi, tipe) {
            if (otomatis) {
                this._kumpulGagalBeruntun++;
                const jeda = Math.min(15000 * Math.pow(2, this._kumpulGagalBeruntun - 1), 60000) + Math.floor(Math.random() * 10000);
                const sampai = Date.now() + jeda;
                this.mengumpulkan = true;
                this.mengumpulkanOtomatis = true;
                const hitung = () => {
                    const sisa = Math.ceil((sampai - Date.now()) / 1000);
                    if (sisa > 0) {
                        this.pesanKumpul = 'Server sedang padat. Mencoba lagi otomatis dalam ' + sisa + ' detik — jangan tutup aplikasi, jawaban Anda aman.';
                        setTimeout(hitung, 1000);
                        return;
                    }
                    this.pesanKumpul = 'Mencoba mengumpulkan lagi...';
                    this.kumpulkan(true);
                };
                hitung();
                return;
            }

            this.mengumpulkan = false;
            $.alert({ title: judul, content: isi, type: tipe });
            this._timerHandle = setInterval(() => this.tickCountdown(), 1000);
        },

        async kumpulkan(otomatis) {
            // 1. Jawaban tertunda (dirtyQueue) WAJIB masuk server dulu — kumpul TIDAK boleh jalan
            //    selama sinkron gagal (FL 01-12-2026): attempt yg sudah terkumpul menolak sinkron,
            //    jadi jawaban yg belum terkirim akan hilang. Pengecualian: server sudah menolak
            //    sinkron secara FINAL (_sinkronDitutup: waktu habis / sudah dikumpulkan) — mengulang
            //    tak mungkin berhasil, jadi kumpul tetap dilanjutkan (server juga punya cron
            //    ujian:auto-submit). Jawaban di perangkat TIDAK dihapus selama belum tersinkron.
            if (Object.keys(this._dirtyQueue).length > 0 && !this._sinkronDitutup) {
                this.simpanStatus = 'Menyinkronkan jawaban akhir...';
                this._sinkronDitolakValidasi = false;
                // Kumpul otomatis yg sedang DIULANG (server sempat sibuk): cukup 1 sinkron per putaran
                // (jeda 15→30→60 dtk dari gagalKumpul) — sama banyaknya dgn 1 "kumpul" per putaran dulu.
                await this.flushPendingAnswers(true, (otomatis && this._kumpulGagalBeruntun > 0) ? 1 : null);
                if (Object.keys(this._dirtyQueue).length > 0 && !this._sinkronDitutup && !this._sinkronDitolakValidasi && !this.terkunci) {
                    // Timer hitung mundur dimatikan dulu — gagalKumpul() menyalakannya lagi (utk
                    // kumpul manual), jadi tanpa ini akan ada 2 timer berjalan.
                    clearInterval(this._timerHandle);
                    this.simpanStatus = 'Jawaban belum terkirim — ujian belum dikumpulkan';
                    this.simpanError = true;
                    if (!otomatis) this.intentional = false;
                    this.gagalKumpul(otomatis, 'Jawaban Belum Terkirim',
                        'Sebagian jawaban Anda belum berhasil dikirim ke server (koneksi terganggu atau server sedang sibuk), jadi ujian BELUM dikumpulkan. Jawaban tetap aman di perangkat ini. Periksa koneksi, tunggu sebentar, lalu tekan Kumpulkan Ujian sekali lagi.',
                        'orange');
                    return;
                }
                // Server menolak VALIDASI (mengulang tak akan berhasil): kumpul manual tidak boleh
                // lolos diam-diam — siswa harus sadar ada jawaban yg TIDAK akan dinilai. Kumpul
                // otomatis (waktu habis) tetap jalan: menahannya tak menyelamatkan jawaban.
                const belumTerkirim = Object.keys(this._dirtyQueue).length;
                if (!otomatis && belumTerkirim > 0 && this._sinkronDitolakValidasi && !this._sinkronDitutup && !this.terkunci && !this._kumpulTetap) {
                    this.intentional = false;
                    const self = this;
                    $.confirm({
                        title: 'Ada Jawaban Belum Terkirim',
                        content: belumTerkirim + ' jawaban ditolak server dan BELUM tersimpan, jadi tidak akan dinilai bila ujian dikumpulkan sekarang. Panggil pengawas sebelum melanjutkan. Jawaban tetap tersimpan di perangkat ini.',
                        type: 'red',
                        buttons: {
                            batal: { text: 'Jangan Kumpulkan', btnClass: 'btn-blue', keys: ['esc'] },
                            tetap: {
                                text: 'Tetap Kumpulkan',
                                action: function () { self._kumpulTetap = true; self.intentional = true; self.kumpulkan(false); },
                            },
                        },
                    });
                    return;
                }
            }

            // SENGAJA tak pakai kunci() di sini ÃƒÆ’Ã‚Â¢ÃƒÂ¢Ã¢â‚¬Å¡Ã‚Â¬ÃƒÂ¢Ã¢â€šÂ¬Ã‚Â kunci() menyalakan `terkunci` yg
            // menampilkan overlay "Ujian Terkunci ÃƒÆ’Ã‚Â¢ÃƒÂ¢Ã¢â‚¬Å¡Ã‚Â¬ÃƒÂ¢Ã¢â€šÂ¬Ã‚Â Anda keluar dari layar penuh/berpindah
            // tab", pesan yg salah konteks (& menakutkan) utk submit yg SAH. `mengumpulkan`
            // adalah state terpisah dgn overlay netral sendiri (lihat kerjakan.blade.php).
            this.mengumpulkan = true;
            this.mengumpulkanOtomatis = !!otomatis;
            clearInterval(this._timerHandle);
            clearInterval(this._syncTimer);
            if (this._debounceTimer) clearTimeout(this._debounceTimer);
            clearInterval(this._statusHandle);

            let res = null;
            let isWafBlock = false;
            let serverSibuk = false;

            // 3x Silent Retry otomatis jika server sedang padat saat submit. "Padat" termasuk
            // 408 (LiteSpeed memutus krn antrean terlalu lama), 429, 5xx & 508 (batas resource
            // hosting) — bukan cuma 503. Aman diulang: server memperlakukan "Kumpulkan" yg
            // diulang utk attempt yg sudah terkumpul sbg SUKSES (lihat UjianSiswaController::submit).
            // Kumpul otomatis yg sedang DIULANG cukup 1 percobaan per putaran — jedanya sudah
            // diatur bertingkat oleh gagalKumpul().
            const maksPercobaan = (otomatis && this._kumpulGagalBeruntun > 0) ? 1 : 3;
            let saatKirimKumpul = Date.now();
            for (let submitAttempt = 0; submitAttempt < maksPercobaan; submitAttempt++) {
                try {
                    saatKirimKumpul = Date.now();
                    res = await fetch(cfg.urlSubmit, {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': this._csrf, 'X-Perangkat-Token': cfg.perangkatToken },
                        // otomatis=true → server menolak (409) bila menurut JAM SERVER waktunya belum habis.
                        body: JSON.stringify({ otomatis: !!otomatis, perangkat_token: cfg.perangkatToken }),
                    });

                    isWafBlock = res.status === 403 && !res.headers.get('content-type')?.includes('application/json');
                    serverSibuk = isWafBlock || [408, 429, 500, 502, 503, 504, 508].includes(res.status);

                    if (serverSibuk && submitAttempt < maksPercobaan - 1) {
                        const retryAfter = parseInt(res.headers.get('Retry-After') || '', 10);
                        const jeda = Number.isFinite(retryAfter) && retryAfter > 0 ? retryAfter * 1000 : (submitAttempt + 1) * 2000;
                        this.simpanStatus = 'Server padat, mencoba mengumpulkan lagi...';
                        await new Promise(r => setTimeout(r, jeda + Math.floor(Math.random() * 1500)));
                        continue;
                    }

                    break;
                } catch (e) {
                    if (submitAttempt < maksPercobaan - 1) {
                        await new Promise(r => setTimeout(r, (submitAttempt + 1) * 2000 + Math.floor(Math.random() * 1500)));
                        continue;
                    }
                    break;
                }
            }

            try {
                if (!res) {
                    throw new Error('Gagal menghubungi server.');
                }

                // 409 belum_habis: hitung mundur di perangkat ini terlalu cepat (jam perangkat salah).
                // Server TIDAK mengumpulkan — samakan jam dgn server, tutup overlay, lanjutkan ujian.
                if (res.status === 409) {
                    let data = null;
                    try { data = await res.json(); } catch (e) {}
                    if (data && data.perangkat_lain) { this.dialihkan(); return; }
                    if (data && data.belum_habis) {
                        this.setelSelisihJam(data.waktu_server, saatKirimKumpul);
                        if (data.batas_waktu_pada) this.batasWaktu = new Date(data.batas_waktu_pada).getTime();
                        this.mengumpulkan = false;
                        this.mengumpulkanOtomatis = false;
                        this.intentional = false;
                        this._kumpulGagalBeruntun = 0;
                        this._flushAkhirDikirim = false;
                        this.pesanKumpul = '';
                        this.simpanStatus = 'Waktu disesuaikan dengan jam server';
                        this.tickCountdown();
                        this._timerHandle = setInterval(() => this.tickCountdown(), 1000);
                        this.mulaiTimerSinkron();
                        return;
                    }
                }

                // Server padat (408/429/5xx/508) ATAU 403 HTML (diblokir WAF/ModSecurity hosting)
                if (serverSibuk) {
                    this.gagalKumpul(otomatis, 'Server Sedang Sibuk',
                        'Koneksi ke server sedang padat. Seluruh jawaban Anda tetap aman di perangkat. Tunggu sebentar, lalu klik tombol Kumpulkan Ujian sekali lagi.',
                        'orange');
                    return;
                }

                if (document.fullscreenElement || document.webkitFullscreenElement) {
                    try { (document.exitFullscreen || document.webkitExitFullscreen)?.call(document); } catch (e) {}
                }
                
                if (res.redirected) { 
                    this.hapusSimpananLokalBilaTersinkron();
                    // replace (bukan href): halaman soal dibuang dari riwayat → tombol Back tak
                    // bisa kembali ke soal setelah Selesai (laporan FL 05-12-2026).
                    window.location.replace(res.url);
                    return; 
                }
                
                if (res.ok) {
                    this.hapusSimpananLokalBilaTersinkron();
                    try {
                        const data = await res.json();
                        if (data && data.redirect) {
                            window.location.replace(data.redirect);
                            return;
                        }
                    } catch (err) {}
                    window.location.replace(cfg.urlTerkunci);
                    return;
                }
                
                this.gagalKumpul(otomatis, 'Pengumpulan Tertunda',
                    'Koneksi ke server sempat terganggu. Jawaban Anda aman tersimpan. Silakan klik tombol Kumpulkan Ujian sekali lagi.',
                    'orange');
            } catch (e) {
                this.gagalKumpul(otomatis, 'Koneksi Terputus',
                    'Gagal menghubungi server. Periksa koneksi internet Anda lalu klik tombol Kumpulkan Ujian sekali lagi.',
                    'red');
            }
        },
    };
}
</script>
@endpush









