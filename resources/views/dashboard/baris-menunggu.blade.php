{{-- Satu pekerjaan yang menunggu. Butuh: $bmJudul, $bmKet, $bmJumlah, $bmUrl (null = tanpa tautan), $bmTaut, $bmIkon; opsional $bmBeres. --}}
<div class="rk-baris">
    <span class="rk-baris-ikon{{ $bmJumlah > 0 ? '' : ' is-beres' }}"><i data-lucide="{{ $bmJumlah > 0 ? $bmIkon : 'check' }}" class="w-[17px] h-[17px]" aria-hidden="true"></i></span>
    <div class="rk-baris-isi"><b>{{ $bmJudul }}</b><span>{{ $bmJumlah > 0 ? $bmKet : ($bmBeres ?? 'Tidak ada yang menunggu') }}</span></div>
    @if($bmJumlah > 0)<b class="rk-baris-n">{{ number_format($bmJumlah, 0, ',', '.') }}</b>@endif
    @if($bmUrl)<a href="{{ $bmUrl }}" class="rk-lihat">{{ $bmTaut }} &rarr;</a>@endif
</div>
