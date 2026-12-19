<?php

namespace App\Sarpras\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Sarpras\Http\Requests\DenahRequest;
use App\Sarpras\Models\Aset;
use App\Sarpras\Models\Denah;
use App\Sarpras\Models\DenahRuangan;
use App\Sarpras\Models\LaporanKerusakan;
use App\Sarpras\Models\Peminjaman;
use App\Sarpras\Services\FotoCompressor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

class DenahController extends Controller
{
    public function index(): View
    {
        // Dikelompokkan per gedung; tiap gedung memuat beberapa lantai/denah.
        $denah = Denah::withCount('ruangan')
            ->orderBy('gedung')
            ->orderBy('lantai')
            ->orderBy('nama')
            ->get();

        $gedungGroups = $denah->groupBy(fn ($d) => $d->gedung ?: 'Tanpa Gedung');
        $ruanganPerStatus = DenahRuangan::query()
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $denahStats = [
            'gedung' => $gedungGroups->count(),
            'lantai' => $denah->count(),
            'ruangan' => DenahRuangan::count(),
            'tanpa_gambar' => $denah->whereNull('gambar_path')->count(),
            'tanpa_ruangan' => $denah->where('ruangan_count', 0)->count(),
            'tersedia' => (int) ($ruanganPerStatus['tersedia'] ?? 0),
            'digunakan' => (int) ($ruanganPerStatus['digunakan'] ?? 0),
            'maintenance' => (int) ($ruanganPerStatus['maintenance'] ?? 0),
        ];

        return view('sarpras.denah.index', compact('gedungGroups', 'denahStats'));
    }

    /** Halaman denah interaktif: gambar + hotspot ruangan (koordinat persen). */
    public function show(Request $request, Denah $denah): View
    {
        // Eager load ruangan -> cegah N+1 saat render hotspot.
        $denah->load('ruangan');

        // Lantai lain pada gedung yang sama (untuk pemilih lantai).
        $lantaiSegedung = $denah->gedung
            ? Denah::where('gedung', $denah->gedung)->orderBy('lantai')->orderBy('nama')->get(['id', 'nama', 'lantai'])
            : collect([$denah]);

        // Agregat status per ruangan untuk pewarnaan interaktif (mode "Status").
        $ruanganIds = $denah->ruangan->pluck('id');

        $jmlAset = Aset::whereIn('ruangan_id', $ruanganIds)
            ->selectRaw('ruangan_id, count(*) as c')->groupBy('ruangan_id')->pluck('c', 'ruangan_id');

        $jmlKerusakan = LaporanKerusakan::whereIn('ruangan_id', $ruanganIds)
            ->whereIn('status', ['dilaporkan', 'diterima'])
            ->selectRaw('ruangan_id, count(*) as c')->groupBy('ruangan_id')->pluck('c', 'ruangan_id');

        [$tanggal, $jadwalRuangan] = $this->jadwalRuangan($request, $denah);

        return view('sarpras.denah.show', compact(
            'denah', 'lantaiSegedung', 'jmlAset', 'jmlKerusakan', 'tanggal', 'jadwalRuangan'
        ));
    }

    public function editorData(Request $request, Denah $denah): JsonResponse
    {
        $denah->load('ruangan:id,denah_id,kode,nama,pos_x,pos_y,lebar,tinggi,warna,status');
        [$tanggal, $jadwal] = $this->jadwalRuangan($request, $denah);

        return response()->json([
            'nama' => $denah->nama,
            'gambar' => $denah->gambar_path ? Storage::url($denah->gambar_path) : null,
            'tanggal' => $tanggal,
            'cs' => csrf_token(),
            'kembali' => route('sarpras.denah.show', [$denah, 'tanggal' => $tanggal]),
            'ruangan' => $denah->ruangan->map(fn (DenahRuangan $r) => [
                'id' => $r->id, 'kode' => $r->kode, 'nama' => $r->nama,
                'x' => (float) ($r->pos_x ?? 50), 'y' => (float) ($r->pos_y ?? 50),
                'w' => (float) ($r->lebar ?? 14), 'h' => (float) ($r->tinggi ?? 9),
                'warna' => $r->warna_hex,
                'simpan' => route('sarpras.ruangan.posisi', $r),
            ] + $jadwal[$r->id])->values(),
        ])->header('Cache-Control', 'private, no-store');
    }

