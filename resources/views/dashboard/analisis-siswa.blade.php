{{--
    Panel "Analisis Siswa" dashboard admin/superadmin/kepala (HP, tablet & laptop): gabungan blok
    recent_komposisi (L/P + tombol aksi), recent_tingkat (jumlah per tingkat) dan sebaran (siswa per kelas).
    Ketiga blok itu ditandai .dash-ringkas-kartu: tak tampil di luar "Atur tata letak", dan bagian panel
    yang bloknya disembunyikan pengguna ikut hilang. Susunan isi mengikuti LEBAR PANEL (container query),
    bukan lebar layar, supaya tetap rapi saat sidebar terbuka.
    Data = $kelasStats dari DashboardController (tanpa query tambahan). Butuh: $hiddenBlocks.
--}}
@php
    $anKelola = auth()->user()->isAdmin(); // halaman siswa/guru/kelas hanya bisa dibuka admin
    $anTampil = fn (string $blok): bool => ! in_array($blok, $hiddenBlocks ?? [], true);
    $anKomposisi = $anTampil('recent_komposisi');
    $anTingkat = $anTampil('recent_tingkat');
    $anKelas = $anTampil('sebaran');
@endphp

@if($anKomposisi || $anTingkat || $anKelas)
@php
    $anData = $kelasStats ?? \App\Models\Kelas::withCount([
        'siswa as siswa_l_count' => fn ($q) => $q->where('jk', 'L'),
        'siswa as siswa_p_count' => fn ($q) => $q->where('jk', 'P'),
    ])->orderBy('tingkat')->orderBy('kelas')->get();
    $anJumlah = fn ($k): int => (int) $k->siswa_l_count + (int) $k->siswa_p_count;
    $anGrup = $anData->groupBy('tingkat')->sortKeys(SORT_NATURAL);
    $anL = (int) $anData->sum('siswa_l_count');
    $anP = (int) $anData->sum('siswa_p_count');
    $anTotal = $anL + $anP;
    $anPersenL = $anTotal > 0 ? (int) round($anL / $anTotal * 100) : 0;
    $anPersenP = $anTotal > 0 ? 100 - $anPersenL : 0;
    $anPerTingkat = $anGrup->map(fn ($kelas) => $kelas->sum($anJumlah));
    $anMaxTingkat = max((int) $anPerTingkat->max(), 1);
    $anMaxKelas = max((int) $anData->max($anJumlah), 1);
    $anAngka = fn ($n) => number_format((int) $n, 0, ',', '.');
    $anRincian = ($anTingkat || $anKelas);
