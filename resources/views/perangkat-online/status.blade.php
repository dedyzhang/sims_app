{{-- Keadaan pengajuan dan tombol keputusannya, selalu di atas isi supaya terlihat tanpa menggulir. --}}
@php
    $tgl = fn ($t) => $t?->locale('id')->isoFormat('D MMMM Y');
    // Yang sedang diajukan di halaman ini: satu kisi-kisi, atau perangkatnya.
    $o = $kisi ?? $p;
    $rute = fn (string $aksi) => $kisi ? route("susun.kisi.$aksi", [$p, $kisi]) : route("susun.$aksi", $p);
    $pengesah = $o->arsip['pengesah'] ?? 'Kurikulum';
    $siapa = $p->milikPengesah() ? 'Kurikulum lain atau kepala sekolah' : 'Kurikulum';
    $versi = $o->versiAjuan();
@endphp
@if($milik && $bagian === 'kisi' && ! $kisi)
<p class="sp-info" role="status">{{ $p->status === 'disahkan' ? 'Perangkat ajar sudah disahkan. Kisi-kisi yang sudah lengkap bisa diajukan satu per satu.' : 'Kisi-kisi bisa disusun sekarang. Mengajukannya terpisah, setelah perangkat ajar ini disahkan.' }}</p>
@elseif($milik && $o->status === 'revisi')
<div class="sp-info sp-ingat" role="status">
    <p class="font-bold">Perlu diperbaiki</p>
    <p class="mt-0.5 whitespace-pre-line break-words">{{ $o->catatan }}</p>
    <p class="mt-1.5">Setelah diperbaiki, tekan Ajukan lagi.</p>
</div>
@elseif($milik && $o->status === 'diajukan')
<div class="sp-info flex items-center justify-between gap-3 flex-wrap" role="status">
    <p class="min-w-0"><strong>Diajukan {{ $tgl($o->diajukan_pada) }}.</strong> Menunggu diperiksa {{ $siapa }}. Selama menunggu, isinya tidak bisa diubah.</p>
    <form method="POST" action="{{ $rute('tarik') }}" onsubmit="return confirmAction(this, 'Pengajuan dibatalkan dan isinya bisa diubah lagi. Setelah itu Anda perlu mengajukan ulang.', 'orange')">
        @csrf
        <button type="submit" class="sp-btn">Tarik pengajuan</button>
    </form>
