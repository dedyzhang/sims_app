<h3 class="text-base font-bold text-slate-800 dark:text-slate-100">Lembar soal</h3>
@include('perangkat-online.lembar.identitas')
<div class="sp-gulirx" tabindex="0" role="region" aria-label="Tabel soal">
<table class="sp-lembar" style="min-width:520px">
    <thead><tr><th style="width:44px">No</th><th>Soal</th><th style="width:150px">Kunci jawaban</th></tr></thead>
    <tbody>
        @forelse($daftar as $i => $s)
        <tr>
            <td>{{ $i + 1 }}</td>
            {{-- Isi soal sudah dibersihkan RichText::clean / e() saat disalin; dibersihkan lagi saat tampil. --}}
            <td class="sp-isisoal">
                <div>{!! \App\Support\RichText::clean($s->soal['teks'] ?? '') !!}</div>
                @if(! empty($s->soal['opsi']))<ol class="sp-opsi" type="A">@foreach($s->soal['opsi'] as $o)<li>{!! \App\Support\RichText::clean($o) !!}</li>@endforeach</ol>@endif
                @if(! empty($s->soal['kiri']))
                <div class="sp-pasang">
                    <ol type="1">@foreach($s->soal['kiri'] as $o)<li>{!! \App\Support\RichText::clean($o) !!}</li>@endforeach</ol>
                    <ol type="a">@foreach($s->soal['kanan'] as $o)<li>{!! \App\Support\RichText::clean($o) !!}</li>@endforeach</ol>
                </div>
                @endif
            </td>
            <td class="whitespace-pre-line">{{ $s->kunci }}</td>
        </tr>
        @empty
        <tr><td colspan="3">Belum ada soal.</td></tr>
        @endforelse
    </tbody>
</table>
</div>
