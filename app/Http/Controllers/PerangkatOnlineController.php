<?php

namespace App\Http\Controllers;

use App\Models\Guru;
use App\Models\KalenderPendidikan;
use App\Models\Materi;
use App\Models\Ngajar;
use App\Models\Pelajaran;
use App\Models\PerangkatMateri;
use App\Models\PerangkatOnline;
use App\Models\PerangkatTp;
use App\Models\RaporKonfirmasi;
use App\Models\Semester;
use App\Models\Setting;
use App\Models\TujuanPembelajaran;
use App\Support\MingguEfektif;
use App\Support\ModulAktif;
use App\Support\PerangkatHitung;
use App\Support\StandardCurriculumCp;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Guru menyusun perangkat ajar di aplikasi. Guru hanya mengisi materi + tujuan, kriteria, dan kisi-kisi;
 * minggu efektif, alur TP, Prota, dan Prosem dihitung PerangkatHitung.
 */
class PerangkatOnlineController extends Controller
{
    /** Bagian editor => judul. ISIAN diisi guru, OTOMATIS dihitung. */
    public const ISIAN = ['tujuan' => 'Materi dan tujuan', 'kriteria' => 'Kriteria penilaian', 'kisi' => 'Soal dan kisi-kisi'];

    public const OTOMATIS = ['identitas' => 'Identitas dan CP', 'minggu' => 'Minggu efektif', 'alur' => 'Alur TP', 'tahunan' => 'Program tahunan', 'semester' => 'Program semester'];

    private function guru(): Guru
    {
        $guru = auth()->user()->guru;
        abort_unless($guru, 403, 'Halaman ini untuk guru yang mengajar.');

        return $guru;
    }

    private function milik(PerangkatOnline $p): PerangkatOnline
    {
        abort_unless($p->id_guru === $this->guru()->uuid, 403, 'Perangkat ajar ini milik guru lain.');

        return $p;
    }

    private function bisaUbah(PerangkatOnline $p): PerangkatOnline
    {
        $this->milik($p);
        abort_unless($p->bisaDiubah(), 423, 'Perangkat ajar ini sudah diajukan, jadi tidak bisa diubah.');

        return $p;
    }

    /** Kelas yang diajar guru, dikelompokkan per mapel + tingkat. @return Collection<string, Collection<int, Ngajar>> */
    private function diampu(Guru $guru): Collection
    {
        return Ngajar::with(['pelajaran', 'kelas'])->where('id_guru', $guru->uuid)->get()
            ->filter(fn ($n) => $n->pelajaran && $n->kelas)
            ->sortBy(fn ($n) => sprintf('%05d%s%02d%s', $n->pelajaran->urutan ?? 0, $n->pelajaran->nama, $n->kelas->tingkat, $n->kelas->kelas))
            ->groupBy(fn ($n) => $n->id_pelajaran.'|'.$n->kelas->tingkat);
    }

    private function wajibDiampu(Guru $guru, string $pelajaran, int $tingkat): Collection
    {
        $n = $this->diampu($guru)->get("$pelajaran|$tingkat");
        abort_unless($n, 403, 'Anda tidak mengajar mapel ini di tingkat tersebut.');

        return $n;
    }

    public function index(): View
    {
        $guru = $this->guru();
        $tahun = MingguEfektif::tahunAktif();
        $diampu = $this->diampu($guru);
        $punya = PerangkatOnline::with(['materi.tp'] + PerangkatOnline::muatKisi(true))->where('id_guru', $guru->uuid)->orderByDesc('tahun')->get();
        // Mapelnya sudah terbaca bersama pembagian mengajar; hanya yang tidak lagi diajar yang perlu dibaca.
        $mapel = $diampu->flatten(1)->pluck('pelajaran', 'id_pelajaran');
        $punya->each(fn ($p) => $mapel->has($p->id_pelajaran) ? $p->setRelation('pelajaran', $mapel[$p->id_pelajaran]) : null)->loadMissing('pelajaran');
        $kini = $punya->where('tahun', $tahun)->keyBy(fn ($p) => $p->id_pelajaran.'|'.$p->tingkat);

        $baris = $diampu->map(fn ($n, $k) => [
            'mapel' => $n[0]->pelajaran->nama,
            'id_pelajaran' => $n[0]->id_pelajaran,
            'tingkat' => (int) $n[0]->kelas->tingkat,
            'kelas' => $n->map(fn ($x) => $x->kelas->tingkat.$x->kelas->kelas)->join(', '),
        ] + $this->ringkas($kini->get($k)))->values();

        return view('perangkat-online.index', [
            'tahun' => $tahun,
            'baris' => $baris,
            // Tahun lalu, atau mapel yang tidak lagi diajar: tetap bisa dibuka.
            'lain' => $punya->reject(fn ($p) => $p->tahun === $tahun && $diampu->has($p->id_pelajaran.'|'.$p->tingkat))
                ->map(fn ($p) => ['mapel' => $p->pelajaran?->nama ?? 'Mapel terhapus', 'tingkat' => $p->tingkat, 'tahun' => $p->tahun] + $this->ringkas($p))->values(),
        ]);
    }

