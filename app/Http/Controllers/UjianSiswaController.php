<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RetriesOnDbBusy;
use App\Models\Siswa;
use App\Models\Ujian;
use App\Models\UjianAttempt;
use App\Models\UjianJawaban;
use App\Models\UjianKelas;
use App\Models\UjianSoal;
use App\Support\RichText;
use App\Services\UjianHeartbeat;
use App\Support\ExamKey;
use App\Support\SebUjian;
use Illuminate\Support\Str;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\DB;

/**
 * Sisi siswa: masuk pakai token per-kelas → kerjakan (satu soal per layar,
 * autosave) → kumpul. Randomisasi & deadline dibuat SEKALI di start(), dipersist
 * di ujian_attempts (lihat UjianAttempt::urutan_soal/urutan_opsi/batas_waktu_pada) —
 * tak pernah diacak ulang saat render/reload berikutnya.
 */
class UjianSiswaController extends Controller implements HasMiddleware
{
    use RetriesOnDbBusy;

    /** Tipe pelanggaran yg boleh dilaporkan klien (web + shell Android). Selain ini → 422. */
    public const TIPE_LAPORAN_KLIEN = [
        'keluar_fullscreen', 'ganti_tab', 'layar_berubah', 'blur_jendela',
        'keluar_aplikasi', 'layar_terbagi', 'aplikasi_melayang', 'pin_dilepas',
    ];

    /** Kumpul otomatis diterima bila sisa waktu menurut server ≤ ini (detik) — lihat submit(). */
    public const TOLERANSI_KUMPUL_OTOMATIS_DETIK = 30;

    /** Jam server (epoch ms) — halaman ujian memakainya utk mengoreksi jam perangkat siswa yg salah. */
    public static function waktuServerMs(): int
    {
        return (int) floor(microtime(true) * 1000);
    }

    public static function middleware(): array
    {
        return [
            new Middleware(function ($request, $next) {
                if (!auth()->check()) {
                    return redirect()->guest(route('login'));
                }
                abort_unless($request->user()?->access === 'siswa', 403, 'Halaman ini khusus siswa.');
                return $next($request);
            }),
        ];
    }

    private function siswaAtauGagal(Request $request): Siswa
    {
        $user = $request->user();
        abort_unless($user, 401);

        $memoKey = 'profil_siswa_' . $user->uuid;

        // 1. Cek Request attributes memoization (dalam siklus request yang sama)
        if ($siswa = $request->attributes->get($memoKey)) {
            return $siswa;
        }

        // 2. Cek Session memoization (antar request siswa)
        if ($request->hasSession() && $request->session()->has($memoKey)) {
            $siswa = $request->session()->get($memoKey);
            if ($siswa instanceof Siswa) {
                $request->attributes->set($memoKey, $siswa);
                return $siswa;
            }
        }

        // 3. Fallback query ke database jika belum ada di session/request — kolom minimal saja
        //    (Siswa::KOLOM_PROFIL_SESI), krn hasilnya ikut disimpan di session di bawah.
        $siswa = Siswa::profilUntukSesi($user->uuid);
        abort_unless($siswa, 404, 'Profil siswa tidak ditemukan.');

        if ($request->hasSession()) {
            $request->session()->put($memoKey, $siswa);
        }
        $request->attributes->set($memoKey, $siswa);

        return $siswa;
    }

    public function index(Request $request)
    {
        // Halaman "buka ujian" — rawan tembakan bersamaan saat banyak siswa masuk
        // serentak (mis. simulasi ujian serentak). retryOnDbBusy: coba lagi 3x diam2
        // kalau kena penolakan koneksi sesaat, bukan langsung gagal ke siswa.
        return $this->retryOnDbBusy(function () use ($request) {
            $siswa = $this->siswaAtauGagal($request);

            $ujianKelasList = UjianKelas::with(['ujian.pelajaran', 'ujian.paket'])
                ->where('id_kelas', $siswa->id_kelas)
                ->whereHas('ujian', fn ($q) => $q->whereIn('status', ['published', 'closed']))
                ->get();

            // Attempt yg 'dibatalkan' (soft-cancel, Fase 5: reset oleh guru/admin) TIDAK
            // boleh dianggap "sedang dikerjakan" di sini — siswa harus bisa mulai baru.
            // orderBy('created_at') ASC (bukan latest()) supaya keyBy() menyimpan baris
            // TERBARU per id_ujian_kelas (Collection::keyBy menimpa dgn item yg diproses
            // belakangan, jadi item terlama harus diproses duluan).
            // Pangkas kolom HANYA ke status & identitas, jangan bawa urutan_soal & urutan_opsi yg berat.
            $attempts = UjianAttempt::whereIn('id_ujian_kelas', $ujianKelasList->pluck('uuid'))
                ->where('id_siswa', $request->user()->uuid)
                ->where('status', '!=', UjianAttempt::STATUS_DIBATALKAN)
                ->select(['uuid', 'id_ujian_kelas', 'id_siswa', 'status', 'dikunci'])
                ->orderBy('created_at')
                ->get()->keyBy('id_ujian_kelas');

            $susulanIds = \App\Models\UjianSusulan::whereIn('id_ujian', $ujianKelasList->pluck('id_ujian'))
                ->where('id_siswa', $siswa->uuid)
                ->whereDate('tanggal', now()->toDateString())
                ->pluck('id_ujian')
                ->toArray();

            // OPTIMASI N+1: Ambil semua paket yg butuh scan QR dalam 1 batch query gabungan
            $paketIdsWajibQr = $ujianKelasList->pluck('ujian.paket')
                ->filter(fn ($p) => $p && $p->wajib_scan_qr)
                ->pluck('uuid')
                ->unique();

            $paketSudahHadir = collect();
            if ($paketIdsWajibQr->isNotEmpty()) {
                $paketSudahHadir = \App\Models\UjianDaftarHadir::where('ujian_daftar_hadir.id_siswa', $siswa->uuid)
                    ->where('ujian_daftar_hadir.status', 'hadir')
                    ->whereDate('ujian_daftar_hadir.tanggal', now()->toDateString())
                    ->join('ujian_ruangan', 'ujian_daftar_hadir.id_ruangan', '=', 'ujian_ruangan.uuid')
                    ->whereIn('ujian_ruangan.id_ujian_paket', $paketIdsWajibQr)
                    ->pluck('ujian_ruangan.id_ujian_paket')
                    ->flip();
            }

            // Jadwal per ujian (SATU query) — dasar aturan "hanya ujian HARI INI" di bawah.
            $jadwalPerUjian = \App\Models\UjianJadwal::whereIn('id_ujian', $ujianKelasList->pluck('id_ujian')->unique())
                ->get(['id_ujian', 'tanggal'])->groupBy('id_ujian');

            /*
             * Permintaan FL 01-12-2026: siswa hanya melihat ujian HARI INI — dulu ujian hari-hari
             * sebelumnya ikut tampil (aturan lama cuma menyembunyikan yg BELUM dibuka). Urutan:
             *  1. Susulan yg tanggalnya hari ini → tampil (melewati aturan tanggal & scan QR).
             *  2. Masih SEDANG dikerjakan (mis. dibuka kembali guru) → tetap tampil agar bisa dilanjutkan.
             *  3. Ujian berjadwal → tampil HANYA di tanggal jadwalnya.
             *     Ujian tanpa jadwal (mis. harian) → tampil selama hari ini masuk jendela buka–tutupnya.
             *  4. Paket wajib scan QR → baru tampil setelah siswa scan QR ruangan hari ini.
             */
            $ujianKelasList = $ujianKelasList->filter(function ($uk) use ($susulanIds, $paketSudahHadir, $attempts, $jadwalPerUjian) {
                $ujian = $uk->ujian;
                if (! $ujian) {
                    return false;
                }

                if (in_array($ujian->uuid, $susulanIds)) {
                    return true; // Susulan meng-override syarat jadwal & QR
                }

                $attempt = $attempts->get($uk->uuid);
                $sedangDikerjakan = $attempt && $attempt->status === UjianAttempt::STATUS_IN_PROGRESS;
                if (! $sedangDikerjakan && ! $this->ujianTampilHariIni($uk, $jadwalPerUjian->get($uk->id_ujian))) {
                    return false;
                }

                $paket = $ujian->id_ujian_paket ? $ujian->paket : null;
                if ($paket && $paket->wajib_scan_qr && ! $paketSudahHadir->has($paket->uuid)) {
                    return false;
                }

                return true;
            });

            $groupedUjianKelas = $ujianKelasList->groupBy(function ($uk) use ($susulanIds) {
                if (in_array($uk->id_ujian, $susulanIds)) {
                    return 'Ujian Susulan';
                }
                if ($uk->ujian->id_ujian_paket && $uk->ujian->paket) {
                    return 'Paket: ' . $uk->ujian->paket->nama;
                }
                return 'Tidak Dalam Paket';
            });

            return view('ujian.siswa.index', compact('groupedUjianKelas', 'attempts', 'susulanIds'));
        });
    }

    /**
     * Ujian ini tampil di daftar siswa HARI INI? Berjadwal → hanya di tanggal jadwalnya (besok
     * muncul ujian besok). Tanpa jadwal → selama hari ini masuk jendela dibuka_mulai–dibuka_sampai
     * (null = tak dibatasi). Susulan & ujian yg sedang dikerjakan ditangani pemanggil (index()).
     */
    private function ujianTampilHariIni(UjianKelas $uk, ?\Illuminate\Support\Collection $jadwal): bool
    {
        $hariIni = now()->toDateString();

        if ($jadwal && $jadwal->isNotEmpty()) {
            return $jadwal->contains(fn ($j) => $j->tanggal?->toDateString() === $hariIni);
        }

        if ($uk->dibuka_mulai && $uk->dibuka_mulai->toDateString() > $hariIni) {
            return false;
        }
        if ($uk->dibuka_sampai && $uk->dibuka_sampai->toDateString() < $hariIni) {
            return false;
        }

        return true;
    }

