<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RetriesOnDbBusy;
use App\Models\Siswa;
use App\Models\UjianBeritaAcara;
use App\Models\UjianDaftarHadir;
use App\Models\UjianKelas;
use App\Models\UjianRuangan;
use App\Models\UjianSesi;
use App\Support\KlaimPengawas;
use Illuminate\Http\Request;

/**
 * Satu titik masuk QR per ruangan (ditempel fisik di ruangan, lihat tombol
 * "Tampilkan QR" di ujian/paket/ruangan/show.blade.php) — siswa scan utk catat
 * hadir sendiri (self check-in), guru scan utk masuk halaman monitor DAN
 * otomatis tercatat sbg pengawas berita acara sesi yg SEDANG berjalan (jam
 * scan berada di antara jam_mulai/jam_selesai sesi itu — lihat
 * UjianRuangan::sesiAktifSekarang()). TIDAK ADA penugasan pengawas tersimpan
 * di muka — otorisasi guru murni via UjianRuanganPolicy::awasi() (guru mana
 * pun boleh, asal ruangan ini py ujian dijadwalkan hari itu). "Bukti hadir di
 * ruangan" = tahu URL scan-nya, yg cuma bisa didapat dgn scan fisik QR di
 * lokasi — bukan penugasan administratif. Siswa scan SEKALI mengisi hadir utk
 * SEMUA mapel hari itu sekaligus (bukan cuma sesi yg sedang jalan) — dipakai jg
 * sbg gate akses ambil-ujian kalau paket ini UjianPaket::wajib_scan_qr (lihat
 * UjianPolicy::take()/UjianSiswaController::gate()).
 */
class UjianRuanganScanController extends Controller
{
    use RetriesOnDbBusy;

    public function scan(Request $request, UjianRuangan $ruangan)
    {
        // Satu QR fisik dipakai puluhan-ratusan siswa scan nyaris bersamaan pas ujian
        // mulai — titik paling rawan tembakan bersamaan di seluruh app. retryOnDbBusy:
        // coba lagi diam2 3x kalau kena penolakan koneksi sesaat.
        return $this->retryOnDbBusy(function () use ($request, $ruangan) {
            $user = $request->user();

            if ($siswa = $user->siswa) {
                return $this->checkinSiswa($ruangan, $siswa);
            }

            $this->authorize('pindai', $ruangan);

            // Anti-curang #5: guru non-pengelola hanya diakui pengawas lewat URL BERTANDA TANGAN
            // dari QR fisik (KlaimPengawas::urlScan). URL polos (cukup tahu UUID ruangan) ditolak —
            // dan TIDAK mencatat guru sbg pengawas berita acara.
            $pengelola = $user->isAdmin() || $user->canAccess('manage_ujian');
            if (! $pengelola && ! KlaimPengawas::urlScanSah($request)) {
                activity('ujian_ruangan')
                    ->causedBy($user)
                    ->performedOn($ruangan)
                    ->withProperties(['ruangan' => $ruangan->nama])
                    ->log('Scan pengawas ditolak: URL tanpa tanda tangan');
                abort(403, 'Scan QR yang tertempel di ruangan ini untuk masuk sebagai pengawas. QR lama perlu dicetak ulang oleh admin ujian.');
            }

            $this->catatPengawasSesiAktif($ruangan, $user->guru);

            // Bukti hadir pengawas: klaim bertanda tangan utk guru ini & ruangan ini (di session).
            if (! $pengelola) {
                KlaimPengawas::terbitkan($user, $ruangan);
            }
            activity('ujian_ruangan')
                ->causedBy($user)
                ->performedOn($ruangan)
                ->withProperties(['ruangan' => $ruangan->nama])
                ->log('Pengawas memindai QR ruangan');

            return redirect()->route('ujian.ruangan.monitor', $ruangan)
                ->with('success', 'Berhasil masuk sebagai pengawas ruangan ' . $ruangan->nama . '.');
        });
    }

