@include('dashboard.panel-css')
<section class="rk-pn h-full" aria-label="Papan Peringkat Sekolah">
    <h3 class="rk-judul">Papan Peringkat Sekolah</h3>
    @if($podium && $podium->isNotEmpty())
    <div class="rk-semester">Poin kedisiplinan tertinggi</div>
    <div class="rk-pod">
        {{-- Tampil perak, emas, perunggu --}}
        @foreach([1 => '🥈', 0 => '🥇', 2 => '🥉'] as $idx => $medali)
        @if($r = $podium[$idx] ?? null)
        <div @class(['is-satu' => $idx === 0])><span class="rk-pod-m" role="img" aria-label="Peringkat {{ $idx + 1 }}">{{ $medali }}</span><span class="rk-pod-n">{{ $r['siswa']->nama }}</span><small>{{ $r['siswa']->kelas ? $r['siswa']->kelas->tingkat . $r['siswa']->kelas->kelas : '-' }} &middot; <b>{{ $r['sisa'] }}</b> poin</small></div>
        @else<span></span>@endif
        @endforeach
    </div>
    @else
    <div class="rk-kosong">Belum ada data peringkat.</div>
    @endif
</section>
