{{-- Jendela memilih tujuan dan JP per pertemuan. Dipakai daftar RPM (membuat) dan halaman RPM (mengatur ulang). Komponen Alpine induknya memakai ...rpmAtur(). --}}
<template x-teleport="body">
<div class="modal-backdrop" x-show="atur" x-cloak @keydown.escape.window="tutupAtur()">
    <form class="modal-box sp-modal sp-form" role="dialog" aria-modal="true" aria-labelledby="rpmAturJudul" novalidate @submit.prevent @keydown.tab="spJagaFokus($event)">
        <template x-if="atur">
        <div class="sp-isian sp-gulir">
            <div>
                <h2 id="rpmAturJudul" class="font-bold text-lg text-slate-800 dark:text-slate-100" x-text="atur.judul"></h2>
                <p class="text-sm text-slate-600 dark:text-slate-300" x-text="atur.sub"></p>
            </div>
            <fieldset>
                <legend class="sp-tanya">Tujuan mana yang masuk RPM ini?</legend>
                <template x-for="t in atur.tp" :key="t.id">
                    <label class="rpm-tp" :class="t.siap ? 'cursor-pointer' : 'opacity-60'">
                        <input type="checkbox" class="rpm-cek" :value="t.id" x-model="atur.pilih" :disabled="! t.siap">
                        <span class="min-w-0 break-words"><span x-text="t.tujuan || 'Tujuan belum ditulis'"></span> <span class="sp-bantu whitespace-nowrap" x-text="t.kode"></span></span>
                        <span class="sp-bantu text-right" x-text="t.jp ? t.jp + ' JP' : 'JP belum diisi'"></span>
                    </label>
                </template>
            </fieldset>
            <div>
                <label class="sp-tanya" for="rpmPer">Satu pertemuan berapa JP?</label>
                <div class="flex items-center gap-3 flex-wrap mt-2">
                    <select id="rpmPer" class="form-select sp-urut" x-model.number="atur.per"><template x-for="n in 8" :key="n"><option :value="n" x-text="n" :selected="n === atur.per"></option></template></select>
                    <strong class="text-sm text-slate-800 dark:text-slate-100" role="status" x-text="ringkasAtur()"></strong>
                </div>
                <ol class="rpm-bagi" x-show="bagi().length">
                    <template x-for="(q, i) in bagi()" :key="i"><li><span x-text="'Pertemuan ' + (i + 1)"></span><span x-text="q.jp + ' JP'"></span><span x-text="q.kode.join(' dan ')"></span></li></template>
                </ol>
            </div>
            @if($ai && $punyaKunciAi)
            <div>
                <label class="sp-tanya" for="rpmCatatan">Pesan untuk AI</label>
                <p class="sp-bantu">Boleh kosong. Jangan menulis nama murid.</p>
                <textarea id="rpmCatatan" rows="2" maxlength="500" class="form-input mt-1.5" x-model="atur.catatan" placeholder="Contoh: banyak kerja kelompok, tanpa proyektor"></textarea>
            </div>
            @elseif($ai)
            <p class="sp-bantu" x-show="atur.baru">Kegiatannya bisa disusun AI bila API key Gemini Anda sudah disimpan di <a class="underline font-semibold" href="{{ route('ai.teacher.index') }}">Asisten Guru</a>.</p>
            @endif
        </div>
        </template>
        <p x-show="atur?.pesan" x-text="atur?.pesan" class="px-[22px] pb-3 text-sm font-semibold text-rose-700 dark:text-rose-300" role="alert"></p>
        <div class="sp-tombol sp-garis">
            <span class="flex-1"></span>
            <button type="button" class="sp-btn" :disabled="atur?.jalan" @click="tutupAtur()">Batal</button>
            @if($ai && $punyaKunciAi)
            <button type="button" class="sp-btn" x-show="atur?.baru" :disabled="atur?.jalan" @click="kirimAtur()">Isi sendiri</button>
            <button type="button" class="btn-primary sp-utama px-5 rounded-xl text-sm font-bold disabled:opacity-60" :disabled="atur?.jalan" @click="kirimAtur(!! atur?.baru)" x-text="atur?.jalan ? 'Menyimpan…' : (atur?.baru ? 'Susun kegiatan dengan AI' : 'Simpan')"></button>
            @else
            <button type="button" class="btn-primary sp-utama px-5 rounded-xl text-sm font-bold disabled:opacity-60" :disabled="atur?.jalan" @click="kirimAtur()" x-text="atur?.jalan ? 'Menyimpan…' : (atur?.baru ? 'Buat RPM' : 'Simpan')"></button>
            @endif
        </div>
    </form>
