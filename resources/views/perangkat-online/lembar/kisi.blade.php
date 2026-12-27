<h3 class="text-base font-bold text-slate-800 dark:text-slate-100">Kisi-kisi soal</h3>
@include('perangkat-online.lembar.identitas')
@php
    $cp = $kisi->teksCp($p);
    // CP satu elemen panjang: ditulis sekali untuk soal berurutan yang elemennya sama.
    $rentang = [];
    foreach ($daftar as $i => $s) {
        $e = $s->tp?->elemen;
        $i > 0 && $e && $daftar[$i - 1]->tp?->elemen === $e ? $rentang[array_key_last($rentang)]++ : $rentang[$i] = 1;
    }
@endphp
<div class="sp-gulirx" tabindex="0" role="region" aria-label="Tabel kisi-kisi">
<table class="sp-lembar" style="min-width:1080px">
    <thead><tr><th>No</th><th style="width:22%">Capaian pembelajaran</th><th>Lingkup materi</th><th>Elemen</th><th>Tujuan pembelajaran</th><th>Kelas</th><th style="width:20%">Indikator soal</th><th>Level kognitif</th><th>Nomor soal</th><th>Bentuk soal</th></tr></thead>
    <tbody>
        @forelse($daftar as $i => $s)
        <tr>
            <td>{{ $i + 1 }}</td>
            @isset($rentang[$i])<td rowspan="{{ $rentang[$i] }}" class="whitespace-pre-line">{{ $cp[$s->tp?->elemen] ?? '' }}</td>@endisset
            <td>{{ $s->tp?->materi?->nama }}</td>
            <td>{{ $s->tp?->elemen }}</td>
            <td>{{ $s->tp?->tujuan }}</td>
            <td>{{ $p->romawi() }}</td>
            <td>{{ $s->indikator }}</td>
            <td>{{ $s->level ? 'Level '.$s->level : '' }}</td>
            <td>{{ $i + 1 }}</td>
            <td>{{ $s->bentuk() }}</td>
        </tr>
        @empty
        <tr><td colspan="10">Belum ada soal.</td></tr>
        @endforelse
    </tbody>
</table>
</div>
