{{-- Kelas Saya Hari Ini: siapa pun yang tercatat sebagai wali kelas (relasi guru->walikelas, bukan nama peran). --}}
@include('dashboard.panel-css')
@php
    $ksKelas = $user->guru->walikelas->kelas;
    $ksNama = $ksKelas->tingkat . $ksKelas->kelas;
    $ksSiswa = \App\Models\Siswa::where('id_kelas', $ksKelas->uuid)->pluck('uuid');
    $ksAbsensi = \App\Support\ModulAktif::aktif('absensi');
    $ksDisiplin = \App\Support\ModulAktif::aktif('disiplin');
    if ($ksAbsensi) {
        $ksRekap = \App\Models\Absensi::whereDate('tanggal', now()->toDateString())->whereIn('id_siswa', $ksSiswa)
            ->selectRaw('status, count(*) as c')->groupBy('status')->pluck('c', 'status');
        $ksBelum = max(0, $ksSiswa->count() - $ksRekap->sum());
    }
    if ($ksDisiplin) {
        $ksPoin = \App\Models\Setting::get('jenis_aturan', 'p3') === 'poin';
        $ksPending = ($ksPoin ? \App\Models\PoinTemp::query() : \App\Models\P3Temp::query())->where('status', 'belum')->whereIn('id_siswa', $ksSiswa)->count();
        // Halaman persetujuan hanya untuk pemegang izin Mengelola Kedisiplinan; wali lain diarahkan ke poin kelasnya.
        $ksKelola = $user->canAccess('manage_disiplin');
    }
@endphp
<section class="rk-pn h-full" aria-label="Kelas Saya Hari Ini">
    <div class="rk-head">
        <div class="min-w-0"><h3 class="rk-judul">Kelas Saya Hari Ini</h3><div class="rk-semester">Kelas <b>{{ $ksNama }}</b> &middot; {{ $ksSiswa->count() }} siswa</div></div>
        <a href="{{ route('walikelas.siswa.index') }}" class="rk-lihat">Data kelas &rarr;</a>
    </div>
    <div class="rk-duo{{ $ksAbsensi ? ' is-dua' : '' }}">
        @if($ksAbsensi)
        <div><div class="rk-sub">Absensi kelas</div>@include('dashboard.absensi-hari-ini', ['arRekap' => $ksRekap, 'arTotal' => $ksSiswa->count()])</div>
        @endif
        <div>
            <div class="rk-sub">Perlu ditindaklanjuti</div>
            @if($ksDisiplin)
            @include('dashboard.baris-menunggu', [
                'bmJudul' => 'Pengajuan ' . ($ksPoin ? 'poin' : 'P3') . ' kelas ' . $ksNama, 'bmJumlah' => $ksPending, 'bmIkon' => 'inbox',
                'bmKet' => $ksKelola ? 'Menunggu persetujuan' : 'Menunggu persetujuan kesiswaan',
                'bmUrl' => $ksKelola ? route($ksPoin ? 'poin.temp.index' : 'p3.temp.index') : route($ksPoin ? 'poin.siswa.index' : 'p3.siswa.index', ['lingkup' => 'kelas']),
                'bmTaut' => $ksKelola ? 'Tinjau' : 'Lihat',
            ])
            @endif
            @if($ksAbsensi)
            @include('dashboard.baris-menunggu', [
                'bmJudul' => 'Belum absen', 'bmJumlah' => $ksBelum, 'bmIkon' => 'user-x', 'bmKet' => 'siswa belum tercatat hari ini',
                'bmBeres' => 'Semua siswa sudah tercatat', 'bmUrl' => route('absensi.index', ['kelas' => $ksKelas->uuid]), 'bmTaut' => 'Absensi',
            ])
            @endif
        </div>
    </div>
</section>
