<h2 class="text-lg font-bold text-slate-800 dark:text-slate-100">Program tahunan</h2>
<p class="text-sm text-slate-600 dark:text-slate-300 mt-0.5">Tersusun sendiri dari tujuan pembelajaran dan minggu efektif.</p>
<div class="overflow-x-auto mt-4" tabindex="0" role="region" aria-label="Tabel program tahunan">
<table class="sp-tabel" style="min-width:620px">
    <thead><tr><th>Kode</th><th>Elemen</th><th>Tujuan pembelajaran</th><th class="n">JP</th></tr></thead>
    <tbody>
    @foreach($namaSem as $s => $n)
        @php $r = $h->semester($s); @endphp
        <tr class="sp-grup"><td colspan="4">Semester {{ $n }}</td></tr>
        @foreach($h->materi($s)->filter(fn ($m) => $m->tp->isNotEmpty())->values() as $i => $m)
        <tr class="sp-submateri"><td colspan="3">Materi {{ $i + 1 }}: {{ $m->nama ?: 'belum diberi nama' }}</td><td class="n">{{ $m->tp->sum('jp') }}</td></tr>
        @foreach($m->tp as $t)
        <tr><td class="whitespace-nowrap">{{ $kode[$t->uuid] }}</td><td>{{ $t->elemen ?: 'Belum dipilih' }}</td><td>{{ $t->tujuan ?: 'Belum diisi' }}</td><td class="n">{{ $t->jp }}</td></tr>
        @endforeach
        @if($jp = $p->sumatif($m->uuid))<tr><td colspan="3" class="font-semibold">Penilaian sumatif</td><td class="n">{{ $jp }}</td></tr>@endif
        @endforeach
        <tr><td colspan="3">Cadangan</td><td class="n">{{ $r['cadangan'] }}</td></tr>
        <tr class="sp-jml"><td colspan="3">Total semester {{ $n }}</td><td class="n">{{ $r['terpakai'] + $r['cadangan'] }}</td></tr>
    @endforeach
    </tbody>
</table>
</div>
