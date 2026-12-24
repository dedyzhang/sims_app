{{-- Pekerjaan yang menunggu: agenda belum divalidasi (izin manage_agenda); di dashboard kepala ($tlDisiplin) juga pengajuan poin/P3. --}}
@include('dashboard.panel-css')
<section class="rk-pn h-full" aria-label="Perlu Ditindaklanjuti">
    <div class="rk-head"><div class="min-w-0"><h3 class="rk-judul">Perlu Ditindaklanjuti</h3><div class="rk-semester">Pekerjaan yang menunggu</div></div></div>
    <div class="mt-2">
        @if(\App\Support\DashboardPanel::validasiAgenda($user))
        @include('dashboard.baris-menunggu', [
            'bmJudul' => 'Agenda menunggu validasi', 'bmKet' => 'Agenda mengajar guru', 'bmIkon' => 'clipboard-check', 'bmTaut' => 'Validasi',
            'bmJumlah' => \App\Models\Agenda::where('validasi', 'belum')->count(), 'bmUrl' => route('agenda.rekap'),
        ])
        @endif
        @if(($tlDisiplin ?? false) && \App\Support\DashboardPanel::pengajuanDisiplin($user))
        @include('dashboard.menunggu-disiplin')
        @endif
    </div>
</section>
