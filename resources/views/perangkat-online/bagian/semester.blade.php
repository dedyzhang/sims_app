@php
    $r = $h->semester($sem);
    $perBulan = collect($r['minggu'])->countBy('bulan');
    // Minggu tidak efektif yang berurutan dengan alasan sama digabung jadi satu kolom.
    $kolom = [];
    foreach ($r['minggu'] as $j => $m) {
        $akhir = array_key_last($kolom);
        if (! $m['efektif'] && $akhir !== null && $kolom[$akhir]['ket'] === $m['keterangan'] && ! $kolom[$akhir]['efektif']) {
            $kolom[$akhir]['lebar']++;
        } else {
            $kolom[] = ['j' => $j, 'lebar' => 1, 'efektif' => $m['efektif'], 'ket' => $m['efektif'] ? null : $m['keterangan']];
        }
    }
    // Tiap materi didahului baris judul, seperti format Prosem sekolah.
    $daftarMateri = $h->materi($sem)->keyBy('uuid');
    $susunan = [];
    $grup = '';
    $nomor = 0;
    foreach ($r['baris'] as $b) {
        if ($b['materi'] !== '' && $b['materi'] !== $grup) {
            $grup = $b['materi'];
            $m = $daftarMateri[$grup];
            $susunan[] = ['judul' => 'Materi '.(++$nomor).': '.($m->nama ?: 'belum diberi nama'), 'jp' => $m->tp->sum('jp')];
        }
        // Nama "Penilaian sumatif" berulang, jadi pembaca layar perlu nomor materinya.
        $susunan[] = $b + ['label' => $b['kode'] ?: $b['nama'].($b['jenis'] === 'penilaian' ? " materi $nomor" : '')];
    }
