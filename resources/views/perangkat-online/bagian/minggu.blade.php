<h2 class="text-lg font-bold text-slate-800 dark:text-slate-100">Rincian minggu efektif</h2>
<p class="text-sm text-slate-600 dark:text-slate-300 mt-0.5">Dihitung dari <a class="underline" href="{{ route('kalpen.index', ['tahun' => $p->tahun, 'tingkat' => $p->tingkat]) }}">kalender pendidikan</a> milik Kurikulum. Satu minggu efektif bila ada minimal {{ \App\Support\MingguEfektif::MIN_HARI }} hari belajar.</p>
@unless($adaKalender)<p class="sp-info sp-ingat mt-4">Kurikulum belum mengisi kalender tahun ini, jadi libur dan minggu ujian belum dikurangi.</p>@endunless
<div class="grid lg:grid-cols-2 gap-6 mt-4">
    @foreach($namaSem as $s => $n)
    @php $bulanan = \App\Support\MingguEfektif::perBulan($h->minggu($s)); $r = $h->semester($s); @endphp
    <div class="min-w-0">
        <h3 class="font-bold text-slate-800 dark:text-slate-100">Semester {{ $n }}</h3>
        <table class="sp-tabel">
            <thead><tr><th>Bulan</th><th class="n">Kalender</th><th class="n">Efektif</th><th class="n">Tidak efektif</th></tr></thead>
            <tbody>
                @foreach($bulanan as $b)<tr><td>{{ $namaBulan[$b['bulan']] }}</td><td class="n">{{ $b['kalender'] }}</td><td class="n">{{ $b['efektif'] }}</td><td class="n">{{ $b['tidak'] }}</td></tr>@endforeach
                <tr class="sp-jml"><td>Jumlah</td>@foreach(['kalender', 'efektif', 'tidak'] as $k)<td class="n">{{ array_sum(array_column($bulanan, $k)) }}</td>@endforeach</tr>
            </tbody>
        </table>
        <p class="sp-info mt-3">Jam efektif: {{ $r['efektif'] }} minggu × {{ $p->jp_per_minggu }} JP = <strong>{{ $r['kapasitas'] }} JP</strong></p>
    </div>
    @endforeach
</div>
