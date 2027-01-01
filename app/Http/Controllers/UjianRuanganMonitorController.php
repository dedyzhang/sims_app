<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RetriesOnDbBusy;
use App\Models\Guru;
use App\Models\Setting;
use App\Models\Siswa;
use App\Models\Ujian;
use App\Models\UjianAttempt;
use App\Models\UjianBeritaAcara;
use App\Models\UjianDaftarHadir;
use App\Models\UjianJadwal;
use App\Models\UjianKelas;
use App\Models\UjianPaket;
use App\Models\UjianPelanggaran;
use App\Models\UjianRuangan;
use App\Models\UjianSesi;
use App\Services\UjianKuncian;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/**
 * Halaman "1 halaman" pengawas ruangan — roster peserta + status ujian hari
 * ini (fork pola UjianMonitorController::poll(), tapi berbasis roster ruangan
 * BUKAN UjianKelas) + tombol buka-kunci (via UjianKuncian, SAMA persis
 * mekanismenya dgn monitor ujian lama, TAPI otorisasi via
 * UjianRuanganPolicy::awasi() — guru mana pun boleh, tak lagi lewat tabel
 * penugasan) + modal gabungan Berita Acara & Daftar Hadir per SESI (satu ruangan
 * bisa jalankan beberapa sesi mapel berbeda hari yg sama, lihat UjianSesi).
 * Jalur masuk utama
 * ke sini SEKARANG lewat scan QR ruangan (lihat UjianRuanganScanController);
 * halaman ini + daftarRuanganSaya() tetap ada sbg jalur alternatif tanpa scan
 * fisik. TIDAK mengubah alur token/attempt siswa sama sekali.
 */
class UjianRuanganMonitorController extends Controller
{
    use RetriesOnDbBusy;

    /** Ujian yg dijadwalkan (UjianJadwal) hari ini utk paket ruangan ini — dasar pencarian attempt aktif tiap siswa. */
    private function idUjianHariIni(UjianRuangan $ruangan): array
    {
        $hasJadwal = UjianJadwal::where('id_ujian_paket', $ruangan->id_ujian_paket)->exists();

        if ($hasJadwal) {
            $jadwalIds = UjianJadwal::where('id_ujian_paket', $ruangan->id_ujian_paket)
                ->whereDate('tanggal', now()->toDateString())
                ->pluck('id_ujian')->filter()->unique()->all();

            // ID-nya saja dlm satu query (dulu memuat semua BA + model ujiannya tiap poll).
            $baUjianIds = UjianBeritaAcara::query()
                ->join('ujian_berita_acara_ujian as isi', 'isi.id_berita_acara', '=', 'ujian_berita_acara.uuid')
                ->join('ujians', 'ujians.uuid', '=', 'isi.id_ujian')
                ->whereNull('ujians.deleted_at')
                ->where('ujian_berita_acara.id_ruangan', $ruangan->uuid)
                ->whereDate('ujian_berita_acara.tanggal', now()->toDateString())
                ->distinct()
                ->pluck('isi.id_ujian')
                ->all();

            return array_values(array_unique(array_merge($jadwalIds, $baUjianIds)));
        }

        // Fallback: HANYA jika paket ujian ini memang belum / tidak pernah dibuat jadwalnya sama sekali di UjianJadwal
        return Ujian::where('id_ujian_paket', $ruangan->id_ujian_paket)
            ->pluck('uuid')->all();
    }

    /**
     * Pasang relasi belongsTo dari model yg SUDAH dimuat ($dikenal) supaya baris yg sama tak
     * di-query lagi; yg belum dikenal tetap dimuat sekali.
     */
    private function pakaiUlang(\Illuminate\Database\Eloquent\Collection $models, string $relasi, string $kolom, \Illuminate\Support\Collection $dikenal): void
    {
        $dikenal = $dikenal->filter()->keyBy('uuid');
        foreach ($models as $model) {
            if ($ada = $dikenal->get($model->{$kolom})) {
                $model->setRelation($relasi, $ada);
            }
        }
        $models->loadMissing($relasi);
    }

    /**
     * SEMUA mapel + token hari ini utk PAKET ini (bukan cuma kelas yg kebetulan jadi
     * peserta ruangan ini) — pengawas bisa bantu siswa tingkat/mapel apa pun yg ujian hari
     * itu tanpa perlu minta guru mapel/admin. Token dikelompokkan per tingkat (bukan
     * digabung rata) krn tiap tingkat py token beda (lihat "token per tingkat" di
     * UjianKelas) — digabung jadi satu string malah bikin pengawas salah kasih token ke
     * kelas yg salah.
     */
    private function tokenHariIni(UjianRuangan $ruangan, \Illuminate\Support\Collection $sesiHariIni): \Illuminate\Support\Collection
    {
        return \Illuminate\Support\Facades\Cache::remember(
            'ujian_ruangan_token_hari_ini_' . $ruangan->uuid . '_' . now()->toDateString(),
            60,
            function () use ($ruangan, $sesiHariIni) {
                $idUjianHariIni = $this->idUjianHariIni($ruangan);
                if (empty($idUjianHariIni)) {
                    return collect();
                }

                // Satu kartu per MAPEL (dulu per ujian → "Bahasa Inggris" 3 kartu utk kelas 7/8/9).
                // Kalau satu mapel py beberapa VARIAN ujian di hari yg sama — Pendidikan Agama dan
                // Budi Pekerti dibagi Islam/Buddha/Kristen, mapel sama tapi judul beda — dipecah
                // per varian & diberi nama variannya, supaya pengawas tahu token mana utk agama apa
                // (dulu 5 kartu "Pendidikan Agama dan Budi Pekerti" tanpa beda). Lihat Ujian::namaVarian().
                $ujianKelas = UjianKelas::whereIn('id_ujian', $idUjianHariIni)->get();
                $this->pakaiUlang($ujianKelas, 'ujian', 'id_ujian', $sesiHariIni->flatMap(fn ($s) => $s->jadwal->pluck('ujian')));
                $ujianKelas->loadMissing('ujian.pelajaran');
                $this->pakaiUlang($ujianKelas, 'kelas', 'id_kelas', $ruangan->peserta->pluck('siswa.kelas'));

                return $ujianKelas
                    ->filter(fn ($uk) => $uk->ujian)
                    ->groupBy(fn ($uk) => $uk->ujian->id_pelajaran ?: 'ujian:' . $uk->id_ujian)
                    ->flatMap(function ($grpMapel) {
                        $perVarian = $grpMapel->groupBy(fn ($uk) => $uk->ujian->namaVarian());
                        $adaVarian = $perVarian->count() > 1;

                        return $perVarian->map(fn ($grp, $varian) => [
                            'mapel'      => $adaVarian ? $varian : ($grp->first()->ujian->pelajaran?->nama ?? $varian),
                            'perTingkat' => $grp->groupBy(fn ($uk) => $uk->kelas?->tingkat)
                                ->map(fn ($g, $tingkat) => [
                                    'tingkat' => $tingkat,
                                    'token'   => $g->pluck('token_masuk')->filter()->unique()->implode(', '),
                                ])
                                ->sortKeys()
                                ->values(),
                        ])->values();
                    })
                    ->sortBy('mapel')
                    ->values();
            }
        );
    }

