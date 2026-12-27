@extends('layouts.app')
@section('title', 'Susun Perangkat')
@include('perangkat-online.gaya')
@include('perangkat-online.alat')

@php
    $isian = $pantau ? \Illuminate\Support\Arr::except(\App\Http\Controllers\PerangkatOnlineController::ISIAN, 'kisi') : \App\Http\Controllers\PerangkatOnlineController::ISIAN;
    $otomatis = \App\Http\Controllers\PerangkatOnlineController::OTOMATIS;
    $namaBulan = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
    $namaSem = [1 => 'ganjil', 2 => 'genap'];
    $kode = $h->kode();
    // Dibuka dari Berkas Perangkat Guru: tetap diingat selama berpindah bagian, supaya tombol kembalinya ke sana.
    $dari = $pantau || (! $milik && request()->query('dari') === 'berkas') ? ['dari' => 'berkas'] : [];
    $url = fn (string $b, array $q = []) => route('susun.edit', ['perangkat' => $p, 'bagian' => $b] + $q + $dari);
    $kelasDiampu = $ngajar->map(fn ($n) => ['id' => $n->uuid, 'nama' => $n->kelas->tingkat.$n->kelas->kelas])->values();
    $berkartu = in_array($bagian, ['tujuan', 'kisi'], true);
    $dokumen = \App\Support\PerangkatCetak::DOKUMEN;
    if ($p->kisi->isEmpty()) {
        unset($dokumen['kisi'], $dokumen['soal']);
    }
    // Kisi-kisi diajukan sendiri, jadi pemeriksa perangkat tidak menunggunya.
    $belumLengkap = collect(['tujuan' => 'materi dan tujuan', 'kriteria' => 'kriteria penilaian', 'kisi' => 'soal dan kisi-kisi'])->filter(fn ($n, $k) => ! empty($kurang[$k]) && ($milik || $k !== 'kisi'))->values();
    $bisaKirim = ! $kisi && $semKirim && $kelasDiampu->isNotEmpty();
    $bisaAjukan = $kisi ? $milik && $kisi->bisaDiubah() : $ubah;
    $bisaSahkan = ! $milik && $p->bolehDisahkan(auth()->user());
@endphp

