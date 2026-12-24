{{--
    Panel ringkas dashboard admin/superadmin/kepala (HP & laptop): pengganti 12 kartu angka
    (ringkasan_*, presensi_*, sarpras_*) yang disembunyikan lewat kelas .dash-ringkas-kartu.
    HP: panel bertumpuk; laptop (lg): 2 kolom, Sarpras selebar penuh; layar lebar (xl): 3 panel berjajar.
    Data = variabel yang sudah dikirim controller/dashboard.blade (tanpa query tambahan).
    Blok yang disembunyikan pengguna ("Atur tata letak") ikut tidak tampil. Saat mode atur tata letak,
    panel ini disembunyikan dan 12 kartu muncul lagi supaya tetap bisa digeser/disembunyikan.
    $rkHanya (opsional) = hanya panel tertentu: 'ringkasan', 'presensi', 'sarpras'.
    $rkBlok = true: satu panel di dalam blok dashboard peran lain (tanpa pembungkus grid).
    Modul absensi/sarpras yang dimatikan di Pengaturan ikut menghilangkan panelnya.
    Butuh: $hiddenBlocks, $totalGuru, $totalKelas, $totalSiswa, $semester; opsional $rowsPresensiHariIni, $sarpras.
--}}
@php
    $rkBlok = $rkBlok ?? false;
    $rkMau = fn (string $panel): bool => in_array($panel, $rkHanya ?? ['ringkasan', 'presensi', 'sarpras'], true);
    $rkTampil = fn (string $blok): bool => ! in_array($blok, $hiddenBlocks ?? [], true);
    $rkRingkas = ! $rkMau('ringkasan') ? [] : array_values(array_filter(['ringkasan_guru', 'ringkasan_kelas', 'ringkasan_siswa'], $rkTampil));
    $rkSemester = $rkMau('ringkasan') && $rkTampil('ringkasan_tahun');
    $rkPresensi = ! $rkMau('presensi') || ! \App\Support\ModulAktif::aktif('absensi') ? [] : array_values(array_filter(['presensi_hadir', 'presensi_terlambat', 'presensi_tidak_hadir', 'presensi_belum'], $rkTampil));
    $rkSarpras = $rkMau('sarpras') && \App\Support\ModulAktif::aktif('sarpras') && ! empty($sarpras) && auth()->user()?->can('sarpras.dashboard.lihat')
        ? array_values(array_filter(['sarpras_aset', 'sarpras_kerusakan', 'sarpras_peminjaman', 'sarpras_pengadaan'], $rkTampil))
        : [];

    if ($rkPresensi) {
        // Rumus sama dengan blok presensi_* (dashboard/blocks/presensi_*.blade.php).
        $rkRows = $rowsPresensiHariIni ?? \App\Models\PresensiGuru::whereDate('tanggal', now()->toDateString())->get();
        $rkBatas = \App\Models\Setting::get('waktu_terlambat_guru', \App\Models\Setting::get('waktu_terlambat', '07:30'));
        $rkHadir = $rkRows->where('status', 'hadir')->count();
        $rkTerlambat = $rkRows->where('status', 'hadir')->filter(fn ($r) => $r->terlambat($rkBatas))->count();
        $rkIzin = $rkRows->where('status', 'izin')->count();
        $rkSakit = $rkRows->where('status', 'sakit')->count();
        $rkAlpa = $rkRows->where('status', 'alpa')->count();
        $rkTidakHadir = $rkIzin + $rkSakit + $rkAlpa;
        $rkBelum = max(0, $totalGuru - $rkRows->count());
        $rkRincian = array_values(array_filter(['presensi_terlambat', 'presensi_tidak_hadir', 'presensi_belum'], $rkTampil));
    }
    $rkAngka = fn ($n) => number_format((int) $n, 0, ',', '.');
    $rkPanel = (int) ($rkRingkas || $rkSemester) + (int) (bool) $rkPresensi + (int) (bool) $rkSarpras;
    $rkKolom = match ($rkPanel) { 3 => 'lg:grid-cols-2 xl:grid-cols-[minmax(0,4fr)_minmax(0,5fr)_minmax(0,5fr)]', 2 => 'lg:grid-cols-2', default => '' };
@endphp

@if($rkRingkas || $rkSemester || $rkPresensi || $rkSarpras)
@include('dashboard.panel-css')

