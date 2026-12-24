{{-- Hari Ini siswa; untuk orang tua menampilkan nama & kelas anak. --}}
@include('dashboard.panel-css')
<section class="rk-pn h-full" aria-label="Hari Ini">
    <div class="rk-head">
        <div class="min-w-0"><h3 class="rk-judul">Hari Ini</h3>
            <div class="rk-semester">@if(auth()->user()->access === 'orangtua')<b>{{ $siswa->nama }}{{ $siswa->kelas ? ' · ' . $siswa->kelas->tingkat . $siswa->kelas->kelas : '' }}</b>@else {{ now()->locale('id')->isoFormat('dddd, D MMMM') }} @endif</div></div>
        @if($streakHadir >= 2)<span class="rk-chip" title="Hadir berturut-turut">🔥 {{ $streakHadir }} hari</span>@endif
    </div>
    <div class="rk-sel" style="--n:2">
        <div>
            <div class="rk-h">Absensi</div>
            @if($absensiHariIni)
            <div class="rk-v {{ ['hadir' => 'rk-emerald', 'izin' => 'rk-amber', 'sakit' => 'rk-blue', 'alpa' => 'rk-rose'][$absensiHariIni->status] ?? 'rk-slate' }}">{{ \App\Models\Absensi::STATUS[$absensiHariIni->status] ?? $absensiHariIni->status }}</div>
            @if($absensiHariIni->status === 'hadir' && $absensiHariIni->jam_masuk)<div class="rk-s">Masuk {{ substr($absensiHariIni->jam_masuk, 0, 5) }}</div>@endif
            @else
            <div class="rk-v" style="color:#94a3b8">Belum</div><div class="rk-s">Belum absen hari ini</div>
            @endif
        </div>
        <div>
            <div class="rk-h">Kehadiran bulan ini</div>
            @if($persenHadir !== null)
            <div class="rk-v {{ $persenHadir >= 90 ? 'rk-emerald' : ($persenHadir >= 75 ? 'rk-amber' : 'rk-rose') }}">{{ $persenHadir }}%</div>
            <div class="rk-bar" aria-hidden="true"><span class="{{ $persenHadir >= 90 ? 'rk-warna-tepat' : ($persenHadir >= 75 ? 'rk-warna-terlambat' : 'rk-warna-tidak-hadir') }}" style="width:{{ $persenHadir }}%"></span></div>
            @else
            <div class="rk-v" style="color:#94a3b8">&ndash;</div><div class="rk-s">Belum ada catatan</div>
            @endif
        </div>
    </div>
</section>
