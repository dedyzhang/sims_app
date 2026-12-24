{{--
    Daftar jadwal hari ini; jam yang sedang berlangsung disorot warna tema. Status dihitung di browser (tanpa request).
    Butuh: $jdBaris = daftar ['awal', 'akhir', 'judul', 'sub' (list teks), 'agenda' (null | true = terisi | URL isi agenda)].
--}}
@php $jdMenit = fn ($jam) => $jam ? (int) substr($jam, 0, 2) * 60 + (int) substr($jam, 3, 2) : null; @endphp
<ol class="rk-jd" aria-label="Urutan jadwal pelajaran" x-data="{
        now: 0,
        tick(d = new Date()) { this.now = ((d.getUTCHours() + 7) % 24) * 60 + d.getUTCMinutes(); },
        status(a, b) { return this.now >= b ? 'done' : (this.now >= a ? 'live' : 'next'); },
        firstNext() { return [...this.$root.querySelectorAll('[data-start]')].map(e => +e.dataset.start).find(s => s > this.now); },
     }" x-init="tick()" @sims-minute.window="tick($event.detail)">
    @foreach($jdBaris as $b)
    @php
        $mulai = $jdMenit($b['awal']->jam_mulai);
        $selesai = $jdMenit($b['akhir']->jam_selesai);
        $adaJam = $mulai !== null && $selesai !== null;
    @endphp
    <li @if($adaJam) data-start="{{ $mulai }}" :class="'is-' + status({{ $mulai }}, {{ $selesai }})" @endif>
        <div class="rk-jd-jam">{{ $b['awal']->jam_mulai ? substr($b['awal']->jam_mulai, 0, 5) : '--:--' }}@if($b['akhir']->jam_selesai)<small>{{ substr($b['akhir']->jam_selesai, 0, 5) }}</small>@endif</div>
        <div class="rk-jd-isi min-w-0"><b>{{ $b['judul'] }}</b>@foreach(array_filter($b['sub']) as $sub)<span>{{ $sub }}</span>@endforeach</div>
        <div class="rk-jd-st">
            @if($adaJam)
            <span x-cloak x-show="status({{ $mulai }}, {{ $selesai }}) === 'live'" class="rk-bdg is-live">Berlangsung</span>
            <span x-cloak x-show="status({{ $mulai }}, {{ $selesai }}) === 'done'">Selesai</span>
            <span x-cloak x-show="status({{ $mulai }}, {{ $selesai }}) === 'next' && firstNext() === {{ $mulai }}" class="rk-bdg is-next">Berikutnya</span>
            @endif
            @if(($b['agenda'] ?? null) === true)
            <span class="rk-emerald">✓ Agenda terisi</span>
            @elseif($b['agenda'] ?? null)
            <a href="{{ $b['agenda'] }}" class="rk-taut">Isi agenda</a>
            @endif
        </div>
    </li>
    @endforeach
</ol>