    public function gate(Request $request, Ujian $ujian)
    {
        // Halaman gate ini yg pertama dibuka siswa sebelum masukkan token/scan QR —
        // rawan tembakan bersamaan spt index(). {ujian} sendiri sudah diresolve via
        // route-model-binding SEBELUM method ini jalan (di luar jangkauan retry di
        // sini) — kalau itu yg gagal, ditangani penangan global (bootstrap/app.php).
        return $this->retryOnDbBusy(function () use ($request, $ujian) {
            $siswa = $this->siswaAtauGagal($request);
            // SENGAJA tak ada lagi "self-healing" (buang cache + query ulang) di sini: dulu
            // SETIAP siswa yg membuka/refresh halaman ini sebelum jam mulai ikut menghapus
            // cache jadwal milik semua siswa — tepat di menit2 menunggu paling ramai. Cache
            // jadwal kini dibuang oleh jalur tulisnya sendiri + TTL pendek (Ujian::getCachedKelas),
            // dan halaman ini menghitung mundur sendiri di browser (tak perlu di-refresh).
            $ujianKelas = $ujian->getCachedKelas()->firstWhere('id_kelas', $siswa->id_kelas);

            abort_unless($ujianKelas, 404, 'Ujian ini tidak ditetapkan untuk kelas Anda.');
            abort_unless($ujian->isPublished() || $ujian->isClosed(), 404);

            $ujian->loadMissing(['pelajaran', 'paket']);
            $ujianKelas->setRelation('ujian', $ujian);

            $attempt = UjianAttempt::where('id_ujian_kelas', $ujianKelas->uuid)
                ->where('id_siswa', $request->user()->uuid)
                ->where('status', '!=', UjianAttempt::STATUS_DIBATALKAN)
                ->select(['uuid', 'id_ujian_kelas', 'id_siswa', 'status', 'dikunci', 'wajib_token_ulang'])
                ->latest()->first();

            if ($attempt && $attempt->status !== UjianAttempt::STATUS_IN_PROGRESS) {
                if ($request->wantsJson()) { return response()->json(['redirect' => route('ujian.siswa.hasil', [$ujian, $attempt])]); } return redirect()->route('ujian.siswa.hasil', [$ujian, $attempt]);
            }
            if ($attempt && $attempt->isLocked()) {
                return view('ujian.siswa.terkunci', compact('ujian', 'attempt'));
            }
            // Attempt yg baru dibuka kembali (UjianController::bukaAksesSelesai()) SENGAJA
            // TIDAK langsung diarahkan ke kerjakan() walau statusnya sudah in_progress — demi
            // keamanan, siswa tetap harus masukkan token yg benar lagi (lewat form gate ini,
            // diproses start() yg akan MELANJUTKAN attempt yg sama, bukan bikin baru).
            if ($attempt && $attempt->wajib_token_ulang) {
                return $this->butuhScanQr($ujian, $siswa)
                    ? $this->viewWajibScan($ujian, $siswa)
                    : view('ujian.siswa.gate', compact('ujian', 'ujianKelas'));
            }
            if ($attempt) {
                return redirect()->route('ujian.siswa.kerjakan', [$ujian, $attempt]);
            }

            if ($this->butuhScanQr($ujian, $siswa)) {
                return $this->viewWajibScan($ujian, $siswa);
            }

            return view('ujian.siswa.gate', compact('ujian', 'ujianKelas'));
        });
    }

    private function butuhScanQr(Ujian $ujian, Siswa $siswa): bool
    {
        if ($ujian->wajibScanQr()) {
            $isSusulanHariIni = \App\Models\UjianSusulan::where('id_ujian', $ujian->uuid)
                ->where('id_siswa', $siswa->uuid)
                ->whereDate('tanggal', now()->toDateString())
                ->exists();

            if ($isSusulanHariIni) {
                return false;
            }

            return !$ujian->paket->sudahDicekSiswa($siswa);
        }

        return false;
    }

    private function viewWajibScan(Ujian $ujian, Siswa $siswa)
    {
        $peserta = \App\Models\UjianRuanganPeserta::where('id_siswa', $siswa->uuid)
            ->whereHas('ruangan', fn ($q) => $q->where('id_ujian_paket', $ujian->id_ujian_paket))
            ->with('ruangan')
            ->first();

        return view('ujian.siswa.wajibScan', ['ujian' => $ujian, 'ruangan' => $peserta?->ruangan]);
    }

    public function start(Request $request, Ujian $ujian)
    {
        // Titik paling rawan tembakan bersamaan — semua siswa satu kelas submit token
        // hampir bersamaan pas ujian dibuka. Aman diulang utuh: gagal konek terjadi
        // SEBELUM query manapun terkirim, jadi tak pernah ada tulis-separuh yg keulang.
        return $this->retryOnDbBusy(function () use ($request, $ujian) {
            $siswa = $this->siswaAtauGagal($request);
            $ujianKelas = $ujian->getCachedKelas()->firstWhere('id_kelas', $siswa->id_kelas);
            abort_unless($ujianKelas, 404);
            $ujian->loadMissing('paket');
            $ujianKelas->setRelation('ujian', $ujian);

            // Cek DB HANYA saat versi cache menolak (jadwal mungkin baru diubah) — dan cache
            // bersama cuma dibuang kalau memang terbukti basi (lihat Ujian::kelasSegarUntuk).
            $sudahDicekSegar = false;
            if ($request->user()->cannot('take', $ujianKelas)) {
                $sudahDicekSegar = true;
                $freshUk = $ujian->kelasSegarUntuk($siswa->id_kelas, $ujianKelas);
                if ($freshUk) {
                    $freshUk->setRelation('ujian', $ujian);
                    $ujianKelas = $freshUk;
                }
            }

            if ($request->user()->cannot('take', $ujianKelas)) {
                $pesan = 'Ujian belum dibuka untuk kelas Anda atau waktu pelaksanaan belum tiba.';

                if ($ujianKelas->status === 'closed' || !$ujian->isPublished()) {
                    $pesan = 'Ujian ini sedang ditutup atau belum diterbitkan oleh guru/panitia.';
                } elseif ($ujianKelas->dibuka_mulai && now()->lt($ujianKelas->dibuka_mulai)) {
                    $pesan = 'Ujian belum dimulai. Jadwal mulai: ' . $ujianKelas->dibuka_mulai->translatedFormat('d M Y, H:i');
                } elseif ($ujianKelas->dibuka_sampai && now()->gt($ujianKelas->dibuka_sampai)) {
                    $pesan = 'Waktu pelaksanaan ujian ini sudah berakhir pada ' . $ujianKelas->dibuka_sampai->translatedFormat('d M Y, H:i') . '. Hubungi guru/pengawas jika membutuhkan ujian susulan atau perpanjangan jadwal.';
                } elseif ($ujian->wajibScanQr() && !$ujian->paket?->sudahDicekSiswa($siswa)) {
                    $pesan = 'Anda wajib scan QR kehadiran ruangan ujian terlebih dahulu sebelum memasukkan token.';
                } elseif ($siswa->id_kelas !== $ujianKelas->id_kelas) {
                    $pesan = 'Ujian ini tidak dibuka untuk kelas Anda.';
                } elseif ($request->user()->access !== 'siswa') {
                    $pesan = 'Hanya akun siswa yang dapat mengerjakan ujian ini.';
                }

                abort(403, $pesan);
            }

            // Temuan uji shell 05-12-2026: ujian yg HANYA boleh dikerjakan di aplikasi ujian Android
            // tak boleh dimulai dari browser biasa — dulu attempt dibuat & timer berjalan padahal
            // soal tak bisa dibuka di sana. Penanda UA shell bisa dipalsukan, tapi itu hanya
            // memulai timer milik siswa sendiri; isi soal tetap dijaga Exam Key (klienSah).
            // T11-1/T11-2 (uji iOS 05-12-2026): hal yg sama utk SEB/klien terkunci, dan utk browser
            // iPhone (tanpa Fullscreen API → gerbang layar penuh tak pernah lolos). Hanya baca header,
            // tanpa query tambahan.
            if ($tolak = $this->tolakKlienSebelumMulai($request, $ujian)) {
                [$pesan, $penanda] = $tolak;
                if ($request->expectsJson()) {
                    return response()->json(['message' => $pesan, $penanda => true, 'errors' => ['token' => [$pesan]]], 403);
                }

                return back()->withErrors(['token' => $pesan]);
            }

            $data = $request->validate(['token' => 'required|string']);
            $inputToken = trim($data['token']);

            // Token per mata pelajaran (per ujian, per tingkat) — UjianKelas::token_masuk, 6 angka.
            // Keputusan FL 13-12-2026: token ruangan per sesi (TokenRuangan) DICABUT, semua siswa
            // (peserta ruangan maupun bukan) memakai token mapel ini.
            $tokenCocok = hash_equals((string) $ujianKelas->token_masuk, $inputToken);

            // Token salah menurut cache BISA berarti panitia baru saja "Generate ulang token"
            // (cache masih pegang token lama) — cocokkan sekali lagi ke DB sebelum menolak.
            if (! $tokenCocok && ! $sudahDicekSegar) {
                $freshUk = $ujian->kelasSegarUntuk($siswa->id_kelas, $ujianKelas);
                if ($freshUk && hash_equals((string) $freshUk->token_masuk, $inputToken)) {
                    $freshUk->setRelation('ujian', $ujian);
                    abort_if($request->user()->cannot('take', $freshUk), 403, 'Ujian belum dibuka untuk kelas Anda atau waktu pelaksanaan belum tiba.');
                    $ujianKelas = $freshUk;
                    $tokenCocok = true;
                }
            }

            if (! $tokenCocok) {
                if ($request->wantsJson()) {
                    return response()->json([
                        'ok' => false,
                        'message' => 'Token salah. Minta token yang benar ke guru/panitia ujian.',
                        'errors' => ['token' => ['Token salah. Minta token yang benar ke guru/panitia ujian.']]
                    ], 422);
                }
                return back()->withErrors(['token' => 'Token salah. Minta token yang benar ke guru/panitia ujian.']);
            }

            // Kunci singkat per (kelas-ujian, siswa): "cek sudah punya attempt?" + "buat attempt baru"
            // harus satu kesatuan. Tanpa ini, 2 request token dari siswa yg sama yg diproses
            // BERSAMAAN (mis. browser mencoba ulang setelah 408 padahal request pertama masih
            // jalan) bisa sama-sama lolos cek & membuat 2 attempt — jawaban jadi terbelah. Siswa
            // berbeda tak pernah saling menunggu (kunci per siswa). Tabel attempt tak bisa diberi
            // unique index krn attempt 'dibatalkan' boleh lebih dari satu.
            $kunci = \Illuminate\Support\Facades\Cache::lock('ujian_mulai_' . $ujianKelas->uuid . '_' . $request->user()->uuid, 15);
            try {
                return $kunci->block(8, function () use ($request, $ujian, $ujianKelas) {
            $existing = UjianAttempt::where('id_ujian_kelas', $ujianKelas->uuid)
                ->where('id_siswa', $request->user()->uuid)
                ->where('status', '!=', UjianAttempt::STATUS_DIBATALKAN)
                ->select(['uuid', 'id_ujian_kelas', 'id_siswa', 'status', 'wajib_token_ulang'])
                ->latest()->first();
            if ($existing) {
                // Token sudah tervalidasi (hash_equals di atas) — kalau attempt ini sedang
                // menunggu token-ulang (baru dibuka kembali guru), lepas syaratnya sekarang,
                // TANPA membuat attempt baru/mengacak ulang urutan/menyentuh jawaban.
                if ($existing->wajib_token_ulang) {
                    $existing->update(['wajib_token_ulang' => false]);
                }
                $redirectUrl = route('ujian.siswa.kerjakan', [$ujian, $existing]);
                if ($request->wantsJson()) {
                    return response()->json(['ok' => true, 'redirect' => $redirectUrl]);
                }
                return redirect()->route('ujian.siswa.kerjakan', [$ujian, $existing]);
            }

            $soal = $ujian->getCachedSoalDanOpsi();

            $urutanSoal = $ujian->acak_soal ? $soal->pluck('uuid')->shuffle()->values()->all() : $soal->pluck('uuid')->all();

            $urutanOpsi = [];
            foreach ($soal as $s) {
                if ($s->tipe === 'match') {
                    $pairs = collect($s->meta['pairs'] ?? [])->map(fn ($p) => [
                        'left'  => $p['left'] ?? $p['kiri'] ?? '',
                        'right' => $p['right'] ?? $p['kanan'] ?? '',
                    ])->filter(fn ($p) => $p['left'] !== '' || $p['right'] !== '')->values();
                    $jumlahPasangan = $pairs->count();
                    $idx = $jumlahPasangan > 0 ? range(0, $jumlahPasangan - 1) : [];
                    $urutanOpsi[$s->uuid] = ($ujian->acak_opsi && !empty($idx)) ? collect($idx)->shuffle()->values()->all() : $idx;
                } elseif ($s->butuhOpsi()) {
                    $ids = $s->opsi->pluck('uuid');
                    $urutanOpsi[$s->uuid] = $ujian->acak_opsi ? $ids->shuffle()->values()->all() : $ids->all();
                }
            }

            // Simpan attempt langsung tanpa lock transaction agar tidak terjadi deadlock saat 1000 siswa submit bersamaan
            $attempt = UjianAttempt::create([
                'id_ujian_kelas'    => $ujianKelas->uuid,
                'id_siswa'          => $request->user()->uuid,
                'urutan_soal'       => $urutanSoal,
                'urutan_opsi'       => $urutanOpsi,
                'mulai_pada'        => now(),
                'batas_waktu_pada'  => now()->addMinutes($ujian->durasi_menit),
                'status'            => UjianAttempt::STATUS_IN_PROGRESS,
            ]);

            $redirectUrl = route('ujian.siswa.kerjakan', [$ujian, $attempt]);
            if ($request->wantsJson()) {
                return response()->json(['ok' => true, 'redirect' => $redirectUrl]);
            }

            return redirect()->route('ujian.siswa.kerjakan', [$ujian, $attempt]);
                });
            } catch (\Illuminate\Contracts\Cache\LockTimeoutException) {
                // Request token sebelumnya dari siswa yg sama masih diproses — minta browser
                // mencoba lagi sebentar lagi (gate.blade.php menghormati Retry-After).
                $pesan = 'Permintaan sebelumnya masih diproses. Tunggu beberapa detik lalu coba lagi.';
                return $request->wantsJson()
                    ? response()->json(['ok' => false, 'message' => $pesan], 503, ['Retry-After' => '3'])
                    : back()->withErrors(['token' => $pesan]);
            }
        });
    }