    /**
     * Kalau ada sesi yg SEDANG berjalan (jam scan masuk jendela jam_mulai/jam_selesai-nya)
     * DAN guru yg scan py profil Guru (bukan admin murni tanpa profil guru), catat guru itu
     * sbg pengawas berita acara sesi tsb — HANYA kalau pengawasnya masih KOSONG.
     * Bug report FL 01-12-2026: dulu yg TERAKHIR scan menimpa, jadi pengawas sesi 2 yg datang
     * lebih awal (sesi 1 masih berjalan) mengganti nama pengawas di Berita Acara sesi 1 — begitu
     * pula guru lain (kepala/koordinator) yg sekadar scan utk memantau. Pengawas yg sudah
     * tersimpan kini tak pernah diubah oleh scan; pergantian pengawas lewat dropdown di form BA.
     * No-op diam2 kalau tak ada sesi aktif (mis. scan di luar jam ujian) atau user bukan guru.
     */
    private function catatPengawasSesiAktif(UjianRuangan $ruangan, $guru): void
    {
        if (!$guru) {
            return;
        }
        $sesi = $ruangan->sesiAktifSekarang();
        if (!$sesi) {
            return;
        }

        $ba = UjianBeritaAcara::firstOrCreate(
            ['id_ruangan' => $ruangan->uuid, 'id_sesi' => $sesi->uuid],
            ['id_guru_pengawas' => $guru->uuid, 'tanggal' => $sesi->tanggal->toDateString()]
        );
        // BA sudah ada (mis. dibuat dari form) tapi pengawasnya belum dipilih → isi.
        if (! $ba->wasRecentlyCreated && ! $ba->id_guru_pengawas) {
            $ba->update(['id_guru_pengawas' => $guru->uuid]);
        }
    }

    /**
     * Bug performa nyata (produksi, simulasi ujian sekolah 100+ siswa serentak, wajib_scan_qr
     * aktif): versi lama panggil firstOrCreate() SATU PER SATU per sesi (2 query/sesi: SELECT
     * lalu INSERT kalau belum ada) — utk paket dgn banyak mapel/sesi, satu scan bisa jadi
     * belasan-puluhan query, dikali ratusan siswa scan nyaris bersamaan = lonjakan koneksi DB
     * (kontributor 408 saat website down). Sekarang SATU query cek yg sudah ada + SATU bulk
     * insert (kalau ada yg belum) — total 2 query brp pun banyaknya sesi, bukan 2×N.
     */
    private function checkinSiswa(UjianRuangan $ruangan, Siswa $siswa)
    {
        $peserta = $ruangan->peserta()->where('id_siswa', $siswa->uuid)->first();
        abort_unless($peserta, 403, 'Anda tidak terdaftar sebagai peserta di ruangan ini — hubungi pengawas.');

        $sesiList = $this->resolveSesiUntukCheckin($ruangan, $siswa);
        abort_unless($sesiList->isNotEmpty(), 404, 'Belum bisa menentukan sesi ujian yang sesuai untuk Anda saat ini — hubungi pengawas.');

        $idSesi = $sesiList->pluck('uuid');
        $existingBySesi = UjianDaftarHadir::where('id_ruangan', $ruangan->uuid)
            ->where('id_siswa', $siswa->uuid)
            ->whereIn('id_sesi', $idSesi)
            ->get()->keyBy('id_sesi');

        $sekarang = now();
        // Scan berulang TIDAK menimpa status yg sudah tercatat (mis. kalau pengawas sempat
        // koreksi manual ke izin/sakit/alpa) — cuma sesi yg BELUM py baris sama sekali yg diisi.
        $rowsBaru = $sesiList->reject(fn (UjianSesi $sesi) => $existingBySesi->has($sesi->uuid))
            ->map(fn (UjianSesi $sesi) => [
                'uuid' => (string) \Illuminate\Support\Str::orderedUuid(),
                'id_ruangan' => $ruangan->uuid, 'id_siswa' => $siswa->uuid, 'id_sesi' => $sesi->uuid,
                'status' => 'hadir', 'tanggal' => $sesi->tanggal->toDateString(),
                'dicatat_oleh' => $siswa->id_login, 'dicatat_pada' => $sekarang,
                'created_at' => $sekarang, 'updated_at' => $sekarang,
            ]);

        if ($rowsBaru->isNotEmpty()) {
            UjianDaftarHadir::insert($rowsBaru->all());
        }

        // Gabung existing (dari query) + baru (dari nilai yg baru saja di-insert, tanpa query
        // ulang) — cukup utk kebutuhan tampilan (statusLabel/dicatat_pada), tak perlu re-fetch.
        $hadirList = $sesiList->map(fn (UjianSesi $sesi) => $existingBySesi->get($sesi->uuid) ?? new UjianDaftarHadir([
            'id_ruangan' => $ruangan->uuid, 'id_siswa' => $siswa->uuid, 'id_sesi' => $sesi->uuid,
            'status' => 'hadir', 'tanggal' => $sesi->tanggal->toDateString(),
            'dicatat_oleh' => $siswa->id_login, 'dicatat_pada' => $sekarang,
        ]));

        return view('ujian.ruangan.checkin', [
            'ruangan' => $ruangan,
            'siswa' => $siswa,
            'hadir' => $hadirList->first(),
            'sesiList' => $sesiList,
            'baruSajaDicatat' => $rowsBaru->isNotEmpty(),
        ]);
    }

