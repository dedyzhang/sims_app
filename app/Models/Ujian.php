<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Cache;
use App\Support\RichText;

class Ujian extends Model
{
    use HasFactory, HasUuids, SoftDeletes;

    protected $table = 'ujians';
    protected $primaryKey = 'uuid';

    protected $fillable = [
        'id_pelajaran', 'id_materi', 'id_ujian_paket', 'created_by', 'judul', 'instruksi', 'jenis',
        'target_nilai', 'mode_skor', 'durasi_menit', 'acak_soal', 'acak_opsi', 'tampilkan_pembahasan', 'status',
        // 'navigasi' & 'kebijakan_klien' sengaja tak lagi fillable (FL 13-12-2026): navigasi selalu bebas,
        // perangkat diatur per paket (kebijakanKlien()). Kolomnya dibiarkan di DB.
    ];

    /** Kebijakan klien (fase 3-4); 'wajib_seb_ios' menyusul di fase 6. */
    public const KLIEN_BEBAS = 'bebas';
    public const KLIEN_SHELL_ANDROID = 'wajib_shell_android';
    public const KLIEN_KIOSK_ANDROID = 'wajib_kiosk_android';
    public const KLIEN_SEB_IOS = 'wajib_seb_ios';
    /** Gabungan utk kelas campuran: Android SIMS (play/kiosk), SEB, ATAU aplikasi SIMS iPhone bila dinyalakan. */
    public const KLIEN_TERKUNCI = 'wajib_klien_terkunci';
    public const KEBIJAKAN_KLIEN = [self::KLIEN_BEBAS, self::KLIEN_SHELL_ANDROID, self::KLIEN_KIOSK_ANDROID, self::KLIEN_SEB_IOS, self::KLIEN_TERKUNCI];

    /** Label "Perangkat yang Diizinkan" (form paket ujian & info di pengaturan ujian). */
    public const LABEL_KEBIJAKAN_KLIEN = [
        self::KLIEN_BEBAS         => 'Bebas (browser layar penuh atau aplikasi ujian)',
        self::KLIEN_SHELL_ANDROID => 'Wajib aplikasi ujian SIMS (Android)',
        self::KLIEN_KIOSK_ANDROID => 'Wajib perangkat kiosk sekolah (Android)',
        self::KLIEN_SEB_IOS       => 'Wajib Safe Exam Browser (iPhone/iPad/laptop)',
        self::KLIEN_TERKUNCI      => 'Wajib aplikasi ujian (Android SIMS atau SEB iPhone/iPad)',
    ];

    /** Mode navigasi soal (temuan uji 01). */
    public const NAVIGASI_BEBAS = 'bebas';
    public const NAVIGASI_SATU_ARAH = 'satu_arah';
    public const NAVIGASI = [self::NAVIGASI_BEBAS, self::NAVIGASI_SATU_ARAH];

