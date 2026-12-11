{{-- Tautan pelaporan konten AI (kebijakan Google Play AI-Generated Content). Pakai: @include('partials.lapor-ai', ['fitur' => 'Nama Fitur']) --}}
<a href="{{ \App\Support\LaporanAi::url($fitur) }}" class="inline-flex items-center gap-1 text-xs text-slate-500 hover:text-rose-600 underline">
    <i data-lucide="flag" class="w-3.5 h-3.5"></i> Laporkan hasil AI
</a>
