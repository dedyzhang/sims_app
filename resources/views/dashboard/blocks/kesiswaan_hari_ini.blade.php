{{--
    Absensi seluruh siswa (izin Mengelola Absensi) + pengajuan poin/P3 (izin Mengelola Kedisiplinan).
    $khPengajuan = false (dashboard kepala): pengajuan tampil di panel Perlu Ditindaklanjuti.
--}}
@include('dashboard.panel-css')
@php
    $kesAbsensi = \App\Support\DashboardPanel::absensiSekolah($user);
    $kesPengajuan = ($khPengajuan ?? true) && \App\Support\DashboardPanel::pengajuanDisiplin($user);
    $kesJudul = $kesAbsensi && $kesPengajuan ? 'Kesiswaan Hari Ini' : ($kesAbsensi ? 'Absensi Siswa Hari Ini' : 'Pengajuan Kedisiplinan');
@endphp
<section class="rk-pn h-full" aria-label="{{ $kesJudul }}">
    <div class="rk-head">
        <div class="min-w-0"><h3 class="rk-judul">{{ $kesJudul }}</h3><div class="rk-semester">{{ number_format($totalSiswa, 0, ',', '.') }} siswa aktif</div></div>
        @if($kesAbsensi)<a href="{{ route('absensi.rekap') }}" class="rk-lihat">Rekap absensi &rarr;</a>@endif
    </div>
    <div class="rk-duo{{ $kesAbsensi && $kesPengajuan ? ' is-dua' : '' }}">
        @if($kesAbsensi)
        <div>@include('dashboard.absensi-hari-ini', [
            'arRekap' => \App\Models\Absensi::whereDate('tanggal', now()->toDateString())->selectRaw('status, count(*) as c')->groupBy('status')->pluck('c', 'status'),
            'arTotal' => $totalSiswa,
        ])</div>
        @endif
        @if($kesPengajuan)<div>@if($kesAbsensi)<div class="rk-sub">Perlu ditindaklanjuti</div>@endif @include('dashboard.menunggu-disiplin')</div>@endif
    </div>
</section>