</div>
@elseif($milik && $o->status === 'disahkan')
<p class="sp-info" role="status"><strong>Disahkan {{ $pengesah }}, {{ $tgl($o->disahkan_pada) }}.</strong> Isinya terkunci. Bila perlu diubah, minta {{ $siapa }} membukanya kembali.</p>
@elseif(! $milik)
<section class="card p-5" aria-label="Pemeriksaan">
    <div class="flex items-start justify-between gap-4 flex-wrap">
        <div class="min-w-0 flex-1 basis-72">
            <p class="font-bold text-slate-800 dark:text-slate-100 break-words">{{ $p->guru?->nama }}</p>
            @if($kisi)<p class="text-sm text-slate-700 dark:text-slate-200 mt-0.5">Kisi-kisi {{ $kisi->jenis_penilaian }}, semester {{ $namaSem[$kisi->semester] }}</p>@endif
            <p class="text-sm text-slate-600 dark:text-slate-300 mt-0.5">
                {{ $kelasDiampu->pluck('nama')->join(', ') ?: 'Kelas '.$p->romawi() }}.
                {{ $o->status === 'disahkan' ? 'Disahkan '.$pengesah.', '.$tgl($o->disahkan_pada).'.' : 'Diajukan '.$tgl($o->diajukan_pada).'.' }}
            </p>
            @if($o->status === 'diajukan')
                @if(! $kisi && $belumLengkap->isNotEmpty())<p class="text-sm text-slate-700 dark:text-slate-200 mt-2">Belum lengkap: {{ $belumLengkap->implode(', ') }}.</p>@endif
                @if($o->catatan)<p class="text-sm text-slate-700 dark:text-slate-200 mt-2 whitespace-pre-line break-words"><strong>Catatan sebelumnya:</strong> {{ $o->catatan }}</p>@endif
            @endif
            @unless($bisaSahkan)<p class="text-sm text-slate-600 dark:text-slate-300 mt-2">Anda bisa melihat dan mencetaknya. Pengesahan dilakukan Kurikulum.</p>@endunless
        </div>
        @if($bisaSahkan)
        <div class="flex gap-2 flex-wrap">
            <button type="button" class="sp-btn sp-utama" x-ref="tombolKembali" @click="bukaKembali()">{{ $o->status === 'disahkan' ? 'Buka kembali' : 'Kembalikan' }}</button>
            @if($o->status === 'diajukan')
            <form method="POST" action="{{ $rute('sahkan') }}" onsubmit="return confirmAction(this, 'Isinya dikunci, dan tanda tangan kepala sekolah ikut tercetak bila sudah diunggah.', 'blue')">
                @csrf
                <input type="hidden" name="versi" value="{{ $versi }}">
                <button type="submit" class="btn-primary sp-utama px-5 rounded-xl text-sm font-bold">Sahkan</button>
            </form>
            @endif
        </div>
        @endif
    </div>
    @error('catatan')<p class="sp-info sp-buruk mt-3" role="alert">{{ $message }}</p>@enderror
    @php
        $pdf = fn (?string $dok, $k = null, array $q = ['lihat' => 1]) => route('susun.cetak', ['perangkat' => $p, 'format' => 'pdf'] + ($dok ? ['dok' => [$dok]] : []) + ($k ? ['k' => $k->uuid] : []) + $q + $dari);
        $lembarPdf = $kisi ? [] : \Illuminate\Support\Arr::except(\App\Support\PerangkatCetak::DOKUMEN, ['kisi', 'soal']);
        $kisiPdf = $kisi ? collect([$kisi]) : $p->kisi;
    @endphp
    <div class="border-t sp-garis mt-4 pt-4" x-data="filePreviewModal()">
        <div class="flex items-start justify-between gap-3 flex-wrap">
            <div class="min-w-0">
                <h2 class="text-sm font-bold text-slate-800 dark:text-slate-100">Lihat PDF</h2>
                <p class="text-sm text-slate-600 dark:text-slate-300 mt-0.5">Tekan satu dokumen, atau lihat semuanya sekaligus.</p>
            </div>
            <button type="button" class="btn-primary sp-utama px-5 rounded-xl text-sm font-bold" @click="open(@js($pdf(null, $kisi)), @js($pdf(null, $kisi, [])), @js($kisi ? 'Kisi-kisi dan soal '.$kisi->jenis_penilaian : 'Semua dokumen'), false)">Lihat semua</button>
        </div>
        @if($lembarPdf)
        <div class="flex gap-1.5 flex-wrap mt-3">
            @foreach($lembarPdf as $k => $n)<button type="button" class="sp-btn" @click="open(@js($pdf($k)), @js($pdf($k, null, [])), @js($n), false)">{{ $n }}</button>@endforeach
        </div>
        @endif
        @foreach($kisiPdf as $x)
        <div class="flex gap-x-3 gap-y-1.5 flex-wrap items-center mt-3">
            <p class="text-sm font-semibold text-slate-700 dark:text-slate-200">{{ $x->jenis_penilaian }}, semester {{ $namaSem[$x->semester] }}</p>
            <div class="flex gap-1.5">
                @foreach(['kisi' => 'Kisi-kisi', 'soal' => 'Lembar soal'] as $k => $n)<button type="button" class="sp-btn" aria-label="{{ $n }} {{ $x->jenis_penilaian }}, semester {{ $namaSem[$x->semester] }}" @click="open(@js($pdf($k, $x)), @js($pdf($k, $x, [])), @js($n.' '.$x->jenis_penilaian), false)">{{ $n }}</button>@endforeach
            </div>
        </div>
        @endforeach
        {{-- Jendela yang sama dengan jawaban siswa di Ruang Kelas. --}}
        <template x-teleport="body">@include('classroom.partials.file_preview_modal')</template>
    </div>
</section>
@endif

@if($bisaSahkan)
<template x-teleport="body">
<div class="modal-backdrop" x-show="modalKembali" x-cloak @click.self="modalKembali = false" @keydown.escape.window="modalKembali = false">
    <form method="POST" action="{{ $rute('kembalikan') }}" class="modal-box sp-modal" role="dialog" aria-modal="true" aria-labelledby="spKembaliJudul" @submit="mengirim = true" @keydown.tab="spJagaFokus($event)">
        @csrf
        <input type="hidden" name="versi" value="{{ $versi }}">
        <h2 id="spKembaliJudul" class="font-bold text-lg text-slate-800 dark:text-slate-100">{{ $o->status === 'disahkan' ? 'Buka kembali pengesahannya?' : 'Kembalikan ke guru?' }}</h2>
        <div>
            <label for="spCatatan" class="text-sm font-semibold text-slate-700 dark:text-slate-200">Apa yang perlu diperbaiki?</label>
            <textarea id="spCatatan" name="catatan" rows="4" maxlength="1000" x-ref="catatan" x-model="catatan" class="form-input mt-1.5" placeholder="{{ $kisi ? 'Contoh: indikator soal nomor 4 belum sesuai tujuannya' : 'Contoh: kriteria penilaian materi 2 belum diisi' }}"></textarea>
            <p class="text-sm text-slate-600 dark:text-slate-300 mt-1.5">Guru membaca catatan ini, memperbaiki, lalu mengajukan lagi.{{ $o->status === 'disahkan' ? ' Pengesahannya dibatalkan.' : '' }}</p>
        </div>
        <div class="flex gap-2 justify-end">
            <button type="button" class="sp-btn" @click="modalKembali = false">Batal</button>
            <button type="submit" :disabled="mengirim || !catatan.trim()" class="btn-primary sp-utama px-5 rounded-xl text-sm font-bold disabled:opacity-60">{{ $o->status === 'disahkan' ? 'Buka kembali' : 'Kembalikan' }}</button>
        </div>
    </form>