@section('content')
<div class="space-y-5 sp-root" x-data="susunPerangkat(@js($kurang), @js($kelasDiampu), @js(array_keys($dokumen)), @js(route('susun.cetak', [$p, 'FORMAT'])), @js($bisaAjukan && $kisi && request()->boolean('ajukan')))" @sp-status.window="terima($event.detail)">
    <div class="flex items-start justify-between gap-3 flex-wrap">
        <div class="min-w-0">
            <h1 class="page-title">{{ $p->pelajaran?->nama ?? 'Mapel terhapus' }}, kelas {{ $p->romawi() }}</h1>
            <p class="text-sm text-slate-500 dark:text-slate-400 mt-1 flex items-center gap-2 flex-wrap">
                <span>{{ $p->tahun }}</span>
                @unless($kisi)<span class="sp-chip {{ $p->status === 'disahkan' ? 'sp-ok' : '' }}">{{ \App\Models\PerangkatOnline::STATUS[$p->status] ?? $p->status }}</span>@endunless
                @if($ubah && in_array($bagian, ['tujuan', 'kriteria'], true))<span role="status" x-text="teksStatus()">Tersimpan otomatis</span>@endif
            </p>
        </div>
        <div class="flex gap-2 flex-wrap">
            @if($bisaKirim)<button type="button" class="sp-btn" @click="bukaKirim()">Kirim TP ke Buku Guru</button>@endif
            @unless($kisi)<button type="button" class="sp-btn" @click="bukaCetak()">Cetak</button>@endunless
            @if($dari)<a href="{{ route('perangkat.index', ['tahun' => $p->tahun, 'guru' => $p->id_guru]) }}" class="sp-btn">Berkas Perangkat Guru</a>
            @else<a href="{{ $milik ? route('susun.index') : route('pengesahan.index', $kisi ? ['jenis' => 'kisi'] : []) }}" class="sp-btn">{{ $kisi && ! $milik ? 'Daftar kisi-kisi' : 'Daftar perangkat' }}</a>@endif
            @if($bisaAjukan)<button type="button" class="btn-primary sp-utama px-5 rounded-xl text-sm font-bold" @click="bukaAjukan()">{{ $kisi ? 'Ajukan kisi-kisi' : 'Ajukan perangkat' }}</button>@endif
        </div>
    </div>

    @include('perangkat-online.status')

    <div class="{{ $hanyaKisi ? '' : 'sp-kerja' }}">
        @unless($hanyaKisi)
        <nav class="card sp-rail" aria-label="Bagian perangkat ajar">
            <p>{{ $milik ? 'Yang Anda isi' : 'Diisi guru' }}</p>
            @foreach($isian as $k => $judul)
            <a href="{{ $url($k) }}" @if($k === $bagian) aria-current="page" @endif>
                <i :class="kurang['{{ $k }}'] ? '' : 'sp-sudah'" x-text="kurang['{{ $k }}'] ? '{{ $loop->iteration }}' : '✓'" aria-hidden="true">{{ $loop->iteration }}</i>
                <span>{{ $judul }}<small x-text="kurang['{{ $k }}'] || 'Selesai'">{{ $kurang[$k] ?: 'Selesai' }}</small></span>
            </a>
            @endforeach
            <p class="sp-pisah">Dibuat otomatis, tinggal dilihat</p>
            @foreach($otomatis as $k => $judul)
            <a href="{{ $url($k) }}" @if($k === $bagian) aria-current="page" @endif class="sp-auto">
                <span>{{ $judul }}@if($k === 'semester')<small x-show="kurang.semester" x-text="kurang.semester">{{ $kurang['semester'] }}</small>@endif</span>
            </a>
            @endforeach
        </nav>
        @endunless

        {{-- Tiap materi dan tiap kisi-kisi punya kartu sendiri, jadi pembungkusnya bukan kartu. --}}
        <section class="min-w-0 {{ $berkartu ? 'space-y-4' : 'card p-5' }}">
            @include('perangkat-online.bagian.'.$bagian)

            <div class="flex items-center justify-between gap-3 flex-wrap {{ $berkartu ? 'card px-5 py-4' : 'border-t sp-garis mt-6 pt-4' }}">
                @if($bagian === 'tujuan')
                    @if($sem === 1)
                    <span class="text-sm text-slate-500 dark:text-slate-400">Semester ganjil selesai? Lanjut ke genap.</span>
                    <a href="{{ $url('tujuan', ['semester' => 2]) }}" class="btn-primary sp-utama inline-flex items-center px-5 rounded-xl text-sm font-bold">Lanjut: semester genap</a>
                    @else
                    <a href="{{ $url('tujuan') }}" class="sp-btn">Kembali ke ganjil</a>
                    <a href="{{ $url('kriteria') }}" class="btn-primary sp-utama inline-flex items-center px-5 rounded-xl text-sm font-bold">Lanjut: kriteria penilaian</a>
                    @endif
                @elseif($bagian === 'kriteria')
                    <a href="{{ $url('tujuan') }}" class="sp-btn">Kembali</a>
                    <a href="{{ $url($pantau ? 'semester' : 'kisi') }}" class="btn-primary sp-utama inline-flex items-center px-5 rounded-xl text-sm font-bold">{{ $pantau ? 'Lihat program semester' : 'Lanjut: soal dan kisi-kisi' }}</a>
                @elseif($bagian === 'kisi')
                    <a href="{{ $hanyaKisi ? route('pengesahan.index', ['jenis' => 'kisi']) : ($kisi ? $url('kisi', ['semester' => $sem]) : $url('kriteria')) }}" class="sp-btn">{{ $kisi ? 'Semua kisi-kisi' : 'Kembali' }}</a>
                    @unless($hanyaKisi)<a href="{{ $url('semester') }}" class="{{ $kisi ? 'sp-btn' : 'btn-primary sp-utama inline-flex items-center px-5 rounded-xl text-sm font-bold' }}">Lihat program semester</a>@endunless
                @else
                    <span class="text-sm text-slate-500 dark:text-slate-400">Halaman ini terisi otomatis dari isian {{ $milik ? 'Anda' : 'guru' }}.</span>
                    @if($ubah)<a href="{{ $url($kurang['tujuan'] || ! $kurang['kriteria'] ? 'tujuan' : 'kriteria') }}" class="sp-btn">Kembali mengisi</a>@endif
                @endif
            </div>
        </section>
    </div>

    <div class="sp-gagal" x-show="status === 'gagal'" x-cloak role="alert">
        <span x-text="'Belum tersimpan. ' + pesan"></span>
        <button type="button" class="sp-btn" @click="muatUlang ? location.reload() : window.spSimpan?.flush()" x-text="muatUlang ? 'Muat ulang' : 'Coba lagi'"></button>
    </div>

    <template x-teleport="body">
    <div class="modal-backdrop" x-show="modalCetak" x-cloak @click.self="modalCetak = false" @keydown.escape.window="modalCetak = false">
        <form method="GET" x-ref="formCetak" class="modal-box sp-modal" role="dialog" aria-modal="true" aria-labelledby="spCetakJudul" @submit.prevent @keydown.tab="spJagaFokus($event)">
            <template x-for="d in pilihanCetak()" :key="d"><input type="hidden" name="dok[]" :value="d"></template>
            <template x-if="cetakKisi"><input type="hidden" name="k" :value="cetakKisi"></template>
            <h2 id="spCetakJudul" class="font-bold text-lg text-slate-800 dark:text-slate-100" x-text="cetakKisi ? 'Cetak ' + namaKisi : 'Cetak perangkat ajar'">Cetak perangkat ajar</h2>
            <div>
                <p class="text-sm font-semibold text-slate-700 dark:text-slate-200 mb-2">Lembar mana yang dicetak?</p>
                <div class="flex gap-1.5 flex-wrap" role="group" aria-label="Pilih lembar">
                    @foreach($dokumen as $k => $n)
                    <button type="button" class="sp-btn" @if(! in_array($k, ['kisi', 'soal'], true)) x-show="!cetakKisi" @endif :class="dok.includes('{{ $k }}') ? 'sp-on' : ''" :aria-pressed="dok.includes('{{ $k }}')" @click="pilihDok('{{ $k }}')">{{ $n }}</button>
                    @endforeach
                </div>
                <button type="button" class="text-sm font-semibold underline mt-2 py-2 text-slate-600 dark:text-slate-300" x-show="!cetakKisi" @click="dok = dok.length === semuaDok.length ? [] : [...semuaDok]" x-text="dok.length === semuaDok.length ? 'Lepas semua' : 'Pilih semua'">Lepas semua</button>
            </div>
            <ul class="text-sm text-slate-600 dark:text-slate-300 space-y-1 list-disc pl-5">
                @if($p->guru?->tanda_tangan)
                <li>Tanda tangan {{ $milik ? 'Anda' : 'guru' }} ikut tercetak.</li>
                @elseif(! $milik)
                <li>Guru belum mengunggah tanda tangan, jadi tempatnya dikosongkan.</li>
                @else
                <li>Tanda tangan Anda belum diunggah, jadi tempatnya dikosongkan. <a href="{{ route('profile.edit') }}" class="underline font-semibold">Unggah di profil</a></li>
                @endif
                <li x-show="cetakKisi" x-text="sahKisi ? 'Kisi-kisi ini sudah disahkan, jadi tanda tangan dan cap kepala sekolah ikut tercetak bila sudah diunggah.' : 'Tanda tangan dan cap kepala sekolah baru tercetak setelah kisi-kisi ini disahkan.'"></li>
                <li x-show="!cetakKisi">{{ $p->status === 'disahkan' ? 'Perangkat sudah disahkan, jadi tanda tangan dan cap kepala sekolah ikut tercetak bila sudah diunggah.' : 'Tanda tangan dan cap kepala sekolah baru tercetak setelah perangkat disahkan.' }}{{ isset($dokumen['kisi']) ? ' Lembar kisi-kisi dan soal mengikuti pengesahannya sendiri.' : '' }}</li>
                @if($belumLengkap->isNotEmpty())<li x-show="!cetakKisi">Masih ada yang belum lengkap: {{ $belumLengkap->implode(', ') }}. Tetap bisa dicetak.</li>@endif
            </ul>
            <p class="text-sm text-slate-600 dark:text-slate-300" role="status" x-text="menyiapkan ? 'Berkas sedang disiapkan, unduhan mulai sebentar lagi.' : (pilihanCetak().length ? 'Pilih bentuk berkasnya:' : 'Pilih minimal satu lembar.')"></p>
            <div class="flex gap-2 flex-wrap justify-end">
                <button type="button" class="sp-btn" x-ref="tutupCetak" @click="modalCetak = false">Tutup</button>
                <button type="button" class="sp-btn" :disabled="menyiapkan || !pilihanCetak().length" @click="unduh('xlsx')">Excel</button>
                <button type="button" class="sp-btn" :disabled="menyiapkan || !pilihanCetak().length" @click="unduh('docx')">Word</button>
                <button type="button" class="btn-primary sp-utama px-5 rounded-xl text-sm font-bold disabled:opacity-60" :disabled="menyiapkan || !pilihanCetak().length" @click="unduh('pdf')">PDF</button>
            </div>
        </form>
    </div>
    </template>

    @if($bisaKirim)
    <template x-teleport="body">
    <div class="modal-backdrop" x-show="modalKirim" x-cloak @click.self="modalKirim = false" @keydown.escape.window="modalKirim = false">
        <form method="POST" action="{{ route('susun.buku-guru', $p) }}" class="modal-box sp-modal" role="dialog" aria-modal="true" aria-labelledby="spKirimJudul" @submit="mengirim = true" @keydown.tab="spJagaFokus($event)">
            @csrf
            <template x-for="id in kelas" :key="id"><input type="hidden" name="ngajar[]" :value="id"></template>
            <h2 id="spKirimJudul" class="font-bold text-lg text-slate-800 dark:text-slate-100">Kirim TP ke Buku Guru</h2>
            <p class="text-sm text-slate-600 dark:text-slate-300">Materi dan tujuan semester {{ $namaSem[$semKirim] }} ditambahkan ke kelas yang dipilih. Materi dan nilai yang sudah ada di Buku Guru tidak diubah.</p>
            <div class="flex gap-1.5 flex-wrap" role="group" aria-label="Pilih kelas">
                <template x-for="k in semuaKelas" :key="k.id">
                    <button type="button" class="sp-btn" :class="kelas.includes(k.id) ? 'sp-on' : ''" :aria-pressed="kelas.includes(k.id)" @click="pilihKelas(k.id)" x-text="k.nama"></button>
                </template>
            </div>
            <div class="flex gap-2 justify-end">
                <button type="button" class="sp-btn" x-ref="batalKirim" @click="modalKirim = false">Batal</button>
                <button type="submit" :disabled="mengirim || !kelas.length" class="btn-primary sp-utama px-5 rounded-xl text-sm font-bold disabled:opacity-60">Kirim</button>
            </div>
        </form>
    </div>
    </template>
    @endif
