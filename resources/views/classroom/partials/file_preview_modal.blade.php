{{-- Modal preview file (gambar/PDF) sengaja TIDAK di-teleport ke <body> agar tampil s·t Fullscreen API aktif. --}}
<div x-show="pvUrl" x-cloak class="modal-backdrop" x-transition style="z-index:70" @click.self="close()" @keydown.escape.window="close()">
    <div class="modal-box max-w-4xl w-full h-[88vh] flex flex-col" @click.stop>
        <div class="p-3 border-b border-slate-100 dark:border-slate-700 flex items-center justify-between gap-2 flex-shrink-0 flex-wrap">
            <p class="text-sm font-semibold text-slate-800 dark:text-slate-100 truncate flex-1 min-w-0" x-text="pvName"></p>
            <div class="flex items-center gap-1 flex-shrink-0">
                <div x-show="!pvLoading && !pvErr" x-cloak class="flex items-center gap-0.5 mr-1 rounded-lg border border-slate-200 dark:border-slate-600 overflow-hidden">
                    <button @click="zoomOut()" class="p-2 text-slate-400 hover:text-primary hover:bg-slate-100 dark:hover:bg-slate-700" title="Perkecil"><i data-lucide="zoom-out" class="w-4 h-4"></i></button>
                    <span class="text-xs font-semibold text-slate-500 dark:text-slate-300 px-1.5 tabular-nums select-none" x-text="Math.round(pvZoom*100)+'%'"></span>
                    <button @click="zoomIn()" class="p-2 text-slate-400 hover:text-primary hover:bg-slate-100 dark:hover:bg-slate-700" title="Perbesar"><i data-lucide="zoom-in" class="w-4 h-4"></i></button>
                </div>
                <a :href="pvDl" class="p-2 rounded-lg text-slate-400 hover:text-primary" title="Unduh"><i data-lucide="download" class="w-4 h-4"></i></a>
                <button @click="close()" class="p-2 rounded-lg hover:bg-slate-100 dark:hover:bg-slate-700 text-slate-400" title="Tutup"><i data-lucide="x" class="w-4 h-4"></i></button>
            </div>
        </div>
        <div class="flex-1 min-h-0 bg-slate-100 dark:bg-slate-900 overflow-auto">
            <template x-if="pvImg">
                <div class="min-w-full min-h-full flex items-center justify-center origin-top-left" :style="'width: ' + (pvZoom * 100) + '%; height: ' + (pvZoom * 100) + '%; transition: width 0.2s, height 0.2s;'">
                    <img :src="pvUrl" class="w-full h-full object-contain">
                </div>
            </template>
            <template x-if="!pvImg">
                <div class="relative">
                    {{-- Halaman yang sudah jadi di atas, tanda memuat di bawahnya. --}}
                    <div x-ref="pdfBox" class="py-2 min-w-min"></div>
                    <div x-show="pvLoading" class="py-16 text-center text-slate-400 text-sm flex flex-col items-center gap-2">
                        <i data-lucide="loader-2" class="w-6 h-6 animate-spin"></i> Memuat PDF...
                    </div>
                    <div x-show="pvErr" x-cloak class="py-16 text-center text-rose-500 text-sm">Gagal memuat PDF. Coba unduh langsung.</div>
                </div>
            </template>
        </div>
    </div>
</div>

