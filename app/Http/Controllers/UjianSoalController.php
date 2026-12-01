<?php

namespace App\Http\Controllers;

use App\Exports\Ujian\UjianSoalExport;
use App\Exports\Ujian\UjianSoalTemplateExport;
use App\Models\BankSoal;
use App\Models\BankSoalOpsi;
use App\Models\Ujian;
use App\Models\UjianSoal;
use App\Models\UjianSoalOpsi;
use App\Services\UjianSoalImportService;
use App\Support\MatchText;
use App\Support\RichText;
use App\Support\SchoolLetterhead;
use App\Support\SoalValidator;
use App\Support\UjianDocxBuilder;
use App\Support\Uploads;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Intervention\Image\Drivers\Gd\Driver;
use Intervention\Image\ImageManager;
use Maatwebsite\Excel\Facades\Excel;

class UjianSoalController extends Controller
{
    /** Lebar maks gambar soal — cukup utk dibuka jelas di HP (bukan resolusi kamera/asli), supaya ringan lewat data seluler. */
    private const MAX_LEBAR_GAMBAR = 900;

    public const PESAN_SOAL_TERKUNCI = 'Soal tidak bisa diubah karena sudah ada siswa yang mengerjakan ujian ini. Mengubah, menambah, atau menghapus soal setelah ujian dimulai membuat jawaban siswa tidak cocok lagi dengan soal (nilainya bisa menjadi 0). Kesalahan soal atau kunci jawaban yang ditemukan setelah ujian dimulai belum bisa diperbaiki dari halaman ini — catat dan laporkan ke admin/kurikulum.';

    /**
     * Pencegahan bug PAS019 (FL 01-12-2026): soal tak boleh diubah selama ada attempt
     * in_progress/submitted/dinilai — walau ujian dikembalikan ke draf. Edit soal mengganti teks
     * pasangan & uuid opsi (opsi dihapus lalu dibuat ulang), sehingga jawaban tersimpan tak
     * cocok lagi. null = boleh; selain itu = respons penolakan (flash utk form, 422 utk JSON).
     */
    private function tolakBilaSudahDikerjakan(Request $request, Ujian $ujian): ?\Symfony\Component\HttpFoundation\Response
    {
        if (! $ujian->sudahDikerjakan()) {
            return null;
        }

        return $request->expectsJson()
            ? response()->json(['message' => self::PESAN_SOAL_TERKUNCI], 422)
            : back()->with('error', self::PESAN_SOAL_TERKUNCI);
    }

    /**
     * Endpoint upload gambar utk TinyMCE (teks_soal & opsi jawaban) — dipanggil
     * langsung oleh editor lewat images_upload_handler, bukan terikat ke satu soal.
     * Format respons JSON {location: url} sesuai kontrak TinyMCE. Di-resize ke lebar
     * resolusi HP (bukan disimpan mentah) — GIF dikecualikan krn decode ulang lewat
     * GD menghilangkan animasinya.
     */
    public function uploadGambar(Request $request)
    {
        $this->authorize('create', Ujian::class);

        $request->validate(['file' => 'required|image|mimes:jpg,jpeg,png,webp,gif|max:4096']);

        $file = $request->file('file');
        $ext = Uploads::safeExtension($file, ['jpg', 'jpeg', 'png', 'webp', 'gif'], 'png');
        $nama = now()->format('Ymd_His') . '_' . Str::random(8) . '.' . $ext;
        $subdir = 'ujian-soal/' . now()->format('Y/m');

        if ($ext === 'gif') {
            $path = $file->storeAs($subdir, $nama, 'public');
        } else {
            $manager = new ImageManager(new Driver());
            $image = $manager->read($file->getRealPath());
            if ($image->width() > self::MAX_LEBAR_GAMBAR) {
                $image->scaleDown(width: self::MAX_LEBAR_GAMBAR);
            }
            $encoded = match ($ext) {
                'png'   => (string) $image->toPng(),
                'webp'  => (string) $image->toWebp(80),
                default => (string) $image->toJpeg(80),
            };
            $path = $subdir . '/' . $nama;
            Storage::disk('public')->put($path, $encoded);
        }

        return response()->json(['location' => Storage::disk('public')->url($path)]);
    }