@endphp
<div x-data="spSemester(@js(['url' => route('susun.sel', $p), 'semester' => $sem, 'cocok' => $r['cocok'], 'diubah' => $r['diubah']]))">
    <div class="flex items-start justify-between gap-3 flex-wrap">
        <div class="min-w-0">
            <h2 class="text-lg font-bold text-slate-800 dark:text-slate-100">Program semester {{ $namaSem[$sem] }}</h2>
            <p class="text-sm text-slate-600 dark:text-slate-300 mt-0.5">JP dibagi otomatis ke minggu efektif.@if($ubah) Ketik angka di kotak minggu untuk mengubahnya.@endif</p>
        </div>
        <div class="flex gap-1.5 flex-wrap">
            @foreach($namaSem as $s => $n)<a href="{{ $url('semester', ['semester' => $s]) }}" @if($s === $sem) aria-current="true" @endif class="sp-btn {{ $s === $sem ? 'sp-on' : '' }}">{{ ucfirst($n) }}</a>@endforeach
        </div>
    </div>
    @if($ubah)
    <form method="POST" action="{{ route('susun.semester.reset', $p) }}" x-show="diubah" x-cloak class="mt-3" onsubmit="return confirmAction(this, 'Angka yang Anda ubah di semester ini diganti pembagian otomatis.', 'orange')">
        @csrf @method('DELETE')<input type="hidden" name="semester" value="{{ $sem }}">
        <button type="submit" class="sp-btn">Kembalikan pembagian otomatis</button>
    </form>
    @endif
    @if($r['terpakai'] > $r['kapasitas'])
    <p class="sp-info sp-buruk mt-4">JP semester ini melebihi minggu efektif: {{ $r['terpakai'] }} dari {{ $r['kapasitas'] }} JP. Kurangi di <a class="underline font-bold" href="{{ $url('tujuan', ['semester' => $sem]) }}">Materi dan tujuan</a>.</p>
    @else
    <p class="sp-info sp-buruk mt-4" x-show="!cocok" x-cloak role="status">Ada pembagian yang belum pas. Kotak merah berarti jumlahnya tidak sama dengan alokasi, atau lebih dari {{ $p->jp_per_minggu }} JP seminggu.</p>
    @endif
    <div class="overflow-x-auto mt-4" tabindex="0" role="region" aria-label="Tabel program semester">
    <table class="sp-ps">
        <thead>
            <tr><th rowspan="2" scope="col">Materi dan tujuan pembelajaran</th><th rowspan="2" scope="col">JP</th>@foreach($perBulan as $b => $n)<th colspan="{{ $n }}" scope="colgroup">{{ $namaBulan[$b] }}</th>@endforeach</tr>
            <tr>@foreach($r['minggu'] as $m)<th scope="col">{{ $m['ke'] }}</th>@endforeach</tr>
        </thead>
        <tbody>
            @foreach($susunan as $i => $b)
            @isset($b['judul'])
            <tr class="sp-judulmateri">
                <th scope="row">{{ $b['judul'] }}</th><td>{{ $b['jp'] }}</td>
                @foreach($kolom as $k)
                    @if($k['efektif'])<td></td>
                    @elseif($i === 0)<td class="sp-libur" rowspan="{{ count($susunan) }}" colspan="{{ $k['lebar'] }}"><span>{{ $k['ket'] }}</span></td>
                    @endif
                @endforeach
            </tr>
            @continue
            @endisset
            <tr data-baris="{{ $b['kunci'] }}">
                <th scope="row">@if($b['kode'])<strong>{{ $b['kode'] }}</strong> @endif{{ $b['nama'] ?: 'Tujuan belum diisi' }}</th>
                <td data-alokasi class="{{ $b['pas'] ? '' : 'sp-merah' }}"><strong>{{ $b['jp'] }}</strong></td>
                @foreach($kolom as $k)
                    @if($k['efektif'])
                    <td data-j="{{ $k['j'] }}" class="sp-{{ $b['jenis'] }} {{ $b['minggu'][$k['j']] ? 'sp-isi' : '' }}">@if($ubah)<input type="text" inputmode="numeric" maxlength="2" value="{{ $b['minggu'][$k['j']] ?: '' }}" aria-label="{{ $b['label'] }}, {{ $namaBulan[$r['minggu'][$k['j']]['bulan']] }} minggu {{ $r['minggu'][$k['j']]['ke'] }}" @change="ubah($el, @js($b['kunci']), @js($r['minggu'][$k['j']]['senin']->toDateString()))">@else{{ $b['minggu'][$k['j']] ?: '' }}@endif</td>
                    @elseif($i === 0)
                    <td class="sp-libur" rowspan="{{ count($susunan) }}" colspan="{{ $k['lebar'] }}"><span>{{ $k['ket'] }}</span></td>
                    @endif
                @endforeach
            </tr>
            @endforeach
            <tr class="sp-total"><th scope="row">Total JP</th><td><strong>{{ array_sum(array_column($r['baris'], 'jp')) }}</strong></td>@foreach($r['total'] as $j => $t)<td data-total="{{ $j }}" class="{{ $r['lebih'][$j] ? 'sp-merah' : '' }}">{{ $t ?: '' }}</td>@endforeach</tr>
        </tbody>
    </table>
    </div>
