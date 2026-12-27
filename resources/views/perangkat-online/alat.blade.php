{{-- Alat JavaScript bersama halaman Perangkat Ajar dan RPM. --}}
@once
@push('styles')
<style>
.sp-tunggu { width:min(420px, calc(100vw - 32px)); margin:auto; padding:28px 24px 22px; border:0; border-radius:20px; text-align:center; background:#fff; color:#1e293b; box-shadow:0 24px 60px -16px rgba(0,0,0,.45); }
.sp-tunggu::backdrop { background:rgba(15,23,42,.6); }
.sp-tunggu:focus { outline:none; }
.sp-tunggu .sp-putar { width:52px; height:52px; margin:0 auto 16px; border-radius:50%; border:5px solid color-mix(in srgb, var(--cp) 20%, #fff); border-top-color:var(--cp); animation:spPutar 1s linear infinite; }
.sp-tunggu h2 { font-size:1.125rem; font-weight:700; line-height:1.4; }
.sp-tunggu .sp-larang { margin:12px 0; padding:10px 14px; border-radius:12px; font-size:.9375rem; font-weight:600; background:#fef3c7; color:#78350f; }
.sp-tunggu .sp-kecil { font-size:.875rem; color:#475569; font-variant-numeric:tabular-nums; }
.sp-tunggu progress { display:block; width:100%; height:8px; margin:14px 0 6px; border:0; border-radius:4px; overflow:hidden; appearance:none; background:#e2e8f0; }
.sp-tunggu progress::-webkit-progress-bar { background:#e2e8f0; }
.sp-tunggu progress::-webkit-progress-value { background:var(--cp); transition:width .3s; }
.sp-tunggu progress::-moz-progress-bar { background:var(--cp); }
.dark .sp-tunggu { background:#1e293b; color:#f1f5f9; }
.dark .sp-tunggu .sp-putar { border-color:#475569; border-top-color:color-mix(in srgb, var(--cp) 55%, #fff); }
.dark .sp-tunggu .sp-larang { background:#78350f; color:#fef3c7; }
.dark .sp-tunggu .sp-kecil { color:#cbd5e1; }
.sp-tunggu .sp-tombol { display:flex; justify-content:center; flex-wrap:wrap; gap:8px; margin-top:16px; }
.sp-tunggu .sp-tombol button { min-height:44px; padding:0 18px; border-radius:12px; font-size:.9375rem; font-weight:600; border:1px solid #cbd5e1; background:#fff; color:#334155; }
.sp-tunggu .sp-tombol button[data-ulang] { border-color:var(--cp); background:var(--cp); color:#fff; }
.sp-tunggu .sp-tombol button:focus-visible { outline:3px solid color-mix(in srgb, var(--cp) 45%, transparent); outline-offset:2px; }
.sp-tunggu [hidden] { display:none; }
.dark .sp-tunggu .sp-tombol button:not([data-ulang]) { background:#334155; border-color:#475569; color:#f1f5f9; }
@keyframes spPutar { to { transform:rotate(360deg); } }
@media (prefers-reduced-motion:reduce) { .sp-tunggu .sp-putar { animation-duration:4s; } }
</style>
@endpush
@push('scripts')
<script>
/* Kirim JSON atau berkas (FormData); pesan gagal selalu kalimat yang bisa ditindaklanjuti guru. */
async function spKirim(url, method, data){
    let r;
    try {
        r = await fetch(url, { method, headers:{ ...(data instanceof FormData ? {} : { 'Content-Type':'application/json' }), 'Accept':'application/json', 'X-CSRF-TOKEN':document.querySelector('meta[name="csrf-token"]').content }, ...(method === 'GET' ? {} : { body:data instanceof FormData ? data : JSON.stringify(data) }) });
    } catch (e) { throw Object.assign(new Error('Periksa koneksi internet Anda.'), { ulang:true }); }
    const j = await r.json().catch(() => ({}));
    if (r.ok) return j;
    const pesan = r.status === 419 || r.status === 401 ? 'Sesi Anda habis. Muat ulang halaman, lalu masuk lagi.'
        : r.status === 413 ? 'Ukuran berkas terlalu besar untuk server.'
        : j.errors ? Object.values(j.errors)[0][0]
        : r.status === 429 && !('ok' in j) ? 'Terlalu banyak permintaan. Tunggu 1 menit, lalu coba lagi.'
        : r.status >= 500 && !('ok' in j) ? 'Server sedang bermasalah. Coba lagi sebentar.' : (j.message || 'Terjadi kesalahan.');
    throw Object.assign(new Error(pesan), { status:r.status, ulang:r.status >= 500 || r.status === 429, muatUlang:[401,409,419,423].includes(r.status), data:j });
}
/* Jendela tunggu selama AI bekerja. Menutup seluruh halaman dan menahan muat ulang sampai tutup() dipanggil. */
function spTungguAi(judul, total = 0, satuan = ''){
    const pemicu = document.activeElement, d = document.createElement('dialog');
    let selesai = false, mulai = Date.now(), pilih = null;
    d.className = 'sp-tunggu'; d.tabIndex = -1; d.setAttribute('aria-labelledby', 'spTungguJudul'); d.setAttribute('aria-describedby', 'spTungguLarang');
    d.innerHTML = '<div class="sp-putar" aria-hidden="true"></div><h2 id="spTungguJudul"></h2>'
        + '<p class="sp-larang" id="spTungguLarang">Jangan muat ulang atau tutup halaman ini sampai selesai.</p>'
        + (total ? '<progress aria-labelledby="spTungguMaju" value="0"></progress><p class="sp-kecil" id="spTungguMaju" role="status"></p>' : '')
        + '<p class="sp-kecil" data-waktu><span></span> <span data-lama></span></p>'
        + '<div class="sp-tombol" hidden><button type="button" data-ulang>Coba lagi</button><button type="button" data-tutup>Tutup</button></div>';
    const h = d.querySelector('h2'), larang = d.querySelector('.sp-larang'), teksLarang = larang.textContent, ulang = d.querySelector('[data-ulang]'), tutup = d.querySelector('[data-tutup]');
    larang.setAttribute('role', 'status');
    h.textContent = judul;
    d.querySelector('[data-waktu] span').textContent = (total ? 'Tiap tahap biasanya' : 'Biasanya') + ' selesai dalam 1 menit. Bila AI lambat, model cadangan dicoba otomatis.';
    const maju = jadi => {
        if (! total) return;
        Object.assign(d.querySelector('progress'), { max:total, value:jadi });
        d.querySelector('#spTungguMaju').textContent = jadi + ' dari ' + total + ' ' + satuan + ' selesai';
    };
    const detik = () => { const n = Math.floor((Date.now() - mulai) / 1000); d.querySelector('[data-lama]').textContent = 'Sudah ' + (n < 60 ? n + ' detik.' : Math.floor(n / 60) + ' menit ' + n % 60 + ' detik.'); };
    const tahan = e => { e.preventDefault(); e.returnValue = ''; };
    d.addEventListener('keydown', e => { e.stopPropagation(); if (e.key === 'Escape') { e.preventDefault(); pilih?.(false); } });
    d.addEventListener('cancel', e => e.preventDefault());
    d.addEventListener('close', () => { if (! selesai) d.showModal(); }); // tombol kembali HP bisa memaksa jendela tertutup
    ulang.onclick = () => pilih?.(true);
    tutup.onclick = () => pilih?.(false);
    /* Dua keadaan: AI bekerja, atau berhenti dengan tombol Coba lagi dan Tutup. */
    const keadaan = (kerja, pesan = teksLarang, atas = judul) => {
        const fokus = d.contains(document.activeElement);
        h.textContent = atas;
        larang.textContent = pesan;
        d.querySelector('.sp-putar').hidden = d.querySelector('[data-waktu]').hidden = ! kerja;
        d.querySelector('.sp-tombol').hidden = kerja;
        window[kerja ? 'addEventListener' : 'removeEventListener']('beforeunload', tahan);
        if (fokus) (kerja ? d : ulang).focus();
    };
    keadaan(true); maju(0); detik();
    const jam = setInterval(detik, 1000);
    document.body.appendChild(d); d.showModal(); d.focus();
    return { maju,
        /* true bila guru menekan Coba lagi, false bila Tutup. */
        henti(judulHenti, pesan){
            keadaan(false, pesan, judulHenti);
            return new Promise(r => { pilih = v => { pilih = null; if (v) { mulai = Date.now(); detik(); keadaan(true); } r(v); }; });
        },
        tutup(){
        if (selesai) return;
        selesai = true; clearInterval(jam); window.removeEventListener('beforeunload', tahan);
        d.close(); d.remove();
        // Tombol pemicunya baru aktif lagi setelah Alpine memperbarui halaman.
        setTimeout(() => { if (pemicu?.isConnected && document.activeElement === document.body) pemicu.focus(); }, 60);
    } };
}
/* Kirim permintaan AI lewat jendela tunggu. Bila AI penuh atau gagal, tidak pernah mengulang sendiri: guru yang menekan Coba lagi. */
async function spAi(url, data, tunggu){
    for (;;) {
        try { return await spKirim(url, 'POST', data); }
        catch (e) {
            // Tanpa jawaban jelas dari server, hasilnya mungkin sudah tersimpan: jangan tawarkan mengulang.
            if (! e.ulang || ! e.data || ! ('ok' in e.data)) throw e;
            const penuh = !! e.data.penuh;
            if (! await tunggu.henti(penuh ? 'AI sedang sibuk' : 'AI belum berhasil', e.message)) throw Object.assign(e, { dibaca:true });
        }
    }
}
/* Pesan singkat yang baru tampil setelah halaman berikutnya terbuka. Hanya untuk teks tetap, bukan isian guru. */
function spPesanNanti(pesan, jenis = 'success'){ try { sessionStorage.setItem('sp-pesan', JSON.stringify([pesan, jenis])); } catch (e) {} }
document.addEventListener('DOMContentLoaded', () => {
    try {
        const p = JSON.parse(sessionStorage.getItem('sp-pesan'));
        sessionStorage.removeItem('sp-pesan');
        if (p) showToast(...p);
    } catch (e) {}
});
function spJagaFokus(e){
    const el = [...e.currentTarget.querySelectorAll('button, input:not([type=hidden]), textarea, select, a[href]')].filter(x => !x.disabled && x.offsetParent);
    if (document.activeElement === (e.shiftKey ? el[0] : el[el.length - 1])) { e.preventDefault(); (e.shiftKey ? el[el.length - 1] : el[0]).focus(); }
}
</script>
@endpush
@endonce