    public function store(Request $request, Ujian $ujian)
    {
        $this->authorize('manage', $ujian);
        abort_if($ujian->isPublished() || $ujian->isClosed(), 422, 'Ujian yang sudah terbit/ditutup tidak bisa diubah soalnya — tutup dulu jadi draf kalau perlu revisi besar.');
        if ($tolak = $this->tolakBilaSudahDikerjakan($request, $ujian)) {
            return $tolak;
        }

        $data = SoalValidator::validate($request);

        DB::transaction(function () use ($ujian, $data) {
            $urutan = (int) $ujian->soal()->max('urutan') + 1;

            $soal = UjianSoal::create([
                'id_ujian'   => $ujian->uuid,
                'tipe'       => $data['tipe'],
                'teks_soal'  => $data['teks_soal'],
                'poin'       => $data['poin'],
                'urutan'     => $urutan,
                'meta'       => $data['meta'] ?? null,
                'penjelasan' => $data['penjelasan'] ?? null,
                'skor_mode'  => $data['skor_mode'],
            ]);

            $this->simpanOpsi($soal, $data);
            $ujian->clearSoalCache();
        });

        return back()->with('success', 'Soal ditambahkan.');
    }

    public function update(Request $request, Ujian $ujian, UjianSoal $soal)
    {
        $this->authorize('manage', $ujian);
        abort_unless($soal->id_ujian === $ujian->uuid, 404);
        abort_if($ujian->isPublished() || $ujian->isClosed(), 422, 'Ujian yang sudah terbit/ditutup tidak bisa diubah soalnya.');
        if ($tolak = $this->tolakBilaSudahDikerjakan($request, $ujian)) {
            return $tolak;
        }

        $data = SoalValidator::validate($request);

        DB::transaction(function () use ($soal, $data, $ujian) {
            $soal->update([
                'tipe'       => $data['tipe'],
                'teks_soal'  => $data['teks_soal'],
                'poin'       => $data['poin'],
                'meta'       => $data['meta'] ?? null,
                'penjelasan' => $data['penjelasan'] ?? null,
                'skor_mode'  => $data['skor_mode'],
            ]);

            $soal->opsi()->delete();
            $this->simpanOpsi($soal, $data);
            $ujian->clearSoalCache();
        });

        return back()->with('success', 'Soal diperbarui.');
    }

    public function destroy(Request $request, Ujian $ujian, UjianSoal $soal)
    {
        $this->authorize('manage', $ujian);
        abort_unless($soal->id_ujian === $ujian->uuid, 404);
        abort_if($ujian->isPublished() || $ujian->isClosed(), 422, 'Ujian yang sudah terbit/ditutup tidak bisa diubah soalnya.');
        if ($tolak = $this->tolakBilaSudahDikerjakan($request, $ujian)) {
            return $tolak;
        }

        $soal->delete();
        $ujian->clearSoalCache();

        return back()->with('success', 'Soal dihapus.');
    }

    public function data(Request $request, Ujian $ujian, UjianSoal $soal)
    {
        $this->authorize('manage', $ujian);
        abort_unless($soal->id_ujian === $ujian->uuid, 404);

        $soal->load('opsi');

        return response()->json([
            'teks_soal' => RichText::clean($soal->teks_soal),
            'penjelasan' => $soal->penjelasan ?? '',
            'kunci_esai' => $soal->meta['kunci_jawaban'] ?? '',
            'opsi' => $soal->opsi->map(fn($o) => ['teks' => RichText::clean($o->teks_opsi), 'benar' => $o->is_benar]),
            'pasangan' => ($soal->meta['pairs'] ?? []) ? collect($soal->meta['pairs'])->map(fn($p) => ['kiri' => RichText::clean($p['left'] ?? $p['kiri'] ?? ''), 'kanan' => RichText::clean($p['right'] ?? $p['kanan'] ?? '')])->all() : []
        ]);
    }