@endphp
@once
@push('styles')
<style>
.an-pn { container:an-panel / inline-size; min-width:0; background:#fff; border:1px solid #e6ebf2; border-radius:18px; padding:14px; box-shadow:0 1px 3px rgba(15,23,42,.06); color:#0f172a; }
.dark .an-pn { background:#0f172a; border-color:#1e293b; color:#e2e8f0; }
.an-head { display:flex; align-items:flex-start; justify-content:space-between; gap:8px; }
.an-judul { font-size:14px; font-weight:800; line-height:1.25; color:#0f172a; }
.dark .an-judul { color:#f1f5f9; }
.an-sub { margin-top:2px; font-size:11.5px; color:#64748b; }
.an-sub a { color:inherit; text-decoration:underline; text-decoration-color:#cbd5e1; text-underline-offset:2px; }
.dark .an-sub { color:#94a3b8; }
.dark .an-sub a { text-decoration-color:#475569; }
.an-lihat { flex:none; font-size:11.5px; font-weight:700; color:var(--cp); }
.dark .an-lihat { color:color-mix(in srgb, var(--cp) 55%, white); }
:is(.an-lihat, .an-sub a, .an-aksi a):focus-visible { outline:2px solid var(--cp); outline-offset:2px; border-radius:6px; }
.an-isi { display:grid; grid-template-columns:minmax(0,1fr); gap:14px; margin-top:8px; }
.an-total { display:flex; flex-wrap:wrap; align-items:baseline; gap:2px 6px; }
.an-total b { font-size:30px; font-weight:800; letter-spacing:-.02em; line-height:1; color:color-mix(in srgb, var(--cp) 78%, black); }
.an-total span { font-size:11.5px; color:#64748b; }
.dark .an-total b { color:#f1f5f9; }
.dark .an-total span { color:#94a3b8; }
.an-lp { display:flex; overflow:hidden; border-radius:999px; background:#e2e8f0; }
.an-lp > i { display:block; height:100%; }
.an-lp > .an-l { background:var(--cp); }
.an-lp > .an-p { background:#db7793; }
.an-lp > i + i { box-shadow:inset 2px 0 0 #fff; }
.dark .an-lp { background:#1e293b; }
.dark .an-lp > i + i { box-shadow:inset 2px 0 0 #0f172a; }
.an-komposisi .an-lp { height:9px; margin:10px 0 8px; }
.an-leg { display:flex; flex-wrap:wrap; gap:6px 16px; }
.an-leg > span { display:flex; align-items:center; gap:5px; font-size:11px; font-weight:700; color:#475569; }
.an-leg b { margin-left:2px; font-size:15px; font-weight:800; color:#0f172a; }
.an-leg small { font-size:11px; font-weight:600; color:#94a3b8; }
.dark .an-leg > span { color:#cbd5e1; }
.dark .an-leg b { color:#f1f5f9; }
.an-dot { width:8px; height:8px; flex:none; border-radius:50%; }
.an-rinci { container:an-tingkat / inline-size; min-width:0; }
.an-label { margin-bottom:8px; font-size:10.5px; font-weight:800; letter-spacing:.05em; text-transform:uppercase; color:#94a3b8; }
.an-tgk { display:grid; grid-template-columns:minmax(0,1fr); gap:12px; }
.an-t { min-width:0; }
.an-t + .an-t { padding-top:12px; border-top:1px solid #eef2f6; }
.dark .an-t + .an-t { border-color:#1e293b; }
.an-t-h { display:flex; align-items:baseline; justify-content:space-between; gap:8px; white-space:nowrap; font-size:12px; font-weight:700; color:#334155; }
.an-t-h b { font-weight:800; color:#0f172a; }
.an-t-h small { font-size:11px; font-weight:600; color:#94a3b8; }
.dark .an-t-h { color:#cbd5e1; }
.dark .an-t-h b { color:#f1f5f9; }
.an-t-bar { height:7px; margin-top:5px; border-radius:999px; overflow:hidden; background:#eef2f6; }
.an-t-bar > i { display:block; height:100%; border-radius:999px; background:linear-gradient(90deg, var(--cp), var(--ca)); }
.dark .an-t-bar { background:#1e293b; }
.an-kls { display:grid; grid-template-columns:repeat(auto-fill, minmax(130px, 1fr)); gap:6px 12px; margin:8px 0 0; padding:0; list-style:none; }
.an-k { display:flex; align-items:center; gap:6px; min-width:0; font-size:11px; }
.an-k-nm { flex:none; min-width:24px; font-weight:800; color:#334155; }
.an-k-bar { flex:1; min-width:30px; height:6px; border-radius:999px; overflow:hidden; background:#eef2f6; }
.an-k-bar > .an-lp { height:100%; }
.an-k-jm { flex:none; min-width:18px; text-align:right; font-weight:800; color:#0f172a; }
.dark .an-k-nm { color:#cbd5e1; }
.dark .an-k-bar { background:#1e293b; }
.dark .an-k-jm { color:#f1f5f9; }
.an-kosong { padding:16px 0; text-align:center; font-size:13px; color:#94a3b8; }
.an-aksi { display:flex; flex-wrap:wrap; gap:8px; margin-top:14px; padding-top:12px; border-top:1px solid #eef2f6; }
.dark .an-aksi { border-color:#1e293b; }
.an-aksi a { display:inline-flex; align-items:center; gap:5px; min-height:32px; padding:6px 10px; border-radius:10px; border:1px solid #e2e8f0; font-size:11.5px; font-weight:700; color:#475569; }
.an-aksi a:hover { background:#f8fafc; }
.an-aksi a.is-utama { background:var(--cp); border-color:var(--cp); color:#fff; }
.an-aksi a.is-utama:hover { filter:brightness(1.05); }
.dark .an-aksi a { border-color:#334155; color:#cbd5e1; }
.dark .an-aksi a:hover { background:#1e293b; }
.dark .an-aksi a.is-utama { color:#fff; }
/* Panel lebar: komposisi di kiri, rincian tingkat di kanan. */
@container an-panel (min-width: 700px) {
    .an-isi.is-dua { grid-template-columns:230px minmax(0,1fr); gap:22px; align-items:start; }
    .an-isi.is-dua .an-label { display:none; }
}
/* Rincian cukup lebar: tingkat berjajar (kolom ~150px, membungkus bila tingkatnya banyak). */
@container an-tingkat (min-width: 450px) {
    .an-tgk { grid-template-columns:repeat(auto-fit, minmax(140px, 1fr)); gap:14px; }
    .an-t, .an-t + .an-t { padding:0 0 0 14px; border-top:0; border-left:1px solid #eef2f6; }
    .dark .an-t, .dark .an-t + .an-t { border-color:#1e293b; }
    .an-isi:not(.is-dua) .an-t:first-child { padding-left:0; border-left:0; }
    .an-kls { grid-template-columns:minmax(0,1fr); }
}
</style>
@endpush
@endonce

<section data-analisis-siswa class="an-pn mb-4 lg:mb-5 {{ $anLebar ?? '' }}" x-show="!editing" aria-labelledby="an-judul">
    <div class="an-head">
        <div class="min-w-0">
            <h2 id="an-judul" class="an-judul">Analisis Siswa</h2>
            <div class="an-sub">
                {{ $anAngka($anTotal) }} siswa &middot;
                @if($anKelola)<a href="{{ route('kelas.index') }}">{{ $anAngka($anData->count()) }} rombel</a>@else{{ $anAngka($anData->count()) }} rombel @endif &middot;
                {{ $anGrup->count() }} tingkat
            </div>
        </div>
        @if($anKelola)<a href="{{ route('siswa.index') }}" class="an-lihat">Lihat Semua &rarr;</a>@endif
    </div>

    <div @class(['an-isi', 'is-dua' => $anKomposisi && $anRincian])>
        @if($anKomposisi)
            <div class="an-komposisi">
                <div class="an-total"><b>{{ $anAngka($anTotal) }}</b><span>siswa aktif</span></div>
                <div class="an-lp" role="img" aria-label="{{ $anPersenL }}% laki-laki, {{ $anPersenP }}% perempuan">
                    @if($anL > 0)<i class="an-l" style="flex-grow:{{ $anL }};"></i>@endif
                    @if($anP > 0)<i class="an-p" style="flex-grow:{{ $anP }};"></i>@endif
                </div>
                <div class="an-leg">
                    <span><i class="an-dot" style="background:var(--cp)"></i>Laki-laki <b>{{ $anAngka($anL) }}</b><small>{{ $anPersenL }}%</small></span>
                    <span><i class="an-dot" style="background:#db7793"></i>Perempuan <b>{{ $anAngka($anP) }}</b><small>{{ $anPersenP }}%</small></span>
                </div>
            </div>
        @endif

        @if($anRincian)
            <div class="an-rinci">
                @if($anGrup->isEmpty())
                    <p class="an-kosong">Belum ada data kelas</p>
                @else
                    @if($anKomposisi)
                        <div class="an-label">{{ $anKelas ? 'Per tingkat & kelas' : 'Per tingkat' }}</div>
                    @endif
                    <div class="an-tgk">
                        @foreach($anGrup as $tingkat => $daftarKelas)
                            <div class="an-t">
                                <div class="an-t-h">
                                    <span>Tingkat {{ $tingkat }}</span>
                                    @if($anTingkat)
                                        <span data-tingkat-jumlah><b>{{ $anAngka($anPerTingkat[$tingkat]) }}</b> <small>siswa</small></span>
                                    @endif
                                </div>
                                @if($anTingkat)
                                    <div class="an-t-bar"><i style="width:{{ max((int) round($anPerTingkat[$tingkat] / $anMaxTingkat * 100), $anPerTingkat[$tingkat] > 0 ? 3 : 0) }}%;"></i></div>
                                @endif
                                @if($anKelas)
                                    <ul class="an-kls">
                                        @foreach($daftarKelas as $k)
                                            @php $jml = $anJumlah($k); @endphp
                                            <li class="an-k" title="{{ $k->tingkat }}{{ $k->kelas }}: {{ $jml }} siswa, {{ (int) $k->siswa_l_count }} laki-laki, {{ (int) $k->siswa_p_count }} perempuan">
                                                <span class="an-k-nm">{{ $k->tingkat }}{{ $k->kelas }}</span>
                                                <span class="an-k-bar" aria-hidden="true">
                                                    <span class="an-lp" style="width:{{ (int) round($jml / $anMaxKelas * 100) }}%;">
                                                        @if($k->siswa_l_count > 0)<i class="an-l" style="flex-grow:{{ (int) $k->siswa_l_count }};"></i>@endif
                                                        @if($k->siswa_p_count > 0)<i class="an-p" style="flex-grow:{{ (int) $k->siswa_p_count }};"></i>@endif
                                                    </span>
                                                </span>
                                                <b class="an-k-jm">{{ $anAngka($jml) }}</b>
                                            </li>
                                        @endforeach
                                    </ul>
                                @endif
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        @endif
    </div>

    @if($anKomposisi && $anKelola)
        <div class="an-aksi">
            <a href="{{ route('siswa.create') }}" class="is-utama"><i data-lucide="user-plus" class="w-3.5 h-3.5"></i> Tambah Siswa</a>
            <a href="{{ route('guru.create') }}"><i data-lucide="user-plus" class="w-3.5 h-3.5"></i> Tambah Guru</a>
            <a href="{{ route('kelas.setKelas') }}"><i data-lucide="layout-grid" class="w-3.5 h-3.5"></i> Set Kelas</a>
        </div>
    @endif
</section>
@endif