    /** Daftar ruangan yg boleh dimasuki guru TANPA scan fisik — HANYA ruangan yg py ujian dijadwalkan hari ini (siapa pun guru boleh masuk, lihat UjianRuanganPolicy::awasi()). */
    public function daftarRuanganSaya(Request $request)
    {
        $user = $request->user();
        if (!$user->isAdmin() && !$user->canAccess('manage_ujian')) {
            abort_unless($user->guru, 403, 'Halaman ini khusus guru.');
        }

        $idPaketHariIni = UjianJadwal::whereDate('tanggal', now()->toDateString())->pluck('id_ujian_paket')->unique()->toArray();

        // Hanya paket ujian yang memiliki ruangan DAN memiliki jadwal ujian hari ini (kecuali jika minta ?semua=1)
        $daftarPaketQuery = UjianPaket::withCount(['ruangan', 'ujian'])->has('ruangan');
        if (!$request->boolean('semua')) {
            $daftarPaketQuery->whereIn('uuid', $idPaketHariIni);
        }
        $daftarPaket = $daftarPaketQuery->latest()->get();

        $activePaketId = $request->query('paket');
        $activePaket = ($activePaketId && $activePaketId !== 'all')
            ? UjianPaket::find($activePaketId)
            : null;

        $hasPaketParam = $request->has('paket');
        // Mode tampilan: jika ada parameter paket atau paket aktif hari ini <= 1, langsung tampilkan ruangan.
        // Jika ada lebih dari 1 paket aktif hari ini dan belum dipilih: tampilkan pilihan paket.
        $viewMode = ($hasPaketParam || $daftarPaket->count() <= 1) ? 'ruangan' : 'pilih_paket';

        // Query ruangan
        if (empty($idPaketHariIni) && !$request->boolean('semua')) {
            $ruanganList = collect();
        } else {
            $query = UjianRuangan::with(['paket', 'peserta.siswa.kelas'])->withCount('peserta');
            if ($activePaket) {
                $query->where('id_ujian_paket', $activePaket->uuid);
            } elseif (!$request->boolean('semua')) {
                $query->whereIn('id_ujian_paket', $idPaketHariIni);
            }
            $allRuangan = UjianRuangan::urutkan($query->get()); // Ruang 1, 2, … 10 (bukan 1, 10, 2)

            // Ambil sesi & jadwal hari ini untuk setiap ruangan
            $allPaketIds = $allRuangan->pluck('id_ujian_paket')->unique()->filter()->values();
            $sesiHariIni = UjianSesi::whereIn('id_ujian_paket', $allPaketIds)
                ->whereDate('tanggal', now()->toDateString())
                ->whereHas('jadwal')
                ->with(['jadwal.ujian.pelajaran'])
                ->orderBy('jam_mulai')
                ->get();

            $allIdUjian = $sesiHariIni->flatMap(fn ($s) => $s->jadwal->pluck('id_ujian'))->unique()->filter()->values();
            $ujianKelasGrouped = UjianKelas::whereIn('id_ujian', $allIdUjian)
                ->get(['uuid', 'id_ujian', 'id_kelas'])
                ->groupBy('id_ujian');

            $sesiByPaket = $sesiHariIni->groupBy('id_ujian_paket');

            $ruanganList = $allRuangan->filter(function ($r) use ($sesiByPaket, $ujianKelasGrouped, $request) {
                $sesiListPaket = $sesiByPaket->get($r->id_ujian_paket, collect());
                if ($sesiListPaket->isEmpty()) {
                    if ($request->boolean('semua')) {
                        $r->adaJadwalHariIni = false;
                        $r->sesiHariIni = collect();
                        $r->mapelHariIni = collect();
                        return true;
                    }
                    return false;
                }

                // Kelas-kelas siswa pada roster ruangan ini
                $idKelasPeserta = $r->peserta->pluck('siswa.id_kelas')->filter()->unique();

                // Filter sesi yang relevan untuk kelas di ruangan ini
                $sesiRelevan = $sesiListPaket->filter(function ($s) use ($idKelasPeserta, $ujianKelasGrouped) {
                    if ($idKelasPeserta->isEmpty()) {
                        return true; // Fallback jika belum diatur peserta
                    }

                    foreach ($s->jadwal as $j) {
                        $kelasUjian = $ujianKelasGrouped->get($j->id_ujian, collect())->pluck('id_kelas');
                        if ($kelasUjian->intersect($idKelasPeserta)->isNotEmpty()) {
                            return true;
                        }
                    }
                    return false;
                });

                // Jika ruangan sudah ada peserta, tapi tidak ada sesi/mapel untuk kelas mereka hari ini
                if ($r->peserta->isNotEmpty() && $sesiRelevan->isEmpty()) {
                    if ($request->boolean('semua')) {
                        $r->adaJadwalHariIni = false;
                        $r->sesiHariIni = collect();
                        $r->mapelHariIni = collect();
                        return true;
                    }
                    return false;
                }

                $sesiFinal = $sesiRelevan->isNotEmpty() ? $sesiRelevan : $sesiListPaket;

                $r->adaJadwalHariIni = true;
                $r->sesiHariIni = $sesiFinal;
                $r->mapelHariIni = $sesiFinal->flatMap(function ($s) use ($idKelasPeserta, $ujianKelasGrouped) {
                    return $s->jadwal->filter(function ($j) use ($idKelasPeserta, $ujianKelasGrouped) {
                        if ($idKelasPeserta->isEmpty()) {
                            return true;
                        }
                        $kelasUjian = $ujianKelasGrouped->get($j->id_ujian, collect())->pluck('id_kelas');
                        return $kelasUjian->intersect($idKelasPeserta)->isNotEmpty();
                    })->map(function ($j) use ($s) {
                        return [
                            'sesi' => $s->sesi_label ?? ('Sesi ' . substr($s->jam_mulai, 0, 5)),
                            'jam' => substr($s->jam_mulai, 0, 5) . ' - ' . substr($s->jam_selesai, 0, 5),
                            'mapel' => $j->ujian?->pelajaran?->nama ?? $j->ujian?->judul ?? 'Ujian',
                        ];
                    });
                // Satu baris per mapel+jam — dulu "Bahasa Indonesia" tampil 3x (ujian kelas 7/8/9
                // terpisah tapi mapel & jamnya sama).
                })->unique(fn ($m) => $m['mapel'] . '|' . $m['jam'])->values();

                return true;
            })->values();
        }

        return view('ujian.ruangan.daftar', compact(
            'ruanganList',
            'daftarPaket',
            'idPaketHariIni',
            'activePaket',
            'activePaketId',
            'viewMode'
        ));
    }