@once
@push('scripts')
<script src="https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.min.js"></script>
<script>
    function filePreviewModal() {
        // Di luar data Alpine: objek pdf.js rusak bila dibungkus proxy reaktif.
        let halaman = [], pengamat = null, dokumen = null, jeda = null;
        const buang = () => {
            clearTimeout(jeda);
            pengamat?.disconnect();
            halaman.forEach((h) => h.tugas?.cancel());
            dokumen?.destroy();
            halaman = []; pengamat = dokumen = null;
        };
        return {
            pvUrl: null, pvDl: null, pvName: '', pvImg: false, pvLoading: false, pvErr: false,
            pvZoom: 1, pvKe: 0,
            open(url, dl, name, isImg) {
                this.pvUrl = url; this.pvDl = dl; this.pvName = name; this.pvImg = isImg; this.pvErr = false;
                this.pvZoom = 1;
                if (isImg) return;
                this.pvLoading = true;
                this.$nextTick(() => this.renderPdf(url));
            },
            close() { this.pvKe++; this.pvUrl = null; buang(); if (this.$refs.pdfBox) this.$refs.pdfBox.innerHTML = ''; },
            zoomIn() { this.setZoom(Math.min(3, +(this.pvZoom + 0.25).toFixed(2))); },
            zoomOut() { this.setZoom(Math.max(0.5, +(this.pvZoom - 0.25).toFixed(2))); },
            setZoom(z) {
                const gulir = this.$refs.pdfBox?.closest('.overflow-auto'), kali = z / this.pvZoom;
                this.pvZoom = z;
                if (! halaman.length) return;
                halaman.forEach((h) => this.ukur(h));
                gulir.scrollTop *= kali; // tetap di halaman yang sedang dibaca
                clearTimeout(jeda);
                jeda = setTimeout(() => halaman.forEach((h) => h.dekat && this.lukis(h)), 150);
            },
            ukur(h) {
                h.el.style.width = (h.lebar * this.pvZoom) + 'px';
                h.el.style.height = (h.tinggi * this.pvZoom) + 'px';
            },
            // Digambar ulang sesuai perbesarannya supaya tulisan tetap tajam, paling besar 12 juta piksel per halaman.
            async lukis(h) {
                h.tugas?.cancel();
                const [w, t] = [h.lebar * this.pvZoom, h.tinggi * this.pvZoom];
                const rapat = Math.min(2 * Math.min(window.devicePixelRatio || 1, 2), Math.sqrt(12e6 / (w * t)));
                const viewport = h.page.getViewport({ scale: w * rapat / h.asli });
                const canvas = document.createElement('canvas');
                canvas.width = viewport.width; canvas.height = viewport.height;
                canvas.className = 'block w-full h-full rounded';
                const tugas = h.tugas = h.page.render({ canvasContext: canvas.getContext('2d'), viewport });
                try {
                    await tugas.promise;
                    if (h.tugas === tugas && h.dekat) h.el.replaceChildren(canvas);
                } catch (e) {
                    if (e?.name !== 'RenderingCancelledException') throw e;
                }
            },
            async renderPdf(url) {
                // Nomor bukaan: file yang ditutup lalu dibuka lagi sebelum selesai dimuat tidak tampil dobel.
                const ke = ++this.pvKe;
                const box = this.$refs.pdfBox;
                box.innerHTML = '';
                buang();
                try {
                    if (window.pdfjsLib && !window.pdfjsLib.GlobalWorkerOptions.workerSrc) {
                        window.pdfjsLib.GlobalWorkerOptions.workerSrc = 'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.worker.min.js';
                    }
                    const pdf = await window.pdfjsLib.getDocument(url).promise;
                    if (this.pvKe !== ke) return pdf.destroy();
                    dokumen = pdf;
                    // Hanya halaman di sekitar layar yang digambar; yang sudah jauh dilepas supaya memori tidak penuh.
                    pengamat = new IntersectionObserver((daftar) => daftar.forEach((x) => {
                        const h = halaman.find((y) => y.el === x.target);
                        if (! h || h.dekat === x.isIntersecting) return;
                        h.dekat = x.isIntersecting;
                        if (h.dekat) return this.lukis(h);
                        h.tugas?.cancel();
                        h.el.replaceChildren();
                    }), { root: box.closest('.overflow-auto'), rootMargin: '800px' });
                    const muat = box.clientWidth - 8;
                    for (let n = 1; n <= pdf.numPages; n++) {
                        const page = await pdf.getPage(n);
                        if (this.pvKe !== ke) return;
                        const asli = page.getViewport({ scale: 1 });
                        const skala = Math.max(0.4, muat / asli.width);
                        const h = { page, el: document.createElement('div'), asli: asli.width, lebar: asli.width * skala, tinggi: asli.height * skala, dekat: false, tugas: null };
                        h.el.className = 'mx-auto mb-2 rounded shadow bg-white';
                        this.ukur(h);
                        halaman.push(h);
                        box.appendChild(h.el);
                        pengamat.observe(h.el);
                    }
                    this.pvLoading = false;
                } catch (e) {
                    if (this.pvKe === ke) { this.pvLoading = false; this.pvErr = true; }
                }
            },
        };
    }
</script>
@endpush
@endonce


