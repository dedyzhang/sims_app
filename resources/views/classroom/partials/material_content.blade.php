{{-- Isi materi (dipakai di tampilan normal & mode terkunci). Var: $material, $canManage --}}
@php $fmt = fn ($b) => ($b = (int) $b) >= 1048576 ? round($b / 1048576, 1) . ' MB' : ($b >= 1024 ? round($b / 1024) . ' KB' : $b . ' B'); @endphp
<div x-data="filePreviewModal()">
<div class="flex flex-wrap items-start gap-3">
    <div class="w-11 h-11 rounded-xl flex items-center justify-center flex-shrink-0" style="background:color-mix(in srgb, var(--cp) 14%, transparent)"><i data-lucide="book-open" class="w-6 h-6" style="color:var(--cp)"></i></div>
    <div class="min-w-0 flex-1">
        <div class="flex items-center gap-2 flex-wrap">
            @if(!$material->is_published)<span class="text-[11px] px-2 py-0.5 rounded bg-amber-100 text-amber-700">Draf</span>@endif
            <h1 class="min-w-0 text-xl font-bold text-slate-800 dark:text-slate-100 flex items-center gap-2">
                <span class="min-w-0 break-words">{{ $material->title }}</span>
                @if($material->is_locked)<i data-lucide="lock" class="w-4 h-4 shrink-0 text-amber-500"></i>@endif
            </h1>
        </div>
        <p class="text-xs text-slate-400 mt-1">{{ $material->uploader?->displayName() }} &bull; {{ $material->created_at?->locale('id')->diffForHumans() }}</p>
    </div>
    @if($canManage)
    <div class="w-full sm:w-auto flex flex-wrap items-center gap-1">
        @if(!$material->is_published)<button type="button" @click.prevent.stop="fetch('{{ route('classroom.material.publish', $material) }}', {method: 'POST', headers: {'X-CSRF-TOKEN': '{{ csrf_token() }}'}}).then(()=>window.location.reload())" class="p-2 rounded-lg border border-slate-200 dark:border-slate-600 text-emerald-500 hover:text-emerald-600 hover:bg-emerald-50 dark:hover:bg-emerald-900/30" title="Terbitkan Materi"><i data-lucide="send" class="w-4 h-4"></i></button>@endif
        <a href="{{ route('classroom.material.edit', $material) }}" class="p-2 rounded-lg border border-slate-200 dark:border-slate-600 text-slate-400 hover:text-primary"><i data-lucide="pencil" class="w-4 h-4"></i></a>
        <form class="inline" method="POST" action="{{ route('classroom.material.destroy', ['material' => $material->uuid, 'class' => $classroom->uuid]) }}" onsubmit="return confirmAction(this, 'Hapus materi ini?', 'red')">
            @csrf
            @method('DELETE')
            <button class="p-2 rounded-lg border border-slate-200 dark:border-slate-600 text-slate-400 hover:text-rose-600" title="Hapus Materi">
                <i data-lucide="trash-2" class="w-4 h-4"></i>
            </button>
        </form>
    </div>
    @endif
</div>

@if($material->classrooms->count() > 1 && $canManage)
<div class="flex flex-wrap items-center gap-1.5 mt-3 text-xs text-slate-400">
    <i data-lucide="link" class="w-3.5 h-3.5"></i> Tampil di:
    @foreach($material->classrooms as $rc)<span class="px-2 py-0.5 rounded-full bg-slate-100 dark:bg-slate-700 text-slate-600 dark:text-slate-300">{{ $rc->rombel?->tingkat }}{{ $rc->rombel?->kelas }}</span>@endforeach
</div>
@endif

@if($material->meet_url)
<div class="flex flex-wrap items-center gap-2 mt-4">
    <a href="{{ $material->meet_url }}" target="_blank" rel="noopener" class="flex-1 sm:flex-none inline-flex items-center justify-center gap-2 px-5 py-3 rounded-xl text-sm font-bold text-white shadow-sm hover:opacity-90 transition" style="background:#16a34a">
        <i data-lucide="video" class="w-4 h-4"></i> Gabung Google Meet
        <span class="text-[11px] font-normal opacity-80 hidden sm:inline">&bull; {{ \Illuminate\Support\Str::after($material->meet_url, 'meet.google.com/') }}</span>
    </a>
    @if($canManage)
    <form method="POST" action="{{ route('classroom.material.closemeet', $material) }}" onsubmit="return confirmAction(this, 'Tutup kelas online? Link Google Meet akan dihapus dari materi ini.', 'orange')">@csrf
        <button class="inline-flex items-center gap-1.5 px-4 py-3 rounded-xl text-sm font-semibold border border-rose-200 text-rose-600 hover:bg-rose-50 dark:border-rose-700 dark:hover:bg-rose-900/30"><i data-lucide="video-off" class="w-4 h-4"></i> Tutup Google Meet</button>
    </form>
    @endif
</div>
@endif

@if($material->description)<p class="text-slate-600 dark:text-slate-300 mt-3">{{ $material->description }}</p>@endif
@if($material->body)<div class="mt-3">@include('classroom.partials.richbody', ['html' => $material->body])</div>@endif
@include('components.teacher-audio-player', ['audioLinks' => $material->audioLinks])

@if($material->link_url)<a href="{{ $material->link_url }}" target="_blank" class="text-sm inline-flex items-center gap-1 mt-3" style="color:var(--cp)"><i data-lucide="link" class="w-4 h-4"></i> {{ \Illuminate\Support\Str::limit($material->link_url, 60) }}</a>@endif

@if($material->files->isNotEmpty())
<div class="grid grid-cols-1 sm:grid-cols-2 gap-2 mt-4">
    @foreach($material->files as $f)
    @php $canPreview = $f->isImage() || $f->mime === 'application/pdf'; @endphp
    @if($canPreview)
    <button type="button" @click="open('{{ route('classroom.material.file.preview', $f) }}', '{{ route('classroom.material.file', $f) }}', '{{ addslashes($f->original_name) }}', {{ $f->isImage() ? 'true' : 'false' }})"
        class="flex items-center gap-2 p-2.5 rounded-lg border border-slate-200 dark:border-slate-600 hover:border-primary text-sm text-left w-full">
        <i data-lucide="{{ $f->isImage() ? 'image' : 'file-text' }}" class="w-4 h-4 text-slate-400 flex-shrink-0"></i>
        <span class="truncate flex-1">{{ $f->original_name }}</span>
        <span class="text-[11px] text-slate-400">{{ $fmt($f->size_compressed ?? $f->size_original) }}</span>
        <i data-lucide="eye" class="w-3.5 h-3.5 text-slate-400"></i>
    </button>
    @else
    <a href="{{ route('classroom.material.file', $f) }}" class="flex items-center gap-2 p-2.5 rounded-lg border border-slate-200 dark:border-slate-600 hover:border-primary text-sm">
        <i data-lucide="file-text" class="w-4 h-4 text-slate-400 flex-shrink-0"></i>
        <span class="truncate flex-1">{{ $f->original_name }}</span>
        <span class="text-[11px] text-slate-400">{{ $fmt($f->size_compressed ?? $f->size_original) }}</span>
        <i data-lucide="download" class="w-3.5 h-3.5 text-slate-400"></i>
    </a>
    @endif
    @endforeach
</div>
@endif

@include('classroom.partials.file_preview_modal')
</div>


