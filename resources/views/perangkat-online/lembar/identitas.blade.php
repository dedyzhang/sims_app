{{-- Kepala kisi-kisi dan lembar soal, urutannya mengikuti format sekolah. --}}
@php
    $bentuk = $daftar->map->bentuk()->unique()->implode(', ');
    $isi = [
        'Jenjang pendidikan' => \App\Models\Setting::get('nama_sekolah', ''),
        'Mata pelajaran' => $p->pelajaran?->nama,
        'Kurikulum' => 'Kurikulum Merdeka',
        'Kelas/semester' => $p->romawi().'/'.ucfirst($namaSem[$kisi->semester]),
        'Jumlah soal' => $daftar->count().' soal',
        'Bentuk soal' => $bentuk ?: 'Belum ada',
        'Jenis penilaian' => $kisi->jenis_penilaian,
        'Alokasi waktu' => $kisi->alokasi_waktu ?: 'Belum diisi',
        'Penyusun' => $p->guru?->nama,
    ];
@endphp
<dl class="sp-ident">@foreach($isi as $k => $v)<dt>{{ $k }}</dt><dd>{{ $v }}</dd>@endforeach</dl>
@once
@push('styles')
<style>
.sp-ident { display:grid; grid-template-columns:auto minmax(0,1fr); gap:3px 18px; margin:10px 0 18px; font-size:.875rem; color:#1e293b; }
.sp-ident dt { color:#64748b; }
.dark .sp-ident { color:#e2e8f0; }
.dark .sp-ident dt { color:#94a3b8; }
.sp-gulirx { overflow-x:auto; }
.sp-lembar { width:100%; border-collapse:collapse; font-size:.8125rem; color:#1e293b; }
.sp-lembar th, .sp-lembar td { border:1px solid #cbd5e1; padding:7px 9px; vertical-align:top; text-align:left; }
.sp-lembar th { font-weight:700; background:#f8fafc; }
.dark .sp-lembar { color:#e2e8f0; }
.dark .sp-lembar th, .dark .sp-lembar td { border-color:#475569; }
.dark .sp-lembar th { background:#0f172a; }
</style>
@endpush
@endonce