    public function reorder(Request $request, Ujian $ujian)
    {
        $this->authorize('manage', $ujian);
        abort_if($ujian->isPublished() || $ujian->isClosed(), 422, 'Ujian yang sudah terbit/ditutup tidak bisa diubah urutan soalnya.');

        $data = $request->validate([
            'urutan'   => 'required|array',
            'urutan.*' => 'uuid',
        ]);

        DB::transaction(function () use ($ujian, $data) {
            foreach ($data['urutan'] as $i => $soalUuid) {
                UjianSoal::where('id_ujian', $ujian->uuid)->where('uuid', $soalUuid)->update(['urutan' => $i + 1]);
            }
            $ujian->clearSoalCache();
        });

        return back()->with('success', 'Urutan soal diperbarui.');
    }

    private function simpanOpsi(UjianSoal $soal, array $data): void
    {
        if (!$soal->butuhOpsi()) {
            return;
        }
        foreach ($data['opsi'] as $i => $o) {
            UjianSoalOpsi::create([
                'id_soal'   => $soal->uuid,
                'teks_opsi' => $o['teks'],
                'is_benar'  => !empty($o['benar']),
                'urutan'    => $i + 1,
            ]);
        }
    }

    /**
     * Salin soal terpilih dari Bank Soal (mapel yg sama dgn ujian) ke ujian_soal — SALINAN
     * independen, bukan referensi, supaya perubahan bank soal di masa depan TIDAK ikut
     * mengubah ujian yg sudah dibuat dari soal itu (dan sebaliknya).
     */
    public function sisipkanDariBank(Request $request, Ujian $ujian)
    {
        $this->authorize('manage', $ujian);
        abort_if($ujian->isPublished() || $ujian->isClosed(), 422, 'Ujian yang sudah terbit/ditutup tidak bisa diubah soalnya.');
        if ($tolak = $this->tolakBilaSudahDikerjakan($request, $ujian)) {
            return $tolak;
        }

        $data = $request->validate([
            'soal'   => 'required|array|min:1',
            'soal.*' => 'uuid',
        ]);

        $bankSoal = BankSoal::with('opsi')
            ->where('id_pelajaran', $ujian->id_pelajaran)
            ->whereIn('uuid', $data['soal'])
            ->get()
            ->keyBy('uuid');

        $jumlahDisisipkan = 0;

        DB::transaction(function () use ($ujian, $data, $bankSoal, &$jumlahDisisipkan) {
            $urutan = (int) $ujian->soal()->max('urutan');

            foreach ($data['soal'] as $uuid) {
                $sumber = $bankSoal->get($uuid);
                if (!$sumber) {
                    continue; // bukan milik mapel ujian ini, atau sudah dihapus — lewati diam2
                }

                $urutan++;
                $soalBaru = UjianSoal::create([
                    'id_ujian'   => $ujian->uuid,
                    'tipe'       => $sumber->tipe,
                    'teks_soal'  => $sumber->teks_soal,
                    'poin'       => $sumber->poin,
                    'urutan'     => $urutan,
                    'meta'       => MatchText::bersihkanMeta($sumber->meta, $sumber->tipe),
                    'penjelasan' => $sumber->penjelasan,
                    'skor_mode'  => $sumber->skor_mode,
                ]);

                foreach ($sumber->opsi as $o) {
                    UjianSoalOpsi::create([
                        'id_soal'   => $soalBaru->uuid,
                        'teks_opsi' => $o->teks_opsi,
                        'is_benar'  => $o->is_benar,
                        'urutan'    => $o->urutan,
                    ]);
                }

                $jumlahDisisipkan++;
            }

            // Dulu terlewat: cache soal (6 jam) tak dibuang → soal sisipan bisa tak terlihat siswa
            // & tak ikut dinilai bila cache sempat terbentuk (mis. dari pratinjau).
            $ujian->clearSoalCache();
        });

        return back()->with('success', $jumlahDisisipkan . ' soal disisipkan dari Bank Soal.');
    }