    public function show(Request $request, UjianRuangan $ruangan)
    {
        return $this->retryOnDbBusy(function () use ($ruangan) {
            $this->authorize('awasi', $ruangan);
            $ruangan->load(['paket', 'peserta.siswa.kelas']);
            activity('ujian_ruangan')
                ->causedBy(request()->user())
                ->performedOn($ruangan)
                ->withProperties(['ruangan' => $ruangan->nama])
                ->log('Buka monitor ruangan');

            $sesiHariIni = $this->sesiHariIni($ruangan);
            // Token per mapel/tingkat (UjianKelas::token_masuk). Token ruangan dicabut FL 13-12-2026.
            $tokenHariIni = $this->tokenHariIni($ruangan, $sesiHariIni);
            $adaJadwalHariIni = $sesiHariIni->isNotEmpty();
            $guruList = \Illuminate\Support\Facades\Cache::remember('guru_list_ordered', 300, fn () => Guru::orderBy('nama')->get());
            $baAdhocList = $this->baAdhocHariIni($ruangan);
            $pilihanMapel = collect();
            if ($baAdhocList->isNotEmpty()) {
                // Hanya dipakai dropdown mapel BA manual lama — tak perlu dimuat di ruangan tanpa BA itu.
                $ruangan->loadMissing('paket.ujian.pelajaran');
                $pilihanMapel = $this->pilihanMapelRuangan($ruangan, $baAdhocList);
            }

            // Satu daftar gabungan terurut jam — tampilan TAK BOLEH bedakan "sesi terjadwal" vs
            // "berita acara manual" (FL: tak mau ada konsep "ad-hoc" lagi). $sesiHariIni/
            // $baAdhocList tetap dikirim terpisah krn loop modal-nya masih butuh dua sumber itu.
            $agendaGabungan = $sesiHariIni->map(fn ($sesi) => [
                'tipe' => 'sesi', 'sesi' => $sesi, 'ba' => $sesi->beritaAcara, 'jamMulai' => $sesi->jam_mulai,
            ])->concat($baAdhocList->map(fn ($ba) => [
                'tipe' => 'manual', 'sesi' => $ba->sesi, 'ba' => $ba, 'jamMulai' => $ba->sesi?->jam_mulai ?? $ba->jam_mulai_aktual ?? '99:99',
            ]))->sortBy('jamMulai')->values();

            return view('ujian.ruangan.monitor', compact('ruangan', 'sesiHariIni', 'adaJadwalHariIni', 'guruList', 'baAdhocList', 'pilihanMapel', 'tokenHariIni', 'agendaGabungan'));
        });
    }

    /** id_kelas semua peserta ruangan (pakai relasi yg sudah di-load kalau ada). */
    private function idKelasRuangan(UjianRuangan $ruangan): \Illuminate\Support\Collection
    {
        $peserta = $ruangan->relationLoaded('peserta') ? $ruangan->peserta : $ruangan->peserta()->with('siswa')->get();

        return $peserta->pluck('siswa.id_kelas')->filter()->unique()->values();
    }

    /**
     * Pilihan dropdown "Mata Pelajaran" di modal edit BA manual lama: SATU baris per mapel
     * (bukan per ujian — dulu "Koding" muncul 2x, "Budaya Melayu" 3x krn tiap tingkat punya
     * ujian sendiri), hanya mapel yg diujikan ke kelas peserta ruangan ini. Mapel yg sedang
     * tersimpan di BA tetap ikut walau di luar itu, supaya pilihan lama tak hilang diam-diam.
     * Permintaan FL 27-11-2026: cukup 1 mapel. Hasil: [id_pelajaran => nama], urut nama.
     */
    private function pilihanMapelRuangan(UjianRuangan $ruangan, \Illuminate\Support\Collection $baList): \Illuminate\Support\Collection
    {
        $ujianPaket = $ruangan->paket->ujian ?? collect();
        $idUjianRelevan = UjianKelas::whereIn('id_ujian', $ujianPaket->pluck('uuid'))
            ->whereIn('id_kelas', $this->idKelasRuangan($ruangan))
            ->pluck('id_ujian');

        return $ujianPaket->filter(fn ($uj) => $idUjianRelevan->contains($uj->uuid))
            ->concat($baList->flatMap(fn ($ba) => $ba->ujianList))
            ->filter(fn ($uj) => $uj->id_pelajaran && $uj->pelajaran)
            ->mapWithKeys(fn ($uj) => [$uj->id_pelajaran => $uj->pelajaran->nama])
            ->sort();
    }

    /**
     * SATU mapel terpilih → semua ujian paket mapel itu yg diikuti kelas peserta ruangan ini
     * (ruang campuran 7A+8A → ujian Koding kelas 7 DAN 8, supaya "peserta seharusnya" &
     * daftar hadir tetap benar). Kalau tak ada yg cocok kelasnya, pakai semua ujian mapel itu.
     */
    private function ujianMapelDiRuangan(UjianRuangan $ruangan, string $idPelajaran): array
    {
        $ujianMapel = $ruangan->paket->ujian()->where('id_pelajaran', $idPelajaran)->pluck('uuid');
        $relevan = UjianKelas::whereIn('id_ujian', $ujianMapel)
            ->whereIn('id_kelas', $this->idKelasRuangan($ruangan))
            ->pluck('id_ujian')->unique()->values();

        return ($relevan->isNotEmpty() ? $relevan : $ujianMapel)->all();
    }

