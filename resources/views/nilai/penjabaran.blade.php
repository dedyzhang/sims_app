@extends('layouts.app')
@section('title', 'Nilai Penjabaran')

@section('content')
@include('nilai._tabs')
@include('nilai._autosave')

<div class="mt-5">
    @include('nilai._terkunci')
    @if($siswas->isEmpty())
    <div class="card p-12 text-center text-slate-400"><i data-lucide="user-x" class="w-12 h-12 mx-auto mb-3 opacity-30"></i><p class="font-medium">Belum ada siswa di kelas ini.</p></div>
    @elseif($komponen->isEmpty())
    <div class="card p-12 text-center text-slate-400">
        <i data-lucide="list-x" class="w-12 h-12 mx-auto mb-3 opacity-30"></i>
        <p class="font-medium">Mata pelajaran ini belum diatur punya nilai penjabaran.</p>
        <p class="text-sm mt-1">Admin dapat mengaturnya di <b>Pengaturan → Nilai Penjabaran</b>.</p>
    </div>
    @else
    <div class="card overflow-hidden">
        <div class="flex items-start gap-2 px-4 py-2.5 border-b border-slate-100 dark:border-slate-700 text-xs text-slate-400">
            <i data-lucide="info" class="w-3.5 h-3.5 mt-0.5 flex-shrink-0"></i>
            <span>Rincian nilai penjabaran (0–100) — <b class="text-emerald-600">tersimpan otomatis</b> saat pindah sel.
                @if($komponenHitung->isNotEmpty())
                    <b>Jumlah</b> &amp; <b>Rata-rata</b> di halaman ini dihitung dari komponen bertanda <b>Σ</b>
                    ({{ $komponenHitung->pluck('nama')->join(', ') }}); rata-rata hanya dari yang sudah diisi.
                    Di rapor, Jumlah &amp; Rata-rata tetap dari semua komponen.
                @else
                    Admin belum memilih komponen yang dijumlahkan &amp; dirata-rata untuk halaman ini.
                @endif
            </span>
        </div>
        <div class="table-responsive">
            <table class="data-table grid-bordered">
                <thead>
                    <tr>
                        <th class="text-center w-12 sticky-col-no">No</th>
                        <th class="text-left sticky-col-nama">Nama Siswa</th>
                        @foreach($komponen as $k)
                        <th class="text-center col-nilai" title="{{ $k->nama }}{{ $k->dihitung ? ' — ikut Jumlah & Rata-rata' : '' }}">{{ $k->nama }}@if($k->dihitung && $komponenHitung->count() < $komponen->count())<sup class="text-primary font-bold ml-0.5">Σ</sup>@endif</th>
                        @endforeach
                        @if($komponenHitung->isNotEmpty())
                        <th class="text-center col-nilai" title="Jumlah komponen bertanda Σ">Jumlah</th>
                        <th class="text-center col-nilai" title="Rata-rata komponen bertanda Σ yang sudah diisi">Rata-rata</th>
                        @endif
                    </tr>
                </thead>
                <tbody>
                    @foreach($siswas as $i => $s)
                    <tr>
                        <td class="text-center text-slate-400 sticky-col-no">{{ $i + 1 }}</td>
                        <td class="font-medium text-slate-700 dark:text-slate-200 sticky-col-nama">{{ $s->nama }}</td>
                        @foreach($komponen as $ki => $k)
                        <td class="text-center col-nilai">
                            <div class="nilai-cell" contenteditable="{{ ($terkunci || !empty($readOnly)) ? 'false' : 'true' }}" inputmode="numeric" data-col="{{ $ki }}" data-kkm="{{ $kktp }}"
                                 data-siswa="{{ $s->uuid }}" data-hitung="{{ $k->dihitung ? 1 : 0 }}"
                                 data-url="{{ route('nilai.penjabaran.cell', $ngajar->uuid) }}"
                                 data-body='@json(["id_komponen" => $k->uuid, "id_siswa" => $s->uuid])'>{{ isset($skor[$k->uuid][$s->uuid]) ? (int) $skor[$k->uuid][$s->uuid] : '' }}</div>
                        </td>
                        @endforeach
                        @if($komponenHitung->isNotEmpty())
                        @php
                            // Nilai awal (sama dgn hitungan JS di bawah): hanya komponen Σ yg terisi.
                            $isi = $komponenHitung->map(fn ($k) => $skor[$k->uuid][$s->uuid] ?? null)->filter(fn ($v) => $v !== null);
                            $jml = $isi->isEmpty() ? null : (int) $isi->sum();
                            $rata = $isi->isEmpty() ? null : round($jml / $isi->count(), 2);
                        @endphp
                        <td class="text-center col-nilai font-bold text-slate-700 dark:text-slate-200 bg-slate-50/70 dark:bg-slate-700/30">
                            <span class="penj-jml" data-siswa="{{ $s->uuid }}">{{ $jml ?? '–' }}</span>
                        </td>
                        <td class="text-center col-nilai font-bold text-slate-700 dark:text-slate-200 bg-slate-50/70 dark:bg-slate-700/30 {{ $rata !== null && $rata < $kktp ? 'avg-below' : '' }}">
                            <span class="penj-rata" data-siswa="{{ $s->uuid }}" data-kkm="{{ $kktp }}">{{ $rata ?? '–' }}</span>
                        </td>
                        @endif
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
    @endif
</div>
@endsection

@if($komponenHitung->isNotEmpty() && $siswas->isNotEmpty())
@push('scripts')
<script>
    // Jumlah & Rata-rata per siswa dari komponen bertanda Σ (data-hitung="1"), hanya sel terisi.
    // Dihitung ulang saat mengetik & setelah pindah sel — murni di browser, tanpa request ke server.
    (function () {
        function hitungBaris(siswa) {
            let jml = 0, n = 0;
            document.querySelectorAll('.nilai-cell[data-hitung="1"][data-siswa="' + siswa + '"]').forEach(c => {
                const v = (c.textContent || '').replace(/[^0-9]/g, '');
                if (v !== '') { jml += Math.min(100, parseInt(v, 10)); n++; }
            });
            const elJml = document.querySelector('.penj-jml[data-siswa="' + siswa + '"]');
            const elRata = document.querySelector('.penj-rata[data-siswa="' + siswa + '"]');
            if (!elJml || !elRata) return;
            const rata = n ? Math.round((jml / n) * 100) / 100 : null;
            elJml.textContent = n ? jml : '–';
            elRata.textContent = rata === null ? '–' : rata;
            const kkm = parseInt(elRata.dataset.kkm || '', 10);
            elRata.closest('td').classList.toggle('avg-below', rata !== null && !isNaN(kkm) && rata < kkm);
        }
        const kenaHitung = el => el && el.classList && el.classList.contains('nilai-cell') && el.dataset.hitung === '1';
        document.addEventListener('input', e => { if (kenaHitung(e.target)) hitungBaris(e.target.dataset.siswa); });
        document.addEventListener('focusout', e => {
            if (kenaHitung(e.target)) setTimeout(() => hitungBaris(e.target.dataset.siswa), 0);
        });
    })();
</script>
@endpush
@endif