    /**
     * Simpan salinan satu soal ujian ke Bank Soal mapel ini, supaya bisa dipakai ulang
     * di ujian lain — salinan independen (edit di ujian TIDAK mengubah bank, & sebaliknya).
     */
    public function simpanKeBank(Request $request, Ujian $ujian, UjianSoal $soal)
    {
        $this->authorize('manage', $ujian);
        abort_unless($soal->id_ujian === $ujian->uuid, 404);

        DB::transaction(function () use ($request, $ujian, $soal) {
            $soalBank = BankSoal::create([
                'id_pelajaran' => $ujian->id_pelajaran,
                'created_by'   => $request->user()->uuid,
                'tipe'         => $soal->tipe,
                'teks_soal'    => $soal->teks_soal,
                'poin'         => $soal->poin,
                'urutan'       => (int) BankSoal::where('id_pelajaran', $ujian->id_pelajaran)->max('urutan') + 1,
                'meta'         => $soal->meta,
                'penjelasan'   => $soal->penjelasan,
                'skor_mode'    => $soal->skor_mode,
            ]);

            foreach ($soal->opsi as $o) {
                BankSoalOpsi::create([
                    'id_soal'   => $soalBank->uuid,
                    'teks_opsi' => $o->teks_opsi,
                    'is_benar'  => $o->is_benar,
                    'urutan'    => $o->urutan,
                ]);
            }
        });

        return back()->with('success', 'Soal disimpan ke Bank Soal.');
    }