    public function kerjakan(Request $request, Ujian $ujian, UjianAttempt $attempt)
    {
        // Halaman utama mengerjakan ujian — dibuka semua siswa hampir bersamaan begitu
        // token/scan berhasil, jadi ikut rawan tembakan bersamaan.
        return $this->retryOnDbBusy(function () use ($request, $ujian, $attempt) {
            $this->pastikanMilikSiswa($request, $attempt);
            $this->pastikanAttemptMilikUjian($attempt, $ujian);

            if ($attempt->isLocked()) {
                return self::tanpaCacheBrowser(response()->view('ujian.siswa.terkunci', compact('ujian', 'attempt')));
            }
            if ($attempt->status !== UjianAttempt::STATUS_IN_PROGRESS) {
                if ($request->wantsJson()) { return response()->json(['redirect' => route('ujian.siswa.hasil', [$ujian, $attempt])]); } return redirect()->route('ujian.siswa.hasil', [$ujian, $attempt]);
            }
            if ($attempt->isExpired()) {
                // JANGAN redirect ke gate() di sini — gate() akan redirect balik ke sini lagi
                // selama attempt masih 'in_progress' & belum lewat sweep cron ujian:auto-submit,
                // jadi finalisasi langsung di tempat supaya tidak loop tak berujung.
                app(\App\Services\UjianGrader::class)->autoSubmitKarenaWaktuHabis($attempt);
                if ($request->wantsJson()) { return response()->json(['redirect' => route('ujian.siswa.hasil', [$ujian, $attempt])]); } return redirect()->route('ujian.siswa.hasil', [$ujian, $attempt]);
            }

            // Kebijakan klien (fase 3-4): ujian yg mewajibkan aplikasi ujian TIDAK mengirim isi soal
            // sebelum handshake shell menghasilkan Exam Key sah (cookie sims_ek).
            // Render = saat perangkat ini DIDAFTARKAN sbg perangkat aktif → pengikatan perangkat
            // belum dicek di sini (perangkat baru sah mengambil alih; bentrok dicatat perangkat_ganda).
            $klien = $this->klienSah($request, $ujian, $attempt, false);
            if ($ujian->wajibShell() && ! $klien) {
                return self::noStore(view('ujian.siswa.kerjakan-klien', [
                    'ujian' => $ujian, 'attempt' => $attempt,
                    'urlShell' => route('ujian.siswa.shell', [$ujian, $attempt]),
                    'urlSeb' => route('ujian.siswa.seb', [$ujian, $attempt]),
                    'kebijakan' => $ujian->kebijakanKlien(),
                    'kunciKiosk' => $ujian->kebijakanKlien() === Ujian::KLIEN_KIOSK_ANDROID,
                ]));
            }

            // OPTIMASI: Muat HANYA kolom jawaban aktif siswa, hemat transfer memori dari DB
            $jawabanTersimpan = UjianJawaban::where('id_attempt', $attempt->uuid)
                ->select(['id_soal', 'id_opsi_dipilih', 'opsi_dipilih_multi', 'jawaban_pasangan', 'jawaban_esai', 'dijawab_pada'])
                ->get()
                ->keyBy('id_soal');

            // Isi soal (teks_soal/opsi/pasangan) diambil dari cache yg SUDAH disanitasi
            // RichText::clean() sekali per ujian (Ujian::getCachedSoalTampil) — konten ini
            // dirender client-side lewat x-html, jadi sanitasi tetap WAJIB terjadi sebelum titik
            // ini; bedanya kini tak diulang per siswa. is_benar memang tak pernah ada di cache itu.
            // Di sini cuma urutan acak per siswa (urutan_soal/urutan_opsi) yg diterapkan.
            // Temuan uji 01: mode SATU ARAH hanya mengirim soal AKTIF (urutan_soal[posisi_soal]) —
            // soal yg sudah dilewati tak pernah dikirim lagi ke klien & ditolak saat dijawab.
            $isiSoal = $ujian->getCachedSoalTampil();
            $satuArah = $ujian->navigasiSatuArah();
            $idSoalDikirim = $satuArah ? array_filter([self::soalAktif($attempt)]) : ($attempt->urutan_soal ?? []);
            $soalTampil = collect($idSoalDikirim)
                ->map(fn ($id) => $isiSoal[$id] ?? null)
                ->filter()
                ->values()
                ->map(fn (array $s) => $this->bentukSoalTampil($s, $attempt, $ujian));

            // Anti-curang #4: perangkat yg membuka halaman ini jadi perangkat AKTIF attempt.
            // Cookie per-browser (sama utk semua tab di browser yg sama) membedakan "tab baru di
            // browser yg sama" dari "perangkat lain" (HP vs laptop).
            $idBrowser = $request->cookie('sims_pid') ?: Str::random(40);
            $perangkat = UjianHeartbeat::daftarkanPerangkat($attempt, $idBrowser, $klien['perangkat'] ?? null);
            if ($perangkat['bentrok']) {
                \App\Models\UjianPelanggaran::create([
                    'id_attempt' => $attempt->uuid, 'id_siswa' => $attempt->id_siswa,
                    'tipe' => 'perangkat_ganda', 'detail' => 'Dibuka di perangkat lain saat perangkat sebelumnya masih aktif',
                ]);
            }

            return self::noStore(view('ujian.siswa.kerjakan', [
                'ujian' => $ujian, 'attempt' => $attempt, 'soalTampil' => $soalTampil, 'jawabanTersimpan' => $jawabanTersimpan,
                'perangkatToken' => $perangkat['token'],
                'versiJawaban' => UjianHeartbeat::versi($attempt->uuid),
                'klienTerkunci' => (bool) $klien,
                'satuArah' => $satuArah,
                'nomorSoal' => $satuArah ? min((int) $attempt->posisi_soal, max(count($attempt->urutan_soal ?? []) - 1, 0)) + 1 : 1,
                'totalSoal' => count($attempt->urutan_soal ?? []),
            ]))->withCookie(cookie('sims_pid', $idBrowser, 525600, '/', null, $request->secure(), true, false, 'lax'));
        });
    }

