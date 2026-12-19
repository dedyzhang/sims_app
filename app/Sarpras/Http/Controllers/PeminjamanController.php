<?php

namespace App\Sarpras\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\JamPelajaran;
use App\Models\User;
use App\Sarpras\Exports\PeminjamanBarangExport;
use App\Sarpras\Exports\PeminjamanRuanganExport;
use App\Sarpras\Http\Requests\PeminjamanRequest;
use App\Sarpras\Models\Aset;
use App\Sarpras\Models\DenahRuangan;
use App\Sarpras\Models\Peminjaman;
use App\Sarpras\Services\RuanganJadwalService;
use App\Sarpras\Services\SarprasActivityLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;

class PeminjamanController extends Controller
{
    public function __construct(
        private readonly RuanganJadwalService $jadwalRuangan,
    ) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $pemilik = $this->batasPemilik($user);
        $tab = $request->query('tab') === 'ruangan' ? 'ruangan' : 'barang';
        $filter = array_filter($request->only($tab === 'barang' ? ['status', 'dari', 'sampai'] : ['status', 'dari', 'sampai', 'ruangan_id']), 'is_string');
        $data = ['tab' => $tab, 'hanyaMilikSaya' => $pemilik !== null, 'filterExport' => $filter];
        $withPeminjam = ['peminjam:uuid,username', 'peminjam.guru:uuid,id_login,nama'];

        if ($tab === 'barang') {
            $peminjaman = PeminjamanBarangExport::query($filter['dari'] ?? null, $filter['sampai'] ?? null, $filter['status'] ?? null, $pemilik)
                ->select('id', 'peminjam_id', 'ruangan_id', 'keperluan', 'mulai', 'selesai', 'tgl_pinjam', 'tgl_kembali_rencana', 'status')
                ->with('ruangan:id,kode')
                ->when($pemilik === null, fn ($q) => $q->with($withPeminjam))
                ->withCount('items')
                ->latest()
                ->paginate(25)
                ->withQueryString();

            return view('sarpras.peminjaman.index', $data + compact('peminjaman'));
        }

        $kolomRiwayat = ['id', 'ruangan_id', 'peminjam_id', 'keperluan', 'mulai', 'selesai', 'status'];
        $riwayatRuangan = PeminjamanRuanganExport::query($filter['dari'] ?? null, $filter['sampai'] ?? null, $filter['status'] ?? null, $filter['ruangan_id'] ?? null, $pemilik)
            ->orderByDesc('mulai')
            ->paginate(25, $kolomRiwayat)
            ->withQueryString();
        // Antrean persetujuan tetap lengkap walau riwayat dibagi per halaman.
        $pending = $user->can('sarpras.peminjaman.setujui')
            ? Peminjaman::whereNotNull('ruangan_id')->where('status', 'diajukan')->orderBy('mulai')->get($kolomRiwayat)
            : new \Illuminate\Database\Eloquent\Collection();
        (new \Illuminate\Database\Eloquent\Collection($riwayatRuangan->getCollection()->concat($pending)->all()))
            ->load([...$withPeminjam, 'ruangan:id,kode']);

        $statusFilter = $request->string('status_ruangan')->toString();
        $rooms = DenahRuangan::select('id', 'kode', 'nama', 'status')->with([
            'aset' => fn ($q) => $q->select('id', 'nama', 'ruangan_id', 'kondisi')->orderBy('nama')->orderBy('id')->limit(4),
        ])->withCount([
            'aset',
            'aset as aset_baik_count' => fn ($q) => $q->where('kondisi', 'baik'),
            'aset as aset_berisiko_count' => fn ($q) => $q->whereIn('kondisi', ['rusak_ringan', 'rusak_berat', 'hilang']),
            'aset as aset_tidak_aktif_count' => fn ($q) => $q->where('status', '!=', 'aktif'),
        ])->when($statusFilter, fn ($q, $v) => $q->where('status', $v))->orderBy('kode')->get();

        $tanggal = $request->query('tanggal_timeline');
        $hari = is_string($tanggal) && ! validator(['tanggal' => $tanggal], ['tanggal' => 'date_format:Y-m-d'])->fails()
            ? Carbon::parse($tanggal)->startOfDay() : today();
        $awalTimeline = $hari->copy()->setTime(6, 0);
        $akhirTimeline = $hari->copy()->setTime(18, 0);
        // Timeline bersama hanya berisi waktu dan status, bukan identitas/keperluan peminjam.
        $jadwalTimeline = $rooms->isEmpty() ? collect() : Peminjaman::query()
            ->whereIn('ruangan_id', $rooms->modelKeys())
            ->whereIn('status', ['diajukan', 'dipinjam', 'terlambat'])
            ->where('mulai', '<', $akhirTimeline)
            ->where('selesai', '>', $awalTimeline)
            ->get(['ruangan_id', 'mulai', 'selesai', 'status'])
            ->groupBy('ruangan_id');