    /**
     * Unduh berkas ekspor soal (Word .docx, PDF/Cetak, Excel .xlsx, atau JSON .json).
     */
    public function export(Request $request, Ujian $ujian)
    {
        $this->authorize('manage', $ujian);

        $format = strtolower($request->query('format', 'xlsx'));
        $slug = Str::slug($ujian->judul) ?: 'ujian';

        if ($format === 'docx' || $format === 'word') {
            $includeKunci = $request->query('kunci', '1') !== '0';
            $fileName = "soal-{$slug}.docx";
            $tmpPath = tempnam(sys_get_temp_dir(), 'ujian_docx_');
            UjianDocxBuilder::write($tmpPath, $ujian, $includeKunci);

            return response()->download($tmpPath, $fileName, [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            ])->deleteFileAfterSend(true);
        }

        if ($format === 'pdf') {
            return $this->cetak($request, $ujian);
        }

        if ($format === 'json') {
            $soalList = $ujian->soal()->with('opsi')->orderBy('urutan')->get()->map(function ($soal) {
                $item = [
                    'tipe'       => $soal->tipe,
                    'teks_soal'  => $soal->teks_soal,
                    'poin'       => $soal->poin,
                    'skor_mode'  => $soal->skor_mode,
                    'penjelasan' => $soal->penjelasan,
                    'meta'       => $soal->meta,
                ];

                if ($soal->butuhOpsi()) {
                    $item['opsi'] = $soal->opsi->map(fn ($o) => [
                        'teks'  => $o->teks_opsi,
                        'benar' => (bool) $o->is_benar,
                    ])->all();
                }

                return $item;
            });

            $exportData = [
                'app'          => 'SIMS Ujian',
                'versi'        => '1.0',
                'id_ujian'     => $ujian->uuid,
                'judul_sumber' => $ujian->judul,
                'pelajaran'    => $ujian->pelajaran?->nama,
                'total_soal'   => $soalList->count(),
                'exported_at'  => now()->toIso8601String(),
                'soal'         => $soalList,
            ];

            return response()->streamDownload(function () use ($exportData) {
                echo json_encode($exportData, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            }, "soal-{$slug}.json", ['Content-Type' => 'application/json']);
        }

        return Excel::download(new UjianSoalExport($ujian), "soal-{$slug}.xlsx");
    }

    /**
     * Halaman cetak / unduh PDF naskah soal lengkap dengan kop surat sekolah dan format Portrait A4.
     */
    public function cetak(Request $request, Ujian $ujian)
    {
        $this->authorize('manage', $ujian);

        $soalList = $ujian->soal()->with('opsi')->orderBy('urutan')->get();
        $ujian->loadMissing(['pelajaran', 'kelas.kelas', 'kelas.guruPengampu', 'author.guru', 'paket']);

        $kopLogoKiri = SchoolLetterhead::logoKiriDataUri();
        $kopLogoKanan = SchoolLetterhead::logoKananDataUri();
        $kopTeks = SchoolLetterhead::kopTeksHtml();
        $namaSekolah = SchoolLetterhead::schoolName();

        $kelasList = $ujian->kelas->map(fn ($k) => $k->kelas?->nama)->filter()->unique()->join(', ');
        $guruPengampu = $ujian->kelas->map(fn ($k) => $k->guruPengampu?->nama)->filter()->unique()->join(', ')
            ?: ($ujian->author?->guru?->nama ?? $ujian->author?->name ?? '-');

        $jadwalPertama = $ujian->jadwalUjian()->orderBy('tanggal')->first();
        $tanggalUjian = $jadwalPertama ? Carbon::parse($jadwalPertama->tanggal)->isoFormat('dddd, D MMMM Y') : null;

        $includeKunci = $request->query('kunci', '1') !== '0';
        $isDownload = $request->boolean('download') || $request->query('format') === 'pdf';
        $slug = Str::slug($ujian->judul) ?: 'ujian';

        $data = [
            'ujian'         => $ujian,
            'soalList'      => $soalList,
            'kopLogoKiri'   => $kopLogoKiri,
            'kopLogoKanan'  => $kopLogoKanan,
            'kopTeks'       => $kopTeks,
            'namaSekolah'   => $namaSekolah,
            'kelasList'     => $kelasList,
            'guruPengampu'  => $guruPengampu,
            'tanggalUjian'  => $tanggalUjian,
            'includeKunci'  => $includeKunci,
            'isPdf'         => $isDownload,
        ];

        if ($isDownload) {
            $pdf = Pdf::loadView('ujian.cetak', $data)->setPaper('a4', 'portrait');

            return $pdf->download("naskah-soal-{$slug}.pdf");
        }

        return view('ujian.cetak', $data);
    }

    /**
     * Unduh template file Excel kosong yang dilengkapi contoh dan panduan pengisian.
     */
    public function template()
    {
        return Excel::download(new UjianSoalTemplateExport(), 'template-soal-ujian.xlsx');
    }

    /**
     * Impor soal dari berkas Excel (.xlsx/.xls/.csv) atau JSON (.json).
     */
    public function import(Request $request, Ujian $ujian, UjianSoalImportService $service)
    {
        $this->authorize('manage', $ujian);
        abort_if($ujian->isPublished() || $ujian->isClosed(), 422, 'Ujian yang sudah terbit/ditutup tidak bisa diubah soalnya.');
        if ($tolak = $this->tolakBilaSudahDikerjakan($request, $ujian)) {
            return $tolak;
        }

        $request->validate([
            'file' => 'required|file|max:10240', // Maks 10MB
            'mode' => 'required|in:append,replace',
        ], [
            'file.required' => 'Silakan pilih berkas soal yang akan diimpor.',
            'file.max'      => 'Ukuran berkas maksimal 10 MB.',
            'mode.required' => 'Pilih mode impor (tambah atau ganti).',
        ]);

        $file = $request->file('file');
        $ext = strtolower($file->getClientOriginalExtension());

        if (!in_array($ext, ['xlsx', 'xls', 'csv', 'json'], true)) {
            return back()->withErrors(['file' => 'Format berkas harus berupa Excel (.xlsx, .xls), CSV (.csv), atau JSON (.json).']);
        }

        try {
            $jumlah = $service->importFile($ujian, $file, $request->input('mode', 'append'));
            return back()->with('success', "Berhasil mengimpor {$jumlah} soal ke ujian ini.");
        } catch (\Throwable $e) {
            return back()->withErrors(['file' => 'Gagal mengimpor berkas: ' . $e->getMessage()]);
        }
    }

    /**
     * Ambil daftar ujian yang tersedia untuk disalin soalnya (bisa lintas mapel).
     */
    public function daftarSumberUjian(Request $request, Ujian $ujian)
    {
        $this->authorize('manage', $ujian);
        $user = $request->user();

        $query = Ujian::withCount('soal')
            ->with('pelajaran')
            ->where('uuid', '!=', $ujian->uuid)
            ->latest();

        if (!$user->isAdmin() && !$user->canAccess('manage_ujian')) {
            $guru = $user->guru;
            $pairs = \App\Models\Ngajar::where('id_guru', $guru?->uuid ?? '-')->get(['id_pelajaran', 'id_kelas']);

            $query->where(function ($q) use ($user, $pairs) {
                $q->where('created_by', $user->uuid);
                foreach ($pairs as $p) {
                    $q->orWhere(function ($qq) use ($p) {
                        $qq->where('id_pelajaran', $p->id_pelajaran)
                           ->whereHas('kelas', fn ($k) => $k->where('id_kelas', $p->id_kelas));
                    });
                }
            });
        }

        $daftar = $query->get()->map(fn ($u) => [
            'uuid'         => $u->uuid,
            'judul'        => $u->judul,
            'pelajaran'    => $u->pelajaran?->nama ?? 'Tanpa Mapel',
            'jumlah_soal'  => $u->soal_count,
            'status'       => $u->status,
            'status_label' => $u->statusLabel(),
        ]);

        return response()->json($daftar);
    }

    /**
     * Salin seluruh soal langsung dari ujian lain (bisa beda mata pelajaran) ke ujian ini.
     */
    public function salinDariUjian(Request $request, Ujian $ujian, UjianSoalImportService $service)
    {
        $this->authorize('manage', $ujian);
        abort_if($ujian->isPublished() || $ujian->isClosed(), 422, 'Ujian yang sudah terbit/ditutup tidak bisa diubah soalnya.');
        if ($tolak = $this->tolakBilaSudahDikerjakan($request, $ujian)) {
            return $tolak;
        }

        $request->validate([
            'id_ujian_sumber' => 'required|uuid|different:' . $ujian->uuid,
            'mode'            => 'required|in:append,replace',
        ], [
            'id_ujian_sumber.required' => 'Pilih ujian sumber yang ingin disalin soalnya.',
            'id_ujian_sumber.different'=> 'Ujian sumber tidak boleh sama dengan ujian target saat ini.',
            'mode.required'            => 'Pilih mode salin (tambah atau ganti).',
        ]);

        $sumber = Ujian::findOrFail($request->input('id_ujian_sumber'));
        $this->authorize('view', $sumber);

        try {
            $jumlah = $service->salinDariUjian($ujian, $sumber, $request->input('mode', 'append'));
            return back()->with('success', "Berhasil menyalin {$jumlah} soal dari ujian \"{$sumber->judul}\".");
        } catch (\Throwable $e) {
            return back()->withErrors(['id_ujian_sumber' => 'Gagal menyalin soal: ' . $e->getMessage()]);
        }
    }
}