    protected function casts(): array
    {
        return [
            'durasi_menit'          => 'integer',
            'acak_soal'             => 'boolean',
            'acak_opsi'             => 'boolean',
            'tampilkan_pembahasan'  => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::deleting(function (Ujian $ujian) {
            $idSesiList = $ujian->jadwalUjian()->pluck('id_sesi')->filter()->unique();
            $ujian->jadwalUjian()->delete();
            if ($idSesiList->isNotEmpty()) {
                UjianSesi::whereIn('uuid', $idSesiList)
                    ->whereDoesntHave('jadwal')
                    ->whereDoesntHave('beritaAcara')
                    ->whereDoesntHave('daftarHadir')
                    ->delete();
            }
        });
    }

    public function pelajaran()
    {
        return $this->belongsTo(Pelajaran::class, 'id_pelajaran', 'uuid');
    }

    /**
     * Nama "varian" ujian lintas tingkat, dari judul tanpa kode depan & tanpa "Kelas N" di
     * akhir: "PAS001 - Pendidikan Agama Buddha Kelas 7" → "Pendidikan Agama Buddha".
     * Dipakai membedakan ujian ber-MAPEL SAMA yg isinya beda (Pendidikan Agama dan Budi
     * Pekerti dibagi Islam/Buddha/Kristen) — mapel saja tak cukup membedakannya.
     * Kode depan hanya huruf KAPITAL + angka ("PAS001 - ", "PTS-02: ") supaya judul biasa
     * spt "Bab 1 - Pecahan" tak ikut terpotong.
     */
    public function namaVarian(): string
    {
        $nama = trim((string) $this->judul);
        $nama = preg_replace('/^[A-Z]{2,}[\s.\-]*\d+\s*[-–:]\s*/u', '', $nama) ?? $nama;
        $nama = preg_replace('/[\s\-–(]*\bkelas\s+(\d{1,2}|[IVX]{1,4})\)?\s*$/iu', '', $nama) ?? $nama;
        $nama = trim($nama);

        return $nama !== '' ? $nama : (string) ($this->pelajaran?->nama ?? $this->judul);
    }

    public function materi()
    {
        return $this->belongsTo(Materi::class, 'id_materi', 'uuid');
    }

    public function author()
    {
        return $this->belongsTo(User::class, 'created_by', 'uuid');
    }

    public function soal()
    {
        return $this->hasMany(UjianSoal::class, 'id_ujian', 'uuid')->orderBy('urutan');
    }

    public function getCachedSoalDanOpsi()
    {
        return Cache::remember(
            'ujian_' . $this->uuid . '_soal_opsi',
            now()->addHours(6),
            fn () => $this->soal()->with('opsi')->get()
        );
    }

    /**
     * Semua kunci cache yg diturunkan dari soal ujian ini — dibuang BERSAMAAN supaya tak
     * pernah ada satu cache yg basi sementara yg lain sudah segar.
     */
    public static function kunciCacheSoal(string $idUjian): array
    {
        return [
            'ujian_' . $idUjian . '_soal_opsi',
            'ujian_' . $idUjian . '_soal_tampil_v1',
            'ujian_' . $idUjian . '_tipe_soal_v1',
        ];
    }

    /** Dipanggil juga dari event model UjianSoal/UjianSoalOpsi (lihat booted() masing2). */
    public static function lupakanCacheSoal(?string $idUjian): void
    {
        if (! $idUjian) {
            return;
        }
        foreach (self::kunciCacheSoal($idUjian) as $kunci) {
            Cache::forget($kunci);
        }
    }

    public function clearSoalCache()
    {
        self::lupakanCacheSoal($this->uuid);
    }

    /**
     * Isi soal yg SUDAH disanitasi (RichText::clean) & siap dikirim ke browser siswa —
     * dihitung SEKALI per ujian lalu di-cache, bukan diulang utk tiap siswa tiap kali
     * halaman kerjakan dibuka (dulu: ±1.800 siswa × N soal × regex sanitasi pada menit yg
     * sama). Hanya bagian yg IDENTIK utk semua siswa yg disimpan di sini; urutan acak per
     * siswa tetap diterapkan di UjianSiswaController::kerjakan() dari ujian_attempts.
     * is_benar TIDAK PERNAH ikut disimpan di sini — payload ini memang utk browser siswa.
     *
     * Bentuk per soal: ['uuid','tipe','teks_soal','poin'] + 'pairs' (match, sudah difilter
     * pasangan kosong) ATAU 'opsi' (mcq/mcq_complex/true_false: [uuid => teks bersih], urut
     * sesuai kolom urutan; opsi yg teks-nya null dibuang spt perilaku lama).
     */
    public function getCachedSoalTampil(): array
    {
        return Cache::remember(
            'ujian_' . $this->uuid . '_soal_tampil_v1',
            now()->addHours(6),
            function () {
                $hasil = [];
                foreach ($this->getCachedSoalDanOpsi() as $s) {
                    $item = [
                        'uuid'      => $s->uuid,
                        'tipe'      => $s->tipe,
                        'teks_soal' => RichText::clean($s->teks_soal),
                        'poin'      => $s->poinEfektif(),
                    ];
                    if ($s->tipe === 'match') {
                        $item['pairs'] = collect($s->meta['pairs'] ?? [])->map(fn ($p) => [
                            'left'  => RichText::clean($p['left'] ?? $p['kiri'] ?? ''),
                            'right' => RichText::clean($p['right'] ?? $p['kanan'] ?? ''),
                        ])->filter(fn ($p) => $p['left'] !== '' || $p['right'] !== '')->values()->all();
                    } elseif ($s->butuhOpsi()) {
                        $item['opsi'] = [];
                        foreach ($s->opsi as $o) {
                            if ($o->teks_opsi !== null) {
                                $item['opsi'][$o->uuid] = RichText::clean($o->teks_opsi);
                            }
                        }
                    }
                    $hasil[$s->uuid] = $item;
                }

                return $hasil;
            }
        );
    }

    /**
     * Peta kecil uuid soal => tipe, utk endpoint simpan jawaban (dipanggil puluhan ribu kali
     * selama ujian). Dulu tiap simpan membongkar SELURUH cache soal+opsi (bisa ratusan KB
     * kalau ada gambar/rumus) cuma utk tahu tipe satu soal.
     */
    public function getCachedTipeSoal(): array
    {
        return Cache::remember(
            'ujian_' . $this->uuid . '_tipe_soal_v1',
            now()->addHours(6),
            fn () => $this->soal()->pluck('tipe', 'uuid')->all()
        );
    }

    /**
     * TTL sengaja pendek (5 menit, dulu 6 jam): semua jalur tulis resmi sudah membuang cache
     * ini (event UjianKelas, UjianJadwalSync, generate ulang token) — TTL ini cuma jaring
     * pengaman kalau suatu saat ada jalur tulis baru yg lupa membuangnya.
     */
    public function getCachedKelas()
    {
        return Cache::remember(
            'ujian_' . $this->uuid . '_kelas_all',
            now()->addMinutes(5),
            fn () => $this->kelas()->get()
        );
    }

    public function clearKelasCache()
    {
        Cache::forget('ujian_' . $this->uuid . '_kelas_all');
    }

    /**
     * Baca baris ujian_kelas TERBARU dari DB utk satu kelas — dipakai siswa saat versi cache
     * menolak (jadwal/token mungkin baru diubah). Cache bersama HANYA dibuang kalau memang
     * terbukti basi; dulu cache dibuang di SETIAP penolakan, jadi selama menunggu jam mulai
     * tiap siswa yg membuka gerbang/menekan "Mulai" ikut menghapus cache milik semua siswa.
     */
    public function kelasSegarUntuk(string $idKelas, ?UjianKelas $dariCache): ?UjianKelas
    {
        $segar = $this->kelas()->where('id_kelas', $idKelas)->first();

        $sidikJari = fn (?UjianKelas $uk) => $uk ? [
            $uk->token_masuk,
            $uk->status,
            $uk->dibuka_mulai?->toDateTimeString(),
            $uk->dibuka_sampai?->toDateTimeString(),
            $uk->updated_at?->toDateTimeString(),
        ] : null;

        if ($sidikJari($segar) !== $sidikJari($dariCache)) {
            $this->clearKelasCache();
        }

        return $segar;
    }

    public function kelas()
    {
        return $this->hasMany(UjianKelas::class, 'id_ujian', 'uuid');
    }

    /**
     * Terbitkan/tutup/buka kembali ujian ini KHUSUS admin & pemegang izin ujian (manage_ujian)?
     * (FL 01-12-2026) Ya utk ujian non-harian (PTS/PAS/UAS) atau ujian yg masuk paket non-harian.
     * Paket hanya dibaca bila ujiannya harian & memang punya paket (daftar ujian eager-load 'paket').
     */
    public function statusKhususAdmin(): bool
    {
        if ($this->jenis !== 'harian') {
            return true;
        }

        return $this->id_ujian_paket !== null && ($this->paket?->jenis ?? 'harian') !== 'harian';
    }

    /**
     * Sudah ada siswa yg sedang/sudah mengerjakan (attempt in_progress/submitted/dinilai)?
     * Attempt DIBATALKAN (reset guru) tak dihitung. Dipakai utk PERINGATAN di halaman Susun Soal
     * (bukan blokir — keputusan FL 01-12-2026) — SATU query EXISTS (subquery, tanpa memuat data).
     */
    public function sudahDikerjakan(): bool
    {
        return UjianAttempt::whereIn('id_ujian_kelas', $this->kelas()->select('uuid'))
            ->whereIn('status', [UjianAttempt::STATUS_IN_PROGRESS, UjianAttempt::STATUS_SUBMITTED, UjianAttempt::STATUS_DINILAI])
            ->exists();
    }

    public function susulans()
    {
        return $this->hasMany(UjianSusulan::class, 'id_ujian', 'uuid');
    }

    /** Paket (folder periode ujian, mis. "PAS Semester 1") — opsional, ujian standalone tetap sah tanpa ini. */
    public function paket()
    {
        return $this->belongsTo(UjianPaket::class, 'id_ujian_paket', 'uuid');
    }

    /** Pre-test / Uji Coba Publik dengan Link & QR Code */
    public function pretest()
    {
        return $this->hasOne(UjianPretest::class, 'id_ujian', 'uuid');
    }

    /** Ujian standalone (id_ujian_paket null, "Ulangan Harian" bebas guru) selalu mode 1 — tak pernah wajib scan. */
    public function wajibScanQr(): bool
    {
        return (bool) ($this->paket?->wajib_scan_qr ?? false);
    }

    /** Baris jadwal (hari×jam) milik ujian ini — lihat UjianJadwalSync utk cara dipakai. */
    public function jadwalUjian()
    {
        return $this->hasMany(UjianJadwal::class, 'id_ujian', 'uuid');
    }

    /**
     * Pembahasan (soal + penjelasan) boleh dilihat siswa HANYA setelah seluruh peserta selesai
     * jadwalnya: guru sudah merilisnya DAN (ujian sudah ditutup ATAU semua kelas peserta sudah
     * melewati dibuka_sampai). Mencegah siswa yg selesai lebih awal membocorkan soal ke teman
     * yg masih mengerjakan (anti-curang #15).
     */
    public function pembahasanBolehDilihat(): bool
    {
        if (! $this->tampilkan_pembahasan) {
            return false;
        }
        if ($this->isClosed()) {
            return true;
        }

        $kelas = $this->kelas;
        if ($kelas->isEmpty()) {
            return false;
        }

        return $kelas->every(fn (UjianKelas $uk) => $uk->dibuka_sampai && now()->gt($uk->dibuka_sampai));
    }

    /**
     * Navigasi soal SELALU bebas — keputusan FL 13-12-2026: pilihan "Navigasi Soal" dihapus, siswa
     * tetap bisa kembali ke soal sebelumnya. Kolom ujians.navigasi dibiarkan tapi tak dibaca lagi,
     * jadi ujian lama yg tersimpan 'satu_arah' ikut bebas. Cabang satu-arah di controller/halaman
     * kerjakan tak pernah aktif lagi.
     */
    public function navigasiSatuArah(): bool
    {
        return false;
    }

    /**
     * Kebijakan perangkat yg BERLAKU utk ujian ini — diatur per PAKET ujian (keputusan FL 13-12-2026);
     * ujian di luar paket SELALU bebas. Dibaca langsung dari paket (tanpa cache) supaya panitia bisa
     * melonggarkan/mengganti aturan di tengah ujian bila ada perangkat bermasalah dan langsung
     * berlaku. Kolom lama ujians.kebijakan_klien tak dibaca lagi.
     */
    public function kebijakanKlien(): string
    {
        if (! $this->id_ujian_paket) {
            return self::KLIEN_BEBAS;
        }
        $kebijakan = $this->paket?->kebijakan_klien;

        return in_array($kebijakan, self::KEBIJAKAN_KLIEN, true) ? $kebijakan : self::KLIEN_BEBAS;
    }

    /**
     * Banyaknya siswa yg SEDANG mengerjakan, per ujian (uuid ujian => jumlah; ujian tanpa siswa
     * aktif tak ada di hasil). Satu query utk berapa pun ujian.
     */
    public static function sedangMengerjakan(iterable $idUjian): \Illuminate\Support\Collection
    {
        return UjianAttempt::query()
            ->join('ujian_kelas', 'ujian_kelas.uuid', '=', 'ujian_attempts.id_ujian_kelas')
            ->where('ujian_attempts.status', UjianAttempt::STATUS_IN_PROGRESS)
            ->whereIn('ujian_kelas.id_ujian', collect($idUjian)->all())
            ->groupBy('ujian_kelas.id_ujian')
            ->selectRaw('ujian_kelas.id_ujian as id_ujian, count(*) as jumlah')
            ->pluck('jumlah', 'id_ujian');
    }

    /**
     * FL 27-12-2026: selama ada siswa mengerjakan, ujian TAK BOLEH dimasukkan/dikeluarkan dari paket —
     * kebijakan perangkat ikut paket, jadi pindah di tengah ujian bisa membebaskan soal atau mengunci
     * siswa mendadak. Mengubah perangkat lewat Edit Paket tetap boleh (FL 13-12-2026).
     *
     * @return string|null pesan penolakan, null = boleh dipindah
     */
    public static function alasanTakBolehPindahPaket(iterable $idUjian): ?string
    {
        $jumlah = (int) self::sedangMengerjakan($idUjian)->sum();

        return $jumlah > 0
            ? "Masih ada {$jumlah} siswa yang sedang mengerjakan. Ujian tidak bisa dimasukkan atau dikeluarkan dari paket sampai semua siswa selesai."
            : null;
    }

    /** Kebijakan selain 'bebas': isi soal hanya utk klien terkunci terverifikasi (Exam Key). */
    public function wajibShell(): bool
    {
        return $this->kebijakanKlien() !== self::KLIEN_BEBAS;
    }

    /** Flavor Exam Key yg diterima kebijakan ini; null = semua klien terkunci (kebijakan bebas). */
    public function flavorKlienDiizinkan(): ?array
    {
        return match ($this->kebijakanKlien()) {
            self::KLIEN_SHELL_ANDROID => ['play', 'kiosk'],
            self::KLIEN_KIOSK_ANDROID => ['kiosk'],
            self::KLIEN_SEB_IOS       => ['seb'],
            self::KLIEN_TERKUNCI      => \App\Support\ExamKey::iosAktif() ? ['play', 'kiosk', 'ios', 'seb'] : ['play', 'kiosk', 'seb'],
            default                   => null,
        };
    }

    public function isPublished(): bool
    {
        return $this->status === 'published';
    }

    public function isClosed(): bool
    {
        return $this->status === 'closed';
    }

    /** target_nilai='sumatif' butuh id_materi (per-Ngajar) — jadi cuma boleh 1 kelas. */
    public function butuhSatuKelas(): bool
    {
        return $this->target_nilai === 'sumatif';
    }

    public function jenisLabel(): string
    {
        return match ($this->jenis) {
            'pts'   => 'PTS',
            'pas'   => 'PAS',
            'uas'   => 'UAS',
            default => 'Ulangan Harian',
        };
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            'published' => 'Terbit',
            'closed'    => 'Ditutup',
            default     => 'Draf',
        };
    }
}
