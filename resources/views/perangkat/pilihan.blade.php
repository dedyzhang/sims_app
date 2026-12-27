@include('perangkat-online.gaya')
<div class="flex gap-1.5 flex-wrap" role="group" aria-label="Yang ditampilkan">
    @foreach(['disahkan' => 'Disahkan di aplikasi', 'unggahan' => 'Berkas unggahan'] as $k => $n)
    <a href="{{ route('perangkat.index', $k === 'unggahan' ? ['tampil' => $k] : []) }}" @if($k === $aktif) aria-current="true" @endif class="sp-btn {{ $k === $aktif ? 'sp-on' : '' }}">{{ $n }}</a>
    @endforeach
</div>
