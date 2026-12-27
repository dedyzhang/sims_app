@extends('layouts.app')
@section('title', 'RPM Digital')
@include('perangkat-online.gaya')
@include('perangkat-online.gaya-daftar')
@include('perangkat-online.alat')

@php
    $romawi = \App\Models\PerangkatOnline::ROMAWI;
    $namaSem = [1 => 'ganjil', 2 => 'genap'];
    $materi = $p ? $p->materi->map(function ($m) use ($ada, $kode) {
        $r = $ada->get($m->uuid);
        $tp = $m->tp->map(fn ($t) => ['id' => $t->uuid, 'kode' => $kode[$t->uuid] ?? '', 'tujuan' => trim((string) $t->tujuan), 'jp' => (int) $t->jp, 'siap' => \App\Support\RpmSusun::siap($t)])->values();

        return [
            'id' => $m->uuid, 'nama' => trim($m->nama), 'semester' => $m->semester, 'tp' => $tp, 'jp' => $tp->sum('jp'),
            'siap' => trim($m->nama) !== '' && $tp->contains('siap', true),
            'url' => $r ? route('rpm.show', $r) : null,
            'kurang' => $r ? \App\Support\RpmSusun::kurang($r->susunan) : null,
            'banyak' => $r ? count($r->susunan['pertemuan']) : 0,
        ];
    })->values() : collect();
    $menyaring = request()->hasAny(['search', 'mapel', 'kelas', 'source_type']);
    $data = $p ? ['materi' => $materi, 'per' => \App\Support\RpmSusun::perAwal($p), 'mapel' => $p->pelajaran?->nama.', kelas '.$p->romawi(), 'url' => route('rpm.materi.store')] : null;
@endphp

