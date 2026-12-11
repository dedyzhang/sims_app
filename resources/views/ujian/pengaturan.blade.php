@extends('layouts.app')
@section('title', 'Pengaturan — ' . $ujian->judul)

@section('content')
<div class="max-w-2xl mx-auto space-y-5">
    <div>
        <nav class="text-xs text-slate-400 mb-1">
            <a href="{{ $ujian->id_ujian_paket ? route('ujian.index', ['paket' => $ujian->id_ujian_paket]) : route('ujian.index') }}" class="hover:underline">Ujian{{ $ujian->paket ? ' (' . $ujian->paket->nama . ')' : '' }}</a> /
            <a href="{{ route('ujian.show', $ujian) }}" class="hover:underline">{{ $ujian->judul }}</a> / Pengaturan
        </nav>
        <h1 class="page-title">Pengaturan Ujian</h1>
        <p class="text-sm text-slate-500 dark:text-slate-400 mt-0.5">Ubah info dasar ujian. Susun soal & kelas ada di halaman tersendiri.</p>
    </div>

    @if($errors->any())
    <div class="card p-4 border-l-4 !border-l-rose-500 text-sm text-rose-700 dark:text-rose-300">
        <ul class="list-disc list-inside space-y-0.5">
            @foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach
        </ul>
    </div>
    @endif

    @if($ujian->isClosed())
    <div class="card p-4 text-sm text-amber-700 dark:text-amber-300 bg-amber-50 dark:bg-amber-900/20 border-l-4 !border-l-amber-500">
        Ujian ini sudah ditutup — pengaturan tidak bisa diubah lagi.
    </div>
    @else

    <form method="POST" action="{{ route('ujian.update', $ujian) }}" class="card p-6 space-y-4">
        @csrf

        <div>
            <label class="form-label">Judul Ujian <span class="text-rose-500">*</span></label>
            <input type="text" name="judul" value="{{ old('judul', $ujian->judul) }}" required class="form-input">
        </div>

        <div class="grid sm:grid-cols-2 gap-4">
            <div>
                <label class="form-label">Jenis Ujian</label>
                @if($bolehAturKelas)
                <select name="jenis" class="form-select">
                    @foreach(['harian'=>'Ulangan Harian','pts'=>'PTS','pas'=>'PAS','uas'=>'UAS'] as $val => $lbl)
                        <option value="{{ $val }}" @selected(old('jenis', $ujian->jenis)===$val)>{{ $lbl }}</option>
                    @endforeach
                </select>
                @else
                <input type="hidden" name="jenis" value="harian">
                <p class="form-input bg-slate-50 dark:bg-slate-800 text-slate-500 dark:text-slate-400">Ulangan Harian</p>
                @endif
            </div>
            <div>
                <label class="form-label">Durasi (menit) <span class="text-rose-500">*</span></label>
                <input type="number" name="durasi_menit" value="{{ old('durasi_menit', $ujian->durasi_menit) }}" min="5" max="600" required class="form-input">
            </div>
        </div>

        @if($bolehAturKelas && isset($daftarPaket) && $daftarPaket->isNotEmpty())
        <div>
            <label class="form-label">Paket Ujian</label>
            <select name="id_ujian_paket" class="form-select">
                <option value="">-- Ujian Mandiri (Tanpa Paket) --</option>
                @foreach($daftarPaket as $pkt)
                    <option value="{{ $pkt->uuid }}" @selected(old('id_ujian_paket', $ujian->id_ujian_paket) === $pkt->uuid)>{{ $pkt->nama }} ({{ strtoupper($pkt->jenis) }})</option>
                @endforeach
            </select>
            <p class="text-xs text-slate-400 mt-1">Kaitkan ujian ini ke dalam folder paket atau lepaskan menjadi ujian mandiri.</p>
        </div>
        @endif

        <div>
            <label class="form-label">Mata Pelajaran</label>
            @if($ujian->status === 'draft' && !$ujian->butuhSatuKelas())
            <select name="id_pelajaran" class="form-select">
                @foreach($pelajaranPilihan as $p)
                    <option value="{{ $p->uuid }}" @selected(old('id_pelajaran', $ujian->id_pelajaran)===$p->uuid)>{{ $p->nama }}</option>
                @endforeach
            </select>
            <p class="text-xs text-amber-600 dark:text-amber-400 mt-1">Mengganti mata pelajaran akan melepas kelas & token yang sudah ditetapkan (kelas lama belum tentu diajar mapel baru) — tetapkan ulang kelasnya setelah ini.</p>
            @else
            <p class="form-input bg-slate-50 dark:bg-slate-800 text-slate-500 dark:text-slate-400">{{ $ujian->pelajaran?->nama ?? '—' }}</p>
            <p class="text-xs text-slate-400 mt-1">
                @if($ujian->butuhSatuKelas())
                    Ujian target Sumatif — mata pelajaran mengikuti Materi penugasan mengajar, tidak bisa diubah di sini.
                @else
                    Mata pelajaran cuma bisa diubah selama ujian masih draf.
                @endif
            </p>
            @endif
        </div>

        <div>
            <label class="form-label">Target Nilai</label>
            @if($ujian->status === 'draft' && !$ujian->butuhSatuKelas())
            <select name="target_nilai" class="form-select">
                @foreach(['pts'=>'PTS','pas'=>'PAS'] as $val => $lbl)
                    <option value="{{ $val }}" @selected(old('target_nilai', $ujian->target_nilai)===$val)>{{ $lbl }}</option>
                @endforeach
            </select>
            <p class="text-xs text-slate-400 mt-1">Ke buku nilai mana skor ujian ini ditransfer setelah dinilai. Ini <b>terpisah</b> dari "Jenis Ujian" di atas (yang cuma label tampilan) — samakan keduanya kalau memang dimaksudkan untuk PTS/PAS.</p>
            @else
            <p class="form-input bg-slate-50 dark:bg-slate-800 text-slate-500 dark:text-slate-400">{{ $ujian->butuhSatuKelas() ? 'Sumatif' : strtoupper($ujian->target_nilai) }}</p>
            <p class="text-xs text-slate-400 mt-1">
                @if($ujian->butuhSatuKelas())
                    Ujian target Sumatif — ditentukan saat pembuatan, tidak bisa diubah di sini.
                @else
                    Target nilai cuma bisa diubah selama ujian masih draf.
                @endif
            </p>
            @endif
        </div>

        <div>
            <label class="form-label">Instruksi untuk Siswa (opsional)</label>
            <textarea name="instruksi" rows="3" class="form-input">{{ old('instruksi', $ujian->instruksi) }}</textarea>
        </div>

        <div>
            <label class="form-label">Mode Perhitungan Nilai <span class="text-rose-500">*</span></label>
            <select name="mode_skor" required class="form-select">
                <option value="rata_rata" @selected(old('mode_skor', $ujian->mode_skor) === 'rata_rata')>Rata-rata (Maksimal skor selalu 100)</option>
                <option value="akumulasi" @selected(old('mode_skor', $ujian->mode_skor) === 'akumulasi')>Akumulasi Poin (Penjumlahan seluruh poin bobot soal)</option>
            </select>
        </div>

        <div>
            <label class="form-label" for="navigasi">Navigasi Soal</label>
            <select id="navigasi" name="navigasi" class="form-input">
                <option value="bebas" @selected(old('navigasi', $ujian->navigasi) === 'bebas')>Bebas (siswa bisa kembali ke soal sebelumnya)</option>
                <option value="satu_arah" @selected(old('navigasi', $ujian->navigasi) === 'satu_arah')>Satu arah (soal yang sudah dilewati terkunci) — disarankan untuk PTS/PAS</option>
            </select>
            <p class="text-xs text-slate-500 mt-1">Satu arah: siswa hanya melihat satu soal; setelah menekan "Berikutnya", soal sebelumnya tidak bisa dibuka atau diubah lagi. Tidak bisa diubah selama ada siswa yang sedang mengerjakan.</p>
            @error('navigasi')<p class="text-xs text-rose-600 mt-1">{{ $message }}</p>@enderror
        </div>

        <div>
            <label class="form-label" for="kebijakan_klien">Perangkat yang Diizinkan</label>
            <select id="kebijakan_klien" name="kebijakan_klien" class="form-input">
                <option value="bebas" @selected(old('kebijakan_klien', $ujian->kebijakan_klien) === 'bebas')>Bebas (browser layar penuh atau aplikasi ujian)</option>
                <option value="wajib_shell_android" @selected(old('kebijakan_klien', $ujian->kebijakan_klien) === 'wajib_shell_android')>Wajib aplikasi ujian SIMS (Android)</option>
                <option value="wajib_kiosk_android" @selected(old('kebijakan_klien', $ujian->kebijakan_klien) === 'wajib_kiosk_android')>Wajib perangkat kiosk sekolah (Android) — untuk PTS/PAS formal</option>
                <option value="wajib_seb_ios" @selected(old('kebijakan_klien', $ujian->kebijakan_klien) === 'wajib_seb_ios')>Wajib Safe Exam Browser (iPhone/iPad/laptop)</option>
                <option value="wajib_klien_terkunci" @selected(old('kebijakan_klien', $ujian->kebijakan_klien) === 'wajib_klien_terkunci')>Wajib aplikasi ujian (Android SIMS atau SEB iPhone/iPad) — PTS/PAS kelas campuran</option>
            </select>
            <p class="text-xs text-slate-500 mt-1">Pada pilihan "wajib", soal tidak dikirim ke browser biasa. Tidak bisa diubah selama ada siswa yang sedang mengerjakan.</p>
            @error('kebijakan_klien')<p class="text-xs text-rose-600 mt-1">{{ $message }}</p>@enderror
        </div>

        <div class="grid sm:grid-cols-3 gap-3 pt-1">
            <label class="flex items-center gap-2 text-sm cursor-pointer">
                <input type="checkbox" name="acak_soal" value="1" @checked(old('acak_soal', $ujian->acak_soal)) class="rounded text-primary focus:ring-primary"> Acak urutan soal
            </label>
            <label class="flex items-center gap-2 text-sm cursor-pointer">
                <input type="checkbox" name="acak_opsi" value="1" @checked(old('acak_opsi', $ujian->acak_opsi)) class="rounded text-primary focus:ring-primary"> Acak urutan opsi
            </label>
            <label class="flex items-center gap-2 text-sm cursor-pointer">
                <input type="checkbox" name="tampilkan_pembahasan" value="1" @checked(old('tampilkan_pembahasan', $ujian->tampilkan_pembahasan)) class="rounded text-primary focus:ring-primary"> Tampilkan pembahasan
            </label>
        </div>

        <div class="flex gap-3 pt-2">
            <button type="submit" class="btn-primary px-6 py-2.5 rounded-xl text-sm font-bold flex items-center gap-2"><i data-lucide="save" class="w-4 h-4"></i> Simpan Perubahan</button>
            <a href="{{ route('ujian.show', $ujian) }}" class="px-6 py-2.5 rounded-xl text-sm font-semibold border border-slate-200 dark:border-slate-600 text-slate-600 dark:text-slate-300 hover:bg-slate-50 dark:hover:bg-slate-700 transition">Batal</a>
        </div>
    </form>
    @endif

    <div class="card p-6 border-l-4 !border-l-blue-500 space-y-2" x-data="{ open: false }">
        <h2 class="font-bold text-blue-700 dark:text-blue-400">Backup Ujian</h2>
        <p class="text-sm text-slate-500 dark:text-slate-400">Unduh seluruh data ujian ini (termasuk soal, kelas, jawaban siswa, dan nilai) dalam bentuk file <code>.json</code>. File ini nantinya bisa di-upload kembali untuk me-restore ujian.</p>
        <button type="button" @click="open = true" class="px-4 py-2 rounded-xl text-sm font-bold bg-blue-600 text-white hover:bg-blue-700">Backup Sekarang</button>
        
        <div x-show="open" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/50 backdrop-blur-sm" style="display: none;">
            <form method="POST" action="{{ route('ujian.backup', $ujian) }}" class="bg-white dark:bg-slate-800 rounded-2xl p-6 max-w-md w-full space-y-4 shadow-xl" @click.outside="open = false" onsubmit="setTimeout(() => document.getElementById('global-loading-spinner')?.classList.add('hidden'), 500)">
                @csrf
                <h3 class="text-lg font-bold text-slate-800 dark:text-slate-100">Konfirmasi Password</h3>
                <p class="text-sm text-slate-500 dark:text-slate-400">Silakan masukkan password admin Anda untuk mendownload backup data ujian ini.</p>
                <div>
                    <input type="password" name="password" required class="form-input w-full" placeholder="Password Admin">
                </div>
                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" @click="open = false" class="btn-secondary px-4 py-2 rounded-xl text-sm">Batal</button>
                    <button type="submit" class="btn-primary px-4 py-2 rounded-xl text-sm font-bold" @click="setTimeout(() => open = false, 500)">Download Backup</button>
                </div>
            </form>
        </div>
    </div>

        <div class="card p-6 border-l-4 !border-l-amber-500 space-y-2" x-data="{ openReset: false }">
        <h2 class="font-bold text-amber-700 dark:text-amber-400">Kosongkan Data Pengerjaan</h2>
        <p class="text-sm text-slate-500 dark:text-slate-400">Menghapus seluruh rekaman jawaban dan sesi pengerjaan ujian siswa. <strong>Nilai yang sudah ditransfer ke buku nilai akan tetap aman dan tidak ikut terhapus.</strong> Ujian akan kembali kosong seperti belum dikerjakan.</p>
        <button type="button" @click="openReset = true" class="px-4 py-2 rounded-xl text-sm font-bold bg-amber-600 text-white hover:bg-amber-700">Reset Semua Pengerjaan</button>
        
        <div x-show="openReset" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/50 backdrop-blur-sm" style="display: none;">
            <form method="POST" action="{{ route('ujian.resetTotal', $ujian) }}" class="bg-white dark:bg-slate-800 rounded-2xl p-6 max-w-md w-full space-y-4 shadow-xl" @click.outside="openReset = false">
                @csrf
                <h3 class="text-lg font-bold text-amber-600">Konfirmasi Reset Data Pengerjaan</h3>
                <p class="text-sm text-slate-500 dark:text-slate-400">Masukkan password admin Anda untuk mengonfirmasi penghapusan seluruh data jawaban siswa di ujian ini.</p>
                <div>
                    <input type="password" name="password" required class="form-input w-full" placeholder="Password Admin">
                </div>
                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" @click="openReset = false" class="btn-secondary px-4 py-2 rounded-xl text-sm">Batal</button>
                    <button type="submit" class="px-4 py-2 rounded-xl text-sm font-bold bg-amber-600 text-white hover:bg-amber-700" @click="setTimeout(() => openReset = false, 500)">Ya, Kosongkan Data</button>
                </div>
            </form>
        </div>
    </div>
    <div class="card p-6 border-l-4 !border-l-rose-500 space-y-2" x-data="{ open: false }">
        <h2 class="font-bold text-rose-700 dark:text-rose-400">Hapus Ujian</h2>
        <p class="text-sm text-slate-500 dark:text-slate-400">Menghapus ujian ini beserta seluruh soal, kelas, dan token yang sudah ditetapkan. Tindakan ini tidak bisa dibatalkan.</p>
        <button type="button" @click="open = true" class="px-4 py-2 rounded-xl text-sm font-bold bg-rose-600 text-white hover:bg-rose-700">Hapus Ujian</button>
        
        <div x-show="open" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/50 backdrop-blur-sm" style="display: none;">
            <form method="POST" action="{{ route('ujian.destroy', $ujian) }}" class="bg-white dark:bg-slate-800 rounded-2xl p-6 max-w-md w-full space-y-4 shadow-xl" @click.outside="open = false">
                @csrf @method('DELETE')
                <h3 class="text-lg font-bold text-rose-600">Konfirmasi Hapus</h3>
                <p class="text-sm text-slate-500 dark:text-slate-400">Masukkan password admin Anda untuk mengonfirmasi penghapusan ujian ini secara permanen.</p>
                <div>
                    <input type="password" name="password" required class="form-input w-full" placeholder="Password Admin">
                </div>
                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" @click="open = false" class="btn-secondary px-4 py-2 rounded-xl text-sm">Batal</button>
                    <button type="submit" class="px-4 py-2 rounded-xl text-sm font-bold bg-rose-600 text-white hover:bg-rose-700">Hapus Permanen</button>
                </div>
            </form>
        </div>
    </div>
    </div>
@endsection








