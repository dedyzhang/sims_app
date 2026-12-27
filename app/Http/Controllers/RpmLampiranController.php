<?php

namespace App\Http\Controllers;

use App\Models\RpmDigital;
use App\Support\RapikanPdf;
use App\Support\RpmSusun;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Intervention\Image\Drivers\Gd\Driver;
use Intervention\Image\ImageManager;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/** Berkas milik guru yang dilampirkan ke RPM per materi. Disimpan tertutup, dibuka lewat izin RPM-nya. */
class RpmLampiranController extends Controller
{
    public function store(Request $request, RpmDigital $rpm): JsonResponse
    {
        $this->jaga($rpm);
        $data = $request->validate([
            'berkas' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:'.RpmSusun::BERKAS_MB * 1024],
            'nama' => ['required', 'string', 'max:100'],
        ], [
            'berkas.required' => 'Pilih berkasnya dulu.',
            'berkas.uploaded' => 'Berkas gagal diunggah. Ukuran paling besar '.RpmSusun::BERKAS_MB.' MB.',
            'berkas.mimes' => 'Berkas harus PDF, JPG, atau PNG. Berkas Word disimpan dulu sebagai PDF.',
            'berkas.max' => 'Ukuran berkas paling besar '.RpmSusun::BERKAS_MB.' MB.',
        ], ['nama' => 'nama lampiran']);
        $this->batas($rpm->susunan);
        $x = $this->olah($data['berkas']);
        $baru = ['id' => (string) Str::uuid(), 'nama' => trim(preg_replace('/\s+/u', ' ', $data['nama']))] + $x['info'];
        $path = RpmSusun::pathBerkas($rpm->uuid, $baru);
        abort_unless(Storage::disk('local')->put($path, $x['data']), 500, 'Berkas tidak bisa disimpan di server.');

        try {
            $s = DB::transaction(function () use ($rpm, $baru) {
                $r = RpmDigital::whereKey($rpm->uuid)->lockForUpdate()->firstOrFail();
                $s = $r->susunan;
                $this->batas($s);
                $s['berkas'] = [...($s['berkas'] ?? []), $baru];
                $r->update(['susunan' => $s]);

                return $s;
            });
        } catch (Throwable $e) {
            Storage::disk('local')->delete($path);
            throw $e;
        }

        return response()->json(['ok' => true] + RpmSusun::data($s));
    }

    public function show(RpmDigital $rpm, string $berkas): StreamedResponse
    {
        $this->authorize('view', $rpm);
        $b = collect($rpm->susunan['berkas'] ?? [])->firstWhere('id', $berkas);
        $path = $b ? RpmSusun::pathBerkas($rpm->uuid, $b) : '';
        abort_unless($b && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path, Str::slug($b['nama'], ' ').'.'.pathinfo($path, PATHINFO_EXTENSION), [
            'Content-Type' => $b['jenis'] === 'pdf' ? 'application/pdf' : 'image/jpeg',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function destroy(RpmDigital $rpm, string $berkas): JsonResponse
    {
        $this->jaga($rpm);
        [$s, $b] = DB::transaction(function () use ($rpm, $berkas) {
            $r = RpmDigital::whereKey($rpm->uuid)->lockForUpdate()->firstOrFail();
            $s = $r->susunan;
            $b = collect($s['berkas'] ?? [])->firstWhere('id', $berkas);
            if ($b) {
                $s['berkas'] = array_values(array_filter($s['berkas'], fn ($x) => $x['id'] !== $berkas));
                $r->update(['susunan' => $s]);
            }

            return [$s, $b];
        });
        if ($b) {
            Storage::disk('local')->delete(RpmSusun::pathBerkas($rpm->uuid, $b));
        }

        return response()->json(['ok' => true] + RpmSusun::data($s));
    }

    private function jaga(RpmDigital $rpm): void
    {
        $this->authorize('update', $rpm);
        abort_unless($rpm->susunan, 404);
    }

    private function batas(array $s): void
    {
        abort_if(count($s['berkas'] ?? []) >= RpmSusun::BERKAS_MAKS, 422, 'Paling banyak '.RpmSusun::BERKAS_MAKS.' berkas untuk satu RPM. Hapus salah satu dulu.');
    }

    /** @return array{data: string, info: array} isi yang siap digabung dan keterangannya */
    private function olah(UploadedFile $f): array
    {
        $tolak = fn (string $pesan) => ValidationException::withMessages(['berkas' => $pesan]);
        if ($f->getMimeType() === 'application/pdf') {
            try {
                $r = RapikanPdf::rapikan((string) $f->getContent());
            } catch (RuntimeException $e) {
                throw $tolak($e->getMessage());
            }
            if ($r['halaman'] > RpmSusun::BERKAS_HALAMAN) {
                throw $tolak("PDF ini {$r['halaman']} halaman. Paling banyak ".RpmSusun::BERKAS_HALAMAN.' halaman per berkas.');
            }

            return ['data' => $r['data'], 'info' => ['jenis' => 'pdf', 'halaman' => $r['halaman']]];
        }

        $ukuran = @getimagesize($f->getRealPath());
        if (! $ukuran || $ukuran[0] * $ukuran[1] > 40_000_000) {
            throw $tolak('Gambar ini tidak bisa dibaca atau terlalu besar. Kecilkan dulu, lalu unggah lagi.');
        }
        try {
            // Foto dari HP ditegakkan sesuai catatan kameranya; keterangan lokasi ikut terbuang.
            $g = (new ImageManager(new Driver))->read($f->getRealPath())->scaleDown(1600, 1600);

            return ['data' => (string) $g->toJpeg(82), 'info' => ['jenis' => 'gambar', 'w' => $g->width(), 'h' => $g->height()]];
        } catch (Throwable) {
            throw $tolak('Gambar ini tidak bisa dibaca. Simpan ulang sebagai JPG, lalu unggah lagi.');
        }
    }
}
