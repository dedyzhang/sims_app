@extends('layouts.app')
@section('title', 'Kalender Pendidikan')

@php
    $romawi = [7 => 'VII', 8 => 'VIII', 9 => 'IX', 10 => 'X', 11 => 'XI', 12 => 'XII'];
    $warna = [
        'libur' => 'bg-rose-100 text-rose-800 dark:bg-rose-900/40 dark:text-rose-200',
        'ujian' => 'bg-amber-100 text-amber-900 dark:bg-amber-900/40 dark:text-amber-200',
        'kegiatan' => 'bg-sky-100 text-sky-900 dark:bg-sky-900/40 dark:text-sky-200',
    ];
    // Isian dikembalikan bila validasi gagal, supaya Kurikulum tidak mengetik ulang.
    $isian = $errors->any() ? [
        'id' => old('_kegiatan', ''),
        'nama' => old('nama', ''), 'mulai' => old('mulai', ''), 'selesai' => old('selesai', ''),
        'jenis' => old('jenis', 'libur'), 'efektif' => (bool) old('efektif', false),
        'tingkat' => array_map('intval', (array) old('tingkat', [])),
    ] : null;
@endphp

@section('content')
<div class="space-y-5" x-data="kalenderPendidikan(@js($isian), @js(route('kalpen.store')))">
    <div class="flex items-start justify-between gap-3 flex-wrap">
        <div>
            <h1 class="page-title">Kalender Pendidikan</h1>
            <p class="text-sm text-slate-500 dark:text-slate-400 mt-0.5">Minggu efektif di perangkat ajar semua guru dihitung dari sini.</p>
        </div>
        <div class="flex items-center gap-2 flex-wrap">
            <form method="GET">
                <input type="hidden" name="tingkat" value="{{ $tingkat }}">
                <label class="sr-only" for="kpTahun">Tahun pelajaran</label>
                <select id="kpTahun" name="tahun" class="form-select !w-auto !py-2" onchange="this.form.submit()">
                    @foreach($daftarTahun as $t)<option value="{{ $t }}" @selected($t === $tahun)>{{ $t }}</option>@endforeach
                </select>
            </form>
            @if($kelola)
            <button type="button" @click="baru()" class="btn-primary px-4 py-2.5 rounded-xl text-sm font-bold flex items-center gap-2"><i data-lucide="plus" class="w-4 h-4"></i> Tambah kegiatan</button>
            @endif
        </div>
    </div>

    @if($kelola)
    <template x-teleport="body">
    <div class="modal-backdrop" x-show="buka" x-cloak @click.self="tutup()" @keydown.escape.window="buka && tutup()">
    <form x-ref="form" method="POST" :action="f.id ? simpanUrl + '/' + f.id : simpanUrl" @keydown.tab="jagaFokus($event)" @submit="kirim = true"
          class="modal-box kp-modal" role="dialog" aria-modal="true" aria-labelledby="kpJudul">
        @csrf
        <template x-if="f.id"><input type="hidden" name="_method" value="PUT"></template>
        <input type="hidden" name="_kegiatan" :value="f.id">
        <input type="hidden" name="tahun" value="{{ $tahun }}">
        <input type="hidden" name="jenis" :value="f.jenis">
        <input type="hidden" name="efektif" :value="f.efektif ? 1 : 0">
        <template x-for="t in f.tingkat" :key="t"><input type="hidden" name="tingkat[]" :value="t"></template>

        <div class="flex items-center justify-between gap-3">
            <h2 id="kpJudul" class="font-bold text-lg text-slate-800 dark:text-slate-100" x-text="f.id ? 'Ubah kegiatan' : 'Kegiatan baru'"></h2>
            <button type="button" @click="tutup()" class="w-9 h-9 grid place-items-center rounded-lg text-slate-500 hover:bg-slate-100 dark:hover:bg-slate-700" aria-label="Tutup"><i data-lucide="x" class="w-5 h-5"></i></button>
        </div>
        @if($errors->any())<p x-show="gagal" class="text-sm font-semibold text-rose-700 dark:text-rose-300" role="alert">{{ $errors->first() }}</p>@endif

        <div class="grid grid-cols-2 gap-4">
            <label class="col-span-2 text-sm font-semibold text-slate-600 dark:text-slate-300">Nama kegiatan
                <input x-ref="nama" type="text" name="nama" maxlength="150" x-model="f.nama" class="form-input mt-1" placeholder="Contoh: Libur Idul Fitri">
            </label>
            <label class="text-sm font-semibold text-slate-600 dark:text-slate-300">Mulai
                <input type="date" name="mulai" x-model="f.mulai" class="form-input mt-1">
            </label>
            <label class="text-sm font-semibold text-slate-600 dark:text-slate-300">Selesai
                <input type="date" name="selesai" x-model="f.selesai" :min="f.mulai" class="form-input mt-1">
                <span class="block text-xs font-normal text-slate-500 dark:text-slate-400 mt-1">Kosongkan bila hanya sehari.</span>
            </label>
        </div>

        <div class="space-y-4 text-sm">
            <div>
                <p class="font-semibold text-slate-600 dark:text-slate-300 mb-1.5">Jenis</p>
                <div class="flex gap-1.5 flex-wrap" role="group" aria-label="Jenis kegiatan">
                    @foreach(\App\Models\KalenderPendidikan::JENIS as $k => $l)
                    <button type="button" @click="f.jenis='{{ $k }}'; f.efektif = false" :aria-pressed="f.jenis==='{{ $k }}'" :class="f.jenis==='{{ $k }}' ? 'kp-on' : ''" class="kp-pil">{{ $l }}</button>
                    @endforeach
                </div>
            </div>
            <div>
                <p class="font-semibold text-slate-600 dark:text-slate-300 mb-1.5">Apakah tetap ada pelajaran?</p>
                <div class="flex gap-1.5 flex-wrap" role="group" aria-label="Tetap ada pelajaran">
                    <button type="button" @click="f.efektif=false" :aria-pressed="!f.efektif" :class="!f.efektif ? 'kp-on' : ''" class="kp-pil">Tidak</button>
                    <button type="button" @click="f.efektif=true" :aria-pressed="f.efektif" :class="f.efektif ? 'kp-on' : ''" class="kp-pil">Ya, tetap belajar</button>
                </div>
            </div>
            <div>
                <p class="font-semibold text-slate-600 dark:text-slate-300 mb-1.5">Berlaku untuk</p>
                <div class="flex gap-1.5 flex-wrap" role="group" aria-label="Berlaku untuk tingkat">
                    <button type="button" @click="f.tingkat=[]" :aria-pressed="!f.tingkat.length" :class="!f.tingkat.length ? 'kp-on' : ''" class="kp-pil">Semua</button>
                    @foreach($semuaTingkat as $t)
                    <button type="button" @click="pilihTingkat({{ $t }})" :aria-pressed="f.tingkat.includes({{ $t }})" :class="f.tingkat.includes({{ $t }}) ? 'kp-on' : ''" class="kp-pil">Kelas {{ $romawi[$t] ?? $t }}</button>
                    @endforeach
                </div>
            </div>
        </div>

        <div class="flex gap-2 justify-end pt-1">
            <button type="button" @click="tutup()" class="px-5 py-2.5 rounded-xl text-sm font-semibold border border-slate-200 dark:border-slate-600">Batal</button>
            <button type="submit" :disabled="kirim" class="btn-primary px-5 py-2.5 rounded-xl text-sm font-bold disabled:opacity-60">Simpan</button>
        </div>
    </form>
    </div>
    </template>
    @endif

    <div class="grid lg:grid-cols-[minmax(0,1fr)_minmax(0,1.15fr)] gap-5 items-stretch">
        <section class="card kp-daftar">
          <div class="kp-daftar-isi">
            <h2 class="font-bold text-slate-800 dark:text-slate-100 px-5 pt-5 pb-1">Kegiatan dan libur</h2>
            <div class="kp-gulir" tabindex="0" role="region" aria-label="Daftar kegiatan dan libur">
            @forelse($kegiatan as $k)
            <div class="flex items-start gap-3 py-3 border-b border-slate-100 dark:border-slate-700 last:border-0">
                <div class="min-w-0 flex-1">
                    <p class="text-xs text-slate-500 dark:text-slate-400">{{ $k->mulai->locale('id')->isoFormat('D MMM Y') }}@if(! $k->mulai->equalTo($k->selesai)) – {{ $k->selesai->locale('id')->isoFormat('D MMM Y') }}@endif</p>
                    <p class="font-semibold text-slate-800 dark:text-slate-100 break-words">{{ $k->nama }}</p>
                    <div class="flex gap-1.5 flex-wrap mt-1 text-xs">
                        <span class="rounded-md px-2 py-0.5 font-semibold {{ $warna[$k->jenis] ?? '' }}">{{ \App\Models\KalenderPendidikan::JENIS[$k->jenis] ?? $k->jenis }}</span>
                        <span class="py-0.5 text-slate-500 dark:text-slate-400">{{ $k->efektif ? 'Tetap ada pelajaran' : 'Tidak ada pelajaran' }}@if($k->tingkat), hanya kelas {{ collect($k->tingkat)->map(fn ($t) => $romawi[$t] ?? $t)->join(', ', ' dan ') }}@endif</span>
                    </div>
                </div>
                @if($kelola)
                @php $kpData = ['id' => $k->uuid, 'nama' => $k->nama, 'mulai' => $k->mulai->toDateString(), 'selesai' => $k->selesai->toDateString(), 'jenis' => $k->jenis, 'efektif' => $k->efektif, 'tingkat' => $k->tingkat ?? []]; @endphp
                <button type="button" @click="ubah(@js($kpData))" class="w-9 h-9 grid place-items-center rounded-lg text-slate-500 hover:bg-slate-100 dark:hover:bg-slate-700" aria-label="Ubah {{ $k->nama }}"><i data-lucide="pencil" class="w-4 h-4"></i></button>
                <form method="POST" action="{{ route('kalpen.destroy', $k) }}" onsubmit="return confirmDelete(this)">
                    @csrf @method('DELETE')
                    <button class="w-9 h-9 grid place-items-center rounded-lg text-slate-500 hover:text-rose-700 hover:bg-rose-50 dark:hover:bg-rose-900/30" aria-label="Hapus {{ $k->nama }}"><i data-lucide="trash-2" class="w-4 h-4"></i></button>
                </form>
                @endif
            </div>
            @empty
            <p class="text-sm text-slate-500 dark:text-slate-400 py-6">{{ $kelola ? 'Belum ada kegiatan. Mulai dari hari libur dan minggu ujian, karena itu yang mengurangi minggu efektif.' : 'Kurikulum belum mengisi kalender tahun ini.' }}</p>
            @endforelse
            </div>
          </div>
        </section>

        <section class="card p-5">
            <div class="flex items-center justify-between gap-3 flex-wrap">
                <h2 class="font-bold text-slate-800 dark:text-slate-100">Minggu efektif</h2>
                <div class="flex gap-1.5" role="group" aria-label="Pilih tingkat">
                    @foreach($semuaTingkat as $t)
                    <a href="{{ route('kalpen.index', ['tahun' => $tahun, 'tingkat' => $t]) }}" @if($t === $tingkat) aria-current="true" @endif class="kp-pil {{ $t === $tingkat ? 'kp-on' : '' }}">Kelas {{ $romawi[$t] ?? $t }}</a>
                    @endforeach
                </div>
            </div>
            <p class="mt-3 text-sm text-slate-600 dark:text-slate-300">Semester ganjil <strong class="text-slate-900 dark:text-white">{{ $total[1] }} minggu</strong>, semester genap <strong class="text-slate-900 dark:text-white">{{ $total[2] }} minggu</strong>. Satu minggu dihitung efektif bila ada minimal {{ \App\Support\MingguEfektif::MIN_HARI }} hari belajar.</p>
            <div class="kp-bulan mt-4">
                @foreach($bulan as $b)
                <div>
                    <p class="text-sm"><strong class="text-slate-800 dark:text-slate-100">{{ $b['nama'] }}</strong> <span class="text-slate-500 dark:text-slate-400">{{ $b['efektif'] }} dari {{ $b['kalender'] }}</span></p>
                    <div class="grid grid-cols-5 gap-0.5 mt-1 text-center text-xs text-slate-700 dark:text-slate-300">
                        @foreach($b['hari'] as $h)
                        @if($h)<span class="rounded py-0.5 {{ $h['tanda'] ? ($h['tanda']['efektif'] ? 'kp-garis' : $warna[$h['tanda']['jenis']].' font-semibold') : '' }}" @if($h['tanda']) title="{{ $h['tanda']['nama'] }}" @endif>{{ $h['tgl'] }}</span>@else<span></span>@endif
                        @endforeach
                    </div>
                </div>
                @endforeach
            </div>
            <div class="flex gap-2 flex-wrap items-center mt-4 text-xs text-slate-500 dark:text-slate-400">
                @foreach(\App\Models\KalenderPendidikan::JENIS as $k => $l)<span class="rounded-md px-2 py-0.5 font-semibold {{ $warna[$k] }}">{{ $l }}</span>@endforeach
                <span class="rounded-md px-2 py-0.5 font-semibold kp-garis">Ada kegiatan, tetap belajar</span>
                <span>Sabtu dan Minggu tidak ditampilkan.</span>
            </div>
        </section>
    </div>