    /**
     * Sesi ujian hari ini + berita acaranya (kalau sudah ada, dgn daftar mapel tercentang
     * via ujianList) + daftar hadir per sesi (keyBy id_siswa) + jumlah peserta "seharusnya"
     * (peserta ruangan yg kelasnya memang diujikan salah satu mapel sesi itu) — dipakai
     * sbg satu sumber data utk modal gabungan Berita Acara + Daftar Hadir per sesi.
     */
    private function sesiHariIni(UjianRuangan $ruangan)
    {
        $sesiList = $ruangan->sesiPada();
        if ($sesiList->isEmpty()) {
            return $sesiList;
        }

        $idSesi = $sesiList->pluck('uuid');

        $beritaAcaraBySesi = UjianBeritaAcara::with(['pengawas', 'ujianList'])
            ->where('id_ruangan', $ruangan->uuid)
            ->whereIn('id_sesi', $idSesi)
            ->get()->keyBy('id_sesi');

        $hadirBySesi = UjianDaftarHadir::where('id_ruangan', $ruangan->uuid)
            ->whereIn('id_sesi', $idSesi)
            ->get()->groupBy('id_sesi');

        return $sesiList->map(function (UjianSesi $sesi) use ($beritaAcaraBySesi, $hadirBySesi, $ruangan) {
            $ba = $beritaAcaraBySesi->get($sesi->uuid);
            if (!$ba) {
                $ba = new UjianBeritaAcara(['id_sesi' => $sesi->uuid]);
                $ba->setRelation('ujianList', collect());
            }
            $sesi->beritaAcara = $ba;
            $sesi->hadirMap = ($hadirBySesi->get($sesi->uuid) ?? collect())->keyBy('id_siswa');
            $sesi->jumlahSeharusnya = $this->jumlahPesertaSeharusnya($ruangan, $sesi);

            $auto = $this->autoHadirData($ruangan, $sesi->jadwal->pluck('id_ujian'));
            $sesi->autoHadirMap = $auto['autoHadirMap'];
            // Peserta yg kelasnya diujikan sesi ini — dipakai form BA utk menghitung ulang Jumlah
            // Hadir/Tidak Hadir secara langsung saat status di Daftar Hadir diubah.
            $sesi->idPesertaEligible = $auto['pesertaEligible']->pluck('id_siswa')->values();
            $sesi->jumlahHadirDefault = $auto['pesertaEligible']->filter(function ($p) use ($sesi) {
                $existing = $sesi->hadirMap->get($p->id_siswa);
                return $existing ? $existing->status === 'hadir' : (bool) $sesi->autoHadirMap->get($p->id_siswa);
            })->count();
            $sesi->jumlahTidakHadirDefault = max(0, $sesi->jumlahSeharusnya - $sesi->jumlahHadirDefault);

            return $sesi;
        });
    }

    /** Peserta ruangan yg kelasnya memang diujikan salah satu mapel sesi ini — dipakai baik di halaman monitor maupun cetak PDF, satu sumber kebenaran. */
    private function jumlahPesertaSeharusnya(UjianRuangan $ruangan, UjianSesi $sesi): int
    {
        $idKelasSesiIni = UjianKelas::whereIn('id_ujian', $sesi->jadwal->pluck('id_ujian'))->pluck('id_kelas');

        $peserta = $ruangan->relationLoaded('peserta') ? $ruangan->peserta : $ruangan->peserta()->with('siswa')->get();

        return $peserta
            ->filter(fn ($p) => $idKelasSesiIni->contains($p->siswa?->id_kelas))
            ->count();
    }

    /**
     * Peserta eligible + peta "sudah hadir" fallback utk SATU sesi/BA (SATU query batch,
     * bukan per-siswa) — dipakai isi awal Jumlah Hadir/Tidak Hadir & checklist Daftar Hadir
     * supaya guru tak mulai dari nol. `$idUjianRelevan` = mapel yg dicakup (jadwal sesi
     * terjadwal, atau ujianList BA manual).
     *
     * wajib_scan_qr=true: TAK PERLU fallback attempt sama sekali — UjianPolicy::take()
     * sudah memblokir start() tanpa scan duluan, jadi attempt MUSTAHIL ada tanpa baris
     * UjianDaftarHadir hasil scan (yg sudah dibaca caller lewat $sesi->hadirMap) duluan.
     * wajib_scan_qr=false: siswa bisa langsung token tanpa scan sama sekali, jadi sinyal
     * "hadir" satu-satunya yg tersedia adalah sudah MULAI mengerjakan (UjianAttempt ada) —
     * dicocokkan via Siswa.id_login (BUKAN Siswa.uuid), sama persis pola poll() di atas.
     */
    private function autoHadirData(UjianRuangan $ruangan, \Illuminate\Support\Collection $idUjianRelevan): array
    {
        if ($idUjianRelevan->isEmpty()) {
            return ['pesertaEligible' => collect(), 'autoHadirMap' => collect()];
        }

        $ujianKelasRelevan = UjianKelas::whereIn('id_ujian', $idUjianRelevan)->get(['uuid', 'id_kelas']);
        $idKelasRelevan = $ujianKelasRelevan->pluck('id_kelas')->unique();
        $pesertaEligible = $ruangan->peserta->filter(fn ($p) => $p->siswa && $idKelasRelevan->contains($p->siswa->id_kelas));

        if ($ruangan->paket?->wajib_scan_qr) {
            return ['pesertaEligible' => $pesertaEligible, 'autoHadirMap' => collect()];
        }

        $idKelasPeserta = $pesertaEligible->pluck('siswa.id_kelas')->unique();
        $idUjianKelasRelevan = $ujianKelasRelevan->whereIn('id_kelas', $idKelasPeserta)->pluck('uuid');

        $candidateIds = $pesertaEligible->flatMap(fn ($p) => array_filter([$p->siswa?->id_login, $p->siswa?->uuid]))->unique();

        $idSudahMulai = UjianAttempt::whereIn('id_ujian_kelas', $idUjianKelasRelevan)
            ->where('status', '!=', UjianAttempt::STATUS_DIBATALKAN)
            ->whereIn('id_siswa', $candidateIds)
            ->pluck('id_siswa')->unique();

        return [
            'pesertaEligible' => $pesertaEligible,
            'autoHadirMap' => $pesertaEligible->mapWithKeys(function ($p) use ($idSudahMulai) {
                $hadir = ($p->siswa?->id_login && $idSudahMulai->contains($p->siswa->id_login))
                    || ($p->siswa?->uuid && $idSudahMulai->contains($p->siswa->uuid));
                return [$p->id_siswa => (bool) $hadir];
            }),
        ];
    }