    /**
     * Heartbeat (tiap 10–15 dtk, lihat kerjakan.blade.php). SENGAJA tanpa route-model-binding
     * untuk attempt (string saja) & membaca cache (UjianHeartbeat) — 0 query DB di jalur normal.
     * Mengembalikan kunci realtime (#2/#8), penanda versi jawaban (#14) dan status perangkat aktif (#4).
     */
    public function status(Request $request, string $ujian, string $attempt)
    {
        // ID acak/probe tak boleh memicu query DB (fallback cache-miss di UjianHeartbeat::status).
        abort_unless(Str::isUuid($attempt), 404);
        // Satu baca cache utk status+perangkat+versi+terlihat (dulu 3 baca + 1 tulis per poll).
        $hb = UjianHeartbeat::bacaHeartbeat($attempt);
        $info = $hb['status'] ?? null;
        abort_unless($info && $info['siswa'] === $request->user()->uuid, 403);

        // Perangkat lama (bukan perangkat aktif) diberi tahu; tak mencatat kehadirannya.
        if (! UjianHeartbeat::tokenCocok($hb['perangkat'], self::tokenPerangkat($request))) {
            return response()->json(['perangkat_aktif' => false, 'status' => $info['status'], 'dikunci' => true]);
        }
        UjianHeartbeat::tandaiTerlihatBilaPerlu($attempt, $hb['terlihat']);

        // Layar tanpa Fullscreen API (iPhone Safari): dicatat SEKALI per attempt sbg pelanggaran info.
        if ($request->boolean('tf') && UjianHeartbeat::tandaiSekali($attempt, 'tanpa_fs')) {
            \App\Models\UjianPelanggaran::create([
                'id_attempt' => $attempt, 'id_siswa' => $info['siswa'],
                'tipe' => 'tanpa_layar_penuh', 'detail' => 'Perangkat tidak mendukung layar penuh',
            ]);
        }

        // Waktu habis tapi belum dikumpulkan: finalisasi lewat jalur resmi, lalu baca ulang.
        $sudahLewat = $info['batas'] && now()->gte(\Carbon\Carbon::parse($info['batas']));
        if ($info['status'] === UjianAttempt::STATUS_IN_PROGRESS && ! $info['dikunci'] && $sudahLewat) {
            app(\App\Services\UjianGrader::class)->autoSubmitKarenaWaktuHabis(UjianAttempt::find($attempt));
            $info = UjianHeartbeat::status($attempt) ?? $info;
        }

        return response()->json([
            'perangkat_aktif'   => true,
            'status'            => $info['status'],
            'dikunci'           => (bool) $info['dikunci'],
            'batas_waktu_pada'  => $info['batas'],
            'sudah_lewat'       => $sudahLewat,
            'versi'             => $hb['versi'],
        ]);
    }

    /** Token perangkat: header (fetch) atau field body (sendBeacon tak bisa set header). */
    public static function tokenPerangkat(Request $request): ?string
    {
        $token = $request->header('X-Perangkat-Token') ?? $request->input('perangkat_token');

        return is_string($token) ? $token : null;
    }

    /** Perangkat pengirim harus perangkat AKTIF attempt ini (anti-curang #4). */
    private function pastikanPerangkatAktif(Request $request, UjianAttempt $attempt): void
    {
        if (! UjianHeartbeat::perangkatAktif($attempt->uuid, self::tokenPerangkat($request))) {
            throw new \Illuminate\Http\Exceptions\HttpResponseException(response()->json([
                'ok' => false, 'perangkat_lain' => true,
                'message' => 'Ujian sedang dibuka di perangkat lain. Perangkat ini tidak dapat lagi mengisi jawaban.',
            ], 409));
        }
    }

    public function simpanJawaban(Request $request, Ujian $ujian, UjianAttempt $attempt)
    {
        return $this->retryOnDbBusy(function () use ($request, $ujian, $attempt) {
            $this->pastikanMilikSiswa($request, $attempt);
            $this->pastikanAttemptMilikUjian($attempt, $ujian);
            $this->pastikanPerangkatAktif($request, $attempt);
            abort_if($attempt->isLocked(), 403, 'Ujian terkunci — hubungi guru/panitia untuk membuka kembali.');
            if ($attempt->status !== UjianAttempt::STATUS_IN_PROGRESS) {
                return self::tolakSudahDikumpulkan($ujian, $attempt);
            }
            abort_if($attempt->isExpired(), 422, 'Waktu ujian sudah habis.');
            $this->pastikanKlienSah($request, $ujian, $attempt);

            $data = $request->validate([
                'id_soal'            => 'required|uuid',
                'id_opsi_dipilih'    => 'nullable|uuid',
                'opsi_dipilih_multi' => 'nullable|array',
                'opsi_dipilih_multi.*' => 'uuid',
                'jawaban_pasangan'   => 'nullable|array',
                'jawaban_esai'       => 'nullable|string|max:10000',
            ]);

            // Cukup peta kecil uuid=>tipe (bukan membongkar seluruh cache soal+opsi).
            $tipe = $ujian->getCachedTipeSoal()[$data['id_soal']] ?? null;
            abort_unless($tipe, 404, 'Soal tidak ditemukan.');

            DB::transaction(function () use ($ujian, $attempt, $data, $tipe) {
                $baris = $this->attemptDiBawahKunci($attempt, $ujian);
                $this->tolakSoalTerkunci($ujian, $baris, [$data['id_soal']]);
                $this->simpanSatuJawaban($attempt->uuid, $data['id_soal'], $tipe, $data);
            });
            UjianHeartbeat::naikkanVersi($attempt->uuid);

            return response()->json(['ok' => true, 'versi' => UjianHeartbeat::versi($attempt->uuid)]);
        });
    }

    /** Simpan/timpa satu jawaban (dipakai simpanJawaban & lanjut). */
    private function simpanSatuJawaban(string $idAttempt, string $idSoal, string $tipe, array $data): void
    {
        UjianJawaban::updateOrCreate(
            ['id_attempt' => $idAttempt, 'id_soal' => $idSoal],
            [
                'id_opsi_dipilih'    => in_array($tipe, ['mcq', 'true_false'], true) ? ($data['id_opsi_dipilih'] ?? null) : null,
                'opsi_dipilih_multi' => $tipe === 'mcq_complex' ? ($data['opsi_dipilih_multi'] ?? []) : null,
                'jawaban_pasangan'   => $tipe === 'match' ? ($data['jawaban_pasangan'] ?? []) : null,
                'jawaban_esai'       => $tipe === 'essay' ? ($data['jawaban_esai'] ?? null) : null,
                'dijawab_pada'       => now(),
            ]
        );
    }

    /**
     * Mode SATU ARAH (temuan uji 01): simpan jawaban soal aktif (opsional) lalu maju ke soal
     * berikutnya — atomik di bawah row lock. Idempoten: `dari` < posisi_soal (permintaan
     * diulang setelah timeout) tak memajukan lagi & tak menimpa jawaban soal yg sudah terkunci;
     * respons selalu berisi soal AKTIF terkini.
     */
    public function lanjut(Request $request, Ujian $ujian, UjianAttempt $attempt)
    {
        return $this->retryOnDbBusy(function () use ($request, $ujian, $attempt) {
            $this->pastikanMilikSiswa($request, $attempt);
            $this->pastikanAttemptMilikUjian($attempt, $ujian);
            $this->pastikanPerangkatAktif($request, $attempt);
            abort_unless($ujian->navigasiSatuArah(), 422, 'Ujian ini tidak memakai navigasi satu arah.');
            $this->pastikanKlienSah($request, $ujian, $attempt);

            $data = $request->validate([
                'dari'                         => 'required|integer|min:0',
                'jawaban'                      => 'nullable|array',
                'jawaban.id_soal'              => 'required_with:jawaban|uuid',
                'jawaban.id_opsi_dipilih'      => 'nullable|uuid',
                'jawaban.opsi_dipilih_multi'   => 'nullable|array',
                'jawaban.opsi_dipilih_multi.*' => 'uuid',
                'jawaban.jawaban_pasangan'     => 'nullable|array',
                'jawaban.jawaban_esai'         => 'nullable|string|max:10000',
            ]);

            $baris = DB::transaction(function () use ($ujian, $attempt, $data) {
                $baris = $this->attemptDiBawahKunci($attempt, $ujian);
                $posisi = (int) $baris->posisi_soal;
                $total = count($baris->urutan_soal ?? []);

                if ((int) $data['dari'] === $posisi) {
                    if (! empty($data['jawaban'])) {
                        $this->tolakSoalTerkunci($ujian, $baris, [$data['jawaban']['id_soal']]);
                        $tipe = $ujian->getCachedTipeSoal()[$data['jawaban']['id_soal']] ?? null;
                        abort_unless($tipe, 404, 'Soal tidak ditemukan.');
                        $this->simpanSatuJawaban($baris->uuid, $data['jawaban']['id_soal'], $tipe, $data['jawaban']);
                    }
                    if ($posisi < $total - 1) {
                        $baris->update(['posisi_soal' => $posisi + 1]);
                    }
                }

                return $baris;
            });
            UjianHeartbeat::naikkanVersi($attempt->uuid);

            $idAktif = self::soalAktif($baris);
            $isi = $ujian->getCachedSoalTampil()[$idAktif] ?? null;
            abort_unless($isi, 404, 'Soal tidak ditemukan.');

            return response()->json([
                'ok'      => true,
                'nomor'   => min((int) $baris->posisi_soal, max(count($baris->urutan_soal) - 1, 0)) + 1,
                'total'   => count($baris->urutan_soal),
                'soal'    => $this->bentukSoalTampil($isi, $baris, $ujian),
                'jawaban' => $this->jawabanServerUntuk($baris->uuid, [$idAktif])[0] ?? null,
                'versi'   => UjianHeartbeat::versi($attempt->uuid),
            ]);
        });
    }

