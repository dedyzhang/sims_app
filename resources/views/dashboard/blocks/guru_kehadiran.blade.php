{{-- Kehadiran Saya: kalender bulan berjalan semua guru/tendik/admin/kepala. $kehadiranSaya = KehadiranGuru::bulanIni() dari dashboard.blade. --}}
@include('dashboard.panel-css')
@php $kh = $kehadiranSaya; $khTelat = $kh['jumlah']['telat']; @endphp
<section class="rk-pn h-full" data-kehadiran-saya aria-label="Kehadiran Saya">
    <div class="rk-head">
        <div class="min-w-0">
            <h3 class="rk-judul">Kehadiran Saya &middot; {{ now()->locale('id')->isoFormat('MMMM') }}</h3>
            <div class="rk-semester">
                @if($kh['tercatat'] > 0)<b>{{ $kh['hadir'] }}</b> dari {{ $kh['tercatat'] }} hari hadir &middot; <strong class="{{ $khTelat ? 'rk-amber' : 'rk-emerald' }}">{{ $khTelat ? $khTelat.' kali terlambat' : 'tidak pernah terlambat' }}</strong>
                @else Belum ada catatan bulan ini @endif
            </div>
        </div>
        <a href="{{ route('presensi-guru.self') }}" class="rk-lihat">Riwayat &rarr;</a>
    </div>
    @include('dashboard.kalender-hadir', [
        'khHari' => $kh['hari'], 'khOffset' => $kh['offset'],
        'khPetunjuk' => 'Ketuk tanggal untuk melihat jam masuk dan keterangannya.',
        'khLegenda' => collect(\App\Support\KehadiranGuru::KODE)->map(fn ($k, $kode) => [$k[0], $k[1], $kh['jumlah'][$kode]])->values()->all(),
    ])
</section>
