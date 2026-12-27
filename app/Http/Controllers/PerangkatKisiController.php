<?php

namespace App\Http\Controllers;

use App\Models\BankSoal;
use App\Models\PerangkatKisi;
use App\Models\PerangkatKisiSoal;
use App\Models\PerangkatOnline;
use App\Models\PerangkatTp;
use App\Support\KisiSoal;
use App\Support\ModulAktif;
use App\Support\PerangkatHitung;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Langkah 3 perangkat ajar: kisi-kisi dan soal. Setiap simpanan mengirim balik isi terbaru. */
class PerangkatKisiController extends Controller
{
    private const MAKS_SOAL = 100;

    private function milik(PerangkatOnline $p, ?PerangkatKisi $kisi = null, ?PerangkatKisiSoal $soal = null): void
    {
        abort_unless($p->id_guru === auth()->user()->guru?->uuid, 403, 'Perangkat ajar ini milik guru lain.');
        abort_if($kisi && $kisi->id_perangkat !== $p->uuid, 404);
        abort_if($soal && $soal->id_kisi !== $kisi->uuid, 404);
    }

    private const TERKUNCI = 'Kisi-kisi ini sudah diajukan, jadi tidak bisa diubah.';

    private function bisaUbah(PerangkatOnline $p, PerangkatKisi $kisi, ?PerangkatKisiSoal $soal = null): void
    {
        $this->milik($p, $kisi, $soal);
        abort_unless($kisi->bisaDiubah(), 423, self::TERKUNCI);
    }

    /** Setiap penulisan mengunci kisi-kisinya dulu, supaya tidak bertabrakan dengan pengajuan dari halaman lain. */
    private function tulisTerkunci(PerangkatKisi $kisi, callable $isi): mixed
    {
        return DB::transaction(function () use ($kisi, $isi) {
            $k = PerangkatKisi::whereKey($kisi->uuid)->lockForUpdate()->first();
            abort_unless($k, 404);
            abort_unless($k->bisaDiubah(), 423, self::TERKUNCI);

            return $isi();
        });
    }

    private function balas(PerangkatOnline $p, PerangkatKisi $kisi, array $lain = []): JsonResponse
    {
        $p->touch();

        return response()->json(['ok' => true, 'kurang' => (new PerangkatHitung($p->fresh()))->kurang() + ['satu' => $kisi->kurang()]] + $lain + KisiSoal::data($kisi));
    }

    private function aturanKisi(): array
    {
        return ['jenis_penilaian' => ['required', Rule::in(PerangkatKisi::JENIS)], 'menit' => ['nullable', 'integer', 'between:1,600']];
    }

    private function isiKisi(array $d): array
    {
        return ['jenis_penilaian' => $d['jenis_penilaian'], 'alokasi_waktu' => empty($d['menit']) ? null : $d['menit'].' menit'];
    }

    public function store(Request $request, PerangkatOnline $perangkat): JsonResponse
    {
        $this->milik($perangkat);
        $data = $request->validate($this->aturanKisi() + ['semester' => ['required', 'integer', Rule::in([1, 2])]], [], ['jenis_penilaian' => 'jenis penilaian', 'menit' => 'waktu']);
        $ada = PerangkatKisi::where('id_perangkat', $perangkat->uuid)->where('semester', $data['semester']);
        abort_if($ada->count() >= 30, 422, 'Satu semester maksimal 30 kisi-kisi.');
        $kisi = PerangkatKisi::create($this->isiKisi($data) + ['id_perangkat' => $perangkat->uuid, 'semester' => (int) $data['semester'], 'urutan' => (int) $ada->max('urutan') + 1]);
        $perangkat->touch();

        return response()->json(['ok' => true, 'url' => route('susun.edit', ['perangkat' => $perangkat, 'bagian' => 'kisi', 'semester' => $kisi->semester, 'k' => $kisi->uuid, 'ambil' => 1])]);
    }

    public function update(Request $request, PerangkatOnline $perangkat, PerangkatKisi $kisi): JsonResponse
    {
        $this->bisaUbah($perangkat, $kisi);
        $isi = $this->isiKisi($request->validate($this->aturanKisi(), [], ['jenis_penilaian' => 'jenis penilaian', 'menit' => 'waktu']));
        $this->tulisTerkunci($kisi, fn () => $kisi->update($isi));

        return $this->balas($perangkat, $kisi);
    }

    public function destroy(PerangkatOnline $perangkat, PerangkatKisi $kisi): JsonResponse
    {
        $this->bisaUbah($perangkat, $kisi);
        $this->tulisTerkunci($kisi, function () use ($kisi) {
            $kisi->soal()->delete();
            $kisi->delete();
        });
        $perangkat->touch();

        return response()->json(['ok' => true, 'url' => route('susun.edit', ['perangkat' => $perangkat, 'bagian' => 'kisi', 'semester' => $kisi->semester])]);
    }