    /**
     * Endpoint Sinkron Batch (Rencana 3):
     * Menyimpan sekumpulan jawaban sekaligus dalam 1 single database query (bulk upsert),
     * memotong puluhan ribu request HTTP individual menjadi beberapa request batch ringan.
     */
    public function sinkronBatch(Request $request, Ujian $ujian, UjianAttempt $attempt)
    {
        return $this->retryOnDbBusy(function () use ($request, $ujian, $attempt) {
            $this->pastikanMilikSiswa($request, $attempt);
            $this->pastikanAttemptMilikUjian($attempt, $ujian);
            $this->pastikanPerangkatAktif($request, $attempt);
            abort_if($attempt->isLocked(), 403, 'Ujian terkunci — hubungi guru/panitia untuk membuka kembali.');
            if ($attempt->status !== UjianAttempt::STATUS_IN_PROGRESS) {
                return self::tolakSudahDikumpulkan($ujian, $attempt);
            }
            abort_if($attempt->isExpired(), 422, 'Waktu ujian sudah habis.');
            $this->pastikanKlienSah($request, $ujian, $attempt);

            $validated = $request->validate([
                'jawaban'                        => 'required|array|max:200',
                'jawaban.*.id_soal'              => 'required|uuid',
                // numeric, bukan integer: browser mengirim ms pecahan (Date.now() + koreksi jam); dibulatkan di bawah.
                'jawaban.*.dijawab_ms'           => 'nullable|numeric|min:0',
                'jawaban.*.id_opsi_dipilih'      => 'nullable|uuid',
                'jawaban.*.opsi_dipilih_multi'   => 'nullable|array',
                'jawaban.*.opsi_dipilih_multi.*' => 'uuid',
                'jawaban.*.jawaban_pasangan'     => 'nullable|array',
                'jawaban.*.jawaban_esai'         => 'nullable|string|max:10000',
            ]);

            $daftarJawaban = $validated['jawaban'];
            if (empty($daftarJawaban)) {
                return response()->json(['ok' => true, 'count' => 0]);
            }

            // Temuan uji 03: tulis di bawah row lock attempt + cek ulang kunci/status di sana.
            [$rows, $idDitolak] = DB::transaction(function () use ($ujian, $attempt, $daftarJawaban) {
                $baris = $this->attemptDiBawahKunci($attempt, $ujian);
                $this->tolakSoalTerkunci($ujian, $baris, array_column($daftarJawaban, 'id_soal'));

                // Anti-konflik #14: jawaban dari perangkat yg basi (dijawab lebih awal daripada yg sudah
                // tersimpan di server) TIDAK boleh menimpa jawaban yg lebih baru. Satu query utk semua soal.
                $tersimpanPada = UjianJawaban::where('id_attempt', $attempt->uuid)
                    ->whereIn('id_soal', collect($daftarJawaban)->pluck('id_soal'))
                    ->pluck('dijawab_pada', 'id_soal');

                // Cukup peta kecil uuid=>tipe (Cache 6 jam) — dulu tiap sinkron membongkar SELURUH
                // cache soal+opsi (termasuk teks/gambar) cuma utk tahu tipe soal.
                $tipeSoal = $ujian->getCachedTipeSoal();
                $now = now()->toDateTimeString();

                $rows = [];
                $idDitolak = [];
                foreach ($daftarJawaban as $item) {
                    $tipe = $tipeSoal[$item['id_soal']] ?? null;
                    if (!$tipe) {
                        continue;
                    }
                    // Carbon 3: createFromTimestampMs() berzona UTC. Ubah ke zona app sebelum disimpan ke kolom datetime
                    // (tanpa zona) — kalau tidak, tersimpan -7 jam & proteksi jawaban basi antar-perangkat jebol.
                    $waktuJawab = isset($item['dijawab_ms'])
                        ? \Carbon\Carbon::createFromTimestampMs((int) round((float) $item['dijawab_ms']))->setTimezone(config('app.timezone'))
                        : now();
                    $waktuTersimpan = $tersimpanPada->get($item['id_soal']);
                    if ($waktuTersimpan && $waktuTersimpan->gt($waktuJawab)) {
                        $idDitolak[] = $item['id_soal']; // jawaban server lebih baru dari perangkat ini
                        continue;
                    }

                    $idOpsiDipilih = null;
                    $opsiMulti = null;
                    $pasangan = null;
                    $esai = null;

                    if (in_array($tipe, ['mcq', 'true_false'], true)) {
                        $idOpsiDipilih = $item['id_opsi_dipilih'] ?? null;
                    } elseif ($tipe === 'mcq_complex') {
                        $opsiMulti = isset($item['opsi_dipilih_multi']) ? json_encode($item['opsi_dipilih_multi']) : json_encode([]);
                    } elseif ($tipe === 'match') {
                        $pasangan = isset($item['jawaban_pasangan']) ? json_encode($item['jawaban_pasangan']) : json_encode([]);
                    } elseif ($tipe === 'essay') {
                        $esai = $item['jawaban_esai'] ?? null;
                    }

                    $rows[] = [
                        'uuid'               => (string) \Illuminate\Support\Str::uuid(),
                        'id_attempt'         => $attempt->uuid,
                        'id_soal'            => $item['id_soal'],
                        'id_opsi_dipilih'    => $idOpsiDipilih,
                        'opsi_dipilih_multi' => $opsiMulti,
                        'jawaban_pasangan'   => $pasangan,
                        'jawaban_esai'       => $esai,
                        'dijawab_pada'       => $waktuJawab->min(now())->toDateTimeString(),
                        'created_at'         => $now,
                        'updated_at'         => $now,
                    ];
                }

                if (!empty($rows)) {
                    UjianJawaban::upsert(
                        $rows,
                        ['id_attempt', 'id_soal'],
                        ['id_opsi_dipilih', 'opsi_dipilih_multi', 'jawaban_pasangan', 'jawaban_esai', 'dijawab_pada', 'updated_at']
                    );
                }

                return [$rows, $idDitolak];
            });

            // waktu_server: halaman ujian mengoreksi selisih jam perangkat siswa tiap sinkron berhasil.
            if (!empty($rows)) {
                UjianHeartbeat::naikkanVersi($attempt->uuid);
            }

            return response()->json([
                'ok' => true, 'count' => count($rows), 'waktu_server' => self::waktuServerMs(),
                'versi' => UjianHeartbeat::versi($attempt->uuid),
                // Jawaban basi yg ditolak + salinan server-nya: klien menyelaraskan tampilan tanpa
                // reload & TIDAK mengirim ulang (query tambahan hanya bila memang ada yg ditolak).
                'ditolak' => $this->jawabanServerUntuk($attempt->uuid, $idDitolak),
            ]);
        });
    }

    /** @return array<int, array<string, mixed>> jawaban tersimpan di server utk soal-soal ini (bentuk = jawabanAwal di halaman kerjakan). */
    private function jawabanServerUntuk(string $idAttempt, array $idSoal): array
    {
        if (empty($idSoal)) {
            return [];
        }

        return UjianJawaban::where('id_attempt', $idAttempt)
            ->whereIn('id_soal', array_values(array_unique($idSoal)))
            ->get(['id_soal', 'id_opsi_dipilih', 'opsi_dipilih_multi', 'jawaban_pasangan', 'jawaban_esai', 'dijawab_pada'])
            ->map(fn (UjianJawaban $j) => [
                'id_soal'            => $j->id_soal,
                'id_opsi_dipilih'    => $j->id_opsi_dipilih,
                'opsi_dipilih_multi' => $j->opsi_dipilih_multi,
                'jawaban_pasangan'   => $j->jawaban_pasangan,
                'jawaban_esai'       => $j->jawaban_esai,
                'dijawab_ms'         => $j->dijawab_pada?->getTimestampMs(),
            ])->values()->all();
    }

    public function laporKeluar(Request $request, Ujian $ujian, UjianAttempt $attempt)
    {
        return $this->retryOnDbBusy(function () use ($request, $ujian, $attempt) {
            $this->pastikanMilikSiswa($request, $attempt);
            $this->pastikanAttemptMilikUjian($attempt, $ujian);
            // Shell Android/SEB melapor tanpa token perangkat halaman (skrip native, bukan JS halaman).
            // Exam Key sah yg terikat ke perangkat AKTIF attempt (klienSah cekPerangkat) sudah
            // membuktikan perangkat pengirim; tanpa itu tetap wajib token perangkat seperti biasa.
            if (! $this->klienSah($request, $ujian, $attempt)) {
                $this->pastikanPerangkatAktif($request, $attempt);
            }

            $data = $request->validate([
                'tipe'     => 'required|in:' . implode(',', self::TIPE_LAPORAN_KLIEN),
                // Shell Android mengirim ulang laporan yg sama (antrean offline) dgn event_id tetap;
                // server menggemakannya agar shell tahu laporan INI yg sudah diterima.
                'event_id' => 'nullable|uuid',
            ]);

            // Temuan uji 03: pelanggaran + kunci dalam SATU transaksi, status dicek ulang di bawah
            // row lock — laporan ganda bersamaan (beacon + fetch, dua perangkat) tak dobel catat.
            DB::transaction(function () use ($attempt, $data) {
                $baris = UjianAttempt::query()->whereKey($attempt->uuid)->lockForUpdate()->first();
                if (! $baris || $baris->status !== UjianAttempt::STATUS_IN_PROGRESS || $baris->isLocked()) {
                    return;
                }
                \App\Models\UjianPelanggaran::create([
                    'id_attempt' => $baris->uuid, 'id_siswa' => $baris->id_siswa, 'tipe' => $data['tipe'],
                    'detail'     => isset($data['event_id']) ? 'event:' . $data['event_id'] : null,
                ]);
                $baris->update(['dikunci' => true]);
            });

            return response()->json(array_filter(['ok' => true, 'event_id' => $data['event_id'] ?? null]));
        });
    }