    /**
     * Resolusi SEMUA sesi hari ini yg relevan bagi siswa ini scan — dipakai baik utk
     * mengisi daftar hadir per-sesi (dokumen resmi) MAUPUN (via UjianPaket::sudahDicekSiswa())
     * utk membuka akses ambil-ujian seharian sekaligus kalau paket ini wajib_scan_qr, jadi
     * SENGAJA tak dipersempit ke satu sesi (tie-break jam) lagi spt sebelumnya — satu scan
     * di pagi hari harus menutupi semua mapel hari itu, bukan cuma sesi yg sedang jalan saat
     * itu. Dicocokkan lewat kelas siswa vs UjianKelas tiap sesi (query sama dgn
     * jumlahPesertaSeharusnya) supaya siswa TIDAK salah tercatat ke sesi mapel yg bukan
     * diikutinya (mis. 2 sesi jam identik, mapel beda, kelas beda — kasus nyata produksi).
     */
    private function resolveSesiUntukCheckin(UjianRuangan $ruangan, Siswa $siswa): \Illuminate\Support\Collection
    {
        $sesiHariIni = $ruangan->sesiPada();
        if ($sesiHariIni->isEmpty()) {
            return collect();
        }

        // SATU query (bukan satu per sesi di dalam loop, lihat docblock checkinSiswa()) — ambil
        // semua id_ujian yg mapelnya memang diujikan utk kelas siswa ini, lalu cocokkan di
        // memori pakai $sesi->jadwal yg sudah di-eager-load dari sesiPada().
        $idUjianKelasIni = UjianKelas::where('id_kelas', $siswa->id_kelas)->pluck('id_ujian');
        $sesiCocokMapel = $sesiHariIni->filter(
            fn (UjianSesi $s) => $s->jadwal->pluck('id_ujian')->intersect($idUjianKelasIni)->isNotEmpty()
        );

        if ($sesiCocokMapel->isNotEmpty()) {
            return $sesiCocokMapel->values();
        }

        // Tak ada sesi yg cocok kelasnya (data UjianKelas blm lengkap) — fallback aman
        // kalau ruangan cuma py 1 sesi hari itu, kalau >1 ambigu, jangan menebak (404).
        return $sesiHariIni->count() === 1 ? $sesiHariIni : collect();
    }
}
