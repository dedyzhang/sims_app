@extends('layouts.app')
@section('title', 'Monitor — ' . $ruangan->nama)

@section('content')
<div class="max-w-4xl mx-auto space-y-5"
     x-data="ruanganMonitor({{ Js::from(route('ujian.ruangan.poll', $ruangan)) }}, {{ Js::from(route('ujian.ruangan.bukaKunci', [$ruangan, '__ATTEMPT__'])) }})"
     x-init="init()">

    <div>
        <nav class="text-xs text-slate-400 mb-1">
            <a href="{{ route('ujian.ruangan.saya') }}" class="hover:underline">Ruang Ujian Hari Ini</a> / {{ $ruangan->nama }}
        </nav>
        <div class="flex items-center justify-between flex-wrap gap-2">
            <h1 class="page-title">{{ $ruangan->nama }}</h1>
            <div class="flex items-center gap-2">
                <button type="button" @click="muat()" :disabled="loading" class="px-3.5 py-1.5 rounded-xl border border-slate-200 dark:border-slate-700 hover:bg-slate-50 dark:hover:bg-slate-700 text-xs font-semibold flex items-center gap-1.5 shadow-sm transition">
                    <i data-lucide="refresh-cw" class="w-3.5 h-3.5" :class="{'animate-spin': loading}"></i>
                    <span>Segarkan</span>
                </button>
            </div>
        </div>
        <p class="text-sm text-slate-500 dark:text-slate-400 mt-0.5">{{ $ruangan->paket?->nama }} · Daftar kehadiran siswa.</p>
        @unless($adaJadwalHariIni)
        <p class="text-xs text-amber-600 dark:text-amber-400 mt-1"><i data-lucide="info" class="w-3.5 h-3.5 inline"></i> Belum ada jadwal ujian untuk hari ini di paket ini — status pengerjaan siswa tidak ditampilkan sampai jadwal ditambahkan.</p>
        @endunless
    </div>

    @if($tokenRuanganHariIni->isNotEmpty())
    <div class="card p-4 bg-amber-50 dark:bg-amber-900/20 border-amber-200 dark:border-amber-800">
        <h2 class="text-xs font-bold text-amber-700 dark:text-amber-400 uppercase tracking-wide flex items-center gap-1.5 mb-1">
            <i data-lucide="key-round" class="w-3.5 h-3.5"></i> Token Masuk Ruangan Ini
        </h2>
        <p class="text-[11px] text-amber-700/80 dark:text-amber-400/80 mb-2">Token ini hanya berlaku untuk siswa di ruangan ini pada sesi tersebut. Token berganti setiap hari.</p>
        <div class="grid sm:grid-cols-2 gap-2">
            @foreach($tokenRuanganHariIni as $t)
            <div class="bg-white dark:bg-slate-800 rounded-lg px-3 py-2 border border-amber-100 dark:border-amber-900/40">
                <p class="text-sm font-medium text-slate-700 dark:text-slate-200">{{ $t['label'] }} <span class="text-xs text-slate-400">· {{ $t['jam'] }}</span></p>
                <p class="mt-0.5"><span class="font-mono font-bold text-lg tracking-widest text-amber-700 dark:text-amber-400">{{ $t['token'] }}</span></p>
            </div>
            @endforeach
        </div>
    </div>
    @endif

    @if($tokenHariIni->isNotEmpty())
    <div class="card p-4 bg-slate-50 dark:bg-slate-800/40 border-slate-200 dark:border-slate-700">
        <h2 class="text-xs font-bold text-slate-600 dark:text-slate-300 uppercase tracking-wide flex items-center gap-1.5 mb-2">
            <i data-lucide="key-round" class="w-3.5 h-3.5"></i> Token cadangan: hanya untuk siswa tanpa ruangan
        </h2>
        <p class="text-[11px] text-slate-500 dark:text-slate-400 mb-2">Token kelas ini DITOLAK untuk siswa yang terdaftar di ruangan; mereka memakai token ruangan di atas.</p>
        <div class="grid sm:grid-cols-2 gap-2">
            @foreach($tokenHariIni as $t)
            <div class="bg-white dark:bg-slate-800 rounded-lg px-3 py-2 border border-amber-100 dark:border-amber-900/40">
                <p class="text-sm font-medium text-slate-700 dark:text-slate-200">{{ $t['mapel'] }}</p>
                <div class="flex flex-wrap gap-x-3 gap-y-0.5 mt-0.5">
                    @foreach($t['perTingkat'] as $pt)
                    <span class="text-xs text-slate-500 dark:text-slate-400">Kelas {{ $pt['tingkat'] }}: <span class="font-mono font-bold text-sm tracking-widest text-amber-700 dark:text-amber-400">{{ $pt['token'] ?: '—' }}</span></span>
                    @endforeach
                </div>
            </div>
            @endforeach
        </div>
    </div>
    @endif

    {{-- Status live — HANYA siswa yg sudah mulai mengerjakan (roster lengkap ada di Daftar Hadir di bawah) --}}
    <div x-show="mapelOpsi.length > 1" class="flex items-center gap-2">
        <label class="text-xs font-semibold text-slate-500">Mata Pelajaran:</label>
        <select class="form-select py-1.5 text-sm w-auto" x-model="mapelFilter" @change="muat()">
            <option value="">Semua mata pelajaran</option>
            <template x-for="m in mapelOpsi" :key="m.uuid">
                <option :value="m.uuid" x-text="m.label"></option>
            </template>
        </select>
    </div>

    <div class="card overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-slate-50 dark:bg-slate-700/40 text-xs text-slate-500 dark:text-slate-400">
                <tr>
                    <th class="text-left px-4 py-2.5">Siswa</th>
                    <th class="text-left px-4 py-2.5">Kelas</th>
                    <th class="text-left px-4 py-2.5">Mata Pelajaran</th>
                    <th class="text-left px-4 py-2.5">Status</th>
                    <th class="text-left px-4 py-2.5">Sisa Waktu</th>
                    <th class="text-left px-4 py-2.5">Pelanggaran</th>
                    <th></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100 dark:divide-slate-700">
                <template x-for="p in peserta" :key="p.id_peserta">
                    <tr :class="p.dikunci ? 'bg-rose-50/60 dark:bg-rose-950/20' : ''">
                        <td class="px-4 py-2.5 font-medium">
                            <div class="flex items-center gap-2">
                                <span class="w-2 h-2 rounded-full shrink-0"
                                      :class="p.dikunci ? 'bg-rose-500 animate-ping' : (p.status==='in_progress' ? 'bg-emerald-500' : 'bg-slate-300')"></span>
                                <span x-text="p.nama"></span>
                            </div>
                        </td>
                        <td class="px-4 py-2.5 text-slate-500" x-text="p.kelas"></td>
                        <td class="px-4 py-2.5 text-slate-500" x-text="p.mapel || '—'"></td>
                        <td class="px-4 py-2.5">
                            <span class="badge"
                                  :class="p.dikunci ? 'bg-rose-100 dark:bg-rose-950/40 text-rose-700 dark:text-rose-400 font-bold' : (p.status==='in_progress' ? 'bg-amber-100 dark:bg-amber-900 text-amber-700 dark:text-amber-300' : 'bg-emerald-100 dark:bg-emerald-900 text-emerald-700 dark:text-emerald-300')"
                                  x-text="p.dikunci ? 'Terkunci' : p.status_label"></span>
                        </td>
                        <td class="px-4 py-2.5 font-mono text-xs" x-text="p.status==='in_progress' ? formatSisa(p.batas_waktu_pada) : '—'"></td>
                        <td class="px-4 py-2.5">
                            <div class="flex items-center gap-1.5" x-show="p.pelanggaran > 0">
                                <span class="badge bg-rose-100 dark:bg-rose-950/40 text-rose-700 dark:text-rose-400 font-bold" x-text="p.pelanggaran"></span>
                                <span class="text-xs text-rose-600 dark:text-rose-400" x-show="p.alasan_pelanggaran" x-text="'(' + p.alasan_pelanggaran + ')'"></span>
                            </div>
                            <span x-show="p.pelanggaran === 0" class="text-slate-300">—</span>
                        </td>
                        <td class="px-4 py-2.5 text-right whitespace-nowrap">
                            <button type="button" x-show="p.dikunci" @click="bukaKunci(p)" class="inline-flex items-center gap-1 px-2.5 py-1 text-xs font-semibold rounded-lg text-rose-700 bg-rose-50 dark:bg-rose-950/30 border border-rose-200 dark:border-rose-900 hover:bg-rose-100 transition">
                                <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="w-3.5 h-3.5"><rect width="18" height="11" x="3" y="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 9.9-1"/></svg>
                                <span>Buka Kunci</span>
                            </button>
                        </td>
                    </tr>
                </template>
                <tr x-show="peserta.length === 0">
                    <td colspan="7" class="px-4 py-8 text-center text-slate-400">Belum ada siswa yang mulai mengerjakan.</td>
                </tr>
            </tbody>
        </table>
        </div>
    </div>

    {{-- Berita Acara + Daftar Hadir — SATU modal per sesi/entri (gabungan; guru centang mapel
         yg dicakup, lalu cek/koreksi daftar hadir, satu tombol Simpan utk semuanya). Daftar BA
         otomatis mengikuti sesi terjadwal (mapel yg diujikan). Tombol "Tambah Berita Acara"
         manual DIHAPUS (permintaan FL 27-11-2026) — tiap BA manual dulu membuat sesi tanpa
         jadwal yg muncul jadi baris "Tanpa Jadwal" di ruangan lain. Entri manual LAMA tetap
         tampil & bisa diedit/dicetak (data historis). --}}
    <div class="space-y-4" x-data="{ modalTerbuka: null }">
        <div class="flex items-center justify-between px-1 flex-wrap gap-2">
            <h2 class="font-bold text-slate-800 dark:text-slate-100">Berita Acara &amp; Daftar Hadir</h2>
        </div>

        <div class="grid gap-3">
            @forelse($agendaGabungan as $agenda)
            @php $sesi = $agenda['sesi']; $ba = $agenda['ba']; $isSesi = $agenda['tipe'] === 'sesi'; @endphp
            <div class="card p-4 flex items-center justify-between gap-3 flex-wrap">
                <div>
                    <p class="font-bold text-slate-800 dark:text-slate-100">{{ ($isSesi ? $sesi->mapelNama() : $ba->mapelNama()) ?: '—' }}</p>
                    <p class="text-xs text-slate-500 mt-0.5">
                        {{ \App\Support\TanggalIndo::panjang($isSesi ? $sesi->tanggal : $ba->tanggal) }} &middot;
                        @if($isSesi)
                            {{ substr($sesi->jam_mulai, 0, 5) }}&ndash;{{ substr($sesi->jam_selesai, 0, 5) }}
                            @if($sesi->label) &middot; Sesi {{ $sesi->label }} @endif
                            &middot; {{ $sesi->jumlahSeharusnya }} peserta seharusnya
                        @else
                            {{ substr($ba->sesi?->jam_mulai ?? $ba->jam_mulai_aktual, 0, 5) }}&ndash;{{ substr($ba->sesi?->jam_selesai ?? $ba->jam_selesai_aktual, 0, 5) }}
                            &middot; {{ $ba->jumlahSeharusnya }} peserta seharusnya
                            @php
                                $tokenEntri = $ba->ujianList->flatMap(fn ($u) => $u->kelas)->pluck('token_masuk')->unique()->filter()->values();
                            @endphp
                            @if($tokenEntri->isNotEmpty())
                                &middot; Token: <span class="font-mono font-bold text-slate-700 dark:text-slate-300">{{ $tokenEntri->join(', ') }}</span>
                            @endif
                        @endif
                    </p>
                </div>
                <div class="flex items-center gap-3 flex-wrap">
                    @if($ba->exists)
                    <span class="text-xs text-emerald-600 dark:text-emerald-400 font-semibold flex items-center gap-1">
                        <i data-lucide="check-circle-2" class="w-3.5 h-3.5"></i> Sudah diisi
                    </span>
                    <a href="{{ route('ujian.ruangan.beritaAcara.cetak', [$ruangan, $ba]) }}" target="_blank" class="text-xs font-semibold text-primary hover:underline flex items-center gap-1">
                        <i data-lucide="printer" class="w-3.5 h-3.5"></i> Cetak BA
                    </a>
                    <a href="{{ $isSesi ? route('ujian.ruangan.sesi.hadir.cetak', [$ruangan, $sesi]) : route('ujian.ruangan.beritaAcara.hadir.cetak', [$ruangan, $ba]) }}" target="_blank" class="text-xs font-semibold text-primary hover:underline flex items-center gap-1">
                        <i data-lucide="printer" class="w-3.5 h-3.5"></i> Cetak Hadir
                    </a>
                    @endif
                    <button type="button" @click="modalTerbuka = '{{ $isSesi ? $sesi->uuid : 'adhoc-'.$ba->uuid }}'" class="btn-primary px-4 py-2 rounded-xl text-xs font-bold">
                        {{ $ba->exists ? 'Edit' : 'Tambahkan' }} Berita Acara &amp; Daftar Hadir
                    </button>
                </div>
            </div>
            @empty
            <div class="card p-6 text-center text-slate-400 text-sm">Belum ada sesi ujian dijadwalkan hari ini di ruangan ini.</div>
            @endforelse
        </div>

        {{-- Wadah modal — konten tiap sesi dirender server-side (Blade), ditampilkan/disembunyikan via x-show --}}
        @foreach($sesiHariIni as $sesi)
        @php $ba = $sesi->beritaAcara; @endphp
        <template x-teleport="body">
            <div x-show="modalTerbuka === '{{ $sesi->uuid }}'" x-cloak
                 class="fixed inset-0 z-[100] bg-black/60 flex items-start sm:items-center justify-center p-4 overflow-y-auto"
                 @keydown.escape.window="modalTerbuka = null">
                <div class="bg-white dark:bg-slate-800 rounded-2xl w-full max-w-2xl my-8" @click.outside="modalTerbuka = null">
                    <div class="p-5 flex items-center justify-between border-b border-slate-100 dark:border-slate-700">
                        <div>
                            <p class="font-bold text-slate-800 dark:text-slate-100">Berita Acara &amp; Daftar Hadir</p>
                            <p class="text-xs text-slate-500 mt-0.5">
                                {{ $ruangan->nama }} · {{ substr($sesi->jam_mulai, 0, 5) }}–{{ substr($sesi->jam_selesai, 0, 5) }}
                                @if($sesi->label) · Sesi {{ $sesi->label }} @endif
                            </p>
                        </div>
                        <button type="button" @click="modalTerbuka = null" class="text-slate-400 hover:text-slate-600 dark:hover:text-slate-200">
                            <i data-lucide="x" class="w-5 h-5"></i>
                        </button>
                    </div>

                    <form method="POST" action="{{ route('ujian.ruangan.sesi.simpan', [$ruangan, $sesi]) }}" class="p-5 space-y-5 max-h-[75vh] overflow-y-auto"
                          x-data="kehadiranBa({{ (int) $sesi->jumlahSeharusnya }})" @change="cekPerubahan($event, $el)">
                        @csrf

                        <div>
                            <label class="block text-xs font-semibold text-slate-600 dark:text-slate-300 mb-2">Mata Pelajaran di Sesi Ini</label>
                            <div class="grid gap-2">
                                @forelse($sesi->jadwal as $j)
                                <label class="flex items-center gap-2 text-sm cursor-pointer">
                                    <input type="checkbox" name="id_ujian[]" value="{{ $j->id_ujian }}"
                                           @checked($ba->ujianList->contains('uuid', $j->id_ujian))
                                           class="rounded text-primary focus:ring-primary">
                                    {{ $j->ujian?->pelajaran?->nama ?? $j->ujian?->judul }}
                                </label>
                                @empty
                                <p class="text-xs text-slate-400">Tidak ada mapel terjadwal di sesi ini.</p>
                                @endforelse
                            </div>
                        </div>

                        @include('ujian.ruangan._pilihPengawas', ['ba' => $ba])

                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <label class="block text-xs font-medium text-slate-500 mb-1">Jam Mulai Aktual</label>
                                <input type="time" name="jam_mulai_aktual" value="{{ $ba->jam_mulai_aktual ? substr($ba->jam_mulai_aktual,0,5) : substr($sesi->jam_mulai,0,5) }}" class="form-input">
                            </div>
                            <div>
                                <label class="block text-xs font-medium text-slate-500 mb-1">Jam Selesai Aktual</label>
                                <input type="time" name="jam_selesai_aktual" value="{{ $ba->jam_selesai_aktual ? substr($ba->jam_selesai_aktual,0,5) : substr($sesi->jam_selesai,0,5) }}" class="form-input">
                            </div>
                            <div>
                                <label class="block text-xs font-medium text-slate-500 mb-1">Jumlah Hadir</label>
                                <input type="number" min="0" name="jumlah_hadir" value="{{ $ba->jumlah_hadir ?? $sesi->jumlahHadirDefault }}" class="form-input">
                            </div>
                            <div>
                                <label class="block text-xs font-medium text-slate-500 mb-1">Jumlah Tidak Hadir</label>
                                <input type="number" min="0" name="jumlah_tidak_hadir" value="{{ $ba->jumlah_tidak_hadir ?? $sesi->jumlahTidakHadirDefault }}" class="form-input">
                            </div>
                            <p class="col-span-2 text-xs text-slate-400 -mt-1">Terisi otomatis dari Daftar Hadir di bawah ({{ (int) $sesi->jumlahSeharusnya }} peserta seharusnya) &amp; ikut berubah saat status siswa diubah.</p>
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-500 mb-1">Catatan Kejadian</label>
                            <textarea name="catatan_kejadian" rows="3" placeholder="Catatan kejadian selama ujian berlangsung (opsional)..." class="form-input">{{ $ba->catatan_kejadian }}</textarea>
                        </div>

                        <div class="border-t border-slate-100 dark:border-slate-700 pt-4">
                            <div class="flex items-center justify-between mb-2 flex-wrap gap-1">
                                <label class="block text-xs font-semibold text-slate-600 dark:text-slate-300">Daftar Hadir</label>
                                <p class="text-xs text-slate-400">Terisi otomatis dari scan QR ruangan / sudah mulai ujian (tergantung setting sekolah) — sesuaikan kalau perlu.</p>
                            </div>
                            <div class="divide-y divide-slate-100 dark:divide-slate-700 border border-slate-100 dark:border-slate-700 rounded-xl overflow-hidden">
                                @forelse($ruangan->peserta->sortBy(fn($p) => [
                                    intval($p->siswa?->kelas?->tingkat ?? 999),
                                    $p->siswa?->kelas?->kelas ?? 'ZZ',
                                    $p->siswa?->nama ?? '',
                                ]) as $p)
                                @php
                                    $existing = $sesi->hadirMap->get($p->id_siswa);
                                    $autoHadir = (bool) $sesi->autoHadirMap->get($p->id_siswa);
                                    // Default "-" (bukan Alpa) sampai siswa scan — permintaan FL 30-11-2026.
                                    $defaultStatus = $existing->status ?? ($autoHadir ? 'hadir' : '');
                                @endphp
                                @if($p->siswa)
                                <div class="p-2.5 flex items-center gap-3 flex-wrap">
                                    <input type="hidden" name="hadir[{{ $loop->index }}][id_siswa]" value="{{ $p->id_siswa }}">
                                    <span class="text-sm font-medium flex-1 min-w-32">{{ $p->siswa->nama }}</span>
                                    <select name="hadir[{{ $loop->index }}][status]" class="form-select py-1 text-xs w-auto"
                                            data-eligible="{{ $sesi->idPesertaEligible->contains($p->id_siswa) ? 1 : 0 }}">
                                        @unless($existing)
                                        <option value="" @selected($defaultStatus === '')>-</option>
                                        @endunless
                                        <option value="hadir" @selected($defaultStatus === 'hadir')>Hadir</option>
                                        <option value="izin" @selected($defaultStatus === 'izin')>Izin</option>
                                        <option value="sakit" @selected($defaultStatus === 'sakit')>Sakit</option>
                                        <option value="alpa" @selected($defaultStatus === 'alpa')>Alpa</option>
                                    </select>
                                    <input type="text" name="hadir[{{ $loop->index }}][keterangan]" value="{{ $existing->keterangan ?? '' }}" placeholder="Keterangan (opsional)" class="form-input py-1 text-xs flex-1 min-w-40">
                                </div>
                                @endif
                                @empty
                                <p class="text-sm text-slate-400 p-3">Belum ada peserta di ruangan ini.</p>
                                @endforelse
                            </div>
                        </div>

                        <div class="flex justify-end gap-2 pt-2">
                            <button type="button" @click="modalTerbuka = null" class="px-5 py-2 rounded-xl text-sm font-semibold border border-slate-200 dark:border-slate-600 text-slate-600 dark:text-slate-300">Batal</button>
                            <button type="submit" class="btn-primary px-5 py-2 rounded-xl text-sm font-bold">Simpan</button>
                        </div>
                    </form>
                </div>
            </div>
        </template>
        @endforeach

        {{-- Modal edit entri manual LAMA (tak ada lagi modal "Baru" — pembuatan BA manual dihapus) --}}
        @foreach($baAdhocList as $baAdhocModal)
        @php $modalId = $baAdhocModal->exists ? $baAdhocModal->uuid : 'new'; @endphp
        <template x-teleport="body">
            <div x-show="modalTerbuka === 'adhoc-{{ $modalId }}'" x-cloak
                 class="fixed inset-0 z-[100] bg-black/60 flex items-start sm:items-center justify-center p-4 overflow-y-auto"
                 @keydown.escape.window="modalTerbuka = null">
                <div class="bg-white dark:bg-slate-800 rounded-2xl w-full max-w-2xl my-8" @click.outside="modalTerbuka = null">
                    <div class="p-5 flex items-center justify-between border-b border-slate-100 dark:border-slate-700">
                        <div>
                            <p class="font-bold text-slate-800 dark:text-slate-100">{{ $baAdhocModal->exists ? 'Edit Berita Acara' : 'Berita Acara Baru' }}</p>
                            <p class="text-xs text-slate-500 mt-0.5">{{ $ruangan->nama }}</p>
                        </div>
                        <button type="button" @click="modalTerbuka = null" class="text-slate-400 hover:text-slate-600 dark:hover:text-slate-200">
                            <i data-lucide="x" class="w-5 h-5"></i>
                        </button>
                    </div>

                    <form method="POST" action="{{ route('ujian.ruangan.beritaAcara.adhoc', [$ruangan, $baAdhocModal->exists ? $baAdhocModal : null]) }}" class="p-5 space-y-5 max-h-[75vh] overflow-y-auto"
                          x-data="kehadiranBa({{ (int) ($baAdhocModal->jumlahSeharusnya ?? 0) }})" @change="cekPerubahan($event, $el)">
                        @csrf

                        {{-- Cukup SATU mapel (permintaan FL 27-11-2026): dropdown satu baris per mapel, hanya
                             mapel yg diujikan ke kelas peserta ruangan ini — lihat pilihanMapelRuangan().
                             Sengaja tanpa atribut `required` (field di dalam modal x-show) — server yg validasi. --}}
                        @php $mapelTerpilih = $baAdhocModal->ujianList->pluck('id_pelajaran')->filter()->first(); @endphp
                        <div>
                            <label class="block text-xs font-medium text-slate-500 mb-1">Mata Pelajaran</label>
                            <select name="id_pelajaran" class="form-select">
                                <option value="" @selected(! $mapelTerpilih)>— pilih mata pelajaran —</option>
                                @foreach($pilihanMapel as $idPelajaran => $namaPelajaran)
                                <option value="{{ $idPelajaran }}" @selected($mapelTerpilih === $idPelajaran)>{{ $namaPelajaran }}</option>
                                @endforeach
                            </select>
                        </div>

                        @include('ujian.ruangan._pilihPengawas', ['ba' => $baAdhocModal])

                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <label class="block text-xs font-medium text-slate-500 mb-1">Jam Mulai Aktual</label>
                                <input type="time" required name="jam_mulai_aktual" value="{{ $baAdhocModal->jam_mulai_aktual ? substr($baAdhocModal->jam_mulai_aktual,0,5) : ($baAdhocModal->sesi?->jam_mulai ? substr($baAdhocModal->sesi->jam_mulai,0,5) : '') }}" class="form-input">
                            </div>
                            <div>
                                <label class="block text-xs font-medium text-slate-500 mb-1">Jam Selesai Aktual</label>
                                <input type="time" required name="jam_selesai_aktual" value="{{ $baAdhocModal->jam_selesai_aktual ? substr($baAdhocModal->jam_selesai_aktual,0,5) : ($baAdhocModal->sesi?->jam_selesai ? substr($baAdhocModal->sesi->jam_selesai,0,5) : '') }}" class="form-input">
                            </div>
                            <div>
                                <label class="block text-xs font-medium text-slate-500 mb-1">Jumlah Hadir</label>
                                <input type="number" min="0" name="jumlah_hadir" value="{{ $baAdhocModal->jumlah_hadir ?? ($baAdhocModal->exists ? $baAdhocModal->jumlahHadirDefault : '') }}" class="form-input">
                            </div>
                            <div>
                                <label class="block text-xs font-medium text-slate-500 mb-1">Jumlah Tidak Hadir</label>
                                <input type="number" min="0" name="jumlah_tidak_hadir" value="{{ $baAdhocModal->jumlah_tidak_hadir ?? ($baAdhocModal->exists ? $baAdhocModal->jumlahTidakHadirDefault : '') }}" class="form-input">
                            </div>
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-500 mb-1">Catatan Kejadian</label>
                            <textarea name="catatan_kejadian" rows="3" placeholder="Catatan kejadian selama ujian berlangsung (opsional)..." class="form-input">{{ $baAdhocModal->catatan_kejadian }}</textarea>
                        </div>

                        <div class="border-t border-slate-100 dark:border-slate-700 pt-4">
                            <div class="flex items-center justify-between mb-2 flex-wrap gap-1">
                                <label class="block text-xs font-semibold text-slate-600 dark:text-slate-300">Daftar Hadir</label>
                                @if($baAdhocModal->exists)
                                <p class="text-xs text-slate-400">Terisi otomatis dari scan QR ruangan / sudah mulai ujian (tergantung setting sekolah) — sesuaikan kalau perlu.</p>
                                @endif
                            </div>
                            <div class="divide-y divide-slate-100 dark:divide-slate-700 border border-slate-100 dark:border-slate-700 rounded-xl overflow-hidden">
                                @forelse($ruangan->peserta->sortBy(fn($p) => [
                                    intval($p->siswa?->kelas?->tingkat ?? 999),
                                    $p->siswa?->kelas?->kelas ?? 'ZZ',
                                    $p->siswa?->nama ?? '',
                                ]) as $p)
                                @php
                                    $existing = $baAdhocModal->exists ? $baAdhocModal->hadirMap->get($p->id_siswa) : null;
                                    $autoHadir = $baAdhocModal->exists ? (bool) $baAdhocModal->autoHadirMap->get($p->id_siswa) : false;
                                    $defaultStatus = $existing->status ?? ($autoHadir ? 'hadir' : '');
                                @endphp
                                @if($p->siswa)
                                <div class="p-2.5 flex items-center gap-3 flex-wrap">
                                    <input type="hidden" name="hadir[{{ $loop->index }}][id_siswa]" value="{{ $p->id_siswa }}">
                                    <span class="text-sm font-medium flex-1 min-w-32">{{ $p->siswa->nama }}</span>
                                    <select name="hadir[{{ $loop->index }}][status]" class="form-select py-1 text-xs w-auto"
                                            data-eligible="{{ ($baAdhocModal->idPesertaEligible ?? collect())->contains($p->id_siswa) ? 1 : 0 }}">
                                        @unless($existing)
                                        <option value="" @selected($defaultStatus === '')>-</option>
                                        @endunless
                                        <option value="hadir" @selected($defaultStatus === 'hadir')>Hadir</option>
                                        <option value="izin" @selected($defaultStatus === 'izin')>Izin</option>
                                        <option value="sakit" @selected($defaultStatus === 'sakit')>Sakit</option>
                                        <option value="alpa" @selected($defaultStatus === 'alpa')>Alpa</option>
                                    </select>
                                    <input type="text" name="hadir[{{ $loop->index }}][keterangan]" value="{{ $existing->keterangan ?? '' }}" placeholder="Keterangan (opsional)" class="form-input py-1 text-xs flex-1 min-w-40">
                                </div>
                                @endif
                                @empty
                                <p class="text-sm text-slate-400 p-3">Belum ada peserta di ruangan ini.</p>
                                @endforelse
                            </div>
                        </div>

                        <div class="flex justify-end gap-2 pt-2">
                            <button type="button" @click="modalTerbuka = null" class="px-5 py-2 rounded-xl text-sm font-semibold border border-slate-200 dark:border-slate-600 text-slate-600 dark:text-slate-300">Batal</button>
                            <button type="submit" class="btn-primary px-5 py-2 rounded-xl text-sm font-bold">Simpan</button>
                        </div>
                    </form>
                </div>
            </div>
        </template>
        @endforeach
    </div>