    public function submit(Request $request, Ujian $ujian, UjianAttempt $attempt)
    {
        return $this->retryOnDbBusy(function () use ($request, $ujian, $attempt) {
            $this->pastikanMilikSiswa($request, $attempt);
            // Cek milik-ujian memuat model ujian_kelas sekali; dipakai ulang oleh penilaian di bawah.
            $ujianKelas = UjianKelas::query()->find($attempt->id_ujian_kelas);
            abort_unless($ujianKelas && $ujianKelas->id_ujian === $ujian->uuid, 404);

            $this->pastikanPerangkatAktif($request, $attempt);

            // IDEMPOTEN: "Kumpulkan" yg diulang utk attempt yg SUDAH terkumpul dianggap sukses
            // (arahkan ke hasil), bukan error 422. Kasus nyata: saat server padat, web server
            // (LiteSpeed) bisa memutus dgn "408 Request Time-out" padahal PHP tetap menyelesaikan
            // submit-nya — siswa melihat "Pengumpulan Tertunda", menekan lagi, lalu dulu dapat 422
            // yg tampil sbg "Tertunda" LAGI tanpa akhir, padahal ujiannya sudah terkumpul.
            if (in_array($attempt->status, [UjianAttempt::STATUS_SUBMITTED, UjianAttempt::STATUS_DINILAI], true)) {
                return $request->wantsJson()
                    ? response()->json(['redirect' => route('ujian.siswa.hasil', [$ujian, $attempt])])
                    : redirect()->route('ujian.siswa.hasil', [$ujian, $attempt]);
            }

            abort_if($attempt->isLocked(), 403, 'Ujian terkunci — hubungi guru/panitia untuk membuka kembali.');
            abort_unless($attempt->status === UjianAttempt::STATUS_IN_PROGRESS, 422, 'Ujian ini sudah dikumpulkan.');

            // Kumpul OTOMATIS (hitung mundur di layar habis) ditolak kalau menurut JAM SERVER waktunya
            // belum habis (sisa > 30 dtk). Laporan FL 01-12-2026: siswa dgn jam HP/komputer yg
            // kecepatan (mis. +1 jam) melihat sisa waktu 1 jam lebih sedikit & ujiannya terkumpul
            // otomatis lebih awal. Halaman menyesuaikan jamnya dari `waktu_server` lalu lanjut.
            // Tombol "Kumpulkan" manual oleh siswa TIDAK terpengaruh.
            if ($request->boolean('otomatis') && $attempt->batas_waktu_pada
                && now()->lt($attempt->batas_waktu_pada->copy()->subSeconds(self::TOLERANSI_KUMPUL_OTOMATIS_DETIK))) {
                return response()->json([
                    'ok'               => false,
                    'belum_habis'      => true,
                    'batas_waktu_pada' => $attempt->batas_waktu_pada->toIso8601String(),
                    'waktu_server'     => self::waktuServerMs(),
                ], 409);
            }

            DB::transaction(function () use ($attempt, $ujian, $ujianKelas) {
                $attempt = UjianAttempt::where('uuid', $attempt->uuid)->lockForUpdate()->first();
                if ($attempt->status !== UjianAttempt::STATUS_IN_PROGRESS) {
                    return;
                }
                // Simpan sederhana (Fast-Submit): Cukup ubah status ke SUBMITTED & catat selesai_pada.
                // Jika Mode Ujian AKTIF: lewati kalkulasi grading sinkron untuk memangkas CPU & RAM server.
                // Grading lengkap akan dihitung on-demand saat Guru/Admin membuka menu Hasil atau Analisis.
                // Jika Mode Ujian NONAKTIF (harian): hitung langsung seperti biasa.
                $attempt->update(['status' => UjianAttempt::STATUS_SUBMITTED, 'selesai_pada' => now()]);

                if (!\App\Support\ModeUjian::aktif()) {
                    // Baris terkunci yg baru di-update sudah segar (dulu fresh() = baca ulang); relasi
                    // ujian_kelas→ujian dipasang dari model yg sudah dimuat (dulu di-query ulang grader).
                    $attempt->setRelation('ujianKelas', $ujianKelas->setRelation('ujian', $ujian));
                    app(\App\Services\UjianGrader::class)->finalisasiObjektif($attempt);
                }
            });

            if ($request->wantsJson()) {
                return response()->json(['redirect' => route('ujian.siswa.hasil', [$ujian, $attempt])]);
            }
            
            return redirect()->route('ujian.siswa.hasil', [$ujian, $attempt]);
        });
    }

    public function hasil(Request $request, Ujian $ujian, UjianAttempt $attempt)
    {
        return $this->retryOnDbBusy(function () use ($request, $ujian, $attempt) {
            $this->pastikanMilikSiswa($request, $attempt);
            $this->pastikanAttemptMilikUjian($attempt, $ujian);

            // Jika attempt masih berstatus in_progress, arahkan kembali ke layar kerjakan (atau auto-submit jika kedaluwarsa)
            if ($attempt->status === UjianAttempt::STATUS_IN_PROGRESS && ! $attempt->isLocked()) {
                if ($attempt->isExpired()) {
                    app(\App\Services\UjianGrader::class)->autoSubmitKarenaWaktuHabis($attempt);
                    $attempt->refresh();
                } else {
                    return redirect()->route('ujian.siswa.kerjakan', [$ujian, $attempt]);
                }
            }

            $soalList = collect();
            $jawabanBySoal = collect();

            // Efisiensi Memori & Bebas N+1:
            // Hanya muat soal & jawaban jika pembahasan diaktifkan guru dan ujian sudah berstatus 'dinilai'.
            $tampilPembahasan = $attempt->status === UjianAttempt::STATUS_DINILAI && $ujian->pembahasanBolehDilihat();
            if ($tampilPembahasan) {
                // 1. Ambil soal + opsi dari cache 6 jam (tanpa query DB berulang, opsi sudah eager-loaded sehingga bebas N+1 saat poinEfektif())
                $soalList = $ujian->getCachedSoalDanOpsi();

                // 2. Muat HANYA kolom esensial dari jawaban (id_soal, is_benar, skor_diperoleh) dalam 1 query, di-keyBy id_soal untuk lookup O(1)
                $jawabanBySoal = UjianJawaban::where('id_attempt', $attempt->uuid)
                    ->select(['id_soal', 'is_benar', 'skor_diperoleh'])
                    ->get()
                    ->keyBy('id_soal');
            }

            return self::noStore(view('ujian.siswa.hasil', compact('ujian', 'attempt', 'soalList', 'jawabanBySoal', 'tampilPembahasan')));
        });
    }

    /**
     * Header "jangan disimpan" utk halaman soal: tanpa ini (bawaan Laravel `no-cache, private`)
     * tombol Back browser boleh menampilkan salinan lama halaman soal TANPA bertanya ke server,
     * sehingga siswa yg sudah menekan Selesai melihat soal lagi & bisa mengklik jawaban
     * (laporan FL 05-12-2026 — jawabannya tetap ditolak server, tapi membingungkan).
     */
    private static function tanpaCacheBrowser(\Symfony\Component\HttpFoundation\Response $response): \Symfony\Component\HttpFoundation\Response
    {
        $response->headers->set('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0, private');
        $response->headers->set('Pragma', 'no-cache');
        $response->headers->set('Expires', '0');

        return $response;
    }

    /**
     * Jawaban dikirim utk ujian yg SUDAH dikumpulkan (mis. dari halaman soal lama yg dibuka lagi
     * lewat tombol Back). Tetap 422 & tetap TIDAK disimpan spt sebelumnya; bedanya kini membawa
     * alamat hasil supaya halaman lama itu langsung pindah ke hasil, bukan diam2 menampilkan
     * "Tersimpan di perangkat" seolah jawaban baru masih berlaku.
     */
    private static function tolakSudahDikumpulkan(Ujian $ujian, UjianAttempt $attempt): \Illuminate\Http\JsonResponse
    {
        return response()->json([
            'message'           => 'Ujian ini sudah dikumpulkan.',
            'sudah_dikumpulkan' => true,
            'redirect'          => route('ujian.siswa.hasil', [$ujian, $attempt]),
        ], 422);
    }

