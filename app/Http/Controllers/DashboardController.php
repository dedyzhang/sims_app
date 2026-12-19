<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\InteractsWithAi;
use App\Models\Absensi;
use App\Models\Guru;
use App\Models\Jadwal;
use App\Models\Kelas;
use App\Models\Semester;
use App\Models\Setting;
use App\Models\Siswa;
use App\Models\UserPreference;
use App\Sarpras\Models\Aset;
use App\Sarpras\Models\LaporanKerusakan;
use App\Sarpras\Models\Peminjaman;
use App\Sarpras\Models\Pengadaan;
use App\Sarpras\Support\Rupiah;
use App\Services\Piket\PiketSyncService;
use App\Support\ModulAktif;
use App\Support\UserRole;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    use InteractsWithAi;

    public function __construct(private PiketSyncService $piketSync) {}

    public function index()
    {
        $user      = auth()->user();
        $semester  = Semester::aktif();
        $pref      = $user->prefTampilan(); // memo per-instance — reuse di dashboard.blade & layout

        $hidden = is_array($pref->dashboard_hidden) ? $pref->dashboard_hidden : [];
        $visible = static fn (string $block): bool => !in_array($block, $hidden, true);
        $stats = [];
        // Presensi guru hari ini: dihitung SEKALI di sini lalu di-share ke 4 blok dashboard
        // (hadir/terlambat/tidak-hadir/belum) via view — dulu tiap blok query sendiri (4x identik).
        // Blok tetap punya fallback `?? query` sbg jaring pengaman kalau var tak ter-share.
        $rowsPresensiHariIni = null;
        $totalGuru = null;
        $kelasStats = null;
        if (in_array($user->access, ['superadmin', 'admin', 'kepala', 'kurikulum', 'kesiswaan'])) {
            $tickerStats = \App\Support\TickerStats::raw();
            $totalGuru = $tickerStats['guru'];
            if (in_array($user->access, ['superadmin', 'admin', 'kepala'], true)
                && array_diff(['presensi_hadir', 'presensi_terlambat', 'presensi_tidak_hadir', 'presensi_belum'], $hidden)) {
                $rowsPresensiHariIni = \App\Models\PresensiGuru::whereDate('tanggal', now()->toDateString())->get();
            }
            
            // Optimization: Get classes with L/P counts to replace 5 separate queries in various dashboard blocks
            $kelasStats = \App\Models\Kelas::withCount([
                'siswa as siswa_l_count' => fn ($q) => $q->where('jk', 'L'),
                'siswa as siswa_p_count' => fn ($q) => $q->where('jk', 'P'),
            ])->orderBy('tingkat')->orderBy('kelas')->get();

            $stats = [
                'total_siswa' => $kelasStats->sum('siswa_l_count') + $kelasStats->sum('siswa_p_count'),
                'total_guru'  => $totalGuru,
                'total_kelas' => $kelasStats->count(),
                'siswa_l'     => $kelasStats->sum('siswa_l_count'),
                'siswa_p'     => $kelasStats->sum('siswa_p_count'),
            ];
        }

        $sosmed = $this->sosmedLinks();
        $aiQuotaUsage = in_array($user->access, ['superadmin', 'admin'], true) ? $this->aiPublicQuotaUsage() : null;

        // Data tambahan hanya untuk blok Sarpras yang tampil dan diizinkan.
        $sarpras = null;
        $sarprasRoles = ['superadmin', 'admin', 'kepala', 'sarpras'];
        if (UserRole::matches((string) $user->access, ...$sarprasRoles) && $user->can('sarpras.dashboard.lihat')) {
            $tickerStats = \App\Support\TickerStats::raw();
            $sarpras = [
                'totalAset'        => $tickerStats['aset'],
                'nilaiTotalRp'     => $visible('sarpras_aset') ? Rupiah::format(Aset::sum('nilai_perolehan')) : null,
                'kerusakanTerbuka' => $tickerStats['kerusakan'],
                'kerusakanDarurat' => $visible('sarpras_kerusakan') ? LaporanKerusakan::whereIn('status', ['dilaporkan', 'diterima'])->whereIn('urgensi', ['tinggi', 'darurat'])->count() : null,
                'peminjamanAktif'  => $tickerStats['peminjaman'],
                'peminjamanMenunggu' => $visible('sarpras_peminjaman') ? Peminjaman::where('status', 'diajukan')->count() : null,
                'pengadaanPending' => $visible('sarpras_pengadaan') ? Pengadaan::where('status', 'diajukan')->count() : null,
                'pengadaanDisetujui' => $visible('sarpras_pengadaan') ? Pengadaan::where('status', 'disetujui')->count() : null,
            ];
        }

        $siswaWidget = match ($user->access) {
            'siswa'    => $this->buildSiswaWidget($user->siswa, $hidden),
            'orangtua' => $this->buildSiswaWidget($user->orangtuaUtama?->siswa, $hidden),
            default    => null,
        };

        // ── Data Piket (Bila user adalah guru piket hari ini) ──
        $piketGuruTidakHadir = collect();
        $piketAktif = ModulAktif::aktif('piket')
            && $user->guru
            && \App\Models\JadwalPiket::isPiketAktif($user->guru->uuid);
        if ($piketAktif) {
            $tanggalPiket = now()->toDateString();
            $this->piketSync->syncHariIni($tanggalPiket);

            $piketGuruTidakHadir = !$visible('piket_guru_tidak_hadir') ? collect() : \App\Models\GuruTidakHadir::with([
                'guru:uuid,nama',
                'penugasanPengganti.jadwal.pelajaran',
                'penugasanPengganti.jadwal.kelas',
                'penugasanPengganti.tugasKelas',
                'penugasanPengganti.guruPengganti:uuid,nama'
            ])
            ->whereDate('tanggal', now()->toDateString())
            ->get();
        }

        return view('dashboard', compact('user', 'semester', 'pref', 'stats', 'sosmed', 'siswaWidget', 'sarpras', 'aiQuotaUsage', 'piketAktif', 'piketGuruTidakHadir', 'rowsPresensiHariIni', 'totalGuru', 'kelasStats'));
    }

    /** Data widget dashboard khusus siswa: jadwal hari ini, poin/P3, absensi, podium sekolah. */
    private function buildSiswaWidget(?Siswa $siswa, array $hidden = []): ?array
    {
        if (!$siswa) {
            return null;
        }

        $hariIni = (int) now()->isoWeekday(); // 1=Senin ... 7=Minggu
        $jadwals = in_array('siswa_jadwal', $hidden, true) ? collect() : Jadwal::with(['pelajaran', 'guru'])
            ->where('id_kelas', $siswa->id_kelas)
            ->where('hari', $hariIni)
            ->orderBy('jam_mulai')
            ->get();

        $showAttendance = !in_array('siswa_absensi', $hidden, true);
        // $absensiBulan (bulan berjalan) & $riwayat60 (60 hari terakhir, dipakai utk streak di
        // bawah) rentangnya tumpang-tindih — dulu 2 query terpisah menarik data yg sama 2x. Kini
        // 1 query rentang gabungan [min(awalBulan, 60hariLalu) .. akhirBulan], lalu di-filter jadi
        // dua view di memori. Pakai $now->copy() konsisten utk hindari mutasi objek Carbon.
        $now = now();
        $awalBulan2 = $now->copy()->startOfMonth();
        $akhirBulan2 = $now->copy()->endOfMonth();
        $batas60 = $now->copy()->subDays(60)->startOfDay();
        $awalGabungan = $batas60->lt($awalBulan2) ? $batas60 : $awalBulan2;

        $absensiGabungan = !$showAttendance ? collect() : Absensi::where('id_siswa', $siswa->uuid)
            ->whereBetween('tanggal', [$awalGabungan->toDateString(), $akhirBulan2->toDateString()])
            ->get()->keyBy(fn ($a) => $a->tanggal->format('Y-m-d'));

        // Unik per siswa + tanggal, termasuk hari ini.
        $absensiHariIni = $absensiGabungan->get($now->toDateString());
        $absensiBulan = $absensiGabungan->filter(fn ($a) => $a->tanggal->betweenIncluded($awalBulan2, $akhirBulan2));
        $rekapAbsensi = [
            'hadir' => $absensiBulan->where('status', 'hadir')->count(),
            'izin'  => $absensiBulan->where('status', 'izin')->count(),
            'sakit' => $absensiBulan->where('status', 'sakit')->count(),
            'alpa'  => $absensiBulan->where('status', 'alpa')->count(),
        ];
        $totalTercatat = array_sum($rekapAbsensi);
        $persenHadir = $totalTercatat > 0 ? (int) round($rekapAbsensi['hadir'] / $totalTercatat * 100) : null;

        // Kalender mini bulan berjalan: setiap tanggal dipetakan ke status (atau null bila belum ada catatan).
        $awalBulan = now()->startOfMonth();
        $kalenderBulan = [];
        for ($i = 0; $i < $awalBulan->daysInMonth; $i++) {
            $tgl = $awalBulan->copy()->addDays($i);
            $rec = $absensiBulan->get($tgl->format('Y-m-d'));
            $kalenderBulan[] = [
                'tanggal'  => $tgl,
                'status'   => $rec?->status,
                'isToday'  => $tgl->isToday(),
                'isWeekend' => $tgl->isWeekend(),
                'isFuture' => $tgl->isFuture(),
            ];
        }
        $offsetAwal = $awalBulan->dayOfWeekIso - 1; // 0 = Senin, kosongkan sel sebelum tanggal 1

        // Streak hadir berturut-turut (mundur dari hari ini, akhir pekan dilewati tanpa memutus
        // rentetan). $riwayat60 diturunkan dari $absensiGabungan yg sudah ditarik di atas — tak
        // query ulang. Streak cuma jalan mundur dari hari ini, jadi batas atas akhirBulan aman.
        $riwayat60 = $absensiGabungan->filter(fn ($a) => $a->tanggal->gte($batas60));
        $streakHadir = 0;
        $cursor = now()->startOfDay();
        while (true) {
            if ($cursor->isWeekend()) {
                $cursor->subDay();
                continue;
            }
            $rec = $riwayat60->get($cursor->format('Y-m-d'));
            if (!$rec || $rec->status !== 'hadir') {
                break;
            }
            $streakHadir++;
            $cursor->subDay();
        }

        $jenisAturan = Setting::get('jenis_aturan', 'p3');
        $poin = in_array('siswa_poin', $hidden, true) ? null : ($jenisAturan === 'poin'
            ? PoinController::hitung($siswa->uuid)
            : P3Controller::totalsFor($siswa->uuid));
        $podium = $jenisAturan === 'poin' && !in_array('siswa_podium', $hidden, true) ? PoinController::top3Sekolah() : null;

        return compact(
            'siswa', 'jadwals', 'hariIni', 'absensiHariIni', 'rekapAbsensi', 'persenHadir',
            'kalenderBulan', 'offsetAwal', 'streakHadir', 'jenisAturan', 'poin', 'podium'
        );
    }

    /** Bangun daftar tautan media sosial sekolah yang aktif untuk dashboard. */
    private function sosmedLinks(): array
    {
        if (Setting::get('sosmed_aktif', '1') !== '1') {
            return [];
        }

        $links = [];
        foreach (config('sosmed') as $key => $meta) {
            if (Setting::get("sosmed_{$key}_on", '0') !== '1') {
                continue;
            }
            $val = trim((string) Setting::get("sosmed_{$key}_url", ''));
            if ($val === '') {
                continue;
            }
            $links[$key] = [
                'label' => $meta['label'],
                'href'  => match ($meta['type']) {
                    'wa'    => 'https://wa.me/' . preg_replace('/\D/', '', $val),
                    'email' => 'mailto:' . $val,
                    default => preg_match('#^https?://#i', $val) ? $val : 'https://' . $val,
                },
            ];
        }

        return $links;
    }

    /** Simpan urutan blok dashboard hasil drag & drop. */
    public function saveLayout(Request $request)
    {
        $allowed = implode(',', UserPreference::DASHBOARD_BLOCKS);
        $data = $request->validate([
            'layout'   => ['present', 'array', 'required_without:hidden'],
            'layout.*' => ['string', 'in:' . $allowed],
            'hidden'   => ['nullable', 'array'],
            'hidden.*' => ['string', 'in:' . $allowed],
        ]);

        // Saring duplikat & jaga hanya blok yang dikenal, urutannya sesuai kiriman.
        $layout = array_values(array_unique($data['layout']));
        $hidden = array_values(array_unique($data['hidden'] ?? []));

        auth()->user()->preference()->updateOrCreate(
            ['user_uuid' => auth()->id()],
            ['dashboard_layout' => $layout, 'dashboard_hidden' => $hidden]
        );

        return response()->json(['success' => true, 'layout' => $layout, 'hidden' => $hidden]);
    }
}
