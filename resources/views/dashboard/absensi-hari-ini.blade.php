{{-- Absensi siswa hari ini dibanding jumlah siswa. Butuh: $arRekap (status => jumlah), $arTotal. --}}
@php
    $arJumlah = collect(['hadir', 'izin', 'sakit', 'alpa'])->mapWithKeys(fn ($s) => [$s => (int) ($arRekap[$s] ?? 0)]);
    $arBelum = max(0, $arTotal - $arJumlah->sum());
    $arRincian = [['Izin', 'kh-izin-siswa', $arJumlah['izin']], ['Sakit', 'kh-sakit', $arJumlah['sakit']], ['Alpa', 'kh-alpa', $arJumlah['alpa']], ['Belum', 'rk-warna-belum', $arBelum]];
@endphp
<div class="rk-besar"><b class="rk-hadir">{{ number_format($arJumlah['hadir'], 0, ',', '.') }}</b><span class="rk-dari">/ {{ number_format($arTotal, 0, ',', '.') }}</span><span class="rk-ket">hadir hari ini</span></div>
<div class="rk-bar" aria-hidden="true">
    @foreach([['Hadir', 'kh-tepat', $arJumlah['hadir']], ...$arRincian] as [$label, $warna, $jumlah])@if($jumlah > 0)<span class="{{ $warna }}" style="flex-grow:{{ $jumlah }}"></span>@endif @endforeach
</div>
<div class="rk-sel is-empat" style="--n:4;margin-top:0">
    @foreach($arRincian as [$label, $warna, $jumlah])
    <div><div class="rk-h"><i class="rk-dot {{ $warna }}"></i>{{ $label }}</div><div class="rk-v {{ $label === 'Belum' && $jumlah > 0 ? 'rk-amber' : 'rk-slate' }}">{{ number_format($jumlah, 0, ',', '.') }}</div></div>
    @endforeach
</div>