    /** Daftar sumber (tanpa parameter), atau daftar soal satu sumber. */
    public function sumber(Request $request, PerangkatOnline $perangkat): JsonResponse
    {
        $this->milik($perangkat);
        $data = $request->validate(['sumber' => ['nullable', Rule::in(['ujian', 'bank'])], 'id' => ['nullable', 'uuid']]);
        $user = $request->user();
        if (empty($data['sumber'])) {
            $bank = ModulAktif::aktif('ujian') ? BankSoal::where('id_pelajaran', $perangkat->id_pelajaran)->count() : 0;

            return response()->json(['mapel' => $perangkat->pelajaran?->nama, 'sumber' => [
                ...KisiSoal::ujian($perangkat, $user)->map(fn ($u) => [
                    'sumber' => 'ujian', 'id' => $u->uuid, 'nama' => $u->judul, 'mapel' => $u->pelajaran?->nama ?? 'Tanpa mata pelajaran',
                    'ket' => implode(', ', array_filter([
                        $u->jenis === 'harian' ? 'Ujian harian' : 'Ujian '.strtoupper($u->jenis),
                        ($k = $u->kelas->filter(fn ($x) => $x->kelas)->map(fn ($x) => $x->kelas->tingkat.$x->kelas->kelas)->sort()->implode(' ')) ? "kelas $k" : '',
                        "{$u->soal_count} soal",
                    ])),
                ])->all(),
                ...($bank ? [['sumber' => 'bank', 'id' => null, 'nama' => 'Bank Soal '.$perangkat->pelajaran?->nama, 'mapel' => $perangkat->pelajaran?->nama, 'ket' => "$bank soal dari semua tingkat"]] : []),
            ]]);
        }

        return response()->json(['soal' => KisiSoal::soal($perangkat, $user, $data['sumber'], $data['id'] ?? null)->map(fn ($s) => [
            'id' => $s->uuid, 'bentuk' => PerangkatKisiSoal::BENTUK[$s->tipe] ?? $s->tipe, 'ringkas' => KisiSoal::ringkas($s->teks_soal, 160),
        ])->all()]);
    }

    /** Salin soal terpilih. Soal yang pernah diambil diperbarui isinya; TP, indikator, dan levelnya tetap. */
    public function ambil(Request $request, PerangkatOnline $perangkat, PerangkatKisi $kisi): JsonResponse
    {
        $this->bisaUbah($perangkat, $kisi);
        $data = $request->validate([
            'sumber' => ['required', Rule::in(['ujian', 'bank'])], 'id' => ['nullable', 'uuid'],
            'soal' => ['required', 'array', 'min:1', 'max:'.self::MAKS_SOAL], 'soal.*' => ['uuid', 'distinct'],
        ], ['soal.required' => 'Pilih minimal satu soal.', 'soal.max' => 'Maksimal '.self::MAKS_SOAL.' soal dalam satu kisi-kisi.']);
        $pilih = KisiSoal::soal($perangkat, $request->user(), $data['sumber'], $data['id'] ?? null)->whereIn('uuid', $data['soal']);
        abort_if($pilih->isEmpty(), 422, 'Soal itu sudah tidak ada. Buka lagi daftar soalnya.');

        [$baru, $lama] = $this->tulisTerkunci($kisi, function () use ($kisi, $pilih, $data) {
            $ada = $kisi->soal()->get();
            $punya = $ada->where('sumber', $data['sumber'])->keyBy('id_sumber');
            $tambah = $pilih->reject(fn ($s) => $punya->has($s->uuid))->count();
            abort_if($ada->count() + $tambah > self::MAKS_SOAL, 422, 'Maksimal '.self::MAKS_SOAL.' soal dalam satu kisi-kisi.');
            $urut = (int) $ada->max('urutan');
            foreach ($pilih as $s) {
                $isi = KisiSoal::salin($s);
                $punya->get($s->uuid)?->update($isi)
                    ?? PerangkatKisiSoal::create($isi + ['id_kisi' => $kisi->uuid, 'sumber' => $data['sumber'], 'id_sumber' => $s->uuid, 'urutan' => ++$urut]);
            }

            return [$tambah, $pilih->count() - $tambah];
        });

        return $this->balas($perangkat, $kisi, ['baru' => $baru, 'lama' => $lama]);
    }

    private function aturanTulisan(): array
    {
        return ['tipe' => ['required', Rule::in(array_keys(PerangkatKisiSoal::BENTUK))], 'teks' => ['required', 'string', 'max:5000'], 'kunci' => ['nullable', 'string', 'max:3000']];
    }

