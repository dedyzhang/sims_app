{{--
    Kalender kehadiran satu bulan (selebar panel) + bilah proporsi + legenda. Dipakai staf, siswa & orang tua.
    Butuh: $khHari = daftar ['tanggal' (Carbon), 'warna' (kelas kh-*|null), 'jam' (teks kecil|null), 'teks', 'redup'],
           $khOffset (sel kosong sebelum tanggal 1), $khLegenda = daftar [label, kelas warna, jumlah], $khPetunjuk.
--}}
@php $khTotal = array_sum(array_column($khLegenda, 2)); @endphp
<div x-data="{ day: null, detail: @js($khPetunjuk) }">
    <div class="kh-kal" role="group" aria-label="Kalender {{ $khHari[0]['tanggal']->isoFormat('MMMM Y') }}">
        @foreach(['S', 'S', 'R', 'K', 'J', 'S', 'M'] as $h)<i aria-hidden="true">{{ $h }}</i>@endforeach
        @for($i = 0; $i < $khOffset; $i++)<span></span>@endfor
        @foreach($khHari as $h)
        @php $khTgl = $h['tanggal']; @endphp
        <button type="button" @class(['kh-tgl', $h['warna'] => $h['warna'], 'is-redup' => $h['redup'], 'is-kini' => $khTgl->isToday()])
            aria-label="{{ $h['teks'] }}" @if($khTgl->isToday()) aria-current="date" @endif
            aria-pressed="false" :aria-pressed="day === {{ $khTgl->day }}"
            @click="day = {{ $khTgl->day }}; detail = $el.getAttribute('aria-label')">{{ $khTgl->day }}@if($h['jam'])<small>{{ $h['jam'] }}</small>@endif</button>
        @endforeach
    </div>
    <p class="kh-ket" role="status" x-text="detail">{{ $khPetunjuk }}</p>
    @if($khTotal > 0)
    <div class="rk-bar" aria-hidden="true">
        @foreach($khLegenda as [$label, $warna, $jumlah])@if($jumlah > 0)<span class="{{ $warna }}" style="flex-grow:{{ $jumlah }}"></span>@endif @endforeach
    </div>
    @endif
    <div class="kh-leg{{ $khTotal > 0 ? '' : ' mt-3' }}">
        @foreach($khLegenda as [$label, $warna, $jumlah])<div><i class="rk-dot {{ $warna }}"></i>{{ $label }}<b>{{ $jumlah }}</b></div>@endforeach
    </div>
</div>
