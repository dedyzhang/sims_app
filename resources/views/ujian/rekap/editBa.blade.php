@extends('layouts.app')
@section('title', 'Edit Berita Acara — ' . ($ba->ruangan?->nama ?? ''))

@section('content')
<div class="max-w-2xl mx-auto space-y-5">
    <div>
        <nav class="text-xs text-slate-400 mb-1">
            <a href="{{ route('ujian.rekap.index', ['tanggal' => $ba->tanggal?->toDateString(), 'paket_id' => $ba->ruangan?->id_ujian_paket]) }}" class="hover:underline">Rekap Berita Acara</a> / Edit
        </nav>
        <h1 class="page-title">Edit Berita Acara</h1>
        <p class="text-sm text-slate-500 dark:text-slate-400 mt-0.5">
            {{ $ba->ruangan?->nama }} &middot; {{ $ba->ruangan?->paket?->nama }} &middot;
            {{ $ba->tanggal ? \App\Support\TanggalIndo::panjang($ba->tanggal) : '' }}
            @if($ba->sesi?->labelTampil()) &middot; Sesi {{ $ba->sesi->labelTampil() }} @endif
        </p>
    </div>

    @if($errors->any())
    <div class="card p-4 border border-rose-200 bg-rose-50 dark:bg-rose-900/20 dark:border-rose-800 text-sm text-rose-700 dark:text-rose-300">
        <ul class="list-disc pl-5 space-y-0.5">
            @foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach
        </ul>
    </div>
    @endif

    <form method="POST" action="{{ route('ujian.rekap.ba.update', $ba) }}" class="card p-5 space-y-5">
        @csrf
        @method('PUT')

        <div>
            <label class="block text-xs font-semibold text-slate-600 dark:text-slate-300 mb-2">Mata Pelajaran</label>
            <div class="grid gap-2">
                @php $tercentang = old('id_ujian', $ba->ujianList->pluck('uuid')->all()); @endphp
                @forelse($ujianPilihan as $uj)
                <label class="flex items-center gap-2 text-sm cursor-pointer">
                    <input type="checkbox" name="id_ujian[]" value="{{ $uj->uuid }}" @checked(in_array($uj->uuid, $tercentang, true))
                           class="rounded text-primary focus:ring-primary">
                    {{ $uj->judul }}
                </label>
                @empty
                <p class="text-xs text-slate-400">Tidak ada mapel terjadwal di sesi ini.</p>
                @endforelse
            </div>
        </div>

        @include('ujian.ruangan._pilihPengawas', ['ba' => $ba, 'guruList' => $guruList])

        <div class="grid grid-cols-2 gap-3">
            <div>
                <label class="block text-xs font-medium text-slate-500 mb-1">Jam Mulai Aktual</label>
                <input type="time" name="jam_mulai_aktual" value="{{ old('jam_mulai_aktual', $ba->jam_mulai_aktual ? substr($ba->jam_mulai_aktual, 0, 5) : ($ba->sesi?->jam_mulai ? substr($ba->sesi->jam_mulai, 0, 5) : '')) }}" class="form-input">
            </div>
            <div>
                <label class="block text-xs font-medium text-slate-500 mb-1">Jam Selesai Aktual</label>
                <input type="time" name="jam_selesai_aktual" value="{{ old('jam_selesai_aktual', $ba->jam_selesai_aktual ? substr($ba->jam_selesai_aktual, 0, 5) : ($ba->sesi?->jam_selesai ? substr($ba->sesi->jam_selesai, 0, 5) : '')) }}" class="form-input">
            </div>
            {{-- Kosong di BA (mis. BA terbentuk otomatis dari scan QR pengawas) → isi dari daftar hadir ujian. --}}
            <div>
                <label class="block text-xs font-medium text-slate-500 mb-1">Jumlah Hadir</label>
                <input type="number" min="0" name="jumlah_hadir" value="{{ old('jumlah_hadir', $ba->jumlah_hadir ?? $kehadiran['hadir']) }}" class="form-input">
            </div>
            <div>
                <label class="block text-xs font-medium text-slate-500 mb-1">Jumlah Tidak Hadir</label>
                <input type="number" min="0" name="jumlah_tidak_hadir" value="{{ old('jumlah_tidak_hadir', $ba->jumlah_tidak_hadir ?? $kehadiran['tidak_hadir']) }}" class="form-input">
            </div>
            <p class="col-span-2 text-xs text-slate-400 -mt-1">
                Daftar hadir ujian: <span class="font-semibold">{{ $kehadiran['hadir'] }}</span> hadir dari
                <span class="font-semibold">{{ $kehadiran['seharusnya'] }}</span> peserta seharusnya
                @if($ba->jumlah_hadir === null) — angka di atas terisi otomatis dari sini, sesuaikan bila perlu. @endif
            </p>
        </div>

        <div>
            <label class="block text-xs font-medium text-slate-500 mb-1">Catatan Kejadian</label>
            <textarea name="catatan_kejadian" rows="4" placeholder="Catatan kejadian selama ujian berlangsung (opsional)..." class="form-input">{{ old('catatan_kejadian', $ba->catatan_kejadian) }}</textarea>
        </div>

        <p class="text-xs text-slate-400">Daftar hadir per siswa tidak diubah di halaman ini — tetap dari scan QR / halaman monitor ruangan.</p>

        <div class="flex justify-end gap-2 pt-2 border-t border-slate-100 dark:border-slate-700">
            <a href="{{ route('ujian.rekap.index', ['tanggal' => $ba->tanggal?->toDateString(), 'paket_id' => $ba->ruangan?->id_ujian_paket]) }}" class="px-5 py-2 rounded-xl text-sm font-semibold border border-slate-200 dark:border-slate-600 text-slate-600 dark:text-slate-300">Batal</a>
            <button type="submit" class="btn-primary px-5 py-2 rounded-xl text-sm font-bold">Simpan Perubahan</button>
        </div>
    </form>
</div>
@endsection