    /** Bentuk satu soal utk klien (urutan opsi/pasangan per siswa diterapkan; tanpa kunci jawaban). */
    private function bentukSoalTampil(array $s, UjianAttempt $attempt, Ujian $ujian): array
    {
        $item = ['uuid' => $s['uuid'], 'tipe' => $s['tipe'], 'teks_soal' => $s['teks_soal'], 'poin' => $s['poin']];
        if ($s['tipe'] === 'match') {
            $pairs = $s['pairs'];

            $urutanIdx = $attempt->urutan_opsi[$s['uuid']] ?? [];
            if (empty($urutanIdx) || count($urutanIdx) !== count($pairs)) {
                $urutanIdx = array_keys($pairs);
                if ($ujian->acak_opsi) {
                    shuffle($urutanIdx);
                }
            }

            $item['kiri'] = array_column($pairs, 'left');
            $item['kanan_acak'] = array_values(array_map(fn ($i) => $pairs[$i]['right'] ?? '', $urutanIdx));
        } elseif (isset($s['opsi'])) {
            $urutanOpsiUuid = $attempt->urutan_opsi[$s['uuid']] ?? array_keys($s['opsi']);
            $item['opsi'] = collect($urutanOpsiUuid)
                ->filter(fn ($id) => isset($s['opsi'][$id]))
                ->map(fn ($id) => ['uuid' => $id, 'teks' => $s['opsi'][$id]])
                ->values()->all();
        }
        return $item;
    }

    /**
     * Baca ulang attempt DI BAWAH row lock (panggil di dalam DB::transaction) lalu tegakkan
     * kunci/status/waktu. Temuan uji 03: dulu cek memakai objek route-binding yg bisa basi, jadi
     * pelanggaran yg mengunci di antara cek & tulis masih meloloskan jawaban.
     */
    private function attemptDiBawahKunci(UjianAttempt $attempt, Ujian $ujian): UjianAttempt
    {
        $baris = UjianAttempt::query()->whereKey($attempt->uuid)->lockForUpdate()->firstOrFail();
        // Attempt harus milik ujian di URL — mencegah mode navigasi ujian lain dipakai utk attempt ini.
        // Pasangan (ujian_kelas → ujian) yg sudah dicek di request ini tak di-query ulang.
        abort_unless($this->ujianKelasMilikUjian($baris->id_ujian_kelas, $ujian), 404);
        abort_if($baris->isLocked(), 403, 'Ujian terkunci — hubungi guru/panitia untuk membuka kembali.');
        abort_unless($baris->status === UjianAttempt::STATUS_IN_PROGRESS, 422, 'Ujian ini sudah dikumpulkan.');
        abort_if($baris->isExpired(), 422, 'Waktu ujian sudah habis.');

        return $baris;
    }

    /**
     * Klien yg jelas tak bisa mengerjakan ujian ini ditolak SEBELUM attempt dibuat (timer belum jalan).
     * Penanda UA/header bisa dipalsukan, tapi itu hanya memulai timer milik siswa sendiri; isi soal
     * ujian wajib-klien tetap dijaga Exam Key (klienSah), jadi cek ringan ini cukup.
     *
     * @return array{0: string, 1: string}|null [pesan, penanda JSON]
     */
    private function tolakKlienSebelumMulai(Request $request, Ujian $ujian): ?array
    {
        $shell = $this->dariAplikasiUjianAndroid($request);
        $ios = $this->dariAplikasiUjianIos($request);
        $seb = $this->dariSafeExamBrowser($request);
        $izin = $ujian->flavorKlienDiizinkan();

        if ($izin !== null && $izin !== []) {
            $bolehShell = array_intersect($izin, ExamKey::FLAVOR_ANDROID) !== [];
            $bolehIos = in_array('ios', $izin, true);
            $bolehSeb = in_array('seb', $izin, true);
            if (($bolehShell && $shell) || ($bolehIos && $ios) || ($bolehSeb && $seb)) {
                return null;
            }

            $pesan = match (true) {
                $bolehIos => 'Ujian ini hanya bisa dimulai dari aplikasi ujian SIMS (Android atau iPhone) atau Safe Exam Browser dengan profil ujian dari sekolah. Buka ujian dari salah satu aplikasi itu, atau hubungi pengawas.',
                $bolehShell && $bolehSeb => 'Ujian ini hanya bisa dimulai dari aplikasi ujian SIMS (Android) atau Safe Exam Browser dengan profil ujian dari sekolah. Buka ujian dari salah satu aplikasi itu, atau hubungi pengawas.',
                $bolehSeb => 'Ujian ini hanya bisa dimulai dari Safe Exam Browser dengan profil ujian dari sekolah. Buka ujian dari aplikasi tersebut, atau hubungi pengawas.',
                default => 'Ujian ini hanya bisa dimulai dari aplikasi ujian SIMS (Android). Buka aplikasi, aktifkan Mode Ujian, lalu masukkan token di sana.',
            };

            return [$pesan, 'aplikasi_ujian_wajib'];
        }

        // Ujian bebas tetap wajib layar penuh (kerjakan.blade). Browser iPhone/iPod tak punya Fullscreen API
        // → gerbang tak pernah lolos; dulu attempt & timer tetap dibuat. iPadOS memakai UA desktop & mendukungnya.
        if (! $shell && ! $ios && ! $seb && preg_match('/\b(iPhone|iPod)\b/', (string) $request->userAgent())) {
            $aplikasi = ExamKey::iosAktif() ? 'aplikasi ujian SIMS (Android atau iPhone)' : 'aplikasi ujian SIMS (Android)';

            return ["Browser di iPhone tidak mendukung layar penuh, jadi ujian tidak bisa dimulai di sini. Gunakan laptop/komputer, {$aplikasi}, atau Safe Exam Browser.", 'layar_penuh_tidak_didukung'];
        }

        return null;
    }

    /** Penanda Safe Exam Browser: suffix UA bawaan "SEB/x.y" atau header hash SEB (pengaturan kirim BEK/Config Key). */
    private function dariSafeExamBrowser(Request $request): bool
    {
        return (bool) preg_match('#\bSEB/\d#', (string) $request->userAgent())
            || $request->hasHeader('X-SafeExamBrowser-ConfigKeyHash')
            || $request->hasHeader('X-SafeExamBrowser-RequestHash');
    }

    /** Penanda User-Agent WebView aplikasi ujian SIMS (mis. "SIMS-SMP-Exam/1", "SIMS-SD-Exam/1"). */
    private function dariAplikasiUjianAndroid(Request $request): bool
    {
        return (bool) preg_match('#\bSIMS-[A-Z]+-Exam/\d+#', (string) $request->userAgent());
    }

    /**
     * Penanda WebView aplikasi ujian SIMS di iPhone ("SIMS-SMP-ExamIOS/1"). Aplikasi memasangnya hanya
     * saat Akses Terpandu aktif & hanya di halaman ujian. Selama sakelar mati selalu dianggap browser biasa.
     */
    private function dariAplikasiUjianIos(Request $request): bool
    {
        return ExamKey::iosAktif() && preg_match('#\bSIMS-[A-Z]+-ExamIOS/\d+#', (string) $request->userAgent());
    }

    /**
     * Exam Key dari header (fetch) atau cookie HttpOnly (muat halaman).
     *
     * @return array{0: string, 1: bool}|null [kunci, dari cookie?]
     */
    private function kunciKlien(Request $request): ?array
    {
        // Header kosong dianggap tak ada → jatuh ke cookie HttpOnly sims_ek (jalur utama klien).
        $header = $request->header('X-Sims-Exam-Key');
        if (is_string($header) && $header !== '') {
            return [$header, false];
        }
        $cookie = $request->cookie('sims_ek');

        return is_string($cookie) && $cookie !== '' ? [$cookie, true] : null;
    }

    /**
     * Laporan tim Android 13-12-2026: semua WebView di aplikasi Android berbagi SATU tempat cookie,
     * jadi cookie sims_ek yg diterbitkan di browser ujian (terkunci) ikut terkirim dari WebView
     * portal biasa (tanpa pin layar/Jangan Ganggu) → halaman soal terbuka di sana. Exam Key dari
     * COOKIE kini hanya sah bila permintaannya juga datang dari klien yg sesuai flavor-nya:
     * play/kiosk = UA browser ujian "SIMS-*-Exam", ios = "SIMS-*-ExamIOS", seb = penanda Safe Exam Browser.
     * Exam Key dari HEADER tak disentuh: halaman di WebView portal tak bisa membaca cookie
     * HttpOnly utk menyalinnya ke header, dan laporan native shell memakai jalur header.
     */
    private function klienCocokFlavor(Request $request, string $flavor): bool
    {
        return match (true) {
            in_array($flavor, ExamKey::FLAVOR_ANDROID, true) => $this->dariAplikasiUjianAndroid($request),
            $flavor === 'ios'                                => $this->dariAplikasiUjianIos($request),
            default                                          => $this->dariSafeExamBrowser($request),
        };
    }

    /** @return array{perangkat: string, versi: int, flavor: string}|null */
    private function klienSah(Request $request, Ujian $ujian, UjianAttempt $attempt, bool $cekPerangkat = true): ?array
    {
        [$kunci, $dariCookie] = $this->kunciKlien($request) ?? [null, false];
        $info = ExamKey::periksa($kunci, $attempt);
        if ($info && $dariCookie && ! $this->klienCocokFlavor($request, $info['flavor'])) {
            return null;
        }
        $izin = $ujian->flavorKlienDiizinkan();
        if ($info && $izin !== null && ! in_array($info['flavor'], $izin, true)) {
            return null;
        }
        // MEDIUM #4: Exam Key harus milik perangkat AKTIF attempt (yg terdaftar saat membuka halaman
        // kerjakan). Token perangkat cocok tapi Exam Key dari perangkat lain = klien dimanipulasi →
        // diperlakukan sbg Exam Key tak sah (pastikanKlienSah: bukti_shell_hilang + kunci).
        if ($info && $cekPerangkat && ! UjianHeartbeat::klienCocok($attempt->uuid, $info['perangkat'])) {
            return null;
        }

        return $info;
    }