    /** Booking untuk satu lantai dalam satu query, tanpa profil peminjam. */
    private function jadwalRuangan(Request $request, Denah $denah): array
    {
        $data = $request->validate(['tanggal' => ['sometimes', 'required', 'date_format:Y-m-d']]);
        $now = now();
        $tanggal = $data['tanggal'] ?? $now->toDateString();
        $hari = $now->copy()->modify($tanggal)->startOfDay();
        $pinjam = $denah->ruangan->isEmpty() ? collect() : Peminjaman::query()
            ->whereIn('ruangan_id', $denah->ruangan->modelKeys())
            ->whereIn('status', ['diajukan', 'dipinjam', 'terlambat'])
            ->where('mulai', '<', $hari->copy()->addDay())
            ->where('selesai', '>', $hari)
            ->orderBy('mulai')->get(['ruangan_id', 'status', 'mulai', 'selesai'])->groupBy('ruangan_id');

        $jadwal = $denah->ruangan->mapWithKeys(function (DenahRuangan $r) use ($pinjam, $now, $tanggal) {
            $slots = ($pinjam[$r->id] ?? collect())->map(function (Peminjaman $p) use ($now) {
                $lintasHari = ! $p->mulai->isSameDay($p->selesai);
                $format = $lintasHari ? 'd/m H:i' : 'H:i';
                $status = match (true) {
                    // Slot yang sudah selesai selalu "lewat", termasuk pengajuan lama yang tak pernah diproses.
                    $p->selesai <= $now => 'lewat',
                    $p->status === 'diajukan' => 'menunggu',
                    $p->mulai <= $now => 'dipinjam',
                    default => 'dijadwalkan',
                };

                return ['status' => $status, 'jam' => $p->mulai->format($format).' – '.$p->selesai->format($format)];
            })->values();
            $labels = ['menunggu' => 'Menunggu persetujuan', 'dipinjam' => 'Sedang dipinjam', 'lewat' => 'Slot telah lewat', 'dijadwalkan' => 'Dijadwalkan'];
            $status = match (true) {
                $r->status === 'maintenance' => 'maintenance',
                $slots->contains('status', 'dipinjam') => 'dipinjam',
                $tanggal === $now->toDateString() && $r->status === 'digunakan' => 'digunakan',
                $slots->contains('status', 'dijadwalkan') => 'dijadwalkan',
                $slots->contains('status', 'menunggu') => 'menunggu',
                $tanggal !== $now->toDateString() && $slots->isNotEmpty() => 'lewat',
                default => 'tersedia',
            };

            return [$r->id => [
                'status' => $status,
                'label' => ($labels + ['maintenance' => 'Pemeliharaan', 'digunakan' => 'Sedang digunakan', 'tersedia' => 'Tersedia'])[$status],
                'slots' => $slots->map(fn ($slot) => ['label' => $labels[$slot['status']], 'jam' => $slot['jam']])->all(),
            ]];
        });

        return [$tanggal, $jadwal];
    }

    public function create(Request $request): View
    {
        // Prefill gedung saat menambah lantai pada gedung yang sudah ada.
        $denah = new Denah(['gedung' => $request->query('gedung')]);

        return view('sarpras.denah.form', compact('denah'));
    }

    public function store(DenahRequest $request, FotoCompressor $compressor): RedirectResponse
    {
        $data = $request->safe()->only(['nama', 'gedung', 'lantai', 'deskripsi']);
        $data['nama'] = $this->namaDenah($data);

        try {
            // Kompres gambar denah (<=2MB) bila ada.
            if ($request->hasFile('gambar')) {
                $data['gambar_path'] = $compressor->compress($request->file('gambar'), 'sarpras/denah', 'webp');
            }
        } catch (\Throwable $e) {
            return back()->withInput()->with('gagal', 'Gagal memproses gambar denah: ' . $e->getMessage());
        }

        $denah = Denah::create($data);

        $pesan = empty($data['gambar_path'])
            ? 'Denah dibuat. Unggah gambar denah lalu tambahkan ruangan dari halaman ini.'
            : 'Denah dibuat. Tambahkan atau atur ruangan dari halaman denah.';

        return redirect()->route('sarpras.denah.show', $denah)->with('sukses', $pesan);
    }