</div>
@endsection

@push('styles')
<style>
.sp-kerja { display:grid; grid-template-columns:232px minmax(0,1fr); gap:16px; align-items:start; }
.sp-rail { padding:12px 10px; position:sticky; top:12px; }
.sp-rail p { margin:2px 9px 6px; font-size:.75rem; font-weight:700; color:#64748b; }
.sp-rail p.sp-pisah { border-top:1px solid #e2e8f0; margin-top:12px; padding-top:12px; }
.sp-rail a { display:flex; gap:10px; align-items:center; border-radius:11px; padding:8px 9px; font-size:.875rem; color:#334155; }
.sp-rail a:hover { background:#f1f5f9; }
.sp-rail a[aria-current] { background:color-mix(in srgb, var(--cp) 14%, #fff); font-weight:700; color:#1e293b; }
.sp-rail i { flex:none; width:24px; height:24px; border-radius:50%; border:1.5px solid #cbd5e1; display:grid; place-items:center; font-style:normal; font-size:.75rem; font-weight:700; }
.sp-rail i.sp-sudah { background:var(--cp); border-color:var(--cp); color:#fff; }
.sp-rail small { display:block; font-size:.75rem; font-weight:400; color:#64748b; line-height:1.3; }
.dark .sp-rail p, .dark .sp-rail small { color:#94a3b8; }
.dark .sp-rail p.sp-pisah { border-color:#334155; }
.dark .sp-rail a { color:#cbd5e1; }
.dark .sp-rail a:hover { background:#334155; }
.dark .sp-rail a[aria-current] { background:color-mix(in srgb, var(--cp) 35%, #0f172a); color:#fff; }
.sp-gagal { position:sticky; bottom:12px; z-index:20; display:flex; align-items:center; justify-content:space-between; gap:12px; padding:10px 14px; border-radius:14px; font-size:.875rem; font-weight:600; background:#7f1d1d; color:#fff; box-shadow:0 10px 30px -10px rgba(0,0,0,.4); }
.sp-gagal[style*="display: none"] { display:none !important; }
@media (max-width:900px) {
    .sp-kerja { grid-template-columns:minmax(0,1fr); }
    .sp-rail { position:static; display:flex; gap:4px; overflow-x:auto; padding:8px; }
    .sp-rail p { display:none; }
    .sp-rail a { flex:none; min-height:44px; white-space:nowrap; }
    .sp-rail small { display:none; }
}
</style>
@endpush

@push('scripts')
<script>
/* Simpan otomatis berurutan: satu permintaan berjalan, perubahan berikutnya menyusul. */
function spAutosimpan(kirim){
    let jeda, kotor = false, gagal = 0, antre = Promise.resolve(true);
    const beri = d => window.dispatchEvent(new CustomEvent('sp-status', { detail:d }));
    const flush = () => {
        clearTimeout(jeda);
        return antre = antre.then(async () => {
            if (! kotor) return true;
            kotor = false;
            beri({ status:'menyimpan' });
            try {
                const kurang = await kirim();
                gagal = 0;
                beri({ status:kotor ? 'menyimpan' : 'tersimpan', kurang });
                return true;
            } catch (e) {
                kotor = true;
                beri({ status:'gagal', pesan:e.message, muatUlang:!!e.muatUlang });
                // Server sibuk: jaraknya makin jauh (8, 16, 32, lalu 60 detik) supaya tidak menambah beban.
                if (e.ulang) { clearTimeout(jeda); jeda = setTimeout(flush, Math.min(60000, 8000 * 2 ** gagal++) * (1 + Math.random() / 4)); }
                return false;
            }
        });
    };
    const alat = { flush, kotor:() => kotor, buang(){ clearTimeout(jeda); kotor = false; }, ubah(){ kotor = true; beri({ status:'menyimpan' }); clearTimeout(jeda); jeda = setTimeout(flush, 900); } };
    window.addEventListener('beforeunload', e => { if (kotor) { e.preventDefault(); e.returnValue = ''; } });
    // Pindah bagian menunggu simpanan terakhir, supaya halaman berikutnya memakai data terbaru.
    document.querySelector('.sp-root').addEventListener('click', async e => {
        const a = e.target.closest('a[href]');
        if (! a || ! kotor || e.ctrlKey || e.metaKey || e.shiftKey) return;
        e.preventDefault();
        if (await flush()) location.href = a.href;
    });
    return window.spSimpan = alat;
}
function susunPerangkat(kurang, semuaKelas, semuaDok, urlCetak, langsungAjukan){
    return {
        semuaDok, dok:[...semuaDok], modalCetak:false, menyiapkan:false, cetakKisi:null, namaKisi:'', sahKisi:false,
        kurang, semuaKelas, status:'tersimpan', pesan:'', muatUlang:false,
        modalKirim:false, mengirim:false, modalAjukan:false, modalKembali:false, catatan:'', kelas:semuaKelas.map(k => k.id),
        init(){
            // Di HP daftar bagian digulir ke samping: tampilkan bagian yang sedang dibuka.
            const rail = this.$root.querySelector('.sp-rail'), kini = rail?.querySelector('[aria-current]');
            if (langsungAjukan) {
                this.bukaAjukan();
                const u = new URL(location.href); // supaya jendelanya tidak terbuka lagi saat halaman dimuat ulang
                u.searchParams.delete('ajukan'); history.replaceState(history.state, '', u);
            }
            if (! kini) return;
            const geser = () => requestAnimationFrame(() => { rail.scrollLeft = kini.offsetLeft - rail.offsetLeft - 16; });
            document.readyState === 'complete' ? geser() : window.addEventListener('load', geser, { once:true });
        },
        terima(d){ this.status = d.status; this.pesan = d.pesan || ''; this.muatUlang = !!d.muatUlang; if (d.kurang) this.kurang = d.kurang; },
        teksStatus(){ return { tersimpan:'Tersimpan otomatis', menyimpan:'Menyimpan…', gagal:'Belum tersimpan' }[this.status]; },
        pilihKelas(id){ this.kelas = this.kelas.includes(id) ? this.kelas.filter(x => x !== id) : [...this.kelas, id]; },
        pilihDok(k){ this.dok = this.dok.includes(k) ? this.dok.filter(x => x !== k) : [...this.dok, k]; },
        pilihanCetak(){ return this.cetakKisi ? this.dok.filter(k => k === 'kisi' || k === 'soal') : this.dok; },
        async bukaCetak(kisi = null, nama = '', sah = false){
            // Yang dicetak harus isian terakhir, jadi simpanan yang tertunda diselesaikan dulu.
            if (window.spSimpan && ! await window.spSimpan.flush()) return;
            this.cetakKisi = kisi; this.namaKisi = nama; this.sahKisi = sah; this.dok = [...this.semuaDok]; this.menyiapkan = false; this.modalCetak = true;
            this.fokus('tutupCetak');
        },
        unduh(format){
            this.menyiapkan = true;
            this.$refs.formCetak.action = urlCetak.replace('FORMAT', format);
            this.$refs.formCetak.submit();
            // Unduhan tidak memberi tanda selesai ke halaman; tombol dibuka lagi setelah jeda.
            setTimeout(() => { this.menyiapkan = false; }, 5000);
        },
        // Jendela x-show baru tampil satu bingkai setelah nextTick; sebelum itu fokus tidak masuk.
        fokus(ref){ setTimeout(() => this.$refs[ref]?.focus(), 60); },
        async bukaAjukan(){
            if (window.spSimpan && ! await window.spSimpan.flush()) return;
            this.modalAjukan = true; this.mengirim = false;
            this.fokus('batalAjukan');
        },
        bukaKembali(){
            this.modalKembali = true; this.mengirim = false;
            this.fokus('catatan');
        },
        async bukaKirim(){
            if (window.spSimpan && ! await window.spSimpan.flush()) return;
            this.modalKirim = true; this.mengirim = false;
            this.fokus('batalKirim');
        },
    };
}
</script>
@endpush