@section('content')
<div class="space-y-5">
    <div class="flex items-start justify-between gap-3 flex-wrap">
        <div class="min-w-0">
            <h1 class="page-title">RPM Digital</h1>
            <p class="text-sm text-slate-500 dark:text-slate-400 mt-0.5">Rencana Pembelajaran Mendalam. @include('partials.lapor-ai', ['fitur' => 'RPM Digital'])</p>
        </div>
        @if($p)
        <a href="{{ route('rpm.create') }}" class="sp-btn">Buat dengan cara lain</a>
        @else
        <a href="{{ route('rpm.create') }}" class="btn-primary sp-utama inline-flex items-center px-5 rounded-xl text-sm font-bold">Buat RPM Digital</a>
        @endif
    </div>

    @if($p)
    <section class="card sp-lebar overflow-hidden" x-data="rpmDaftar(@js($data))" aria-labelledby="rpmMateriJudul">
        <div class="sp-kepala flex-wrap">
            <div class="min-w-0">
                <h2 id="rpmMateriJudul" class="text-lg font-bold text-slate-800 dark:text-slate-100">Satu RPM untuk satu materi</h2>
                <p class="text-sm text-slate-600 dark:text-slate-300">{{ $materi->whereNotNull('url')->count() }} dari {{ $materi->count() }} materi sudah punya RPM. Tujuan dan JP diambil dari Perangkat Ajar.</p>
            </div>
            <form method="GET" action="{{ route('rpm.index') }}">
                <label class="sp-label" for="rpmPerangkat">Perangkat ajar</label>
                <select id="rpmPerangkat" name="perangkat" class="form-select mt-1" onchange="this.form.submit()">
                    @foreach($punya as $x)<option value="{{ $x->uuid }}" @selected($x->is($p))>{{ $x->pelajaran?->nama ?? 'Mapel terhapus' }}, kelas {{ $x->romawi() }}{{ $punya->pluck('tahun')->unique()->count() > 1 ? ', '.$x->tahun : '' }}</option>@endforeach
                </select>
                <noscript><button class="sp-btn mt-1">Tampilkan</button></noscript>
            </form>
        </div>
        @forelse($materi->groupBy('semester') as $s => $isi)
        <h3 class="rpm-sem">Semester {{ $namaSem[$s] }}</h3>
        @foreach($isi as $m)
        <div class="rpm-baris">
            <div class="min-w-0">
                <p class="font-semibold text-slate-800 dark:text-slate-100 break-words">{{ $m['nama'] ?: 'Materi belum diberi nama' }}</p>
                <p class="sp-bantu">{{ count($m['tp']) }} tujuan, {{ $m['jp'] }} JP</p>
            </div>
            @if($m['url'])
            <span class="sp-chip {{ $m['kurang']['ada'] ? 'sp-kurang' : 'sp-ok' }}">{{ ! $m['kurang']['ada'] ? 'Sudah lengkap' : ($m['kurang']['pertemuan'] ? $m['kurang']['pertemuan'].' dari '.$m['banyak'].' pertemuan belum diisi' : 'Belum lengkap') }}</span>
            <a href="{{ $m['url'] }}" class="sp-btn" aria-label="Buka RPM {{ $m['nama'] }}">Buka</a>
            @else
            <span class="sp-chip">Belum ada</span>
            @if($m['siap'])
            <button type="button" class="sp-btn" @click="buat(@js($m['id']))" aria-label="Buat RPM {{ $m['nama'] }}">Buat RPM</button>
            @else
            <a href="{{ route('susun.edit', ['perangkat' => $p, 'bagian' => 'tujuan', 'semester' => $s]) }}" class="sp-btn" aria-label="Lengkapi tujuan materi {{ $m['nama'] }} di Perangkat Ajar">Lengkapi tujuan</a>
            @endif
            @endif
        </div>
        @endforeach
        @empty
        <div class="sp-kaki text-sm text-slate-600 dark:text-slate-300">Perangkat ini belum punya materi. <a class="underline font-semibold" href="{{ route('susun.edit', ['perangkat' => $p, 'bagian' => 'tujuan']) }}">Isi materi dan tujuan dulu</a>.</div>
        @endforelse
        @include('rpm.modal-atur')
    </section>
    @elseif(auth()->user()->guru && auth()->user()->access !== 'kepala')
    <p class="sp-info">Kalau <a class="underline font-semibold" href="{{ route('susun.index') }}">Perangkat Ajar</a> sudah disusun, RPM bisa dibuat per materi dan tujuannya terisi sendiri.</p>
    @endif

    @if(! $p || $menyaring || $rpms->isNotEmpty())
    <section class="card overflow-hidden" aria-labelledby="rpmLainJudul">
        <div class="sp-kepala flex-wrap">
            <h2 id="rpmLainJudul" class="text-lg font-bold text-slate-800 dark:text-slate-100">{{ $p ? 'RPM lain milik saya' : 'RPM saya' }}</h2>
        </div>
        @if($menyaring || $rpms->isNotEmpty())
        <form method="GET" action="{{ route('rpm.index') }}" class="rpm-saring" role="search">
            @if(request('perangkat'))<input type="hidden" name="perangkat" value="{{ request('perangkat') }}">@endif
            <input type="search" name="search" value="{{ request('search') }}" class="form-input" placeholder="Cari judul atau topik" aria-label="Cari judul atau topik">
            <select name="mapel" class="form-select" aria-label="Mata pelajaran"><option value="">Semua mapel</option>@foreach($mapelOptions as $x)<option value="{{ $x }}" @selected(request('mapel') === $x)>{{ $x }}</option>@endforeach</select>
            <select name="kelas" class="form-select" aria-label="Kelas"><option value="">Semua kelas</option>@foreach($kelasOptions as $x)<option value="{{ $x }}" @selected(request('kelas') === $x)>Kelas {{ $x }}</option>@endforeach</select>
            <select name="source_type" class="form-select" aria-label="Asal RPM"><option value="">Semua asal</option>@foreach($sumberOptions as $x)<option value="{{ $x['id'] }}" @selected(request('source_type') === $x['id'])>{{ $x['nama'] }}</option>@endforeach</select>
            <button type="submit" class="sp-btn">Cari</button>
            @if($menyaring)<a href="{{ route('rpm.index', request()->only('perangkat')) }}" class="sp-btn">Hapus saringan</a>@endif
        </form>
        @endif
        @forelse($rpms as $rpm)
        <div class="rpm-baris rpm-dok">
            <div class="min-w-0">
                <a href="{{ route('rpm.show', $rpm) }}" class="font-semibold text-slate-800 dark:text-slate-100 break-words hover:underline">{{ $rpm->title }}</a>
                <p class="sp-bantu break-words">{{ collect([$rpm->mapel, $rpm->kelas ? 'kelas '.$rpm->kelas : null, $rpm->alokasi_waktu, $rpm->sourceTypeLabel(), $rpm->created_at?->locale('id')->isoFormat('D MMM Y')])->filter()->implode(', ') }}</p>
            </div>
            <div class="flex gap-1.5 flex-wrap">
                <a href="{{ route('rpm.show', $rpm) }}" class="sp-btn" aria-label="Buka {{ $rpm->title }}">Buka</a>
                <a href="{{ route('rpm.export-pdf', $rpm) }}" class="sp-btn" aria-label="Unduh PDF {{ $rpm->title }}">PDF</a>
                <a href="{{ route('rpm.export-word', $rpm) }}" class="sp-btn" aria-label="Unduh Word {{ $rpm->title }}">Word</a>
                @can('delete', $rpm)
                <form method="POST" action="{{ route('rpm.destroy', $rpm) }}" onsubmit="return confirmDelete(this)">@csrf @method('DELETE')<button type="submit" class="sp-btn sp-merah" aria-label="Hapus {{ $rpm->title }}">Hapus</button></form>
                @endcan
            </div>
        </div>
        @empty
        <p class="sp-kaki text-sm text-slate-600 dark:text-slate-300">{{ $menyaring ? 'Tidak ada RPM yang cocok dengan pencarian ini.' : 'Belum ada RPM.' }}</p>
        @endforelse
        @if($rpms->hasPages())<div class="sp-kaki">{{ $rpms->links() }}</div>@endif
    </section>
    @endif