@unless($rkBlok)
<div data-ringkas-angka class="grid grid-cols-1 gap-3 lg:gap-5 mb-4 lg:mb-5 {{ $rkKolom }}" x-show="!editing">
@endunless
    @if($rkRingkas || $rkSemester)
        <section class="rk-pn{{ $rkBlok ? ' h-full' : '' }}" aria-label="Ringkasan Sekolah">
            <div class="rk-judul">Ringkasan Sekolah</div>
            @if($rkSemester)
                <div class="rk-semester">Semester Aktif: <b>{{ $semester ? 'Semester '.$semester->semester.' · '.($semester->tahun ?? '') : 'Belum diatur' }}</b></div>
            @endif
            @if($rkRingkas)
                {{-- Gambar bertema = ilustrasi blok ringkasan_* (id gradien diberi awalan rk- agar tak bentrok). --}}
                <div class="rk-strip" style="grid-template-columns:repeat({{ count($rkRingkas) }},minmax(0,1fr))">
                    @if(in_array('ringkasan_guru', $rkRingkas, true))
                        <div>
                            <svg viewBox="52 -1 96 78" aria-hidden="true">
                                <defs>
                                    <linearGradient id="rkPageL" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="color-mix(in srgb, var(--cps) 42%, white)"/><stop offset="1" stop-color="var(--cps)"/></linearGradient>
                                    <linearGradient id="rkPageR" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="var(--cps)"/><stop offset="1" stop-color="color-mix(in srgb, var(--cps) 62%, black)"/></linearGradient>
                                    <linearGradient id="rkBulb" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="color-mix(in srgb, var(--ca) 45%, white)"/><stop offset="1" stop-color="var(--ca)"/></linearGradient>
                                    <radialGradient id="rkBulbGlow" cx=".5" cy=".5" r=".5"><stop offset="0" stop-color="var(--ca)" stop-opacity=".6"/><stop offset="1" stop-color="var(--ca)" stop-opacity="0"/></radialGradient>
                                </defs>
                                <circle cx="100" cy="26" r="24" fill="url(#rkBulbGlow)"/>
                                <ellipse cx="100" cy="68" rx="44" ry="5" fill="#0f172a" opacity=".08"/>
                                <g transform="translate(100,50)"><path d="M0,2 C-12,-5 -33,-5 -43,1 L-43,19 C-33,14 -12,14 0,20 Z" fill="url(#rkPageL)"/><path d="M0,2 C12,-5 33,-5 43,1 L43,19 C33,14 12,14 0,20 Z" fill="url(#rkPageR)"/><line x1="0" y1="2" x2="0" y2="20" stroke="#fff" stroke-width="1.6" opacity=".6"/></g>
                                <g transform="translate(100,24)"><circle r="10" fill="url(#rkBulb)"/><rect x="-4.8" y="8.5" width="9.6" height="4" rx="1.6" fill="color-mix(in srgb, var(--cps) 68%, black)"/><rect x="-3.6" y="12" width="7.2" height="2.6" rx="1.3" fill="color-mix(in srgb, var(--cps) 56%, black)"/><g stroke="var(--ca)" stroke-width="1.9" stroke-linecap="round"><line x1="0" y1="-15" x2="0" y2="-19.5"/><line x1="-13" y1="-7.5" x2="-16.5" y2="-10"/><line x1="13" y1="-7.5" x2="16.5" y2="-10"/></g></g>
                            </svg>
                            <b class="rk-n rk-n-guru">{{ $rkAngka($totalGuru) }}</b><span class="rk-c">Guru</span>
                        </div>
                    @endif
                    @if(in_array('ringkasan_kelas', $rkRingkas, true))
                        <div>
                            <svg viewBox="52 4 96 72" aria-hidden="true">
                                <defs>
                                    <linearGradient id="rkWall" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="color-mix(in srgb, var(--ca) 42%, white)"/><stop offset="1" stop-color="var(--ca)"/></linearGradient>
                                    <linearGradient id="rkRoof" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="var(--ca)"/><stop offset="1" stop-color="color-mix(in srgb, var(--ca) 58%, black)"/></linearGradient>
                                </defs>
                                <ellipse cx="100" cy="70" rx="44" ry="5" fill="#0f172a" opacity=".08"/>
                                <g transform="translate(100,4)"><rect x="-37" y="34" width="74" height="34" rx="3" fill="url(#rkWall)"/><path d="M-45,35 L0,14 L45,35 Z" fill="url(#rkRoof)"/><line x1="0" y1="14" x2="0" y2="4" stroke="color-mix(in srgb, var(--ca) 58%, black)" stroke-width="1.8"/><path d="M0,4 L12,7.5 L0,11 Z" fill="var(--cp)"/><path d="M-7,68 L-7,55 A7,7 0 0,1 7,55 L7,68 Z" fill="#fff" opacity=".92"/><rect x="-30" y="40" width="12" height="12" rx="2" fill="#fff" opacity=".9"/><rect x="18" y="40" width="12" height="12" rx="2" fill="#fff" opacity=".9"/></g>
                            </svg>
                            <b class="rk-n rk-n-kelas">{{ $rkAngka($totalKelas) }}</b><span class="rk-c">Kelas</span>
                        </div>
                    @endif
                    @if(in_array('ringkasan_siswa', $rkRingkas, true))
                        <div>
                            <svg viewBox="50 10 100 70" aria-hidden="true">
                                <defs>
                                    <linearGradient id="rkCapBoard" x1="0" y1="0" x2=".25" y2="1"><stop offset="0" stop-color="color-mix(in srgb, var(--cp) 50%, white)"/><stop offset="1" stop-color="var(--cp)"/></linearGradient>
                                    <linearGradient id="rkCapBase" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="var(--cp)"/><stop offset="1" stop-color="color-mix(in srgb, var(--cp) 58%, black)"/></linearGradient>
                                    <radialGradient id="rkCapGlow" cx=".5" cy=".5" r=".5"><stop offset="0" stop-color="var(--ca)" stop-opacity=".45"/><stop offset="1" stop-color="var(--ca)" stop-opacity="0"/></radialGradient>
                                </defs>
                                <ellipse cx="100" cy="42" rx="50" ry="36" fill="url(#rkCapGlow)"/>
                                <path d="M58,22 l1.8,4 l4,1.8 l-4,1.8 l-1.8,4 l-1.8,-4 l-4,-1.8 l4,-1.8 z" fill="var(--ca)"/>
                                <ellipse cx="100" cy="70" rx="34" ry="5" fill="#0f172a" opacity=".08"/>
                                <g transform="translate(100,42)"><path d="M-18,3 L18,3 L18,15 C18,23 -18,23 -18,15 Z" fill="url(#rkCapBase)"/><polygon points="0,-16 42,0 0,16 -42,0" fill="url(#rkCapBoard)"/><polygon points="0,-16 42,0 0,1 -42,0" fill="#fff" opacity=".22"/><circle r="3.3" fill="#fff"/><path d="M0,0 L30,3" stroke="var(--ca)" stroke-width="2.4" stroke-linecap="round" fill="none"/><line x1="30" y1="3" x2="30" y2="16" stroke="var(--ca)" stroke-width="2.4" stroke-linecap="round"/><circle cx="30" cy="17" r="2.6" fill="var(--ca)"/><path d="M26.5,18 L33.5,18 L31.5,28 L28.5,28 Z" fill="var(--ca)"/></g>
                            </svg>
                            <b class="rk-n rk-n-siswa">{{ $rkAngka($totalSiswa) }}</b><span class="rk-c">Siswa</span>
                        </div>
                    @endif
                </div>
            @endif
        </section>
    @endif

    @if($rkPresensi)
        {{-- Halaman presensi guru hanya untuk pemegang izin Mengelola Absensi; tanpa izin panel tampil tanpa tautan. --}}
        @php $rkBuka = auth()->user()->canAccess('manage_absensi'); @endphp
        <{!! $rkBuka ? 'a href="' . e(route('presensi-guru.index')) . '"' : 'section' !!} class="rk-pn" aria-label="Presensi Guru Hari Ini">
            <div class="rk-head"><span class="rk-judul">Presensi Guru Hari Ini</span>@if($rkBuka)<span class="rk-lihat">Lihat →</span>@endif</div>
            @if(in_array('presensi_hadir', $rkPresensi, true))
                <div class="rk-besar"><b class="rk-hadir">{{ $rkHadir }}</b><span class="rk-dari">/ {{ $totalGuru }}</span><span class="rk-ket">Hadir hari ini · guru sudah presensi</span></div>
                {{-- Bilah: hijau tepat waktu, oranye terlambat, merah izin/sakit/alpa, abu belum presensi.
                     Kategori yang kartunya disembunyikan tidak diwarnai: terlambat dilebur ke hijau (tetap hadir),
                     izin/sakit/alpa & belum jadi ruang kosong agar proporsi terhadap total guru tetap benar. --}}
                @php
                    $rkLihatTerlambat = in_array('presensi_terlambat', $rkRincian, true);
                    $rkSegmen = [
                        'tepat' => $rkLihatTerlambat ? $rkHadir - $rkTerlambat : $rkHadir,
                        'terlambat' => $rkLihatTerlambat ? $rkTerlambat : 0,
                        'tidak-hadir' => $rkTidakHadir,
                        'belum' => $rkBelum,
                    ];
                    $rkSegmenTampil = ['tidak-hadir' => in_array('presensi_tidak_hadir', $rkRincian, true), 'belum' => in_array('presensi_belum', $rkRincian, true)];
                @endphp
                <div class="rk-bar" aria-hidden="true">
                    @foreach($rkSegmen as $seg => $jumlah)
                        @if($jumlah > 0)
                            <span data-seg="{{ $seg }}" style="flex-grow:{{ $jumlah }};" @class(['rk-warna-'.$seg => $rkSegmenTampil[$seg] ?? true])></span>
                        @endif
                    @endforeach
                </div>
            @endif
            @if($rkRincian)
                <div class="rk-tri" style="grid-template-columns:repeat({{ count($rkRincian) }},minmax(0,1fr))">
                    @if(in_array('presensi_terlambat', $rkRincian, true))
                        <div><div class="rk-h"><i class="rk-dot rk-warna-terlambat"></i>Terlambat</div><div class="rk-v rk-amber">{{ $rkTerlambat }} <small>guru</small></div><div class="rk-s">Melewati jam {{ substr($rkBatas, 0, 5) }}</div></div>
                    @endif
                    @if(in_array('presensi_tidak_hadir', $rkRincian, true))
                        <div><div class="rk-h"><i class="rk-dot rk-warna-tidak-hadir"></i>Izin / Sakit / Alpa</div><div class="rk-v rk-rose">{{ $rkTidakHadir }} <small>guru</small></div><div class="rk-s">{{ $rkIzin }} izin &bull; {{ $rkSakit }} sakit &bull; {{ $rkAlpa }} alpa</div></div>
                    @endif
                    @if(in_array('presensi_belum', $rkRincian, true))
                        <div><div class="rk-h"><i class="rk-dot rk-warna-belum"></i>Belum Presensi</div><div class="rk-v rk-slate">{{ $rkBelum }} <small>guru</small></div><div class="rk-s">Belum absen hari ini</div></div>
                    @endif
                </div>
            @endif
        </{{ $rkBuka ? 'a' : 'section' }}>
    @endif

    @if($rkSarpras)
        <section class="rk-pn{{ $rkBlok ? ' h-full' : ($rkPanel === 3 ? ' lg:col-span-2 xl:col-span-1' : '') }}" aria-label="Sarana dan Prasarana">
            <div class="rk-judul">Sarana &amp; Prasarana</div>
            <div class="rk-quad">
                @if(in_array('sarpras_aset', $rkSarpras, true))
                    <a href="{{ route('sarpras.aset.index') }}" class="rk-q"><div class="rk-h"><i data-lucide="package" class="w-3.5 h-3.5 rk-cp"></i>Total Aset</div><div class="rk-v rk-slate">{{ $rkAngka($sarpras['totalAset']) }} <small>unit</small></div><div class="rk-s">{{ $sarpras['nilaiTotalRp'] }}</div></a>
                @endif
                @if(in_array('sarpras_kerusakan', $rkSarpras, true))
                    <a href="{{ route('sarpras.kerusakan.index') }}" class="rk-q"><div class="rk-h"><i data-lucide="wrench" class="w-3.5 h-3.5 rk-rose"></i>Kerusakan Terbuka @if(($sarpras['kerusakanDarurat'] ?? 0) > 0)<span class="rk-badge" title="Darurat / urgensi tinggi">{{ $sarpras['kerusakanDarurat'] }}</span>@endif</div><div class="rk-v rk-rose">{{ $sarpras['kerusakanTerbuka'] }} <small>laporan</small></div><div class="rk-s">Lihat detail &rarr;</div></a>
                @endif
                @if(in_array('sarpras_peminjaman', $rkSarpras, true))
                    <a href="{{ route('sarpras.peminjaman.index') }}" class="rk-q"><div class="rk-h"><i data-lucide="clipboard-check" class="w-3.5 h-3.5 rk-amber"></i>Peminjaman Aktif</div><div class="rk-v rk-amber">{{ $sarpras['peminjamanAktif'] }} <small>proses</small></div><div class="rk-s">{{ $sarpras['peminjamanMenunggu'] }} menunggu approval &rarr;</div></a>
                @endif
                @if(in_array('sarpras_pengadaan', $rkSarpras, true))
                    <a href="{{ route('sarpras.pengadaan.index') }}" class="rk-q"><div class="rk-h"><i data-lucide="shopping-cart" class="w-3.5 h-3.5 rk-blue"></i>Pengadaan Pending</div><div class="rk-v rk-blue">{{ $sarpras['pengadaanPending'] }} <small>usulan</small></div><div class="rk-s">{{ $sarpras['pengadaanDisetujui'] }} sudah disetujui &rarr;</div></a>
                @endif
            </div>
        </section>
    @endif
@unless($rkBlok)
</div>
@endunless
@endif