</div>
</template>
@endif

@if($bisaAjukan)
<template x-teleport="body">
<div class="modal-backdrop" x-show="modalAjukan" x-cloak @click.self="modalAjukan = false" @keydown.escape.window="modalAjukan = false">
    <form method="POST" action="{{ $rute('ajukan') }}" class="modal-box sp-modal" role="dialog" aria-modal="true" aria-labelledby="spAjukanJudul" @submit="mengirim = true" @keydown.tab="spJagaFokus($event)">
        @csrf
        <h2 id="spAjukanJudul" class="font-bold text-lg text-slate-800 dark:text-slate-100">Ajukan {{ $kisi ? 'kisi-kisi' : 'perangkat' }} ke {{ $siapa }}?</h2>
        <ul class="text-sm">
            @if($kisi)
            <li class="flex items-center justify-between gap-3 py-2.5 border-b sp-garis">
                <span class="font-semibold text-slate-800 dark:text-slate-100">Perangkat ajar</span>
                <span class="sp-chip {{ $p->status === 'disahkan' ? 'sp-ok' : 'sp-kurang' }}">{{ $p->status === 'disahkan' ? 'Sudah disahkan' : 'Belum disahkan' }}</span>
            </li>
            <li class="flex items-center justify-between gap-3 py-2.5">
                <span class="font-semibold text-slate-800 dark:text-slate-100">Soal dan isiannya</span>
                <span class="sp-chip" :class="kurang.satu ? 'sp-kurang' : 'sp-ok'" x-text="kurang.satu || 'Lengkap'"></span>
            </li>
            @else
            @foreach(\Illuminate\Support\Arr::except($isian, 'kisi') as $k => $judul)
            <li class="flex items-center justify-between gap-3 py-2.5 border-b sp-garis last:border-0">
                <span class="font-semibold text-slate-800 dark:text-slate-100">{{ $judul }}</span>
                <span class="sp-chip" :class="kurang['{{ $k }}'] ? 'sp-kurang' : 'sp-ok'" x-text="kurang['{{ $k }}'] || 'Lengkap'"></span>
            </li>
            @endforeach
            @endif
        </ul>
        @if($kisi)
        @if($p->status !== 'disahkan')<p class="sp-info sp-buruk" role="status">Kisi-kisi baru bisa diajukan setelah perangkat ajarnya disahkan. Isinya tetap bisa Anda lengkapi sekarang.</p>
        @else<p class="sp-info sp-buruk" x-show="kurang.satu" role="status">Lengkapi dulu setiap soal, lalu ajukan.</p>@endif
        @else
        <p class="sp-info sp-buruk" x-show="kurang.tujuan" role="status">Materi dan tujuan harus lengkap dulu, karena semua dokumen dibuat dari situ.</p>
        <p class="sp-info sp-ingat" x-show="!kurang.tujuan && kurang.kriteria" role="status">Tetap bisa diajukan, tetapi {{ $siapa }} akan melihat bagian yang belum lengkap.</p>
        <p class="text-sm text-slate-600 dark:text-slate-300">Soal dan kisi-kisi diajukan terpisah, setelah perangkat ini disahkan.</p>
        @endif
        <p class="text-sm text-slate-600 dark:text-slate-300">Setelah diajukan, isinya terkunci. Pengajuan bisa ditarik selama belum diperiksa.@unless($p->guru?->tanda_tangan) Tanda tangan Anda belum diunggah, jadi tempatnya kosong di cetakan. <a href="{{ route('profile.edit') }}" class="underline font-semibold">Unggah di profil</a>@endunless</p>
        <div class="flex gap-2 justify-end">
            <button type="button" class="sp-btn" x-ref="batalAjukan" @click="modalAjukan = false">Batal</button>
            <button type="submit" :disabled="mengirim || {{ $kisi ? ($p->status === 'disahkan' ? '!!kurang.satu' : 'true') : '!!kurang.tujuan' }}" class="btn-primary sp-utama px-5 rounded-xl text-sm font-bold disabled:opacity-60">Ajukan</button>
        </div>
    </form>
</div>
</template>
@endif