    /**
     * Endpoint isi ujian utk ujian yg mewajibkan shell: tanpa Exam Key sah → pelanggaran
     * bukti_shell_hilang + kunci (satu transaksi) lalu 403 "terkunci" (klien menutup soal).
     */
    private function pastikanKlienSah(Request $request, Ujian $ujian, UjianAttempt $attempt): void
    {
        if (! $ujian->wajibShell() || $this->klienSah($request, $ujian, $attempt)) {
            return;
        }
        DB::transaction(function () use ($attempt) {
            $baris = UjianAttempt::query()->whereKey($attempt->uuid)->lockForUpdate()->first();
            if (! $baris || $baris->status !== UjianAttempt::STATUS_IN_PROGRESS || $baris->isLocked()) {
                return;
            }
            \App\Models\UjianPelanggaran::create([
                'id_attempt' => $baris->uuid, 'id_siswa' => $baris->id_siswa, 'tipe' => 'bukti_shell_hilang',
                'detail' => 'Permintaan tanpa Exam Key sah pada ujian yang mewajibkan aplikasi ujian',
            ]);
            $baris->update(['dikunci' => true]);
        });
        throw new \Illuminate\Http\Exceptions\HttpResponseException(response()->json([
            'ok' => false, 'message' => 'Ujian terkunci — klien ujian tidak sah. Hubungi pengawas.',
        ], 403));
    }

    /**
     * Handshake shell Android/iPhone: menukar identitas perangkat+versi dgn Exam Key (cookie HttpOnly
     * sims_ek + body JSON). Hanya utk siswa pemilik attempt; versi di bawah minimum ditolak 426.
     */
    public function handshakeShell(Request $request, Ujian $ujian, UjianAttempt $attempt)
    {
        $this->pastikanMilikSiswa($request, $attempt);
        abort_unless(UjianKelas::query()->whereKey($attempt->id_ujian_kelas)->value('id_ujian') === $ujian->uuid, 404);
        abort_if($attempt->isLocked(), 403, 'Ujian terkunci — hubungi guru/panitia untuk membuka kembali.');
        abort_unless($attempt->status === UjianAttempt::STATUS_IN_PROGRESS, 422, 'Ujian ini sudah dikumpulkan.');
        // Laporan tim Android 13-12-2026: Exam Key hanya diterbitkan ke browser ujian (UA "SIMS-*-Exam"),
        // bukan ke WebView portal biasa di aplikasi yg sama.
        $ios = $this->dariAplikasiUjianIos($request);
        if (! $ios && ! $this->dariAplikasiUjianAndroid($request)) {
            return response()->json(['ok' => false, 'message' => 'Buka ujian dari browser ujian di aplikasi SIMS (Mode Ujian), bukan dari halaman portal biasa.'], 403);
        }

        $data = $request->validate([
            'device_id'   => ['required', 'string', 'min:8', 'max:64', 'regex:/^[A-Za-z0-9_\-]+$/'],
            'app_version' => 'required|integer|min:1',
            // Flavor harus sesuai penanda User-Agent: iPhone tak bisa mengaku Android, atau sebaliknya.
            'flavor'      => 'required|in:' . implode(',', $ios ? ['ios'] : ExamKey::FLAVOR_ANDROID),
            // Hasil cek lokal shell (root/emulator/USB debugging/opsi developer). Klaim klien —
            // lapisan tambahan saja; verifikasi kuat = Play Integrity (fitur-flag, belum aktif).
            'integritas'   => 'nullable|array|max:8',
            'integritas.*' => 'string|in:root,emulator,adb,developer',
        ]);
        $masalah = array_values(array_intersect($data['integritas'] ?? [], (array) config('ujian_shell.tolak_integritas', [])));
        if ($masalah !== []) {
            return response()->json([
                'ok' => false, 'integritas' => $masalah,
                'message' => 'Perangkat ini tidak memenuhi syarat ujian (' . implode(', ', $masalah) . '). Matikan USB debugging atau gunakan perangkat lain, lalu hubungi pengawas.',
            ], 403);
        }
        if ($data['app_version'] < ExamKey::versiMinimum($data['flavor'])) {
            return response()->json(['ok' => false, 'message' => 'Versi aplikasi ujian terlalu lama. Perbarui aplikasi.'], 426);
        }
        $izin = $ujian->flavorKlienDiizinkan();
        if ($izin !== null && ! in_array($data['flavor'], $izin, true)) {
            return response()->json(['ok' => false, 'message' => match ($ujian->kebijakanKlien()) {
                Ujian::KLIEN_SEB_IOS       => 'Ujian ini hanya bisa dikerjakan di Safe Exam Browser.',
                Ujian::KLIEN_SHELL_ANDROID => 'Ujian ini hanya bisa dikerjakan di aplikasi ujian SIMS (Android).',
                default                    => 'Ujian ini hanya untuk perangkat kiosk sekolah.',
            }], 403);
        }

        $key = ExamKey::terbitkan($attempt, $data['device_id'], (int) $data['app_version'], $data['flavor']);

        return response()->json(['ok' => true, 'exam_key' => $key])
            ->withCookie(cookie('sims_ek', $key, 600, '/', null, $request->secure(), true, false, 'strict'));
    }

    /**
     * Fase 6: bukti Safe Exam Browser → Exam Key flavor 'seb'. Halaman (dibuka di SEB) mengirim
     * SafeExamBrowser.security.browserExamKey; server memverifikasinya terhadap URL kanonik halaman
     * kerjakan attempt INI (bukti tak bisa dipakai ulang utk attempt lain) & BEK yg disetujui.
     */
    public function verifikasiSeb(Request $request, Ujian $ujian, UjianAttempt $attempt, SebUjian $seb)
    {
        $this->pastikanMilikSiswa($request, $attempt);
        abort_unless(UjianKelas::query()->whereKey($attempt->id_ujian_kelas)->value('id_ujian') === $ujian->uuid, 404);
        abort_if($attempt->isLocked(), 403, 'Ujian terkunci — hubungi guru/panitia untuk membuka kembali.');
        abort_unless($attempt->status === UjianAttempt::STATUS_IN_PROGRESS, 422, 'Ujian ini sudah dikumpulkan.');

        $data = $request->validate(['bukti_seb' => ['required', 'string', 'regex:/^[a-f0-9]{64}$/']]);
        $izin = $ujian->flavorKlienDiizinkan();
        if ($izin !== null && ! in_array('seb', $izin, true)) {
            return response()->json(['ok' => false, 'message' => 'Ujian ini hanya bisa dikerjakan di aplikasi ujian SIMS (Android).'], 403);
        }
        if (! $seb->verifikasi($data['bukti_seb'], route('ujian.siswa.kerjakan', [$ujian, $attempt]))) {
            return response()->json(['ok' => false, 'message' => 'Konfigurasi Safe Exam Browser tidak dikenali. Gunakan profil SEB dari sekolah.'], 403);
        }

        $key = ExamKey::terbitkan($attempt, 'seb' . Str::random(29), 1, 'seb');

        return response()->json(['ok' => true, 'exam_key' => $key])
            ->withCookie(cookie('sims_ek', $key, 600, '/', null, $request->secure(), true, false, 'strict'));
    }

    /** uuid soal AKTIF utk mode satu arah (posisi_soal dibatasi ke rentang urutan_soal). */
    public static function soalAktif(UjianAttempt $attempt): ?string
    {
        $urutan = array_values($attempt->urutan_soal ?? []);
        if (empty($urutan)) {
            return null;
        }

        return $urutan[min(max((int) $attempt->posisi_soal, 0), count($urutan) - 1)];
    }

    /** Mode satu arah: soal selain soal aktif ditolak 422 `soal_terkunci` (klien membuangnya dari antrean). */
    private function tolakSoalTerkunci(Ujian $ujian, UjianAttempt $attempt, array $idSoal): void
    {
        if (! $ujian->navigasiSatuArah()) {
            return;
        }
        $aktif = self::soalAktif($attempt);
        $terkunci = array_values(array_unique(array_filter($idSoal, fn ($id) => $id !== $aktif)));
        if (! empty($terkunci)) {
            throw new \Illuminate\Http\Exceptions\HttpResponseException(response()->json([
                'ok' => false, 'soal_terkunci' => $terkunci,
                'message' => 'Soal ini sudah dilewati dan tidak bisa diubah lagi.',
            ], 422));
        }
    }

    private function pastikanMilikSiswa(Request $request, UjianAttempt $attempt): void
    {
        abort_unless($attempt->id_siswa === $request->user()->uuid, 403);
    }

    /** Attempt harus milik ujian di URL — attempt ujian A lewat URL ujian B = 404 (pengaturan ujian lain tak boleh dipakai). */
    private function pastikanAttemptMilikUjian(UjianAttempt $attempt, Ujian $ujian): void
    {
        abort_unless($this->ujianKelasMilikUjian($attempt->id_ujian_kelas, $ujian), 404);
    }

    /**
     * ujian_kelas ini milik ujian di URL? Hasil cek disimpan di atribut REQUEST (bukan properti
     * controller — tak terbawa ke request lain) supaya guard di luar & di bawah row lock tak
     * meng-query pasangan yg sama dua kali per request.
     */
    private function ujianKelasMilikUjian(?string $idUjianKelas, Ujian $ujian): bool
    {
        if (! $idUjianKelas) {
            return false;
        }
        $atribut = request()->attributes;
        $sudah = (array) $atribut->get('ujian_kelas_milik_ujian', []);
        $kunci = $idUjianKelas . '|' . $ujian->uuid;
        if (! array_key_exists($kunci, $sudah)) {
            $sudah[$kunci] = UjianKelas::query()->whereKey($idUjianKelas)->value('id_ujian') === $ujian->uuid;
            $atribut->set('ujian_kelas_milik_ujian', $sudah);
        }

        return $sudah[$kunci];
    }

    /**
     * Halaman ujian & hasil TIDAK boleh disimpan browser/proxy (back-forward cache, cache HP):
     * soal & pembahasan bisa tampil lagi dari riwayat setelah sesi/ujian berubah. Anti-curang #15.
     */
    public static function noStore(\Illuminate\Contracts\View\View $view): \Illuminate\Http\Response
    {
        // Header sama dgn tanpaCacheBrowser() (perbaikan tombol Back setelah Selesai, Dedy 06-12-2026).
        return self::tanpaCacheBrowser(response($view));
    }
}

