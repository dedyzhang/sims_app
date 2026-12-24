{{-- Absensi Saya (tendik, bendahara, dan staf lain yang tidak mengajar; admin: berjudul Hari Ini Saya lewat $prsJudul). $kehadiranSaya dari dashboard.blade. --}}
@include('dashboard.panel-css')
@php
    $prs = $kehadiranSaya['hariIni'];
    $prsTelat = $prs?->terlambat($kehadiranSaya['batas']);
    $prsJam = fn ($jam) => $jam ? str_replace(':', '.', substr($jam, 0, 5)) : '--.--';
@endphp
<section class="rk-pn h-full" aria-label="{{ $prsJudul ?? 'Absensi Saya' }}">
    <div class="rk-head">
        <div class="min-w-0"><h3 class="rk-judul">{{ $prsJudul ?? 'Absensi Saya' }}</h3><div class="rk-semester">{{ now()->locale('id')->isoFormat('dddd, D MMMM') }} &middot; batas masuk {{ $prsJam($kehadiranSaya['batas']) }}</div></div>
        <a href="{{ route('presensi-guru.self') }}" class="rk-lihat">Riwayat &rarr;</a>
    </div>
    <div class="rk-sel" style="--n:3">
        <div><div class="rk-h">Status</div>@include('dashboard.status-presensi')</div>
        <div><div class="rk-h">Masuk</div><div class="rk-v rk-slate">{{ $prsJam($prs?->jam_masuk) }}</div></div>
        <div><div class="rk-h">Pulang</div><div class="rk-v rk-slate">{{ $prsJam($prs?->jam_pulang) }}</div></div>
    </div>
</section>