    /**
     * JSON poll — HANYA peserta yg SUDAH mulai mengerjakan ujian apa pun hari ini (tabel
     * live ini bukan daftar roster lengkap — itu urusan Daftar Hadir di bawahnya; tabel ini
     * murni "siapa sedang/sudah ngerjain apa", supaya tidak penuh baris "Belum Mulai" x2/x3
     * per siswa selama semua orang memang belum mulai apa2).
     *
     * Satu ruangan bisa berisi siswa lintas kelas/tingkat, DAN satu kelas bisa saja diuji
     * >1 mata pelajaran hari yg sama (mis. Matematika pagi + Bahasa Inggris siang, sama2
     * "hari ini") — jadi satu peserta bisa punya LEBIH dari satu baris kalau dia sudah mulai
     * lebih dari satu ujian hari ini, satu per (peserta, UjianKelas) yg py attempt. Baris
     * DIPECAH per kombinasi itu (bukan 1 baris per siswa spt versi awal) supaya reset-kunci
     * bisa tepat sasaran per mapel+tingkat, dan filter `?mapel=` (uuid Ujian) bisa dipakai
     * pengawas mempersempit tampilan.
     */
    public function poll(Request $request, UjianRuangan $ruangan)
    {
        return $this->retryOnDbBusy(function () use ($request, $ruangan) {
            $this->authorize('awasi', $ruangan);

            $idUjianHariIni = $this->idUjianHariIni($ruangan);
            // Kolom yg ditampilkan saja — bukan select * siswa (data wajah, kontak orang tua) tiap poll.
            $peserta = $ruangan->peserta()->with(['siswa:uuid,id_login,id_kelas,nama', 'siswa.kelas'])->get();

            $ujianKelasHariIni = collect();
            if (!empty($idUjianHariIni)) {
                $ujianKelasHariIni = UjianKelas::with('ujian.pelajaran')
                    ->whereIn('id_ujian', $idUjianHariIni)
                    ->get();
                $this->pakaiUlang($ujianKelasHariIni, 'kelas', 'id_kelas', $peserta->pluck('siswa.kelas'));
            }
            $ujianKelasByUuid = $ujianKelasHariIni->keyBy('uuid');

            $candidateLoginIds = $peserta->pluck('siswa.id_login')->filter()->unique();
            $candidateSiswaIds = $peserta->pluck('id_siswa')->filter()->unique();
            $allCandidateIds = $candidateLoginIds->merge($candidateSiswaIds)->unique()->values();

            $attempts = collect();
            if ($allCandidateIds->isNotEmpty()) {
                $attemptQuery = UjianAttempt::whereIn('id_siswa', $allCandidateIds)
                    ->where('status', '!=', UjianAttempt::STATUS_DIBATALKAN);

                if ($ujianKelasHariIni->isNotEmpty()) {
                    // Semua attempt di sini milik $ujianKelasHariIni — relasinya dipasang di bawah.
                    $attemptQuery->whereIn('id_ujian_kelas', $ujianKelasHariIni->pluck('uuid'));
                }

                $attempts = $attemptQuery->get(['uuid', 'id_ujian_kelas', 'id_siswa', 'status', 'dikunci', 'batas_waktu_pada']);
                $this->pakaiUlang($attempts, 'ujianKelas', 'id_ujian_kelas', $ujianKelasHariIni);
                $attempts->loadMissing(['ujianKelas.ujian.pelajaran', 'ujianKelas.kelas']);
            }
            $attemptsBySiswa = $attempts->groupBy('id_siswa');

            $rows = collect();
            foreach ($peserta as $p) {
                $siswa = $p->siswa;
                if (!$siswa) {
                    continue;
                }

                // Ambil semua attempt untuk siswa ini (baik dicatat via id_login atau siswa.uuid)
                $siswaAttempts = collect();
                if ($siswa->id_login && $attemptsBySiswa->has($siswa->id_login)) {
                    $siswaAttempts = $siswaAttempts->concat($attemptsBySiswa->get($siswa->id_login));
                }
                if ($attemptsBySiswa->has($siswa->uuid)) {
                    $siswaAttempts = $siswaAttempts->concat($attemptsBySiswa->get($siswa->uuid));
                }

                // Ambil attempt terbaru per id_ujian_kelas
                $latestPerUk = $siswaAttempts->unique('uuid')->groupBy('id_ujian_kelas')->map(fn ($g) => $g->last());

                foreach ($latestPerUk as $idUk => $a) {
                    $uk = $a->ujianKelas ?? $ujianKelasByUuid->get($idUk);
                    if (!$uk) {
                        continue;
                    }

                    // Pastikan ujian terkait dengan paket ruangan atau jadwal hari ini
                    $ujian = $uk->ujian;
                    $isRelevan = $ujian && (
                        $ujian->id_ujian_paket === $ruangan->id_ujian_paket
                        || in_array($ujian->uuid, $idUjianHariIni)
                    );
                    if (!$isRelevan) {
                        continue;
                    }

                    $rows->push([
                        'id_peserta' => $p->uuid . '-' . $uk->uuid,
                        'nama'       => $siswa->nama,
                        'kelas'      => trim(($siswa->kelas?->tingkat ?? $uk->kelas?->tingkat ?? '') . ($siswa->kelas?->kelas ?? $uk->kelas?->kelas ?? '')),
                        'id_ujian'   => $uk->id_ujian,
                        'mapel'      => $uk->ujian?->pelajaran?->nama ?? $uk->ujian?->judul,
                        'attempt'    => $a,
                    ]);
                }
            }

            $mapelFilter = $request->string('mapel')->toString();
            if ($mapelFilter !== '') {
                $rows = $rows->filter(fn ($r) => $r['id_ujian'] === $mapelFilter)->values();
            }

            $pelanggaranGroup = UjianPelanggaran::whereIn('id_attempt', $rows->pluck('attempt.uuid')->filter())
                ->latest()
                ->get(['id_attempt', 'tipe', 'created_at'])
                ->groupBy('id_attempt')
                ->map(fn ($group) => [
                    'jumlah' => $group->count(),
                    'alasan' => $group->first()->tipeLabel(),
                    'waktu'  => $group->first()->created_at?->diffForHumans() ?? '',
                ]);

            // $a SELALU ada (non-null) di titik ini — baris tanpa attempt sudah di-skip di loop atas.
            $data = $rows->sortBy(fn ($r) => [$r['kelas'] ?? '', $r['nama'] ?? ''])->values()->map(function ($r) use ($pelanggaranGroup) {
                $a = $r['attempt'];
                $pInfo = $pelanggaranGroup[$a->uuid] ?? null;

                return [
                    'id_peserta'         => $r['id_peserta'],
                    'nama'               => $r['nama'],
                    'kelas'              => $r['kelas'],
                    'mapel'              => $r['mapel'],
                    'attempt_uuid'       => $a->uuid,
                    'status'             => $a->status,
                    'status_label'       => $a->statusLabel(),
                    'dikunci'            => $a->isLocked(),
                    'batas_waktu_pada'   => $a->batas_waktu_pada?->toIso8601String(),
                    'pelanggaran'        => (int) ($pInfo['jumlah'] ?? 0),
                    'alasan_pelanggaran' => $pInfo['alasan'] ?? null,
                ];
            });

            $allUjianKelas = $ujianKelasHariIni->concat($attempts->pluck('ujianKelas')->filter())->unique('uuid');
            $mapelOpsi = $allUjianKelas->groupBy('id_ujian')->map(function ($grp) {
                $tingkat = $grp->pluck('kelas.tingkat')->filter()->unique()->sort()->implode(', ');

                return [
                    'uuid'  => $grp->first()->id_ujian,
                    'label' => trim(($grp->first()->ujian?->pelajaran?->nama ?? $grp->first()->ujian?->judul ?? '—') . ($tingkat !== '' ? " · Tingkat {$tingkat}" : '')),
                ];
            })->sortBy('label')->values();

            return response()->json(['peserta' => $data, 'mapelOpsi' => $mapelOpsi]);
        });
    }

