<h2 class="text-lg font-bold text-slate-800 dark:text-slate-100">Alur tujuan pembelajaran</h2>
<p class="text-sm text-slate-600 dark:text-slate-300 mt-0.5">Mengikuti urutan materi.@if($ubah) Untuk mengubah urutan, naikkan atau turunkan materinya di <a class="underline" href="{{ $url('tujuan') }}">Materi dan tujuan</a>. Singkatan di depan kode bisa diganti di <a class="underline" href="{{ $url('identitas') }}">Identitas dan CP</a>.@endif</p>
@foreach($namaSem as $s => $n)
<h3 class="font-bold text-slate-800 dark:text-slate-100 mt-5">Semester {{ $n }}</h3>
@if($h->tp($s)->isEmpty())
<p class="text-sm text-slate-500 dark:text-slate-400 mt-1">Belum ada tujuan di semester ini.</p>
@else
<ol class="sp-alur">
    @foreach($h->materi($s)->filter(fn ($m) => $m->tp->isNotEmpty()) as $m)
    <li><strong>{{ $m->nama ?: 'Materi tanpa nama' }}</strong><small>{{ $m->tp->map(fn ($t) => $kode[$t->uuid])->join(', ') }}</small><small>{{ $m->tp->sum('jp') }} JP</small></li>
    @endforeach
</ol>
@endif
@endforeach
@push('styles')
<style>
.sp-alur { display:flex; flex-wrap:wrap; gap:14px 30px; margin-top:10px; }
.sp-alur li { position:relative; width:176px; padding:10px 13px; border-radius:11px; font-size:.875rem; line-height:1.35; color:#1e293b; background:color-mix(in srgb, var(--cp) 12%, #fff); overflow-wrap:anywhere; }
.sp-alur small { display:block; margin-top:3px; font-size:.75rem; color:#475569; }
.sp-alur li:not(:last-child)::after { content:""; position:absolute; left:calc(100% + 7px); top:50%; width:9px; height:9px; border-top:2px solid var(--cp); border-right:2px solid var(--cp); transform:translateY(-50%) rotate(45deg); }
.dark .sp-alur li { background:color-mix(in srgb, var(--cp) 25%, #0f172a); color:#fff; }
.dark .sp-alur small { color:#cbd5e1; }
@media (max-width:520px) {
    .sp-alur { flex-direction:column; gap:26px; }
    .sp-alur li { width:100%; }
    .sp-alur li:not(:last-child)::after { left:50%; top:calc(100% + 6px); transform:translateX(-50%) rotate(135deg); }
}
</style>
@endpush