</div>
</template>

@once
@push('styles')
<style>
.rpm-tp { display:grid; grid-template-columns:20px minmax(0,1fr) auto; gap:12px; align-items:start; padding:10px 0; font-size:.875rem; line-height:1.5; color:#1e293b; border-bottom:1px solid #eef2f6; }
.dark .rpm-tp { color:#e2e8f0; border-color:#334155; }
.rpm-cek { width:18px; height:18px; margin-top:2px; accent-color:var(--cp); }
.rpm-bagi { margin-top:10px; font-size:.8125rem; color:#475569; }
.rpm-bagi li { display:grid; grid-template-columns:96px 44px minmax(0,1fr); gap:10px; padding:3px 0; font-variant-numeric:tabular-nums; }
.dark .rpm-bagi { color:#cbd5e1; }
</style>
@endpush
@push('scripts')
<script>
function rpmAtur(){
    let pemicu = null, awal = '';
    const jepret = a => JSON.stringify([[...a.pilih].sort(), a.per, a.catatan]);
    return {
        atur:null,
        // kirim(isi, denganAi) menyimpan ke server; kesalahannya ditampilkan di jendela ini.
        bukaAtur(a){
            pemicu = document.activeElement;
            this.atur = { pesan:'', jalan:false, catatan:'', ...a, pilih:[...a.pilih] };
            awal = jepret(this.atur);
            setTimeout(() => document.querySelector('.rpm-cek:not(:disabled)')?.focus(), 60);
        },
        tutupAtur(){
            if (! this.atur || this.atur.jalan || document.querySelector('.jconfirm')) return;
            const tutup = () => { this.atur = null; this.$nextTick(() => pemicu?.isConnected && pemicu.focus()); };
            if (jepret(this.atur) === awal) return tutup();
            $.confirm({ title:'Tutup tanpa menyimpan?', content:'Pilihan di jendela ini akan hilang.', type:'red', buttons:{ ya:{ text:'Ya, tutup', btnClass:'btn-red', action:tutup }, batal:{ text:'Lanjut mengisi' } } });
        },
        // Sama dengan RpmSusun::bagi di server; di sini hanya untuk pratinjau.
        bagi(){
            const out = []; let sisa = 0;
            (this.atur?.tp || []).filter(t => this.atur.pilih.includes(t.id)).forEach(t => {
                for (let jp = t.jp, ambil; jp > 0; jp -= ambil, sisa -= ambil) {
                    if (! sisa) { out.push({ jp:0, kode:[] }); sisa = this.atur.per; }
                    ambil = Math.min(jp, sisa);
                    out.at(-1).jp += ambil; out.at(-1).kode.push(t.kode);
                }
            });
            return out;
        },
        ringkasAtur(){ const b = this.bagi(); return b.length ? b.reduce((a, q) => a + q.jp, 0) + ' JP = ' + b.length + ' pertemuan' : 'Belum ada tujuan yang dipilih'; },
        async kirimAtur(denganAi = false){
            const a = this.atur;
            if (! a.pilih.length) { a.pesan = 'Pilih minimal satu tujuan.'; return; }
            a.pesan = ''; a.jalan = true;
            try { await a.kirim({ tp:a.pilih, per:a.per, catatan:a.catatan }, denganAi); }
            catch (e) { a.pesan = e.message; a.jalan = false; }
        },
    };
}
</script>
@endpush
@endonce
