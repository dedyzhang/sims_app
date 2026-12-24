{{-- Jadwal mengajar hari ini; jam beruntun kelas+mapel sama digabung. Data dibaca sekali di dashboard.blade. --}}
@include('dashboard.panel-css')
@php
    $jdMnt = fn ($jam) => (int) substr($jam, 0, 2) * 60 + (int) substr($jam, 3, 2);
    $jdTotal = $guruJadwals->sum(fn ($j) => max(0, $jdMnt($j->jam_selesai) - $jdMnt($j->jam_mulai)));
    $jdPertama = []; // Form agenda memakai JP pertama per kelas dan mapel.
    $jdBaris = array_map(function (array $b) use (&$jdPertama, $guruAgdTerisiKeys) {
        ['awal' => $j, 'akhir' => $akhir] = $b;
        $slot = $j->id_kelas . '|' . $j->id_pelajaran;
        $jdPertama[$slot] ??= $j->uuid;
        $terisi = $guruAgdTerisiKeys?->contains($slot);

        return $b + [
            'judul' => $j->pelajaran?->nama ?? ($j->keterangan ?: 'Mata pelajaran'),
            'sub' => ['Kelas ' . ($j->kelas ? $j->kelas->tingkat . $j->kelas->kelas : '-') . ' · JP ' . $j->jam_ke . ($akhir !== $j ? '–' . $akhir->jam_ke : '')],
            'agenda' => $terisi === true ? true : ($terisi === false && $j->id_pelajaran ? route('agenda.create', ['jadwal' => $jdPertama[$slot]]) : null),
        ];
    }, \App\Support\JadwalGabung::baris($guruJadwals));
@endphp
<section class="rk-pn h-full" aria-label="Jadwal Mengajar Hari Ini">
    <div class="rk-head">
        <div class="min-w-0">
            <h3 class="rk-judul">Jadwal Mengajar Hari Ini</h3>
            @if($guruJadwals->isNotEmpty())
            <div class="rk-semester">{{ $guruJadwals->count() }} jam pelajaran &middot; {{ $guruJadwals->pluck('id_kelas')->filter()->unique()->count() }} kelas &middot; {{ trim((intdiv($jdTotal, 60) ? intdiv($jdTotal, 60) . ' jam ' : '') . ($jdTotal % 60 ? $jdTotal % 60 . ' menit' : '')) }}</div>
            @endif
        </div>
        <span class="rk-chip">{{ \App\Models\Jadwal::HARI[$guruJdwHari] ?? 'Minggu' }}</span>
    </div>
    @if($guruJadwals->isEmpty())
    <div class="rk-kosong"><i data-lucide="coffee" class="w-7 h-7 opacity-50" aria-hidden="true"></i>Tidak ada jadwal mengajar hari ini.<small>Waktu yang tepat untuk menyiapkan materi berikutnya.</small></div>
    @else
    @include('dashboard.daftar-jadwal')
    @endif
</section>