    /** Soal yang ditulis langsung di kisi-kisi. */
    public function tulis(Request $request, PerangkatOnline $perangkat, PerangkatKisi $kisi): JsonResponse
    {
        $this->bisaUbah($perangkat, $kisi);
        $d = $request->validate($this->aturanTulisan(), ['teks.required' => 'Tulis dulu soalnya.'], ['tipe' => 'bentuk soal', 'teks' => 'soal', 'kunci' => 'kunci jawaban']);
        $s = $this->tulisTerkunci($kisi, function () use ($kisi, $d) {
            abort_if($kisi->soal()->count() >= self::MAKS_SOAL, 422, 'Maksimal '.self::MAKS_SOAL.' soal dalam satu kisi-kisi.');

            return PerangkatKisiSoal::create(['id_kisi' => $kisi->uuid, 'sumber' => 'manual', 'tipe' => $d['tipe'], 'soal' => KisiSoal::tulisan(trim($d['teks'])), 'kunci' => trim((string) ($d['kunci'] ?? '')), 'urutan' => (int) $kisi->soal()->max('urutan') + 1]);
        });

        return $this->balas($perangkat, $kisi, ['id' => $s->uuid]);
    }

    /** Isian kisi-kisi satu soal; untuk soal tulisan guru, isi soalnya juga. */
    public function simpanSoal(Request $request, PerangkatOnline $perangkat, PerangkatKisi $kisi, PerangkatKisiSoal $soal): JsonResponse
    {
        $this->bisaUbah($perangkat, $kisi, $soal);
        $manual = $soal->sumber === 'manual';
        $d = $request->validate([
            'tp' => ['nullable', 'uuid'],
            'indikator' => ['nullable', 'string', 'max:1000'],
            'level' => ['nullable', 'integer', Rule::in(array_keys(PerangkatKisiSoal::LEVEL))],
            'nomor' => ['required', 'integer', 'min:1'],
        ] + ($manual ? $this->aturanTulisan() : []), ['teks.required' => 'Tulis dulu soalnya.'], ['teks' => 'soal', 'kunci' => 'kunci jawaban', 'indikator' => 'indikator soal']);
        abort_unless(empty($d['tp']) || PerangkatTp::whereKey($d['tp'])->whereHas('materi', fn ($q) => $q->where('id_perangkat', $perangkat->uuid))->exists(), 422, 'Tujuan itu sudah tidak ada. Muat ulang halaman.');

        $this->tulisTerkunci($kisi, function () use ($kisi, $soal, $d, $manual) {
            $soal->update([
                'id_tp' => ($d['tp'] ?? null) ?: null,
                'indikator' => trim((string) ($d['indikator'] ?? '')) ?: null,
                'level' => $d['level'] ?? null,
                'saran_ai' => false, // guru sudah membuka dan menyimpannya
            ] + ($manual ? ['tipe' => $d['tipe'], 'soal' => KisiSoal::tulisan(trim($d['teks'])), 'kunci' => trim((string) ($d['kunci'] ?? ''))] : []));

            $urut = $kisi->soal()->pluck('uuid')->reject(fn ($id) => $id === $soal->uuid)->values();
            $urut->splice(min((int) $d['nomor'], $urut->count() + 1) - 1, 0, [$soal->uuid]);
            $this->tulisUrutan($kisi, $urut->all());
        });

        return $this->balas($perangkat, $kisi);
    }

    private function tulisUrutan(PerangkatKisi $kisi, array $id): void
    {
        $kini = $kisi->soal()->pluck('urutan', 'uuid');
        foreach ($id as $i => $u) {
            if ($kini[$u] !== $i + 1) {
                PerangkatKisiSoal::whereKey($u)->update(['urutan' => $i + 1]);
            }
        }
    }

    public function hapusSoal(PerangkatOnline $perangkat, PerangkatKisi $kisi, PerangkatKisiSoal $soal): JsonResponse
    {
        $this->bisaUbah($perangkat, $kisi, $soal);
        $this->tulisTerkunci($kisi, fn () => $soal->delete());

        return $this->balas($perangkat, $kisi);
    }

    /** Guru menyatakan semua saran AI di kisi-kisi ini sudah diperiksa. */
    public function periksa(PerangkatOnline $perangkat, PerangkatKisi $kisi): JsonResponse
    {
        $this->bisaUbah($perangkat, $kisi);
        $this->tulisTerkunci($kisi, fn () => $kisi->soal()->where('saran_ai', true)->update(['saran_ai' => false]));

        return $this->balas($perangkat, $kisi);
    }
}
