{{-- Gaya daftar + jendela isian, dipakai Materi dan tujuan serta Soal dan kisi-kisi. --}}
@once
@push('styles')
<style>
.sp-jp { width:72px; text-align:center; padding-left:.4rem; padding-right:.4rem; }
.sp-jatah { display:flex; height:10px; margin:10px 0; border-radius:5px; overflow:hidden; background:#e2e8f0; }
.dark .sp-jatah { background:#475569; }
.sp-jatah i, .sp-ket b { background:var(--cp); }
.sp-jatah .sp-j2, .sp-ket .sp-j2 { background:var(--ca); }
.sp-ket { display:inline-flex; align-items:center; gap:6px; min-height:32px; }
.sp-ket b { width:10px; height:10px; border-radius:3px; }
.sp-ket .sp-j3 { background:#cbd5e1; }
.dark .sp-ket .sp-j3 { background:#475569; }
.sp-tautan { font-size:.8125rem; font-weight:600; color:color-mix(in srgb, var(--cp) 80%, #000); text-decoration:underline; text-underline-offset:3px; }
button.sp-tautan { min-height:32px; padding:0 4px; }
.dark .sp-tautan { color:color-mix(in srgb, var(--cp) 45%, #fff); }
.sp-belum { color:#b45309 !important; font-weight:600; }
.dark .sp-belum { color:#fcd34d !important; }
.sp-lebar { container-type:inline-size; }
.sp-materi { overflow:hidden; }
.sp-kepala { display:flex; justify-content:space-between; align-items:center; gap:12px; padding:16px 20px 14px; }
.sp-baris { display:grid; grid-template-columns:minmax(0,1fr) 170px 76px 40px; gap:14px; align-items:baseline; width:100%; padding:13px 20px; text-align:left; font-size:.875rem; line-height:1.5; color:#334155; border-top:1px solid #eef2f6; }
button.sp-baris:hover:not(:disabled) { background:color-mix(in srgb, var(--cp) 6%, #fff); }
button.sp-baris:focus-visible { outline:2px solid var(--cp); outline-offset:-2px; }
.sp-baris.sp-judulkolom { padding-top:8px; padding-bottom:8px; font-size:.75rem; font-weight:600; color:#64748b; background:#f8fafc; }
.sp-sumatif { background:color-mix(in srgb, var(--ca) 9%, #fff); }
.dark .sp-sumatif { background:color-mix(in srgb, var(--ca) 14%, #1e293b); }
.sp-isi { display:flex; gap:8px; min-width:0; color:#1e293b; }
.sp-no { flex:none; min-width:18px; color:#64748b; }
.sp-jam { font-variant-numeric:tabular-nums; }
.sp-kaki { padding:12px 20px 16px; border-top:1px solid #eef2f6; }
.dark .sp-baris { color:#cbd5e1; border-color:#334155; }
.dark .sp-isi { color:#f1f5f9; }
.dark .sp-no { color:#94a3b8; }
.dark .sp-baris.sp-judulkolom { background:#0f172a; color:#94a3b8; }
.dark button.sp-baris:hover:not(:disabled) { background:#334155; }
.dark .sp-kaki { border-color:#334155; }
.sp-isian { display:flex; flex-direction:column; gap:18px; }
/* Hanya isi yang bergulir; tombol selalu utuh di bawahnya. */
/* Di atas tombol bulat asisten (9992) supaya tombol Simpan di HP tidak tertutup; pesan singkat tetap paling atas. */
.modal-backdrop:has(> .sp-form) { z-index:9993; }
.sp-form { padding:0; gap:0; overflow:hidden; }
.sp-gulir { flex:1 1 auto; min-height:0; overflow-y:auto; padding:20px 22px; }
.sp-tombol { flex:none; display:flex; flex-wrap:wrap; align-items:center; gap:8px; padding:14px 22px; border-top-width:1px; }
.sp-duakolom { display:grid; grid-template-columns:repeat(auto-fit, minmax(210px,1fr)); gap:18px; }
.sp-tanya { font-size:.9375rem; font-weight:600; color:#1e293b; }
.dark .sp-tanya { color:#f1f5f9; }
.sp-bantu { font-size:.8125rem; color:#64748b; }
.dark .sp-bantu { color:#94a3b8; }
.sp-usul { display:block; width:100%; margin-top:6px; }
.sp-usul small { display:block; margin-top:2px; font-size:.8125rem; font-weight:400; opacity:.8; }
.sp-pilih { white-space:normal; text-align:left; min-height:44px; padding-top:6px; padding-bottom:6px; }
.sp-titik { padding:0; width:44px; min-height:44px; font-size:1.125rem; }
.sp-urut { width:76px; }
.sp-merah { color:#b91c1c; }
.dark .sp-merah { color:#fca5a5; }
/* Mengikuti lebar panel, bukan layar: sidebar yang terbuka juga menyempitkan panel. */
@container (max-width:560px) {
    .sp-judulkolom { display:none; }
    .sp-baris { grid-template-columns:auto auto minmax(0,1fr); gap:4px 12px; }
    .sp-baris .sp-isi { grid-column:1/-1; }
    .sp-baris .sp-elemen { padding-left:26px; }
    .sp-baris .sp-tautan { text-align:right; }
}
/* Isi soal dari editor: gambar, rumus, dan pilihan jawaban. */
.sp-soal img, .sp-isisoal img { max-width:100%; }
.sp-soal img.math-svg, .sp-isisoal img.math-svg { display:inline-block; vertical-align:middle; }
.sp-soal p, .sp-isisoal p { margin:0 0 .35em; }
.sp-soal ol, .sp-isisoal ol { margin:.4em 0 0; padding-left:1.7em; }
.sp-soal ol[type="a"], .sp-isisoal ol[type="a"] { list-style:lower-alpha; }
.sp-soal ol[type="1"], .sp-isisoal ol[type="1"] { list-style:decimal; }
/* Pembandingan atribut type di CSS tidak membedakan huruf besar, jadi pilihan ganda memakai kelas. */
.sp-soal ol.sp-opsi, .sp-isisoal ol.sp-opsi { list-style:upper-alpha; }
.sp-pasang { display:grid; grid-template-columns:1fr 1fr; gap:16px; }
</style>
@endpush
@endonce
