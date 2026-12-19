<?php

namespace App\Sarpras\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Sarpras\Http\Requests\PerbaikanRequest;
use App\Sarpras\Models\Aset;
use App\Sarpras\Models\JadwalPemeliharaan;
use App\Sarpras\Models\LaporanKerusakan;
use App\Sarpras\Models\Perbaikan;
use App\Sarpras\Services\StatusAsetPerbaikan;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class PerbaikanController extends Controller
{
    private const STATUS_TERBUKA = ['antri', 'dikerjakan'];

    public function index(Request $request): View
    {
        $perbaikan = Perbaikan::with(['aset:id,kode,nama', 'teknisi:id,nama'])
            ->when($request->query('status') === 'berjalan', fn ($q) => $q->whereIn('status', self::STATUS_TERBUKA))
            ->when(in_array($request->query('status'), ['antri', 'dikerjakan', 'selesai', 'batal'], true),
                fn ($q) => $q->where('status', $request->query('status')))
            ->latest()->get();

        // Jadwal pemeliharaan rutin untuk panel di samping.
        $jatuhTempo = $request->query('filter') === 'jatuh_tempo';
        $jadwal = JadwalPemeliharaan::with('aset:id,kode,nama')
            ->where('aktif', true)
            ->when($jatuhTempo, fn ($q) => $q->whereDate('tgl_berikutnya', '<=', today()))
            ->orderBy('tgl_berikutnya')->limit(20)->get();

        return view('sarpras.perbaikan.index', compact('perbaikan', 'jadwal', 'jatuhTempo'));
    }

    /** Tandai order perbaikan selesai. */
    public function selesai(Perbaikan $perbaikan): RedirectResponse
    {
        $this->simpan($perbaikan, ['status' => 'selesai']);

        return back()->with('sukses', 'Perbaikan ditandai selesai.');
    }

    public function create(): View
    {
        return view('sarpras.perbaikan.form', [
            'perbaikan' => new Perbaikan(['status' => 'antri', 'biaya' => 0]),
            'aset' => Aset::orderBy('nama')->get(['id', 'kode', 'nama']),
            'laporan' => LaporanKerusakan::where('status', 'diterima')->get(['id', 'kode']),
        ]);
    }

    public function store(PerbaikanRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $laporan = isset($data['laporan_id']) ? LaporanKerusakan::findOrFail($data['laporan_id']) : null;
        $data['aset_id'] ??= $laporan?->aset_id;
        $data['kode'] = 'PRB-' . now()->format('Ymd') . '-' . Str::upper(Str::random(4));
        $this->simpan(new Perbaikan(['aset_id' => $data['aset_id'], 'laporan_id' => $data['laporan_id'] ?? null]), $data);

        return redirect()->route('sarpras.perbaikan.index')->with('sukses', 'Order perbaikan dibuat.');
    }

    public function show(Perbaikan $perbaikan): View
    {
        $perbaikan->load(['aset:id,kode,nama', 'teknisi:id,nama', 'laporan:id,kode,pelapor_id']);

        return view('sarpras.perbaikan.show', compact('perbaikan'));
    }

    public function update(PerbaikanRequest $request, Perbaikan $perbaikan): RedirectResponse
    {
        $this->simpan($perbaikan, $request->safe()->except(['aset_id', 'laporan_id']));

        return redirect()->route('sarpras.perbaikan.show', $perbaikan)->with('sukses', 'Perbaikan diperbarui.');
    }

    private function simpan(Perbaikan $order, array $data): void
    {
        $laporanId = $order->laporan_id;
        $asetId = $order->aset_id ?? ($order->exists && $laporanId ? $order->laporan()->value('aset_id') : null);

        DB::transaction(function () use ($order, $data, $asetId, $laporanId) {
            // Urutan kunci sama dengan penerimaan laporan: aset, laporan, lalu order.
            $aset = $asetId ? Aset::whereKey($asetId)->lockForUpdate()->first() : null;
            $laporan = $laporanId ? LaporanKerusakan::whereKey($laporanId)->lockForUpdate()->first() : null;
            if ($order->exists) {
                $order = Perbaikan::whereKey($order->id)->lockForUpdate()->firstOrFail();
            } else {
                // Jangan pakai instance yang sudah berstatus exists jika transaksi diulang.
                $order = clone $order;
                if ($laporanId) {
                    if ($laporan?->status !== 'diterima') {
                        throw ValidationException::withMessages(['laporan_id' => 'Laporan harus berstatus diterima.']);
                    }
                    if ($laporan->aset_id !== null && $laporan->aset_id !== $asetId) {
                        throw ValidationException::withMessages(['aset_id' => 'Aset harus sama dengan aset pada laporan.']);
                    }
                }
            }

            $statusSebelumnya = $order->status;
            $selesai = $data['status'] === 'selesai';
            if ($selesai) {
                if ($statusSebelumnya === 'batal') {
                    throw ValidationException::withMessages(['status' => 'Buka kembali order yang batal sebelum menyelesaikannya.']);
                }
                $data['tgl_selesai'] ??= $order->tgl_selesai ?? today();
                $mulai = array_key_exists('tgl_mulai', $data) ? $data['tgl_mulai'] : $order->tgl_mulai;
                if ($mulai && Carbon::parse($data['tgl_selesai'])->startOfDay()->lt(Carbon::parse($mulai)->startOfDay())) {
                    throw ValidationException::withMessages(['tgl_selesai' => 'Tanggal selesai tidak boleh sebelum tanggal mulai.']);
                }
            } else {
                $data['tgl_selesai'] = null;
            }
            $order->fill($data)->save();

            if ($statusSebelumnya === $order->status) {
                return;
            }

            $terbuka = in_array($order->status, self::STATUS_TERBUKA, true);
            $laporanDitutup = false;
            if ($laporan && in_array($laporan->status, ['diterima', 'selesai'], true)) {
                if ($terbuka && $laporan->status === 'selesai') {
                    $laporan->update(['status' => 'diterima']);
                } elseif (! $terbuka && $laporan->status === 'diterima'
                    && ! $laporan->perbaikan()->whereIn('status', self::STATUS_TERBUKA)->exists()
                    && ($selesai || $laporan->perbaikan()->where('status', 'selesai')->exists())) {
                    $laporan->update(['status' => 'selesai']);
                    $laporanDitutup = true;
                }
            }

            $dibatalkan = $order->status === 'batal' && in_array($statusSebelumnya, self::STATUS_TERBUKA, true);
            if ($aset && ($terbuka || $selesai || $dibatalkan)) {
                StatusAsetPerbaikan::sinkronkan($aset, $selesai || $laporanDitutup, $terbuka);
            }
        }, 3);
    }
}