        $canBook = $user->can('sarpras.peminjaman.ajukan');
        $allRooms = $canBook && $statusFilter ? DenahRuangan::orderBy('kode')->get(['id', 'kode', 'nama']) : $rooms;
        $booking = $canBook ? $this->defaultBookingRuangan() : [];

        return view('sarpras.peminjaman.index', $data + compact(
            'riwayatRuangan', 'pending', 'rooms', 'allRooms', 'hari', 'awalTimeline', 'akhirTimeline', 'jadwalTimeline', 'canBook', 'booking',
        ));
    }

    private function batasPemilik(User $user): ?string
    {
        return $user->can('sarpras.peminjaman.setujui') || $user->can('sarpras.peminjaman.kelola') ? null : $user->getKey();
    }

    public function create(): View
    {
        $aset = Aset::where('status', 'aktif')->orderBy('nama')->get(['id', 'kode', 'nama']);
        $ruangan = DenahRuangan::orderBy('kode')->get(['id', 'kode', 'nama']);

        return view('sarpras.peminjaman.create', compact('aset', 'ruangan'));
    }

    public function store(PeminjamanRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $mulai = Carbon::parse($data['mulai']);
        $selesai = Carbon::parse($data['selesai']);

        if (! empty($data['ruangan_id'])) {
            $mulai->setTimezone(config('app.timezone'));
            $selesai->setTimezone(config('app.timezone'));
        }

        $asetIds = array_values(array_unique($data['aset_id'] ?? []));
        $peminjaman = DB::transaction(function () use ($request, $data, $mulai, $selesai, $asetIds) {
            if (! empty($data['ruangan_id']) && ($pesan = $this->cekBookingRuangan($data['ruangan_id'], $mulai, $selesai))) {
                return $pesan;
            }
            if ($pesan = $this->jadwalRuangan->cekAset($asetIds, $mulai, $selesai)) {
                return $pesan;
            }
            if (! empty($data['ruangan_id']) && $selesai->lte(now())) {
                return 'Jam selesai pemakaian ruangan sudah lewat.';
            }

            $peminjaman = Peminjaman::create([
                'kode' => 'PJM-' . now()->format('Ymd') . '-' . Str::upper(Str::random(4)),
                'peminjam_id' => $request->user()->getKey(),
                'ruangan_id' => $data['ruangan_id'] ?? null,
                'keperluan' => $data['keperluan'],
                'mulai' => $mulai,
                'selesai' => $selesai,
                'tgl_pinjam' => $mulai->toDateString(),
                'tgl_kembali_rencana' => $selesai->toDateString(),
                'status' => 'dipinjam',
                'disetujui_oleh' => $request->user()->getKey(),
                'disetujui_pada' => now(),
            ]);

            foreach ($asetIds as $asetId) {
                $peminjaman->items()->create([
                    'aset_id' => $asetId,
                    'qty' => (int) ($data['qty'][$asetId] ?? 1),
                ]);
            }

            if ($asetIds !== []) {
                Aset::whereIn('id', $asetIds)->update(['status' => 'dipinjam']);
            }

            return $peminjaman;
        }, 3); // SQLite: ulang otomatis bila "database is locked" saat booking bersamaan.

        if (is_string($peminjaman)) {
            return back()->withInput()->with('gagal', $peminjaman);
        }

        SarprasActivityLogger::log('peminjaman.auto_disetujui', $peminjaman, [
            'ruangan_id' => $peminjaman->ruangan_id,
            'jumlah_aset' => count($asetIds),
        ]);

        return redirect()->route('sarpras.peminjaman.show', $peminjaman)
            ->with('sukses', 'Peminjaman tersedia dan langsung tercatat. Tidak perlu menunggu persetujuan.');
    }

    /** Ajukan pemakaian ruangan saja (form cepat dari tab ruangan). */
    public function storeRuangan(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'ruangan_id' => ['required', 'uuid', 'exists:sarpras_denah_ruangan,id'],
            'keperluan' => ['required', 'string', 'max:255'],
            'tanggal' => ['required', 'date_format:Y-m-d'],
            'jam_mulai' => ['required', 'date_format:H:i'],
            'jam_selesai' => ['required', 'date_format:H:i', 'after:jam_mulai'],
        ], [
            'jam_selesai.after' => 'Jam selesai harus setelah jam mulai.',
        ]);

        $mulai = Carbon::parse($data['tanggal'] . ' ' . $data['jam_mulai']);
        $selesai = Carbon::parse($data['tanggal'] . ' ' . $data['jam_selesai']);

        $peminjaman = DB::transaction(function () use ($request, $data, $mulai, $selesai) {
            if ($pesan = $this->cekBookingRuangan($data['ruangan_id'], $mulai, $selesai)) {
                return $pesan;
            }

            return Peminjaman::create([
                'kode' => 'PJM-' . now()->format('Ymd') . '-' . Str::upper(Str::random(4)),
                'peminjam_id' => $request->user()->getKey(),
                'ruangan_id' => $data['ruangan_id'],
                'keperluan' => $data['keperluan'],
                'mulai' => $mulai,
                'selesai' => $selesai,
                'tgl_pinjam' => $mulai->toDateString(),
                'tgl_kembali_rencana' => $selesai->toDateString(),
                'status' => 'dipinjam',
                'disetujui_oleh' => $request->user()->getKey(),
                'disetujui_pada' => now(),
            ]);
        }, 3); // SQLite: ulang otomatis bila "database is locked" saat booking bersamaan.

        if (is_string($peminjaman)) {
            return back()->withInput()->with('gagal', $peminjaman);
        }

        SarprasActivityLogger::log('peminjaman.ruangan.auto_disetujui', $peminjaman);

        return redirect()->route('sarpras.peminjaman.index', ['tab' => 'ruangan'])
            ->with('sukses', 'Ruangan tersedia dan langsung tercatat dipinjam. Tidak perlu menunggu persetujuan.');
    }

    /** Panggil dalam transaksi yang sama dengan penyimpanan booking. */
    private function cekBookingRuangan(string $id, Carbon $mulai, Carbon $selesai): ?string
    {
        $sekarang = now();
        if ($sekarang->lt($sekarang->copy()->setTime(6, 0))) {
            return 'Booking ruangan hari ini dibuka pukul 06.00 waktu sekolah.';
        }

        $zona = $sekarang->getTimezone();
        if (! $mulai->copy()->setTimezone($zona)->isSameDay($sekarang)
            || ! $selesai->copy()->setTimezone($zona)->isSameDay($sekarang)) {
            return 'Booking ruangan hanya untuk hari ini. Pilih jam mulai dan selesai pada tanggal yang sama.';
        }
        // Pemakaian paling awal 06.00 dan paling lambat akhir jam pelajaran terakhir hari ini
        // (jadwal jam pelajaran). Jam mulai boleh sudah lewat (slot sedang berjalan) selama
        // slotnya belum selesai. Presisi formulir menit.
        if ($mulai->lt($sekarang->copy()->setTime(6, 0))) {
            return 'Pemakaian ruangan paling awal pukul 06.00.';
        }
        $batas = $this->batasBookingHariIni();
        if (! $batas) {
            return 'Hari ini tidak ada jadwal pelajaran, jadi booking ruangan ditutup.';
        }
        if ($selesai->gt($batas)) {
            return 'Booking ruangan hari ini hanya sampai pukul '.$batas->format('H:i').', sesuai akhir jam pelajaran.';
        }
        if ($selesai->lte($sekarang->copy()->startOfMinute())) {
            return 'Jam selesai pemakaian ruangan sudah lewat.';
        }

        $ruangan = $this->jadwalRuangan->kunciRuangan($id);
        if ($selesai->lte(now())) {
            return 'Jam selesai pemakaian ruangan sudah lewat.';
        }
        if ($ruangan?->status !== 'tersedia') {
            return 'Ruangan sudah digunakan atau tidak tersedia.';
        }
        if ($this->jadwalRuangan->bentrok($id, $mulai, $selesai)) {
            return 'Ruangan sudah digunakan atau dipinjam pada rentang waktu tersebut.';
        }

        return $selesai->lte(now()) ? 'Jam selesai pemakaian ruangan sudah lewat.' : null;
    }

    /** Akhir jam pelajaran (jenis 'pelajaran') terakhir hari ini; null bila hari ini tanpa jadwal. */
    private function batasBookingHariIni(): ?Carbon
    {
        $akhir = JamPelajaran::where('hari', now()->dayOfWeekIso)
            ->where('jenis', 'pelajaran')
            ->max('jam_selesai');

        return $akhir ? now()->setTimeFromTimeString((string) $akhir)->startOfMinute() : null;
    }

    private function defaultBookingRuangan(): array
    {
        $sekarang = now();
        $buka = $sekarang->copy()->setTime(6, 0);
        $batas = $this->batasBookingHariIni();
        $tersedia = $batas && $batas->gt($buka) && $sekarang->lt($batas);
        $mulai = $tersedia ? $sekarang->copy()->max($buka)->ceilMinutes(15)->min($batas->copy()->subMinute()) : null;

        return [
            'buka' => $buka, 'batas' => $batas, 'bisaAjukan' => $tersedia && $sekarang->gte($buka),
            'mulai' => $mulai, 'selesai' => $mulai?->copy()->addHour()->min($batas),
        ];
    }

    public function show(Peminjaman $peminjaman): View
    {
        $pemilik = $this->batasPemilik(auth()->user());
        abort_if($pemilik !== null && $peminjaman->peminjam_id !== $pemilik, 403);

        $peminjaman->load(['peminjam:uuid,username', 'peminjam.guru:uuid,id_login,nama', 'ruangan:id,kode,nama', 'items.aset:id,kode,nama']);
        $namaPeminjam = $peminjaman->peminjam?->guru?->nama ?? $peminjaman->peminjam?->username;

        return view('sarpras.peminjaman.show', compact('peminjaman', 'namaPeminjam'));
    }

    public function setujui(Request $request, Peminjaman $peminjaman): RedirectResponse
    {
        $hasil = DB::transaction(function () use ($request, $peminjaman) {
            $ruangan = $peminjaman->ruangan_id ? $this->jadwalRuangan->kunciRuangan($peminjaman->ruangan_id) : null;
            $aktual = Peminjaman::whereKey($peminjaman->getKey())->lockForUpdate()->first();
            if ($aktual?->status !== 'diajukan') {
                return 'Peminjaman sudah diproses.';
            }

            // Pengajuan lama tidak mengikuti pembatasan hari pembuatan booking baru.
            // Pinjaman barang lama tanpa jam memakai tanggal inklusif.
            $mulai = $aktual->mulai ?? $aktual->tgl_pinjam;
            $selesai = $aktual->selesai ?? $aktual->tgl_kembali_rencana?->copy()->addDay();
            if (! $mulai || ! $selesai || $selesai->lte($mulai) || $selesai->lte(now())) {
                return 'Tidak bisa disetujui: jadwal peminjaman tidak valid atau sudah lewat.';
            }
            if ($aktual->ruangan_id) {
                if ($ruangan?->id !== $aktual->ruangan_id || $ruangan->status !== 'tersedia' || ! $aktual->mulai || ! $aktual->selesai) {
                    return 'Tidak bisa disetujui: ruangan atau jadwalnya tidak tersedia.';
                }
                if ($this->jadwalRuangan->bentrok($ruangan->id, $mulai, $selesai, $aktual->id)) {
                    return 'Tidak bisa disetujui: jadwal ruangan bentrok dengan peminjaman lain.';
                }
            }

            $asetIds = $aktual->items()->lockForUpdate()->pluck('aset_id')->filter()->unique()->values()->all();
            if ($pesan = $this->jadwalRuangan->cekAset($asetIds, $mulai, $selesai, $aktual->id)) {
                return 'Tidak bisa disetujui: '.$pesan;
            }
            if ($selesai->lte(now())) {
                return 'Tidak bisa disetujui: jadwal peminjaman sudah lewat.';
            }

            $aktual->update([
                'status' => 'dipinjam',
                'disetujui_oleh' => $request->user()->getKey(),
                'disetujui_pada' => now(),
            ]);
            if ($asetIds !== []) {
                Aset::whereKey($asetIds)->update(['status' => 'dipinjam']);
            }

            return $aktual;
        }, 3);

        if (is_string($hasil)) {
            return back()->with('gagal', $hasil);
        }
        SarprasActivityLogger::log('peminjaman.disetujui', $hasil);

        return back()->with('sukses', 'Peminjaman disetujui.');
    }

    public function tolak(Request $request, Peminjaman $peminjaman): RedirectResponse
    {
        $request->validate(['alasan_tolak' => ['required', 'string', 'max:1000']]);
        $ditolak = Peminjaman::whereKey($peminjaman->getKey())->where('status', 'diajukan')->update([
            'status' => 'ditolak',
            'alasan_tolak' => $request->alasan_tolak,
            'disetujui_oleh' => $request->user()->getKey(),
            'disetujui_pada' => now(),
        ]);
        if (! $ditolak) {
            return back()->with('gagal', 'Peminjaman sudah diproses.');
        }

        SarprasActivityLogger::log('peminjaman.ditolak', $peminjaman);

        return back()->with('sukses', 'Peminjaman ditolak.');
    }

    public function kembalikan(Request $request, Peminjaman $peminjaman): RedirectResponse
    {
        if (! $request->user()->can('sarpras.peminjaman.kelola') && $peminjaman->peminjam_id !== $request->user()->getKey()) {
            abort(403, 'Anda tidak berhak menyelesaikan peminjaman ini.');
        }

        $hasil = DB::transaction(function () use ($peminjaman) {
            $aktual = Peminjaman::whereKey($peminjaman->getKey())->lockForUpdate()->first();
            if (! in_array($aktual?->status, ['dipinjam', 'terlambat'], true)) {
                return null;
            }
            $aktual->update(['status' => 'dikembalikan', 'tgl_kembali_aktual' => now()->toDateString()]);
            // Pertahankan pinjaman aktif lainnya, dan jangan buka peminjaman aset yang masih rusak.
            Aset::where('status', 'dipinjam')
                ->whereIn('id', $aktual->items()->getQuery()->select('aset_id'))
                ->whereDoesntHave('peminjamanItem.peminjaman', fn ($q) => $q->whereIn('status', ['dipinjam', 'terlambat']))
                ->update(['status' => DB::raw("case when exists (
                    select 1 from sarpras_perbaikan where aset_id = sarpras_aset.id and status in ('antri', 'dikerjakan')
                ) or exists (
                    select 1 from sarpras_laporan_kerusakan where aset_id = sarpras_aset.id and status in ('dilaporkan', 'diterima')
                ) then 'perbaikan' else 'aktif' end")]);

            return $aktual;
        }, 3);
        if (! $hasil) {
            return back()->with('gagal', 'Status peminjaman tidak bisa dikembalikan.');
        }

        SarprasActivityLogger::log('peminjaman.dikembalikan', $hasil);

        return back()->with('sukses', 'Peminjaman selesai / aset dikembalikan.');
    }

    public function destroy(Request $request, Peminjaman $peminjaman): RedirectResponse
    {
        if (! $request->user()->can('sarpras.peminjaman.kelola') && $peminjaman->peminjam_id !== $request->user()->getKey()) {
            abort(403, 'Anda tidak berhak menghapus peminjaman ini.');
        }

        $dihapus = DB::transaction(function () use ($peminjaman) {
            $aktual = Peminjaman::whereKey($peminjaman->getKey())->lockForUpdate()->first();
            if (! $aktual || in_array($aktual->status, ['dipinjam', 'terlambat'], true)) {
                return false;
            }
            $aktual->items()->delete();

            return $aktual->delete();
        }, 3);
        if (! $dihapus) {
            return back()->with('gagal', 'Peminjaman tidak ditemukan atau masih aktif.');
        }

        SarprasActivityLogger::log('peminjaman.dihapus', $peminjaman);

        return back()->with('sukses', 'Riwayat jadwal ruangan berhasil dihapus.');
    }

    public function exportRuanganExcel(Request $request)
    {
        $filename = 'arsip-peminjaman-ruangan-' . now()->format('Ymd') . '.xlsx';

        return Excel::download(
            new PeminjamanRuanganExport(
                $request->query('dari'),
                $request->query('sampai'),
                $request->query('status'),
                $request->query('ruangan_id'),
                $this->batasPemilik($request->user()),
            ),
            $filename
        );
    }

    public function exportBarangExcel(Request $request)
    {
        $user = $request->user();
        $canKelola = $this->batasPemilik($user) === null;
        $filename = 'arsip-peminjaman-barang-' . now()->format('Ymd') . '.xlsx';

        return Excel::download(
            new PeminjamanBarangExport(
                $request->query('dari'),
                $request->query('sampai'),
                $request->query('status'),
                $user->uuid,
                $canKelola
            ),
            $filename
        );
    }
}