</div>
@endsection

@push('styles')
<style>
.rpm-sem { padding:12px 20px 6px; font-size:.8125rem; font-weight:700; color:#64748b; border-top:1px solid #eef2f6; }
.rpm-baris { display:grid; grid-template-columns:minmax(0,1fr) auto 140px; gap:6px 16px; align-items:center; padding:12px 20px; border-top:1px solid #eef2f6; }
.rpm-sem + .rpm-baris { border-top:0; }
.rpm-baris.rpm-dok { grid-template-columns:minmax(0,1fr) auto; }
.rpm-saring { display:grid; grid-template-columns:minmax(0,2fr) repeat(3,minmax(0,1fr)) auto auto; gap:8px; padding:0 20px 14px; }
.dark .rpm-sem { color:#94a3b8; }
.dark .rpm-sem, .dark .rpm-baris { border-color:#334155; }
@media (max-width:900px) { .rpm-saring { grid-template-columns:1fr 1fr; } .rpm-saring input[type=search] { grid-column:1/-1; } .rpm-baris.rpm-dok { grid-template-columns:minmax(0,1fr); } }
@container (max-width:560px) { .rpm-baris { grid-template-columns:minmax(0,1fr) auto; } .rpm-baris > :first-child { grid-column:1/-1; } .rpm-baris > .sp-chip { justify-self:start; } }
</style>
@endpush

@push('scripts')
<script>
function rpmDaftar(o){
    return {
        ...rpmAtur(),
        buat(id){
            const m = o.materi.find(x => x.id === id);
            this.bukaAtur({ baru:true, judul:'Buat RPM: ' + m.nama, sub:o.mapel, tp:m.tp, pilih:m.tp.filter(t => t.siap).map(t => t.id), per:o.per,
                kirim:async (isi, denganAi) => { location.href = (await spKirim(o.url, 'POST', { materi:id, ...isi })).url + (denganAi ? '?ai=1' : ''); } });
        },
    };
}
</script>
@endpush