</div>
@endsection

@push('scripts')
<script>
/*
 * Form Berita Acara: Jumlah Hadir / Tidak Hadir dihitung ulang otomatis setiap status siswa di
 * Daftar Hadir diubah — guru tak perlu mengetik ulang (permintaan FL 01-12-2026). Hanya peserta
 * yg kelasnya diujikan sesi ini (data-eligible="1") yg dihitung; Tidak Hadir = seharusnya − hadir.
 * Angka masih bisa diketik manual; perubahan status berikutnya akan menghitung ulang.
 */
function kehadiranBa(seharusnya) {
    return {
        cekPerubahan(event, form) {
            if (!event.target.matches('select[data-eligible]')) return;
            let hadir = 0;
            form.querySelectorAll('select[data-eligible="1"]').forEach(s => { if (s.value === 'hadir') hadir++; });
            const inputHadir = form.querySelector('input[name="jumlah_hadir"]');
            const inputTidak = form.querySelector('input[name="jumlah_tidak_hadir"]');
            if (inputHadir) inputHadir.value = hadir;
            if (inputTidak) inputTidak.value = Math.max(0, seharusnya - hadir);
        },
    };
}

function ruanganMonitor(urlPoll, urlUnlockTemplate) {
    return {
        peserta: [],
        mapelOpsi: [],
        mapelFilter: '',
        loading: false,
        _csrf: document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '',

        init() {
            this.muat();
        },

        async muat() {
            if (this.loading) return;
            this.loading = true;
            try {
                const url = this.mapelFilter ? urlPoll + '?mapel=' + encodeURIComponent(this.mapelFilter) : urlPoll;
                const res = await fetch(url, { headers: { 'Accept': 'application/json' } });
                if (!res.ok) {
                    console.error('Gagal memuat status ruangan:', res.status, res.statusText);
                    return;
                }
                const data = await res.json();
                this.peserta = data.peserta || [];
                this.mapelOpsi = data.mapelOpsi || [];
            } catch (e) {
                console.error('Error saat memuat status ruangan:', e);
            } finally {
                this.loading = false;
                this.$nextTick(() => {
                    if (window.lucide) window.lucide.createIcons();
                });
            }
        },

        formatSisa(iso) {
            if (!iso) return '—';
            const detik = Math.round((new Date(iso).getTime() - Date.now()) / 1000);
            if (detik <= 0) return 'Habis';
            const m = Math.floor(detik / 60), s = detik % 60;
            return `${m}:${String(s).padStart(2, '0')}`;
        },

        async bukaKunci(p) {
            const self = this;
            const uuid = p.attempt_uuid;
            $.confirm({
                title: 'Buka Kunci?',
                content: `Buka kunci ${p.nama}? Siswa akan bisa melanjutkan ujian dari titik terakhir.`,
                type: 'orange',
                buttons: {
                    ya: {
                        text: 'Ya, Buka Kunci', btnClass: 'btn-blue', keys: ['enter'],
                        action: async function () {
                            await fetch(urlUnlockTemplate.replace('__ATTEMPT__', uuid), {
                                method: 'POST',
                                headers: { 'X-CSRF-TOKEN': self._csrf, 'Accept': 'application/json' },
                            });
                            self.muat();
                        },
                    },
                    batal: { text: 'Batal' },
                },
            });
        },
    };
}
</script>
@endpush