</div>
@endsection

@push('styles')
<style>
.kp-modal { max-width:560px; padding:20px 22px 22px; display:flex; flex-direction:column; gap:16px; }
.kp-pil { display:inline-flex; align-items:center; min-height:36px; padding:0 12px; border:1px solid #cbd5e1; border-radius:10px; font-size:.8125rem; font-weight:600; color:#475569; background:#fff; }
.kp-pil:focus-visible { outline:2px solid var(--cp); outline-offset:2px; }
.dark .kp-pil { background:#0f172a; border-color:#475569; color:#cbd5e1; }
.kp-pil.kp-on { background:color-mix(in srgb, var(--cp) 16%, #fff); border-color:var(--cp); color:#1e293b; }
.dark .kp-pil.kp-on { background:color-mix(in srgb, var(--cp) 35%, #0f172a); color:#fff; }
.kp-garis { box-shadow:inset 0 0 0 1px #94a3b8; }
/* Tinggi daftar mengikuti kartu Minggu efektif di sebelahnya; sisanya digulir di dalam kartu. */
.kp-daftar { min-width:0; }
.kp-gulir { max-height:26rem; overflow-y:auto; overscroll-behavior:auto; padding:0 20px 12px; }
.kp-gulir:focus-visible { outline:2px solid var(--cp); outline-offset:-2px; }
@media (min-width:1024px) {
    .kp-daftar { position:relative; min-height:24rem; }
    .kp-daftar-isi { position:absolute; inset:0; display:flex; flex-direction:column; }
    .kp-gulir { flex:1; min-height:0; max-height:none; }
}
.kp-bulan { display:grid; grid-template-columns:repeat(auto-fill, minmax(150px, 1fr)); gap:18px 20px; }
</style>
@endpush

@push('scripts')
<script>
function kalenderPendidikan(isian, simpanUrl){
    const kosong = () => ({ id:'', nama:'', mulai:'', selesai:'', jenis:'libur', efektif:false, tingkat:[] });
    return {
        simpanUrl,
        buka: !!isian,
        gagal: !!isian,
        kirim: false,
        asal: null,
        f: isian || kosong(),
        init(){
            if (! this.buka) return;
            // Pesan gagal sudah ada di dalam modal; notifikasi melayang menutupi tombol Simpan di HP.
            document.querySelectorAll('#toastWrap .toast-item').forEach(t => t.remove());
            this.fokus();
        },
        baru(){ this.f = kosong(); this.tampil(); },
        ubah(data){ this.f = { ...data, tingkat:[...data.tingkat] }; this.tampil(); },
        tampil(){ this.asal = document.activeElement; this.gagal = false; this.kirim = false; this.buka = true; this.fokus(); },
        fokus(){ this.$nextTick(() => this.$refs.nama.focus()); },
        tutup(){ this.buka = false; this.asal?.focus(); },
        jagaFokus(e){
            const el = [...this.$refs.form.querySelectorAll('button, input:not([type=hidden])')].filter(x => !x.disabled);
            const ujung = e.shiftKey ? el[0] : el[el.length - 1];
            if (document.activeElement === ujung) { e.preventDefault(); (e.shiftKey ? el[el.length - 1] : el[0]).focus(); }
        },
        pilihTingkat(t){ this.f.tingkat = this.f.tingkat.includes(t) ? this.f.tingkat.filter(x => x !== t) : [...this.f.tingkat, t]; },
    };
}
</script>
@endpush
