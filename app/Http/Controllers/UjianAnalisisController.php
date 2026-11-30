<?php

namespace App\Http\Controllers;

use App\Exports\Ujian\UjianAnalisisExport;
use App\Models\Ujian;
use App\Models\UjianKelas;
use App\Policies\UjianPolicy;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Analisis Hasil Ujian per kelas — admin lihat semua kelas ujian ini, guru pengampu
 * cuma bisa unduh kelas yang dia ampu (mengikuti batasan yang sama dgn Nilai Esai/Hasil).
 */
class UjianAnalisisController extends Controller
{
    /** Lama menunggu kalau nilai kelas sedang dihitung proses lain sebelum unduh Excel (detik). */
    public const TUNGGU_HITUNG_NILAI_DETIK = 10;

    public function index(Request $request, Ujian $ujian)
    {
        $this->authorize('gradeEssay', $ujian);
        $ujian->load('kelas.kelas', 'kelas.guruPengampu');

        $kelasBisaDiunduh = $ujian->kelas
            ->filter(fn ($uk) => app(UjianPolicy::class)->mengampuiKelas($request->user(), $uk))
            ->sortBy(fn ($uk) => [$uk->kelas?->tingkat, $uk->kelas?->kelas])
            ->values();

        return view('ujian.analisis.index', compact('ujian', 'kelasBisaDiunduh'));
    }

    public function unduh(Request $request, Ujian $ujian, UjianKelas $ujianKelas)
    {
        abort_unless($ujianKelas->id_ujian === $ujian->uuid, 404);
        $this->authorize('mengampuiKelas', $ujianKelas);

        // Hanya hitung grading attempt untuk kelas yang sedang diunduh (bukan semua kelas ujian),
        // dan hanya satu proses hitung per kelas pada satu waktu. Kalau kelas ini sedang dihitung
        // proses lain (mis. guru lain membuka Hasil), tunggu sebentar; masih belum selesai →
        // minta coba lagi, daripada mengunduh Excel dgn nilai yg belum lengkap.
        $dinilai = app(\App\Services\UjianGrader::class)->finalisasiObjektifKelasTerkunci($ujianKelas, self::TUNGGU_HITUNG_NILAI_DETIK);
        if ($dinilai === null) {
            return back()->with('error', 'Nilai kelas ini sedang dihitung oleh proses lain. Silakan unduh lagi dalam beberapa saat.');
        }

        $ujianKelas->load('kelas');
        $kelasLabel = trim(($ujianKelas->kelas?->tingkat ?? '') . ($ujianKelas->kelas?->kelas ?? ''));
        $namaFile = 'Analisis Hasil Ujian - ' . $ujian->judul . ' Kelas ' . $kelasLabel . '.xlsx';

        return Excel::download(new UjianAnalisisExport($ujian, $ujianKelas), $namaFile);
    }
}