</div>
@push('styles')
<style>
.sp-ps { border-collapse:separate; border-spacing:0; table-layout:fixed; width:100%; min-width:1020px; font-size:.8125rem; color:#334155; border-top:1px solid #e2e8f0; border-left:1px solid #e2e8f0; }
.sp-ps th, .sp-ps td { border-right:1px solid #e2e8f0; border-bottom:1px solid #e2e8f0; text-align:center; padding:0; height:34px; font-weight:400; }
.sp-ps thead th { font-weight:600; background:#f8fafc; }
.sp-ps tr > th:first-child { width:260px; text-align:left; padding:6px 9px; line-height:1.35; position:sticky; left:0; z-index:2; background:#fff; overflow-wrap:anywhere; }
.sp-ps thead tr:first-child > th:nth-child(2) { width:46px; }
.sp-ps thead tr:nth-child(2) > th:first-child { width:auto; text-align:center; padding:0; position:static; background:#f8fafc; }
.sp-ps input { width:100%; height:34px; border:0; background:none; text-align:center; padding:0; font-variant-numeric:tabular-nums; color:inherit; }
.sp-ps input:focus { outline:2px solid var(--cp); outline-offset:-2px; background:#fff; color:#0f172a; }
.sp-ps .sp-isi { font-weight:700; background:color-mix(in srgb, var(--cp) 22%, #fff); }
.sp-ps .sp-penilaian.sp-isi { background:color-mix(in srgb, var(--ca) 34%, #fff); }
.sp-ps .sp-cadangan.sp-isi { background:#eef2f6; }
.sp-ps .sp-libur { background:#f1f5f9; color:#475569; font-size:.6875rem; vertical-align:middle; }
.sp-ps .sp-libur span { writing-mode:vertical-rl; transform:rotate(180deg); display:inline-block; max-height:240px; line-height:1.2; }
.sp-ps .sp-merah { background:#fee2e2 !important; color:#991b1b; }
.sp-ps .sp-total > * { font-weight:700; }
.sp-ps .sp-judulmateri > :not(.sp-libur) { font-weight:700; color:#1e293b; background:#eef2f6; }
.dark .sp-ps .sp-judulmateri > :not(.sp-libur) { color:#f1f5f9; background:#334155; }
.dark .sp-ps { color:#cbd5e1; border-color:#334155; }
.dark .sp-ps th, .dark .sp-ps td { border-color:#334155; }
.dark .sp-ps thead th, .dark .sp-ps thead tr:nth-child(2) > th:first-child { background:#0f172a; }
.dark .sp-ps tr > th:first-child { background:#1e293b; }
.dark .sp-ps .sp-isi { background:color-mix(in srgb, var(--cp) 45%, #0f172a); color:#fff; }
.dark .sp-ps .sp-penilaian.sp-isi { background:color-mix(in srgb, var(--ca) 40%, #0f172a); }
.dark .sp-ps .sp-cadangan.sp-isi { background:#334155; }
.dark .sp-ps .sp-libur { background:#0f172a; color:#94a3b8; }
.dark .sp-ps .sp-merah { background:#7f1d1d !important; color:#fee2e2; }
@media (max-width:760px) { .sp-ps { min-width:900px; } .sp-ps tr > th:first-child { width:150px; font-size:.75rem; } }
</style>
@endpush
@push('scripts')
<script>
function spSemester(o){
    let antre = Promise.resolve();
    return {
        cocok:o.cocok, diubah:o.diubah,
        ubah(el, kunci, senin){
            const nilai = parseInt(el.value, 10) || 0, lama = el.defaultValue;
            el.value = nilai || '';
            // Berurutan, supaya jawaban lama tidak menimpa angka yang lebih baru.
            antre = antre.then(async () => {
                try {
                    const r = await spKirim(o.url, 'PUT', { semester:o.semester, kunci, senin, nilai });
                    el.defaultValue = nilai || '';
                    this.gambar(r);
                } catch (e) { el.value = lama; showToast(e.message, 'error'); }
            });
        },
        gambar(r){
            this.cocok = r.cocok; this.diubah = r.diubah;
            r.baris.forEach(b => {
                const tr = this.$root.querySelector('[data-baris="' + b.kunci + '"]');
                if (! tr) return;
                tr.querySelector('[data-alokasi]').classList.toggle('sp-merah', ! b.pas);
                tr.querySelectorAll('[data-j]').forEach(td => td.classList.toggle('sp-isi', b.minggu[td.dataset.j] > 0));
            });
            this.$root.querySelectorAll('[data-total]').forEach(td => { const j = td.dataset.total; td.textContent = r.total[j] || ''; td.classList.toggle('sp-merah', r.lebih[j]); });
            window.dispatchEvent(new CustomEvent('sp-status', { detail:{ status:'tersimpan', kurang:r.kurang } }));
        },
    };
}
</script>
@endpush
