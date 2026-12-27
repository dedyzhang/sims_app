<?php

namespace App\Http\Controllers;

use App\Models\KalenderPendidikan;
use App\Models\Kelas;
use App\Models\Semester;
use App\Support\MingguEfektif;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Kalender pendidikan: diisi Kurikulum, dibaca guru untuk minggu efektif perangkat ajar. */
class KalenderPendidikanController extends Controller
{
    private function bisaKelola(): bool
    {
        return auth()->user()->canAccess('sahkan_perangkat');
    }

    private function tingkatSekolah(): array
    {
        return Kelas::query()->distinct()->orderBy('tingkat')->pluck('tingkat')->map(fn ($t) => (int) $t)->all() ?: [7, 8, 9];
    }

    public function index(Request $request): View
    {
        $kelola = $this->bisaKelola();
        abort_unless($kelola || auth()->user()->guru || auth()->user()->canAccess('manage_perangkat'), 403);

        $tahun = MingguEfektif::tahunValid($request->query('tahun')) ? $request->query('tahun') : MingguEfektif::tahunAktif();
        $semuaTingkat = $this->tingkatSekolah();
        $tingkat = in_array((int) $request->query('tingkat'), $semuaTingkat, true) ? (int) $request->query('tingkat') : $semuaTingkat[0];

        $kegiatan = KalenderPendidikan::where('tahun', $tahun)->orderBy('mulai')->orderBy('selesai')->get();
        $minggu = MingguEfektif::daftar($tahun, $tingkat, $kegiatan);

        return view('kalender-pendidikan.index', [
            'kelola' => $kelola,
            'tahun' => $tahun,
            'daftarTahun' => Semester::query()->distinct()->pluck('tahun')
                ->filter(fn ($t) => MingguEfektif::tahunValid($t))->push($tahun)->push(MingguEfektif::tahunAktif())
                ->unique()->sortDesc()->values(),
            'tingkat' => $tingkat,
            'semuaTingkat' => $semuaTingkat,
            'kegiatan' => $kegiatan,
            'bulan' => $this->kisiBulan($tahun, $tingkat, $kegiatan, MingguEfektif::perBulan($minggu)),
            'total' => [
                1 => count(array_filter($minggu, fn ($m) => $m['semester'] === 1 && $m['efektif'])),
                2 => count(array_filter($minggu, fn ($m) => $m['semester'] === 2 && $m['efektif'])),
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($this->bisaKelola(), 403);
        KalenderPendidikan::create($this->validasi($request));

        return back()->with('success', 'Kegiatan ditambahkan. Minggu efektif sudah dihitung ulang.');
    }

    public function update(Request $request, KalenderPendidikan $kegiatan): RedirectResponse
    {
        abort_unless($this->bisaKelola(), 403);
        $kegiatan->update($this->validasi($request));

        return back()->with('success', 'Kegiatan diperbarui. Minggu efektif sudah dihitung ulang.');
    }

    public function destroy(KalenderPendidikan $kegiatan): RedirectResponse
    {
        abort_unless($this->bisaKelola(), 403);
        $kegiatan->delete();

        return back()->with('success', 'Kegiatan dihapus. Minggu efektif sudah dihitung ulang.');
    }

    private function validasi(Request $request): array
    {
        $tahun = $request->input('tahun');
        abort_unless(is_string($tahun) && MingguEfektif::tahunValid($tahun), 422, 'Tahun pelajaran tidak valid.');
        // Longgar dua minggu di kedua ujung: libur kenaikan kelas biasa melewati batas tahun pelajaran.
        $awal = CarbonImmutable::create((int) substr($tahun, 0, 4), 7, 1)->subWeeks(2)->toDateString();
        $akhir = CarbonImmutable::create((int) substr($tahun, 5, 4), 6, 30)->addWeeks(2)->toDateString();

        $semua = $this->tingkatSekolah();
        $data = $request->validate([
            'nama' => ['required', 'string', 'max:150'],
            'mulai' => ['required', 'date_format:Y-m-d', "after_or_equal:$awal", "before_or_equal:$akhir"],
            'selesai' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:mulai', "before_or_equal:$akhir"],
            'jenis' => ['required', Rule::in(array_keys(KalenderPendidikan::JENIS))],
            'efektif' => ['required', 'boolean'],
            'tingkat' => ['nullable', 'array'],
            'tingkat.*' => ['integer', Rule::in($semua)],
        ], [
            'mulai.after_or_equal' => "Tanggal mulai berada di luar tahun pelajaran $tahun.",
            'mulai.before_or_equal' => "Tanggal mulai berada di luar tahun pelajaran $tahun.",
            'selesai.before_or_equal' => "Tanggal selesai berada di luar tahun pelajaran $tahun.",
            'selesai.after_or_equal' => 'Tanggal selesai tidak boleh sebelum tanggal mulai.',
        ], ['nama' => 'nama kegiatan', 'mulai' => 'tanggal mulai', 'selesai' => 'tanggal selesai']);

        $pilih = array_values(array_unique(array_map('intval', $data['tingkat'] ?? [])));
        sort($pilih);

        return [
            'tahun' => $tahun,
            'nama' => $data['nama'],
            'mulai' => $data['mulai'],
            'selesai' => $data['selesai'] ?? $data['mulai'],
            'jenis' => $data['jenis'],
            'efektif' => (bool) $data['efektif'],
            'tingkat' => $pilih === [] || count($pilih) === count($semua) ? null : $pilih,
        ];
    }

    /** Kotak hari Senin-Jumat per bulan untuk tampilan kalender kecil. */
    private function kisiBulan(string $tahun, int $tingkat, $kegiatan, array $perBulan): array
    {
        $tanda = [];
        foreach ($kegiatan as $k) {
            if (! $k->berlakuUntuk($tingkat)) {
                continue;
            }
            for ($d = $k->mulai->toImmutable(); $d <= $k->selesai; $d = $d->addDay()) {
                $ymd = $d->toDateString();
                // Yang tidak efektif menang atas kegiatan yang tetap efektif di tanggal sama.
                if (! isset($tanda[$ymd]) || ($tanda[$ymd]['efektif'] && ! $k->efektif)) {
                    $tanda[$ymd] = ['jenis' => $k->jenis, 'efektif' => $k->efektif, 'nama' => $k->nama];
                }
            }
        }

        $y = (int) substr($tahun, 0, 4);

        return array_map(function (array $b) use ($tanda, $y) {
            $d = CarbonImmutable::create($b['bulan'] >= 7 ? $y : $y + 1, $b['bulan'], 1);
            $akhir = $d->endOfMonth();
            $hari = $d->dayOfWeekIso <= 5 ? array_fill(0, $d->dayOfWeekIso - 1, null) : [];
            for (; $d <= $akhir; $d = $d->addDay()) {
                if ($d->dayOfWeekIso <= 5) {
                    $hari[] = ['tgl' => $d->day, 'tanda' => $tanda[$d->toDateString()] ?? null];
                }
            }

            return $b + ['nama' => $akhir->locale('id')->isoFormat('MMMM'), 'hari' => $hari];
        }, $perBulan);
    }
}