    public function edit(Denah $denah): View
    {
        return view('sarpras.denah.form', compact('denah'));
    }

    public function update(DenahRequest $request, Denah $denah, FotoCompressor $compressor): RedirectResponse
    {
        $data = $request->safe()->only(['nama', 'gedung', 'lantai', 'deskripsi']);
        $data['nama'] = $this->namaDenah($data);

        try {
            if ($request->hasFile('gambar')) {
                // Hapus gambar lama lalu simpan hasil kompresi baru.
                $compressor->hapus($denah->gambar_path);
                $data['gambar_path'] = $compressor->compress($request->file('gambar'), 'sarpras/denah', 'webp');
            }
        } catch (\Throwable $e) {
            return back()->withInput()->with('gagal', 'Gagal memproses gambar denah: ' . $e->getMessage());
        }

        $denah->update($data);

        return redirect()->route('sarpras.denah.show', $denah)->with('sukses', 'Denah diperbarui.');
    }

    public function destroy(Denah $denah, FotoCompressor $compressor): RedirectResponse
    {
        $compressor->hapus($denah->gambar_path);
        $denah->delete();

        return redirect()->route('sarpras.denah.index')->with('sukses', 'Denah dihapus.');
    }

    /** Import gambar denah dari file (jpg/jpeg/png/webp/gif/bmp). */
    public function imporGambar(Request $request, Denah $denah, FotoCompressor $compressor): RedirectResponse
    {
        $request->validate([
            'gambar' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp,gif,bmp', 'max:10240'],
        ], [
            'gambar.required' => 'Pilih berkas gambar denah.',
            'gambar.image' => 'Berkas harus berupa gambar.',
            'gambar.mimes' => 'Format didukung: jpg, jpeg, png, webp, gif, bmp.',
            'gambar.max' => 'Ukuran gambar maksimal 10MB.',
        ]);

        try {
            $compressor->hapus($denah->gambar_path);
            $denah->update([
                'gambar_path' => $compressor->compress($request->file('gambar'), 'sarpras/denah', 'webp'),
            ]);
        } catch (\Throwable $e) {
            return back()->with('gagal', 'Gagal mengimpor gambar denah: ' . $e->getMessage());
        }

        return redirect()->route('sarpras.denah.show', $denah)
            ->with('sukses', 'Gambar denah berhasil diimpor. Tambahkan atau atur ruangan dari halaman ini.');
    }

    /** Hapus gambar denah (mis. hasil import yang tidak sesuai). Blok ruangan tetap. */
    public function hapusGambar(Denah $denah, FotoCompressor $compressor): RedirectResponse
    {
        if (empty($denah->gambar_path)) {
            return back()->with('gagal', 'Belum ada gambar denah untuk dihapus.');
        }

        try {
            $compressor->hapus($denah->gambar_path);
            $denah->update(['gambar_path' => null]);
        } catch (\Throwable $e) {
            return back()->with('gagal', 'Gagal menghapus gambar denah: ' . $e->getMessage());
        }

        return redirect()->route('sarpras.denah.show', $denah)
            ->with('sukses', 'Gambar denah dihapus. Anda bisa import ulang dari halaman ini.');
    }

    /**
     * Bentuk nama denah. Bila nama dikosongkan, dibuat otomatis dari
     * gedung + lantai, mis. "Gedung A - Lantai 2".
     *
     * @param  array<string, mixed>  $data
     */
    private function namaDenah(array $data): string
    {
        if (filled($data['nama'] ?? null)) {
            return $data['nama'];
        }

        $gedung = trim((string) ($data['gedung'] ?? ''));
        $lantai = trim((string) ($data['lantai'] ?? ''));

        $parts = array_filter([
            $gedung !== '' ? $gedung : null,
            $lantai !== '' ? 'Lantai ' . $lantai : null,
        ]);

        return $parts ? implode(' - ', $parts) : 'Denah';
    }
}
