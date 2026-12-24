{{-- Hari Ini Saya: absensi + agenda guru. Data ($kehadiranSaya, $guruJadwals, $guruAgdTerisiKeys) dibaca sekali di dashboard.blade. --}}
@include('dashboard.panel-css')
@php
    $prs = $kehadiranSaya['hariIni'] ?? null;
    $prsTelat = $prs?->terlambat($kehadiranSaya['batas']);
    $prsJam = fn ($jam) => $jam ? str_replace(':', '.', substr($jam, 0, 5)) : '--.--';
    $agdSlot = $agendaAktif && $guruJdwHari <= 6
        ? $guruJadwals->whereNotNull('id_pelajaran')->unique(fn ($j) => $j->id_kelas . '|' . $j->id_pelajaran)
        : collect();
    $agdKosong = $agdSlot->reject(fn ($j) => ($guruAgdTerisiKeys ?? collect())->contains($j->id_kelas . '|' . $j->id_pelajaran));
    $agdTerisi = $agdSlot->count() - $agdKosong->count();
    $agdNama = $agdKosong->map(fn ($j) => $j->relationLoaded('kelas') && $j->kelas ? $j->kelas->tingkat . $j->kelas->kelas : null)->filter()->unique()->values();
@endphp
<section class="rk-pn h-full" aria-label="Hari Ini Saya">
    <div class="rk-head">
        <div class="min-w-0"><h3 class="rk-judul">Hari Ini Saya</h3><div class="rk-semester">{{ now()->locale('id')->isoFormat('dddd, D MMMM') }}</div></div>
        @if($kehadiranSaya)<a href="{{ route('presensi-guru.self') }}" class="rk-lihat">Riwayat &rarr;</a>@endif
    </div>
    <div class="rk-sel" style="--n:{{ (int) (bool) $kehadiranSaya + (int) $agendaAktif }}">
        @if($kehadiranSaya)
        <div>
            <div class="rk-h">Absensi</div>
            @include('dashboard.status-presensi')
            @if($prs?->status === 'hadir')<div class="rk-s">Masuk {{ $prsJam($prs->jam_masuk) }} &middot; pulang {{ $prsJam($prs->jam_pulang) }}</div>
            @elseif(! $prs)<div class="rk-s">Batas masuk {{ $prsJam($kehadiranSaya['batas']) }}</div>@endif
        </div>
        @endif
        @if($agendaAktif)
        <div>
            <div class="rk-h">Agenda</div>
            @if($agdSlot->isEmpty())
            <div class="rk-v" style="color:#94a3b8">&ndash;</div><div class="rk-s">Tidak ada agenda yang perlu diisi hari ini</div>
            @else
            <div class="rk-v {{ $agdKosong->isEmpty() ? 'rk-emerald' : 'rk-slate' }}">{{ $agdTerisi }} <small>/ {{ $agdSlot->count() }} terisi</small></div>
            <div class="rk-bar" role="progressbar" aria-valuemin="0" aria-valuemax="{{ $agdSlot->count() }}" aria-valuenow="{{ $agdTerisi }}" aria-label="Agenda terisi"><span class="{{ $agdKosong->isEmpty() ? 'rk-warna-tepat' : 'rk-warna-terlambat' }}" style="width:{{ (int) round($agdTerisi / $agdSlot->count() * 100) }}%"></span></div>
            <div class="rk-s">{{ $agdKosong->isEmpty() ? 'Semua agenda sudah terisi' : 'Belum diisi' . ($agdNama->isNotEmpty() ? ': Kelas ' . $agdNama->join(', ', ' dan ') : ' ' . $agdKosong->count() . ' kelas') }}</div>
            @endif
        </div>
        @endif
    </div>
    @if($agdKosong->isNotEmpty())
    <a href="{{ route('agenda.create') }}" class="rk-tombol">Isi agenda <i data-lucide="arrow-right" class="w-3.5 h-3.5" aria-hidden="true"></i></a>
    @elseif($agdSlot->isNotEmpty())
    <a href="{{ route('agenda.index') }}" class="rk-lihat mt-3">Lihat agenda &rarr;</a>
    @endif
</section>
