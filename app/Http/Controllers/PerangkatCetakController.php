<?php

namespace App\Http\Controllers;

use App\Models\PerangkatOnline;
use App\Support\PerangkatCetak;
use App\Support\PerangkatDocx;
use App\Support\PerangkatExcel;
use App\Support\PerangkatPdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Unduh perangkat ajar sebagai PDF, Word, atau Excel. ?dok[]= lembar yang dipilih, ?k= satu kisi-kisi saja, ?lihat=1 = PDF dibuka di browser, tidak diunduh. */
class PerangkatCetakController extends Controller
{
    private const MIME = [
        'pdf' => 'application/pdf',
        'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    ];

    public function __invoke(Request $request, PerangkatOnline $perangkat, string $format): Response|RedirectResponse
    {
        $user = $request->user();
        $kisi = $request->filled('k') ? $perangkat->kisi()->where('uuid', $request->string('k'))->first() : null;
        abort_unless($kisi ? $kisi->bolehDilihat($user, $perangkat) : $perangkat->bolehDilihat($user), 403, 'Perangkat ajar ini milik guru lain atau belum diajukan.');
        abort_if($request->filled('k') && ! $kisi, 404);
        // Pemeriksa hanya mendapat kisi-kisi yang sudah diajukan.
        $perangkat->load(PerangkatOnline::muatKisi());
        $perangkat->setRelation('kisi', $perangkat->kisi->filter(fn ($k) => $k->bolehDilihat($user, $perangkat))->values());
        $semua = $kisi ? ['kisi', 'soal'] : array_keys(PerangkatCetak::DOKUMEN);
        $dok = array_intersect($semua, array_filter((array) $request->input('dok', $semua), 'is_string'));

        $cetak = new PerangkatCetak($perangkat);
        $lembar = $cetak->lembar($dok, $kisi);
        $gagal = match (true) {
            $lembar === [] => 'Pilih minimal satu lembar untuk dicetak.',
            $format === 'pdf' && PerangkatPdf::adaHurufKhusus($lembar) => 'PDF belum bisa memuat huruf Mandarin, Arab, atau huruf khusus lain. Pilih Word, lalu simpan sebagai PDF dari Word.',
            default => null,
        };
        if ($gagal) {
            return redirect()->route('susun.edit', ['perangkat' => $perangkat] + ($kisi ? ['bagian' => 'kisi', 'k' => $kisi->uuid] : []) + $request->only('dari'))->with('error', $gagal);
        }
        $isi = match ($format) {
            'pdf' => PerangkatPdf::buat($lembar),
            'docx' => PerangkatDocx::buat($lembar),
            'xlsx' => PerangkatExcel::buat($lembar),
        };

        return response($isi, 200, [
            'Content-Type' => self::MIME[$format],
            'Content-Disposition' => ($format === 'pdf' && $request->boolean('lihat') ? 'inline' : 'attachment').'; filename="'.$cetak->namaBerkas($lembar, $kisi).'.'.$format.'"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