    /** Buka-kunci siswa yg "terkeluar" — HARUS anggota roster ruangan ini (bukan siswa dari ruangan lain). */
    public function bukaKunci(Request $request, UjianRuangan $ruangan, UjianAttempt $attempt, UjianKuncian $kuncian)
    {
        $this->authorize('awasi', $ruangan);

        $siswaUuid = Siswa::where('id_login', $attempt->id_siswa)->value('uuid')
            ?: (Siswa::where('uuid', $attempt->id_siswa)->exists() ? $attempt->id_siswa : null);
        abort_unless($siswaUuid && $ruangan->peserta()->where('id_siswa', $siswaUuid)->exists(), 404, 'Siswa ini bukan peserta ruangan ini.');
        // Ujian attempt harus termasuk paket ruangan ini — pengawas tak boleh membuka kunci ujian lain
        // (mis. ulangan harian) milik siswa yg kebetulan peserta ruangan ini.
        $idUjianAttempt = UjianKelas::query()->whereKey($attempt->id_ujian_kelas)->value('id_ujian');
        abort_unless(
            $idUjianAttempt && Ujian::query()->whereKey($idUjianAttempt)->where('id_ujian_paket', $ruangan->id_ujian_paket)->exists(),
            404,
            'Ujian siswa ini bukan bagian dari paket ujian ruangan ini.'
        );
        abort_unless($attempt->isLocked(), 422, 'Attempt ini tidak sedang terkunci.');

        $kuncian->bukaKunci($attempt, 'reset_oleh_pengawas');
        activity('ujian_ruangan')
            ->causedBy($request->user())
            ->performedOn($attempt)
            ->withProperties(['ruangan' => $ruangan->nama, 'siswa' => $siswaUuid])
            ->log('Buka kunci siswa oleh pengawas');

        return back()->with('success', 'Kunci dibuka — siswa bisa melanjutkan dari titik terakhir.');
    }

    /**
     * Simpan Berita Acara + Daftar Hadir SATU SESI sekaligus (satu modal, satu submit) —
     * `id_ujian[]` = mapel yg dicentang guru (bisa >1, disimpan sbg SATU dokumen Berita
     * Acara gabungan via relasi ujianList), `hadir[]` = koreksi status kehadiran roster
     * utk sesi ini.
     */
    public function simpanSesi(Request $request, UjianRuangan $ruangan, UjianSesi $sesi)
    {
        $this->authorize('awasi', $ruangan);
        abort_unless($sesi->id_ujian_paket === $ruangan->id_ujian_paket, 404);

        $idUjianValid = $sesi->jadwal->pluck('id_ujian')->all();

        $data = $request->validate([
            'id_ujian'            => ['required', 'array', 'min:1'],
            'id_ujian.*'          => [Rule::in($idUjianValid)],
            'jam_mulai_aktual'    => 'nullable|date_format:H:i',
            'jam_selesai_aktual'  => 'nullable|date_format:H:i',
            'jumlah_hadir'        => 'nullable|integer|min:0',
            'jumlah_tidak_hadir'  => 'nullable|integer|min:0',
            'catatan_kejadian'    => 'nullable|string|max:5000',
            'id_guru_pengawas'    => 'nullable|uuid|exists:gurus,uuid',
            'hadir'               => 'nullable|array',
            'hadir.*.id_siswa'    => 'required|uuid',
            // Kosong = "-" (belum tercatat): baris dilewati, BUKAN disimpan alpa — supaya scan QR
            // siswa yg datang belakangan tetap tercatat hadir (scan tak menimpa status yg ada).
            'hadir.*.status'      => 'nullable|in:hadir,izin,sakit,alpa',
            'hadir.*.keterangan'  => 'nullable|string|max:255',
        ], [], ['id_ujian' => 'mata pelajaran']);

        $idUjianTerpilih = $data['id_ujian'];
        $hadirData = $data['hadir'] ?? [];
        unset($data['id_ujian'], $data['hadir']);

        $data['tanggal'] = $sesi->tanggal->toDateString();
        $data['diisi_oleh'] = $request->user()->uuid;
        $data['diisi_pada'] = now();

        DB::transaction(function () use ($ruangan, $sesi, $data, $idUjianTerpilih, $hadirData, $request) {
            $ba = UjianBeritaAcara::updateOrCreate(
                ['id_ruangan' => $ruangan->uuid, 'id_sesi' => $sesi->uuid],
                $data
            );
            $ba->ujianList()->sync($idUjianTerpilih);

            $idRosterValid = $ruangan->peserta()->pluck('id_siswa');
            foreach ($hadirData as $baris) {
                if (!$idRosterValid->contains($baris['id_siswa'])) {
                    continue; // abaikan diam2 kalau ada id yg bukan peserta ruangan ini
                }
                if (empty($baris['status'])) {
                    continue; // "-" = belum tercatat (belum scan) — jangan dicatat apa pun
                }
                UjianDaftarHadir::updateOrCreate(
                    ['id_ruangan' => $ruangan->uuid, 'id_siswa' => $baris['id_siswa'], 'id_sesi' => $sesi->uuid],
                    [
                        'status'       => $baris['status'],
                        'keterangan'   => $baris['keterangan'] ?? null,
                        'tanggal'      => $sesi->tanggal->toDateString(),
                        'dicatat_oleh' => $request->user()->uuid,
                        'dicatat_pada' => now(),
                    ]
                );
            }
        });

        return back()->with('success', 'Berita acara & daftar hadir tersimpan.');
    }