    private function ringkas(?PerangkatOnline $p): array
    {
        if (! $p) {
            return ['perangkat' => null, 'persen' => 0, 'kurang' => ''];
        }
        $h = new PerangkatHitung($p);
        $k = $h->kurang();

        // Kisi-kisi baru jadi pekerjaan berikutnya setelah perangkatnya disahkan, atau bila ada yang dikembalikan.
        $giliranKisi = $p->status === 'disahkan' || $p->kisi->contains('status', 'revisi');
        $kurang = match (true) {
            $giliranKisi && $k['kisi'] !== '' => "Kisi-kisi: {$k['kisi']}",
            $p->status === 'disahkan' => '',
            $k['tujuan'] !== '' => "Materi dan tujuan: {$k['tujuan']}",
            $k['kriteria'] !== '' => "Kriteria: {$k['kriteria']}",
            default => '',
        };

        return ['perangkat' => $p, 'persen' => $h->persen(), 'kurang' => $kurang];
    }

    public function mulai(string $pelajaran, int $tingkat): View|RedirectResponse
    {
        $guru = $this->guru();
        $ngajar = $this->wajibDiampu($guru, $pelajaran, $tingkat);
        $tahun = MingguEfektif::tahunAktif();
        if ($ada = $this->cari($guru, $pelajaran, $tingkat, $tahun)) {
            return redirect()->route('susun.edit', $ada);
        }
        $lalu = $this->tahunLalu($guru, $pelajaran, $tingkat, $tahun);

        return view('perangkat-online.mulai', [
            'mapel' => $ngajar[0]->pelajaran,
            'tingkat' => $tingkat,
            'tahun' => $tahun,
            'kelas' => $ngajar->map(fn ($x) => $x->kelas->tingkat.$x->kelas->kelas)->join(', '),
            'lalu' => $lalu,
            'jumlahLalu' => $lalu ? $lalu->materi->sum(fn ($m) => $m->tp->count()) : 0,
            'bukuGuru' => $this->dariBukuGuru($ngajar, $tahun),
            'cpResmi' => $this->cpResmi($ngajar[0]->pelajaran, $tingkat),
            'ai' => ModulAktif::aktif('asisten_guru'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'id_pelajaran' => ['required', 'uuid'],
            'tingkat' => ['required', 'integer', 'between:1,12'],
            'cara' => ['required', Rule::in(['lalu', 'buku', 'ai', 'kosong'])],
            'pilihan' => ['nullable', 'string', 'max:20'],
        ]);
        $guru = $this->guru();
        $tingkat = (int) $data['tingkat'];
        $ngajar = $this->wajibDiampu($guru, $data['id_pelajaran'], $tingkat);
        $tahun = MingguEfektif::tahunAktif();
        $lalu = $data['cara'] === 'lalu' ? $this->tahunLalu($guru, $data['id_pelajaran'], $tingkat, $tahun) : null;
        $resmi = $this->cpResmi($ngajar[0]->pelajaran, $tingkat);
        $pilihan = $resmi['terpilih'] ?? $data['pilihan'] ?? '';
        if (! $lalu && $resmi && ! isset($resmi['opsi'][$pilihan])) {
            throw ValidationException::withMessages(['pilihan' => "Pilih dulu {$resmi['label']}."]);
        }

        try {
            $p = $this->cari($guru, $data['id_pelajaran'], $tingkat, $tahun) ?? DB::transaction(function () use ($guru, $ngajar, $tingkat, $tahun, $data, $lalu, $resmi, $pilihan) {
                $mapel = $ngajar[0]->pelajaran;
                $jp = $lalu?->jp_per_minggu ?: max(1, (int) $mapel->jp);
                $p = PerangkatOnline::create([
                    'id_guru' => $guru->uuid, 'id_pelajaran' => $mapel->uuid, 'tingkat' => $tingkat, 'tahun' => $tahun,
                    'jp_per_minggu' => $jp,
                    'cp' => $lalu ? $lalu->cp : ($resmi['opsi'][$pilihan]['elemen'] ?? []),
                ]);
                if ($lalu) {
                    $sumatif = [];
                    foreach ($lalu->materi as $m) {
                        $baru = PerangkatMateri::create(['id_perangkat' => $p->uuid] + $m->only(['semester', 'nama', 'urutan']));
                        $sumatif[$baru->uuid] = $lalu->sumatif($m->uuid);
                        foreach ($m->tp as $t) {
                            PerangkatTp::create(['id_materi' => $baru->uuid] + $t->only(['elemen', 'tujuan', 'jp', 'kktp', 'urutan']));
                        }
                    }
                    $p->update(['jp_penilaian' => $sumatif]);
                } elseif ($data['cara'] === 'buku') {
                    $elemen = $p->namaElemen();
                    foreach ($this->dariBukuGuru($ngajar, $tahun) as $i => $m) {
                        $baru = PerangkatMateri::create(['id_perangkat' => $p->uuid, 'semester' => $m['semester'], 'nama' => $m['nama'], 'urutan' => $i]);
                        foreach ($m['tujuan'] as $j => $t) {
                            // Elemen & JP tidak ada di Buku Guru: elemen tunggal diisi, selebihnya dilengkapi guru.
                            PerangkatTp::create(['id_materi' => $baru->uuid, 'tujuan' => $t, 'elemen' => count($elemen) === 1 ? $elemen[0] : null, 'jp' => 0, 'urutan' => $j]);
                        }
                    }
                }

                return $p;
            });
        } catch (UniqueConstraintViolationException) { // tombol tertekan dua kali
            $p = $this->cari($guru, $data['id_pelajaran'], $tingkat, $tahun);
        }

        return redirect()->route('susun.edit', ['perangkat' => $p, 'bagian' => 'tujuan'] + ($data['cara'] === 'ai' ? ['ai' => 1] : []));
    }

    private function cari(Guru $guru, string $pelajaran, int $tingkat, string $tahun): ?PerangkatOnline
    {
        return PerangkatOnline::where(['id_guru' => $guru->uuid, 'id_pelajaran' => $pelajaran, 'tingkat' => $tingkat, 'tahun' => $tahun])->first();
    }

    private function tahunLalu(Guru $guru, string $pelajaran, int $tingkat, string $tahun): ?PerangkatOnline
    {
        return PerangkatOnline::with('materi.tp')->where(['id_guru' => $guru->uuid, 'id_pelajaran' => $pelajaran, 'tingkat' => $tingkat])
            ->where('tahun', '<', $tahun)->orderByDesc('tahun')->first();
    }

    /** Materi + TP yang sudah ditulis guru di Buku Guru tahun ini, tanpa nama kembar antarkelas. */
    private function dariBukuGuru(Collection $ngajar, string $tahun): array
    {
        $sem = Semester::where('tahun', $tahun)->pluck('semester', 'id');
        $out = [];
        Materi::with('tujuan')->whereIn('id_ngajar', $ngajar->pluck('uuid'))->whereIn('id_semester', $sem->keys())
            ->orderBy('id_semester')->orderBy('urutan')->orderBy('created_at')->get()
            ->each(function ($m) use (&$out, $sem) {
                $s = (int) $sem[$m->id_semester];
                $k = $s.'|'.mb_strtolower(trim($m->nama));
                $out[$k] ??= ['semester' => $s, 'nama' => mb_substr(trim($m->nama), 0, 150), 'tujuan' => []];
                foreach ($m->tujuan as $t) {
                    $teks = mb_substr(trim($t->tupe), 0, 500);
                    if ($teks !== '' && ! in_array($teks, $out[$k]['tujuan'], true)) {
                        $out[$k]['tujuan'][] = $teks;
                    }
                }
            });

        return array_values($out);
    }

    /**
     * CP resmi untuk mapel ini sesuai fase kelasnya. Null bila mapelnya tidak ada di daftar resmi: guru mengisi sendiri.
     * Seni Budaya, Prakarya, dan Agama punya beberapa opsi; `terpilih` kosong berarti guru harus memilih.
     *
     * @return array{label: string, terpilih: string|null, opsi: array<string, array{nama: string, elemen: list<array{nama: string, teks: string}>}>}|null
     */
    private function cpResmi(Pelajaran $mapel, int $tingkat): ?array
    {
        $fase = StandardCurriculumCp::fase($tingkat);
        $elemen = fn (?array $cp) => array_map(fn ($e) => ['nama' => $e['nama'], 'teks' => $e['cp']], $cp['elemen_list'] ?? []);
        foreach ([(string) $mapel->nama, (string) $mapel->kode] as $n) {
            if ($p = StandardCurriculumCp::pilihan($n, $fase)) {
                return ['label' => mb_strtolower($p['label']), 'terpilih' => $p['terpilih'],
                    'opsi' => collect($p['opsi'])->map(fn ($nama, $k) => ['nama' => $nama, 'elemen' => $elemen(StandardCurriculumCp::find($n, $k, $fase))])->all()];
            }
            if ($cp = StandardCurriculumCp::find($n, null, $fase)) {
                return ['label' => '', 'terpilih' => 'resmi', 'opsi' => ['resmi' => ['nama' => $cp['nama'], 'elemen' => $elemen($cp)]]];
            }
        }

        return null;
    }

    public function edit(Request $request, PerangkatOnline $perangkat, string $bagian = 'tujuan'): View|RedirectResponse
    {
        abort_unless(isset(self::ISIAN[$bagian]) || isset(self::OTOMATIS[$bagian]), 404);
        $user = $request->user();
        $milik = $perangkat->dimiliki($user);
        $periksa = ! $milik && PerangkatOnline::pemeriksa($user);
        $perangkat->load(PerangkatOnline::muatKisi());
        $perangkat->setRelation('kisi', $perangkat->kisi->filter(fn ($k) => $k->bolehDilihat($user, $perangkat))->values());
        $satu = $bagian === 'kisi' && $request->filled('k');
        $kisi = $satu ? $perangkat->kisi->firstWhere('uuid', $request->query('k')) : null;
        $terlihat = $perangkat->bolehDilihat($user);
        if ($periksa && ! ($satu ? $kisi : $terlihat)) {
            return redirect()->route('pengesahan.index', $satu ? ['jenis' => 'kisi'] : [])->with('error', ($satu ? 'Kisi-kisi' : 'Perangkat').' ini sedang diisi gurunya, jadi belum bisa dibuka.');
        }
        // Peran yang hanya memantau: yang sudah disahkan saja, tanpa kisi-kisi dan soal.
        $pantau = ! $milik && ! $periksa && $user->canAccess('manage_perangkat');
        abort_if($pantau && $bagian === 'kisi', 403, 'Kisi-kisi dan soal hanya bisa dibuka Kurikulum dan kepala sekolah.');
        if ($pantau && ! $terlihat) {
            return redirect()->route('perangkat.index')->with('error', 'Perangkat ini belum disahkan, jadi belum bisa dibuka.');
        }
        abort_unless($kisi || $terlihat, 403, 'Perangkat ajar ini milik guru lain.');
        abort_if($satu && ! $kisi, 404);
        $perangkat->load(['guru', 'materi.tp']);
        $ngajar = $this->diampu($perangkat->guru)->get($perangkat->id_pelajaran.'|'.$perangkat->tingkat) ?? collect();
        $ngajar->isEmpty() ? $perangkat->load('pelajaran') : $perangkat->setRelation('pelajaran', $ngajar[0]->pelajaran);
        $h = new PerangkatHitung($perangkat);
        $sem = $kisi?->semester ?? (in_array((int) $request->query('semester'), [1, 2], true) ? (int) $request->query('semester') : 1);
        $aktif = Semester::aktif();
        $kurang = $h->kurang();
        if ($periksa) {
            $kurang['kisi'] = $perangkat->kisi->isEmpty() ? 'Belum ada yang diajukan' : '';
        }
        $kurang['satu'] = $kisi && $milik ? $kisi->kurang() : '';

        return view('perangkat-online.edit', [
            'kisi' => $kisi,
            'p' => $perangkat,
            'h' => $h,
            'bagian' => $bagian,
            'sem' => $sem,
            'kurang' => $terlihat ? $kurang : array_fill_keys(array_keys($kurang), ''),
            // Kisi-kisi yang sudah disahkan tetap terbuka walau perangkatnya sedang diperbaiki guru.
            'hanyaKisi' => ! $terlihat,
            'milik' => $milik,
            'pantau' => $pantau,
            'ubah' => $milik && $perangkat->bisaDiubah(),
            'ngajar' => $ngajar,
            'cpResmi' => $bagian === 'identitas' && $perangkat->pelajaran ? $this->cpResmi($perangkat->pelajaran, $perangkat->tingkat) : null,
            // Buku Guru hanya menampilkan semester aktif, jadi hanya itu yang bisa dikirim.
            'semKirim' => $milik && $aktif && $aktif->tahun === $perangkat->tahun ? (int) $aktif->semester : null,
            'adaKalender' => KalenderPendidikan::where('tahun', $perangkat->tahun)->exists(),
            'ai' => ModulAktif::aktif('asisten_guru'),
            'punyaKunciAi' => $request->user()->hasGeminiApiKey(),
        ]);
    }

    /** Isi satu semester sebagai data editor + sidik jarinya (untuk mendeteksi halaman ganda). */
    private function dataSemester(PerangkatOnline $p, int $s): array
    {
        return self::dataEditor($p->load('materi.tp'), $s);
    }

    public static function dataEditor(PerangkatOnline $p, int $s): array
    {
        $data = [
            'materi' => $p->materi->where('semester', $s)->values()->map(fn ($m) => [
                'id' => $m->uuid,
                'nama' => (string) $m->nama,
                'sumatif' => $p->sumatif($m->uuid),
                'tp' => $m->tp->map(fn ($t) => ['id' => $t->uuid, 'elemen' => (string) $t->elemen, 'tujuan' => (string) $t->tujuan, 'jp' => $t->jp])->all(),
            ])->all(),
        ];

        return $data + ['versi' => md5((string) json_encode($data))];
    }

    /** Simpan otomatis satu semester: seluruh isi dikirim, baris yang hilang dihapus. */
    public function simpanTujuan(Request $request, PerangkatOnline $perangkat): JsonResponse
    {
        $this->bisaUbah($perangkat);
        $data = $request->validate([
            'semester' => ['required', 'integer', Rule::in([1, 2])],
            'versi' => ['required', 'string', 'size:32'],
            'materi' => ['present', 'array', 'max:40'],
            'materi.*.id' => ['required', 'uuid', 'distinct'],
            'materi.*.nama' => ['nullable', 'string', 'max:150'],
            'materi.*.sumatif' => ['required', 'integer', 'between:0,40'],
            'materi.*.tp' => ['present', 'array', 'max:30'],
            'materi.*.tp.*.id' => ['required', 'uuid', 'distinct'],
            'materi.*.tp.*.elemen' => ['nullable', 'string', 'max:150'],
            'materi.*.tp.*.tujuan' => ['nullable', 'string', 'max:500'],
            'materi.*.tp.*.jp' => ['required', 'integer', 'between:0,200'],
        ], [], [
            'materi.*.nama' => 'nama materi', 'materi.*.tp.*.tujuan' => 'tujuan', 'materi.*.tp.*.jp' => 'JP',
            'materi.*.sumatif' => 'JP penilaian sumatif',
        ]);
        $s = (int) $data['semester'];

        return DB::transaction(function () use ($perangkat, $data, $s) {
            $p = PerangkatOnline::whereKey($perangkat->uuid)->lockForUpdate()->firstOrFail();
            abort_unless($p->bisaDiubah(), 423, 'Perangkat ajar ini sudah diajukan, jadi tidak bisa diubah.');
            $elemen = $p->namaElemen();
            $isi = [
                'materi' => array_map(fn ($m) => [
                    'id' => strtolower($m['id']),
                    'nama' => trim((string) ($m['nama'] ?? '')),
                    'sumatif' => (int) $m['sumatif'],
                    'tp' => array_map(fn ($t) => [
                        'id' => strtolower($t['id']),
                        'elemen' => in_array($t['elemen'] ?? '', $elemen, true) ? $t['elemen'] : '',
                        'tujuan' => trim((string) ($t['tujuan'] ?? '')),
                        'jp' => (int) $t['jp'],
                    ], array_values($m['tp'])),
                ], array_values($data['materi'])),
            ];
            $kini = $this->dataSemester($p, $s);

            // Versi beda tapi isinya sudah sama = kiriman ulang setelah jaringan putus, bukan bentrok.
            if (md5((string) json_encode($isi)) !== $kini['versi']) {
                if ($data['versi'] !== $kini['versi']) {
                    return response()->json(['message' => 'Perangkat ini sudah diubah dari halaman atau perangkat lain. Muat ulang supaya isian terbaru tidak tertimpa.', 'bentrok' => true], 409);
                }
                $this->tulisSemester($p, $s, $isi);
            }

            return response()->json($this->balasan($p, $s));
        });
    }

    private function tulisSemester(PerangkatOnline $p, int $s, array $isi): void
    {
        $materi = $p->materi->where('semester', $s)->keyBy('uuid');
        $tp = $materi->flatMap->tp->keyBy('uuid');
        $idM = array_column($isi['materi'], 'id');
        $idT = array_merge([], ...array_map(fn ($m) => array_column($m['tp'], 'id'), $isi['materi']));

        // Id baru dibuat di browser; tolak bila ternyata milik semester atau guru lain.
        $asing = PerangkatMateri::whereIn('uuid', array_diff($idM, $materi->keys()->all()))->exists()
            || PerangkatTp::whereIn('uuid', array_diff($idT, $tp->keys()->all()))->exists();
        if ($asing) {
            throw ValidationException::withMessages(['materi' => 'Data tidak cocok dengan perangkat ini. Muat ulang halaman.']);
        }

        foreach ($isi['materi'] as $i => $m) {
            $row = $materi->get($m['id']) ?? new PerangkatMateri(['uuid' => $m['id'], 'id_perangkat' => $p->uuid, 'semester' => $s]);
            $row->fill(['nama' => $m['nama'], 'urutan' => $i])->save();
            foreach ($m['tp'] as $j => $t) {
                ($tp->get($t['id']) ?? new PerangkatTp(['uuid' => $t['id']]))
                    ->fill(['id_materi' => $m['id'], 'elemen' => $t['elemen'] ?: null, 'tujuan' => $t['tujuan'], 'jp' => $t['jp'], 'urutan' => $j])->save();
            }
        }
        PerangkatTp::whereIn('uuid', array_diff($tp->keys()->all(), $idT))->delete();
        PerangkatMateri::whereIn('uuid', array_diff($materi->keys()->all(), $idM))->delete();

        $materiHilang = array_diff($materi->keys()->all(), $idM);
        $hilang = [...array_map(fn ($id) => "t$id", array_diff($tp->keys()->all(), $idT)), ...array_map(fn ($id) => "s$id", $materiHilang)];
        $p->jp_penilaian = array_diff_key(array_column($isi['materi'], 'sumatif', 'id') + ($p->jp_penilaian ?? []), array_flip($materiHilang));
        $p->prosem = array_filter($p->prosem ?? [], fn ($k) => ! in_array(strtok($k, '|'), $hilang, true), ARRAY_FILTER_USE_KEY) ?: null;
        $p->save();
        $p->touch();
    }

    /** Data turunan yang ditampilkan editor setelah tersimpan. */
    private function balasan(PerangkatOnline $p, int $s): array
    {
        $versi = $this->dataSemester($p, $s)['versi'];
        $h = new PerangkatHitung($p);

        return ['ok' => true, 'versi' => $versi, 'kode' => (object) $h->kode(), 'kurang' => $h->kurang()];
    }

    public function pindahMateri(PerangkatOnline $perangkat, PerangkatMateri $materi): RedirectResponse
    {
        $this->bisaUbah($perangkat);
        abort_unless($materi->id_perangkat === $perangkat->uuid, 404);
        $ke = $materi->semester === 1 ? 2 : 1;
        $materi->update(['semester' => $ke, 'urutan' => (int) $perangkat->materi()->where('semester', $ke)->max('urutan') + 1]);

        return redirect()->route('susun.edit', ['perangkat' => $perangkat, 'bagian' => 'tujuan', 'semester' => $ke])
            ->with('success', "Materi \"{$materi->nama}\" dipindah ke semester ".($ke === 1 ? 'ganjil' : 'genap').'.');
    }

    public function simpanKriteria(Request $request, PerangkatOnline $perangkat, PerangkatTp $tp): JsonResponse
    {
        $this->bisaUbah($perangkat);
        abort_unless($tp->materi?->id_perangkat === $perangkat->uuid, 404);
        $data = $request->validate(['kktp' => ['required', 'array', 'size:4'], 'kktp.*' => ['nullable', 'string', 'max:500']], [], ['kktp.*' => 'kriteria']);
        $tp->update(['kktp' => array_map(fn ($i) => trim((string) ($data['kktp'][$i] ?? '')), [0, 1, 2, 3])]);
        $perangkat->touch();

        return response()->json(['ok' => true, 'kurang' => (new PerangkatHitung($perangkat->load('materi.tp')))->kurang()]);
    }

    /** JP per minggu, tempat & tanggal, serta elemen + CP. */
    public function simpanIdentitas(Request $request, PerangkatOnline $perangkat): RedirectResponse
    {
        $this->bisaUbah($perangkat);
        // Baris yang dibiarkan kosong dilewati, supaya jam pelajaran bisa disimpan sebelum elemennya ada.
        // Baris baru dari form (CRLF) disamakan dengan teks resmi supaya tidak dianggap sudah diubah.
        $kiriman = array_map(function ($e) {
            if (is_array($e) && is_string($e['teks'] ?? null)) {
                $e['teks'] = str_replace("\r\n", "\n", $e['teks']);
            }
            if (is_array($e) && is_string($e['kode'] ?? null)) {
                $e['kode'] = strtoupper(trim($e['kode'])) ?: null;
            }

            return $e;
        }, (array) $request->input('cp'));
        $request->merge(['cp' => array_values(array_filter($kiriman, fn ($e) => ! is_array($e) || trim((string) ($e['nama'] ?? '')) !== '' || trim((string) ($e['teks'] ?? '')) !== ''))]);
        $data = $request->validate([
            'cp_resmi' => ['nullable', 'boolean'],
            'jp_per_minggu' => ['required', 'integer', 'between:1,20'],
            'tempat_tanggal' => ['nullable', 'string', 'max:100'],
            'cp' => ['present', 'array', 'max:12'],
            'cp.*.lama' => ['nullable', 'string', 'max:150'],
            'cp.*.nama' => ['required', 'string', 'max:150', 'distinct:ignore_case'],
            'cp.*.teks' => ['nullable', 'string', 'max:6000'],
            'cp.*.kode' => ['nullable', 'string', 'max:6', 'regex:/\A[A-Z0-9]+\z/', 'distinct'],
        ], ['cp.*.kode.regex' => 'Singkatan kode hanya boleh huruf A sampai Z dan angka, tanpa spasi.', 'cp.*.kode.max' => 'Singkatan kode paling banyak 6 huruf.', 'cp.*.kode.distinct' => 'Singkatan kode tidak boleh kembar.',
            'cp.*.nama.required' => 'Tulis nama elemen untuk setiap capaian pembelajaran.', 'cp.*.nama.distinct' => 'Nama elemen tidak boleh kembar.'],
            ['jp_per_minggu' => 'JP per minggu', 'tempat_tanggal' => 'tempat dan tanggal', 'cp.*.nama' => 'nama elemen', 'cp.*.teks' => 'capaian pembelajaran', 'cp.*.kode' => 'singkatan kode']);

        DB::transaction(function () use ($perangkat, $data) {
            $p = PerangkatOnline::with('materi.tp')->whereKey($perangkat->uuid)->lockForUpdate()->firstOrFail();
            abort_unless($p->bisaDiubah(), 423, 'Perangkat ajar ini sudah diajukan, jadi tidak bisa diubah.');
            $cp = array_values(array_map(fn ($e) => ['nama' => trim($e['nama']), 'teks' => trim((string) ($e['teks'] ?? '')), 'kode' => $e['kode'] ?? null, 'lama' => $e['lama'] ?? ''], $data['cp']));
            $ganti = array_column($cp, 'nama', 'lama');
            $tetap = array_column($cp, 'nama');
            foreach ($p->materi->flatMap->tp as $t) {
                if (! $t->elemen) {
                    // Elemen tunggal tidak pernah ditanyakan di halaman tujuan, jadi diisikan di sini.
                    if (count($tetap) === 1) {
                        $t->update(['elemen' => $tetap[0]]);
                    }

                    continue;
                }
                $baru = $ganti[$t->elemen] ?? (in_array($t->elemen, $tetap, true) ? $t->elemen : null);
                if ($baru === null && ! empty($data['cp_resmi'])) {
                    // Daftar elemennya diganti: guru memilih ulang di halaman tujuan.
                    $t->update(['elemen' => count($tetap) === 1 ? $tetap[0] : null]);

                    continue;
                }
                if ($baru === null) {
                    throw ValidationException::withMessages(['cp' => "Elemen \"{$t->elemen}\" masih dipakai tujuan pembelajaran, jadi tidak bisa dihapus. Ganti dulu elemennya di Materi dan tujuan."]);
                }
                if ($baru !== $t->elemen) {
                    $t->update(['elemen' => $baru]);
                }
            }
            $p->update([
                'jp_per_minggu' => $data['jp_per_minggu'],
                'tempat_tanggal' => $data['tempat_tanggal'] ?? null,
                'cp' => array_map(fn ($e) => ['nama' => $e['nama'], 'teks' => $e['teks']] + ($e['kode'] ? ['kode' => $e['kode']] : []), $cp),
            ]);
        });

        return back()->with('success', 'Identitas dan capaian pembelajaran disimpan.');
    }

    /** Ubah satu kotak minggu di Program Semester. Kembali otomatis lewat resetSemester. */
    public function simpanSel(Request $request, PerangkatOnline $perangkat): JsonResponse
    {
        $this->bisaUbah($perangkat);
        $data = $request->validate([
            'semester' => ['required', 'integer', Rule::in([1, 2])],
            'kunci' => ['required', 'string', 'max:40'],
            'senin' => ['required', 'date_format:Y-m-d'],
            'nilai' => ['required', 'integer', 'between:0,40'],
        ], [], ['nilai' => 'JP']);

        return DB::transaction(function () use ($perangkat, $data) {
            $p = PerangkatOnline::whereKey($perangkat->uuid)->lockForUpdate()->firstOrFail();
            abort_unless($p->bisaDiubah(), 423, 'Perangkat ajar ini sudah diajukan, jadi tidak bisa diubah.');
            $s = (int) $data['semester'];
            $hitung = new PerangkatHitung($p);
            $h = $hitung->semester($s);
            abort_unless(in_array($data['kunci'], array_column($h['baris'], 'kunci'), true)
                && collect($h['minggu'])->contains(fn ($m) => $m['efektif'] && $m['senin']->toDateString() === $data['senin']), 422, 'Kotak ini sudah berubah. Muat ulang halaman.');
            $sel = $p->prosem ?? [];
            $sel[$data['kunci'].'|'.$data['senin']] = (int) $data['nilai'];
            $p->update(['prosem' => $sel]);

            $h = $hitung->ulang();
            $r = $h->semester($s);

            return response()->json([
                'ok' => true, 'cocok' => $r['cocok'], 'diubah' => $r['diubah'], 'total' => $r['total'], 'lebih' => $r['lebih'], 'kurang' => $h->kurang(),
                'baris' => array_map(fn ($b) => ['kunci' => $b['kunci'], 'minggu' => $b['minggu'], 'jumlah' => $b['jumlah'], 'pas' => $b['pas']], $r['baris']),
            ]);
        });
    }

    public function resetSemester(Request $request, PerangkatOnline $perangkat): RedirectResponse
    {
        $this->bisaUbah($perangkat);
        $s = (int) $request->validate(['semester' => ['required', Rule::in([1, 2, '1', '2'])]])['semester'];
        $senin = array_map(fn ($m) => $m['senin']->toDateString(), (new PerangkatHitung($perangkat))->minggu($s));
        $perangkat->update(['prosem' => array_filter($perangkat->prosem ?? [], fn ($k) => ! in_array(substr($k, -10), $senin, true), ARRAY_FILTER_USE_KEY) ?: null]);

        return back()->with('success', 'Pembagian JP kembali otomatis.');
    }

    /** Salin materi + TP semester aktif ke Buku Guru. Hanya menambah; yang sudah ada tidak diubah. */
    public function kirimBukuGuru(Request $request, PerangkatOnline $perangkat): RedirectResponse
    {
        $this->milik($perangkat);
        $data = $request->validate(['ngajar' => ['required', 'array', 'min:1'], 'ngajar.*' => ['uuid']], ['ngajar.required' => 'Pilih minimal satu kelas.']);
        $aktif = Semester::aktif();
        if (! $aktif || $aktif->tahun !== $perangkat->tahun) {
            return back()->with('error', 'Hanya perangkat tahun pelajaran aktif yang bisa dikirim ke Buku Guru.');
        }
        $tujuan = $this->diampu($perangkat->guru)->get($perangkat->id_pelajaran.'|'.$perangkat->tingkat, collect())->whereIn('uuid', $data['ngajar']);
        abort_if($tujuan->isEmpty(), 403, 'Kelas ini bukan kelas yang Anda ajar.');

        $sumber = $perangkat->materi()->with('tp')->where('semester', (int) $aktif->semester)->get()
            ->map(fn ($m) => ['nama' => trim((string) $m->nama), 'tp' => $m->tp->pluck('tujuan')->map(fn ($t) => trim((string) $t))->filter()->unique()->values()])
            ->filter(fn ($m) => $m['nama'] !== '' && $m['tp']->isNotEmpty());
        if ($sumber->isEmpty()) {
            return back()->with('error', 'Belum ada materi dan tujuan di semester aktif.');
        }

        $maks = (int) Setting::get('tp_max', 0);
        $tambah = 0;
        $lewat = 0;
        $kunci = [];
        DB::transaction(function () use ($tujuan, $aktif, $sumber, $maks, &$tambah, &$lewat, &$kunci) {
            foreach ($tujuan as $n) {
                Ngajar::whereKey($n->uuid)->lockForUpdate()->first(); // cegah dobel bila tombol ditekan dua kali
                if (RaporKonfirmasi::where('id_ngajar', $n->uuid)->where('id_semester', $aktif->id)->exists()) {
                    $kunci[] = $n->kelas->tingkat.$n->kelas->kelas;

                    continue;
                }
                $ada = Materi::with('tujuan')->where('id_ngajar', $n->uuid)->where('id_semester', $aktif->id)->get();
                $urut = (int) $ada->max('urutan');
                foreach ($sumber as $m) {
                    $materi = $ada->first(fn ($x) => mb_strtolower(trim($x->nama)) === mb_strtolower($m['nama']))
                        ?? Materi::create(['id_ngajar' => $n->uuid, 'nama' => $m['nama'], 'id_semester' => $aktif->id, 'urutan' => ++$urut, 'aktif' => true]);
                    $punya = $materi->tujuan->map(fn ($t) => mb_strtolower(trim($t->tupe)))->all();
                    $jumlah = count($punya);
                    $no = (int) $materi->tujuan->max('urutan');
                    foreach ($m['tp'] as $t) {
                        if (in_array(mb_strtolower($t), $punya, true)) {
                            continue;
                        }
                        if ($maks > 0 && $jumlah >= $maks) {
                            $lewat++;

                            continue;
                        }
                        TujuanPembelajaran::create(['id_materi' => $materi->uuid, 'tupe' => $t, 'urutan' => ++$no, 'aktif' => true]);
                        $jumlah++;
                        $tambah++;
                    }
                }
            }
        });

        $pesan = $tambah ? "$tambah tujuan ditambahkan ke Buku Guru." : 'Tidak ada tujuan baru yang ditambahkan ke Buku Guru.';
        if ($kunci) {
            $pesan .= ' Kelas '.implode(', ', $kunci).' dilewati karena nilainya sudah dikonfirmasi.';
        }
        if ($lewat) {
            $pesan .= " $lewat tujuan dilewati karena batasnya $maks tujuan per materi.";
        }

        return back()->with($tambah ? 'success' : 'error', $pesan);
    }
}