    /**
     * Data kop surat (logo + nama sekolah + kepsek) utk PDF resmi — nama/teks kop konvensi
     * sama spt QrAbsensiController::cetak(), TAPI logo WAJIB base64 data URI (bukan URL
     * asset() spt di QrAbsensiController, yg itu utk halaman HTML biasa) — dompdf me-render
     * server-side, tak bisa fetch URL http kecuali "isRemoteEnabled" diaktifkan; pola benar
     * ada di KartuGuruController::fileToDataUri(), disamakan di sini.
     */
    private function kopData(): array
    {
        $kepsek = Guru::whereHas('user', fn ($q) => $q->where('access', 'kepala'))->first();

        return [
            'namaSekolah'   => Setting::get('nama_sekolah', ''),
            'alamatSekolah' => Setting::get('alamat_sekolah', ''),
            'kopTeks'       => Setting::get('kop_teks'),
            'kopLogoKiri'   => $this->kopImgDataUri('kop_logo_kiri', 'img/tutwuri.png'),
            'kopLogoKanan'  => $this->kopImgDataUri('kop_logo_kanan', 'img/maitreyawira_square.png'),
            'kepsekNama'    => $kepsek?->nama ?? Setting::get('kepala_sekolah', ''),
        ];
    }

    private function kopImgDataUri(string $key, string $default): ?string
    {
        $v = Setting::get($key);
        if ($v && Storage::disk('public')->exists($v)) {
            return $this->fileToDataUri(Storage::disk('public')->path($v));
        }
        if (file_exists(public_path($default))) {
            return $this->fileToDataUri(public_path($default));
        }

        return null;
    }

    private function fileToDataUri(string $path): ?string
    {
        if (!is_file($path)) {
            return null;
        }
        $mime = @mime_content_type($path) ?: 'image/png';

        return 'data:' . $mime . ';base64,' . base64_encode((string) file_get_contents($path));
    }

    /** Cetak PDF Berita Acara satu sesi (bisa mencakup beberapa mapel sekaligus) — format mengikuti dokumen resmi sekolah (kop + narasi + data + TTD pengawas & kepsek). */





    public function simpanAdhoc(Request $request, UjianRuangan $ruangan, ?UjianBeritaAcara $beritaAcara = null)
    {
        $this->authorize('awasi', $ruangan);

        // Membuat BA manual BARU sudah tidak diizinkan (permintaan FL 27-11-2026): BA mengikuti
        // sesi terjadwal. Tiap BA manual dulu membuat UjianSesi tanpa jadwal utk SELURUH paket →
        // muncul jadi baris "Tanpa Jadwal" di ruangan lain. Tab lama yg masih terbuka ditolak di
        // sini. Mengedit entri manual LAMA (sudah ada $beritaAcara) tetap boleh.
        if (! $beritaAcara || ! $beritaAcara->exists) {
            return back()->with('error', 'Berita Acara sekarang otomatis mengikuti sesi ujian terjadwal. Isi lewat tombol "Berita Acara & Daftar Hadir" pada sesi yang sesuai.');
        }
        abort_unless($beritaAcara->id_ruangan === $ruangan->uuid, 404);

        // Cukup SATU mapel (permintaan FL 27-11-2026) — dipetakan ke ujian2 mapel itu di ruangan ini.
        $idPelajaranValid = $ruangan->paket->ujian()->pluck('id_pelajaran')->filter()->unique()->all();

        $data = $request->validate([
            'id_pelajaran'        => ['required', 'string', \Illuminate\Validation\Rule::in($idPelajaranValid)],
            'jam_mulai_aktual'    => 'nullable|date_format:H:i',
            'jam_selesai_aktual'  => 'nullable|date_format:H:i',
            'jumlah_hadir'        => 'nullable|integer|min:0',
            'jumlah_tidak_hadir'  => 'nullable|integer|min:0',
            'catatan_kejadian'    => 'nullable|string|max:5000',
            'id_guru_pengawas'    => 'nullable|uuid|exists:gurus,uuid',
            'hadir'               => 'nullable|array',
            'hadir.*.id_siswa'    => 'required|uuid',
            // Kosong = "-" (belum tercatat): baris dilewati, BUKAN disimpan alpa — supaya scan QR
            // siswa yg datang belakangan tetap tercatat hadir (scan tak menimpa status yg ada).
            'hadir.*.status'      => 'nullable|in:hadir,izin,sakit,alpa',
            'hadir.*.keterangan'  => 'nullable|string|max:255',
        ], [], ['id_pelajaran' => 'mata pelajaran']);

        $idUjianTerpilih = $this->ujianMapelDiRuangan($ruangan, $data['id_pelajaran']);
        $hadirData = $data['hadir'] ?? [];
        unset($data['id_pelajaran'], $data['hadir']);

        $data['tanggal'] = $request->input('tanggal') ?? now()->toDateString();
        $data['diisi_oleh'] = $request->user()->uuid;
        $data['diisi_pada'] = now();

        DB::transaction(function () use ($ruangan, $beritaAcara, $data, $idUjianTerpilih, $hadirData, $request) {
            $sesi = $beritaAcara->sesi;
            if ($sesi) {
                $sesi->update([
                    'jam_mulai' => $data['jam_mulai_aktual'] ?? $sesi->jam_mulai,
                    'jam_selesai' => $data['jam_selesai_aktual'] ?? $sesi->jam_selesai,
                ]);
            }
            $beritaAcara->update($data);

            $beritaAcara->ujianList()->sync($idUjianTerpilih);

            $idRosterValid = $ruangan->peserta()->pluck('id_siswa');
            foreach ($hadirData as $baris) {
                if (!$idRosterValid->contains($baris['id_siswa'])) {
                    continue;
                }
                if (empty($baris['status'])) {
                    continue; // "-" = belum tercatat (belum scan) — jangan dicatat apa pun
                }
                UjianDaftarHadir::updateOrCreate(
                    ['id_ruangan' => $ruangan->uuid, 'id_siswa' => $baris['id_siswa'], 'tanggal' => $data['tanggal']],
                    [
                        'status'       => $baris['status'],
                        'keterangan'   => $baris['keterangan'] ?? null,
                        'id_sesi'      => null, // lepaskan dari sesi spesifik, berlaku utk seharian
                        'dicatat_oleh' => $request->user()->uuid,
                        'dicatat_pada' => now(),
                    ]
                );
            }
        });

        return back()->with('success', 'Berita acara tersimpan.');
    }

    private function baAdhocHariIni(UjianRuangan $ruangan)
    {
        $baList = UjianBeritaAcara::with(['pengawas', 'ujianList.pelajaran', 'sesi'])
            ->where('id_ruangan', $ruangan->uuid)
            ->whereDate('tanggal', now()->toDateString())
            ->whereHas('sesi', function ($query) {
                $query->whereDoesntHave('jadwal');
            })
            ->get();

        $hadirHariIni = UjianDaftarHadir::where('id_ruangan', $ruangan->uuid)
            ->whereDate('tanggal', now()->toDateString())
            ->get()->keyBy('id_siswa');

        return $baList->map(function ($ba) use ($hadirHariIni, $ruangan) {
            $ba->hadirMap = clone $hadirHariIni;
            $ba->jumlahSeharusnya = $this->jumlahPesertaSeharusnyaAdhoc($ruangan, $ba);

            $auto = $this->autoHadirData($ruangan, $ba->ujianList->pluck('uuid'));
            $ba->autoHadirMap = $auto['autoHadirMap'];
            $ba->idPesertaEligible = $auto['pesertaEligible']->pluck('id_siswa')->values();
            $ba->jumlahHadirDefault = $auto['pesertaEligible']->filter(function ($p) use ($ba) {
                $existing = $ba->hadirMap->get($p->id_siswa);
                return $existing ? $existing->status === 'hadir' : (bool) $ba->autoHadirMap->get($p->id_siswa);
            })->count();
            $ba->jumlahTidakHadirDefault = max(0, $ba->jumlahSeharusnya - $ba->jumlahHadirDefault);

            return $ba;
        });
    }

    private function jumlahPesertaSeharusnyaAdhoc(UjianRuangan $ruangan, UjianBeritaAcara $ba): int
    {
        $idKelasBaIni = UjianKelas::whereIn('id_ujian', $ba->ujianList->pluck('uuid'))->pluck('id_kelas');

        return $ruangan->peserta()->with('siswa')->get()
            ->filter(fn ($p) => $idKelasBaIni->contains($p->siswa?->id_kelas))
            ->count();
    }

    public function cetakHadirAdhoc(UjianRuangan $ruangan, UjianBeritaAcara $beritaAcara)
    {
        $this->authorize('awasi', $ruangan);
        abort_unless($beritaAcara->id_ruangan === $ruangan->uuid, 404);
        
        $sesi = $beritaAcara->sesi;
        abort_unless($sesi, 404);

        $ruangan->load(['paket.semester', 'peserta.siswa.kelas']);
        $hadirBySiswa = UjianDaftarHadir::where('id_ruangan', $ruangan->uuid)->whereDate('tanggal', $beritaAcara->tanggal->toDateString())->get()->keyBy('id_siswa');

        return \Barryvdh\DomPDF\Facade\Pdf::loadView('ujian.ruangan.hadirCetak', [
            'ruangan'      => $ruangan,
            'paket'        => $ruangan->paket,
            'sesi'         => $sesi, // view cetak bisa terima walau tanpa jadwal
            'tanggal'      => $beritaAcara->tanggal->toDateString(),
            'hadirBySiswa' => $hadirBySiswa,
            'isAdhoc'      => true,
            'beritaAcara'  => $beritaAcara,
        ] + $this->kopData())
            ->setPaper('a4', 'portrait')
            ->stream('Daftar Hadir Adhoc - ' . $ruangan->nama . ' - ' . $beritaAcara->tanggal->toDateString() . '.pdf');
    }

    public function cetakBeritaAcara(UjianRuangan $ruangan, UjianBeritaAcara $beritaAcara)
    {
        $this->authorize('awasi', $ruangan);
        abort_unless($beritaAcara->id_ruangan === $ruangan->uuid, 404);

        $beritaAcara->load(['ujianList.pelajaran', 'pengawas', 'sesi.jadwal', 'ruangan.paket.semester']);
        $paket = $beritaAcara->ruangan->paket;
        $sesi = $beritaAcara->sesi;

        return \Barryvdh\DomPDF\Facade\Pdf::loadView('ujian.ruangan.beritaAcaraCetak', [
            'ruangan'          => $ruangan,
            'paket'            => $paket,
            'beritaAcara'      => $beritaAcara,
            'sesi'             => $sesi,
            // Sesi tanpa jadwal (entri manual lama) → hitung dari mapel yg dicentang di BA,
            // sama spt angka di kartu monitor. Dulu jatuh ke jadwal kosong → selalu "0 siswa".
            'jumlahSeharusnya' => $sesi && $sesi->jadwal->isNotEmpty()
                ? $this->jumlahPesertaSeharusnya($ruangan, $sesi)
                : $this->jumlahPesertaSeharusnyaAdhoc($ruangan, $beritaAcara),
        ] + $this->kopData())
            ->setPaper('a4', 'portrait')
            ->stream('Berita Acara - ' . $ruangan->nama . ' - ' . $beritaAcara->tanggal->toDateString() . '.pdf');
    }

    /** Cetak PDF Daftar Hadir satu SESI — roster ruangan + status kehadiran sesi itu (otomatis terisi lewat scan QR siswa). */
    public function cetakHadir(UjianRuangan $ruangan, UjianSesi $sesi)
    {
        $this->authorize('awasi', $ruangan);
        abort_unless($sesi->id_ujian_paket === $ruangan->id_ujian_paket, 404);
        $ruangan->load(['paket.semester', 'peserta.siswa.kelas']);

        $hadirBySiswa = UjianDaftarHadir::where('id_ruangan', $ruangan->uuid)->where('id_sesi', $sesi->uuid)->get()->keyBy('id_siswa');

        return \Barryvdh\DomPDF\Facade\Pdf::loadView('ujian.ruangan.hadirCetak', [
            'ruangan'      => $ruangan,
            'paket'        => $ruangan->paket,
            'sesi'         => $sesi,
            'tanggal'      => $sesi->tanggal->toDateString(),
            'hadirBySiswa' => $hadirBySiswa,
        ] + $this->kopData())
            ->setPaper('a4', 'portrait')
            ->stream('Daftar Hadir - ' . $ruangan->nama . ' - ' . $sesi->tanggal->toDateString() . '.pdf');
    }
}
