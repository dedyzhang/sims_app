<?php

namespace Tests\Feature;

use App\Models\Guru;
use App\Models\Kelas;
use App\Models\Ngajar;
use App\Models\Pelajaran;
use App\Models\Siswa;
use App\Models\Ujian;
use App\Models\UjianAttempt;
use App\Models\UjianBeritaAcara;
use App\Models\UjianJadwal;
use App\Models\UjianKelas;
use App\Models\UjianPaket;
use App\Models\UjianRuangan;
use App\Models\UjianSesi;
use App\Models\UjianSoal;
use App\Models\UjianSoalOpsi;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Fase 6: halaman "1 halaman" pengawas ruangan — reset-kunci, daftar hadir,
 * berita acara. Otorisasi lewat UjianRuanganPolicy::awasi(): GURU MANA PUN
 * boleh masuk (tak perlu penugasan tersimpan), ASAL ruangan ini punya ujian
 * dijadwalkan (UjianJadwal) pada HARI itu — SENGAJA terpisah dari
 * UjianPolicy::manage() (pengelola per-mapel) yg dipakai halaman monitor
 * ujian LAMA — bukti isolasi diuji eksplisit di
 * test_guru_tanpa_relasi_mapel_tetap_ditolak_di_monitor_ujian_lama.
 */
class UjianRuanganMonitorTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $guruBebas; // guru biasa, TAK punya relasi mapel apapun ke ujian ini — tetap boleh masuk monitor ruangan
    private Ujian $ujian;
    private UjianPaket $paket;
    private UjianRuangan $ruangan;
    private UjianSesi $sesi;
    private UjianAttempt $attempt;
    private User $siswaUser;
    private Siswa $siswaLuarRoster;
    private UjianAttempt $attemptLuarRoster;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::create(['username' => 'admin_ruangan_monitor', 'password' => Hash::make('rahasia123'), 'access' => 'admin']);

        $pelajaran = Pelajaran::create(['nama' => 'Matematika', 'kkm' => 75]);
        $kelas = Kelas::create(['tingkat' => 7, 'kelas' => 'A']);
        $kelasLain = Kelas::create(['tingkat' => 7, 'kelas' => 'B']);

        $guruMapelUser = User::create(['username' => 'guru_mapel_ruangan', 'password' => Hash::make('rahasia123'), 'access' => 'guru']);
        $guruMapel = Guru::create(['id_login' => $guruMapelUser->uuid, 'nama' => 'Guru Mapel', 'nik' => '9111111111', 'jk' => 'L', 'face_descriptor' => [0.1, 0.2]]);
        Ngajar::create(['id_guru' => $guruMapel->uuid, 'id_pelajaran' => $pelajaran->uuid, 'id_kelas' => $kelas->uuid]);
        Ngajar::create(['id_guru' => $guruMapel->uuid, 'id_pelajaran' => $pelajaran->uuid, 'id_kelas' => $kelasLain->uuid]);

        $this->guruBebas = User::create(['username' => 'guru_bebas_ruangan', 'password' => Hash::make('rahasia123'), 'access' => 'guru']);
        Guru::create(['id_login' => $this->guruBebas->uuid, 'nama' => 'Guru Bebas', 'nik' => '9222222222', 'jk' => 'L', 'face_descriptor' => [0.1, 0.2]]);

        $this->paket = UjianPaket::create([
            'nama' => 'PAS', 'jenis' => 'pas', 'created_by' => $this->admin->uuid,
            'tanggal_mulai' => now()->subDay()->toDateString(), 'tanggal_selesai' => now()->addDay()->toDateString(),
        ]);
        $this->ujian = Ujian::create([
            'id_pelajaran' => $pelajaran->uuid, 'created_by' => $guruMapelUser->uuid, 'id_ujian_paket' => $this->paket->uuid,
            'judul' => 'PAS Matematika', 'jenis' => 'pas', 'target_nilai' => 'pas', 'durasi_menit' => 60, 'status' => 'published',
        ]);
        $soal = UjianSoal::create(['id_ujian' => $this->ujian->uuid, 'tipe' => 'mcq', 'teks_soal' => '?', 'poin' => 10, 'urutan' => 1]);
        UjianSoalOpsi::create(['id_soal' => $soal->uuid, 'teks_opsi' => 'A', 'is_benar' => true, 'urutan' => 1]);
        UjianSoalOpsi::create(['id_soal' => $soal->uuid, 'teks_opsi' => 'B', 'is_benar' => false, 'urutan' => 2]);
        UjianKelas::create(['id_ujian' => $this->ujian->uuid, 'id_kelas' => $kelas->uuid, 'token_masuk' => 'RUANGTOKEN']);
        UjianKelas::create(['id_ujian' => $this->ujian->uuid, 'id_kelas' => $kelasLain->uuid, 'token_masuk' => 'RUANGTOKEN2']);

        $this->sesi = UjianSesi::create([
            'id_ujian_paket' => $this->paket->uuid, 'tanggal' => now()->toDateString(),
            'jam_mulai' => '00:00', 'jam_selesai' => '23:59',
        ]);
        UjianJadwal::create([
            'id_ujian_paket' => $this->paket->uuid, 'id_ujian' => $this->ujian->uuid, 'id_sesi' => $this->sesi->uuid,
            'tanggal' => now()->toDateString(), 'jam_mulai' => '00:00', 'jam_selesai' => '23:59',
        ]);

        $this->ruangan = UjianRuangan::create(['id_ujian_paket' => $this->paket->uuid, 'nama' => 'Ruang 1']);

        $this->siswaUser = User::create(['username' => 'siswa_ruangan_monitor', 'password' => Hash::make('rahasia123'), 'access' => 'siswa']);
        $siswa = Siswa::create(['id_login' => $this->siswaUser->uuid, 'id_kelas' => $kelas->uuid, 'nama' => 'Siswa Ruangan Monitor', 'nis' => '7301', 'jk' => 'L', 'face_descriptor' => [0.1, 0.2]]);
        $this->ruangan->peserta()->create(['id_siswa' => $siswa->uuid]);

        $this->actingAs($this->siswaUser)->post(route('ujian.siswa.start', $this->ujian), ['token' => 'RUANGTOKEN'])->assertRedirect();
        $this->attempt = UjianAttempt::where('id_siswa', $this->siswaUser->uuid)->firstOrFail();
        // Guru bebas memindai QR ruangan dulu (klaim pengawas, anti-curang #5) sebelum bisa mengawasi.
        $this->actingAs($this->guruBebas)->get(\App\Support\KlaimPengawas::urlScan($this->ruangan));
        UjianBeritaAcara::query()->delete(); // scan membuat BA otomatis; tiap tes menyiapkan BA sendiri

        // Siswa lain, kelas LAIN, ujian & token SAMA — TAPI tidak dimasukkan ke roster ruangan ini.
        $siswaLuarUser = User::create(['username' => 'siswa_luar_roster', 'password' => Hash::make('rahasia123'), 'access' => 'siswa']);
        $this->siswaLuarRoster = Siswa::create(['id_login' => $siswaLuarUser->uuid, 'id_kelas' => $kelasLain->uuid, 'nama' => 'Siswa Luar Roster', 'nis' => '7401', 'jk' => 'L', 'face_descriptor' => [0.1, 0.2]]);
        $this->actingAs($siswaLuarUser)->post(route('ujian.siswa.start', $this->ujian), ['token' => 'RUANGTOKEN2'])->assertRedirect();
        $this->attemptLuarRoster = UjianAttempt::where('id_siswa', $siswaLuarUser->uuid)->firstOrFail();
    }

    public function test_guru_bebas_bisa_buka_kunci_siswa_di_roster_ruangan_asal_ada_jadwal_hari_ini(): void
    {
        $this->attempt->update(['dikunci' => true]);

        $this->actingAs($this->guruBebas)
            ->post(route('ujian.ruangan.bukaKunci', [$this->ruangan, $this->attempt]))
            ->assertRedirect();

        $this->attempt->refresh();
        $this->assertFalse($this->attempt->dikunci);
        $this->assertDatabaseHas('ujian_pelanggaran', ['id_attempt' => $this->attempt->uuid, 'tipe' => 'reset_oleh_pengawas']);
    }

    /** Bukti isolasi otorisasi: guru bebas (tak mengajar mapel ini sama sekali) TETAP ditolak di halaman monitor ujian LAMA yg berbasis `manage()`, walau boleh masuk monitor ruangan. */
    public function test_guru_tanpa_relasi_mapel_tetap_ditolak_di_monitor_ujian_lama(): void
    {
        $this->actingAs($this->guruBebas)->get(route('ujian.monitor.index', $this->ujian))->assertForbidden();
        $this->actingAs($this->guruBebas)->post(route('ujian.monitor.unlock', [$this->ujian, $this->attempt]))->assertForbidden();
    }

    public function test_guru_ditolak_di_semua_aksi_ruangan_kalau_belum_ada_jadwal_hari_ini(): void
    {
        $paketLain = UjianPaket::create(['nama' => 'Paket Tanpa Jadwal', 'jenis' => 'pas', 'created_by' => $this->admin->uuid]);
        $ruanganTanpaJadwal = UjianRuangan::create(['id_ujian_paket' => $paketLain->uuid, 'nama' => 'Ruang Kosong']);

        $this->actingAs($this->guruBebas)->get(route('ujian.ruangan.monitor', $ruanganTanpaJadwal))->assertForbidden();
        $this->actingAs($this->guruBebas)->getJson(route('ujian.ruangan.poll', $ruanganTanpaJadwal))->assertForbidden();
        // $this->sesi dipakai cuma sbg model binding valid (bukan milik ruangan ini) — authorize('awasi')
        // gagal LEBIH DULU krn ruanganTanpaJadwal memang tak py jadwal sama sekali hari ini.
        $this->actingAs($this->guruBebas)->post(route('ujian.ruangan.sesi.simpan', [$ruanganTanpaJadwal, $this->sesi]), ['id_ujian' => [], 'hadir' => []])->assertForbidden();
    }

    public function test_buka_kunci_siswa_di_luar_roster_ruangan_ditolak(): void
    {
        $this->attemptLuarRoster->update(['dikunci' => true]);

        $this->actingAs($this->guruBebas)
            ->post(route('ujian.ruangan.bukaKunci', [$this->ruangan, $this->attemptLuarRoster]))
            ->assertNotFound();

        $this->assertTrue($this->attemptLuarRoster->fresh()->dikunci, 'Attempt siswa di luar roster tidak boleh ikut terbuka kuncinya.');
    }

    /** Temuan LOW 05-12-2026: siswa peserta ruangan, tapi attempt-nya ujian DI LUAR paket ruangan → ditolak. */
    public function test_buka_kunci_attempt_ujian_di_luar_paket_ruangan_ditolak(): void
    {
        $ujianLuar = Ujian::create([
            'id_pelajaran' => $this->ujian->id_pelajaran, 'created_by' => $this->ujian->created_by,
            'judul' => 'Harian di luar paket', 'jenis' => 'harian', 'target_nilai' => 'harian', 'durasi_menit' => 60, 'status' => 'published',
        ]);
        $soal = UjianSoal::create(['id_ujian' => $ujianLuar->uuid, 'tipe' => 'mcq', 'teks_soal' => '?', 'poin' => 10, 'urutan' => 1]);
        UjianSoalOpsi::create(['id_soal' => $soal->uuid, 'teks_opsi' => 'A', 'is_benar' => true, 'urutan' => 1]);
        UjianKelas::create(['id_ujian' => $ujianLuar->uuid, 'id_kelas' => $this->attempt->ujianKelas->id_kelas, 'token_masuk' => 'LUARPAKET']);
        $this->actingAs($this->siswaUser)->post(route('ujian.siswa.start', $ujianLuar), ['token' => 'LUARPAKET'])->assertRedirect();
        $attemptLuar = UjianAttempt::where('id_siswa', $this->siswaUser->uuid)->where('uuid', '!=', $this->attempt->uuid)->firstOrFail();
        $attemptLuar->update(['dikunci' => true]);

        $this->actingAs($this->guruBebas)
            ->post(route('ujian.ruangan.bukaKunci', [$this->ruangan, $attemptLuar]))
            ->assertNotFound();

        $this->assertTrue($attemptLuar->fresh()->dikunci, 'Ujian di luar paket ruangan tidak boleh dibuka pengawas ruangan ini.');
    }

    public function test_poll_mengembalikan_status_attempt_peserta_roster(): void
    {
        $res = $this->actingAs($this->guruBebas)->getJson(route('ujian.ruangan.poll', $this->ruangan));
        $res->assertOk();
        $res->assertJsonPath('peserta.0.nama', 'Siswa Ruangan Monitor');
        $res->assertJsonPath('peserta.0.status', 'in_progress');
        $res->assertJsonPath('peserta.0.attempt_uuid', $this->attempt->uuid);
    }

    public function test_poll_hanya_memuat_kolom_siswa_attempt_dan_pelanggaran_yang_ditampilkan(): void
    {
        \App\Models\UjianPelanggaran::create(['id_attempt' => $this->attempt->uuid, 'id_siswa' => $this->attempt->id_siswa, 'tipe' => 'ganti_tab']);
        $sql = [];
        \Illuminate\Support\Facades\DB::listen(function ($q) use (&$sql) {
            $sql[] = $q->sql;
        });

        $res = $this->actingAs($this->guruBebas)->getJson(route('ujian.ruangan.poll', $this->ruangan))->assertOk();
        $res->assertJsonPath('peserta.0.nama', 'Siswa Ruangan Monitor');
        $res->assertJsonPath('peserta.0.pelanggaran', 1);

        // Data wajah, kontak orang tua & urutan soal/opsi (JSON besar) tak ikut dimuat tiap poll.
        foreach (['siswa', 'ujian_attempts', 'ujian_pelanggaran'] as $tabel) {
            $this->assertEmpty(preg_grep('/select \* from "' . $tabel . '"/', $sql), "select * from {$tabel}");
        }
    }

    /** Query yg sama persis (SQL + binding) tak boleh berulang dlm satu permintaan, termasuk saat cache kosong. */
    public function test_monitor_dan_poll_tanpa_query_berulang(): void
    {
        UjianBeritaAcara::create(['id_ruangan' => $this->ruangan->uuid, 'id_sesi' => $this->sesi->uuid, 'tanggal' => now()->toDateString()])
            ->ujianList()->attach($this->ujian->uuid);
        $sql = [];
        \Illuminate\Support\Facades\DB::listen(function ($q) use (&$sql) {
            $sql[] = $q->sql . ' | ' . json_encode($q->bindings);
        });

        foreach (['monitor', 'poll', 'monitor', 'poll'] as $i => $halaman) {
            if ($i === 0) { // cache token kosong (klaim pengawas hasil scan tetap ada)
                \Illuminate\Support\Facades\Cache::forget('ujian_ruangan_token_hari_ini_' . $this->ruangan->uuid . '_' . now()->toDateString());
            }
            $sql = [];
            $this->actingAs($this->guruBebas)->get(route('ujian.ruangan.' . $halaman, $this->ruangan))->assertOk();
            $this->assertSame([], array_keys(array_filter(array_count_values($sql), fn ($n) => $n > 1)), "{$halaman} ke-{$i}");
        }
    }

    public function test_guru_bebas_bisa_simpan_daftar_hadir(): void
    {
        $siswa = Siswa::where('id_login', $this->siswaUser->uuid)->firstOrFail();

        $this->actingAs($this->guruBebas)->post(route('ujian.ruangan.sesi.simpan', [$this->ruangan, $this->sesi]), [
            'id_ujian' => [$this->ujian->uuid],
            'hadir' => [
                ['id_siswa' => $siswa->uuid, 'status' => 'hadir', 'keterangan' => null],
            ],
        ])->assertRedirect();

        $this->assertDatabaseHas('ujian_daftar_hadir', [
            'id_ruangan' => $this->ruangan->uuid, 'id_siswa' => $siswa->uuid, 'id_sesi' => $this->sesi->uuid, 'status' => 'hadir',
        ]);
    }

    public function test_hadir_utk_siswa_di_luar_roster_diabaikan(): void
    {
        $this->actingAs($this->guruBebas)->post(route('ujian.ruangan.sesi.simpan', [$this->ruangan, $this->sesi]), [
            'id_ujian' => [$this->ujian->uuid],
            'hadir' => [
                ['id_siswa' => $this->siswaLuarRoster->uuid, 'status' => 'hadir', 'keterangan' => null],
            ],
        ])->assertRedirect();

        $this->assertDatabaseMissing('ujian_daftar_hadir', ['id_siswa' => $this->siswaLuarRoster->uuid]);
    }

    public function test_guru_bebas_bisa_simpan_berita_acara(): void
    {
        $this->actingAs($this->guruBebas)->post(route('ujian.ruangan.sesi.simpan', [$this->ruangan, $this->sesi]), [
            'id_ujian' => [$this->ujian->uuid],
            'jam_mulai_aktual' => '08:05',
            'jam_selesai_aktual' => '10:00',
            'jumlah_hadir' => 1,
            'jumlah_tidak_hadir' => 0,
            'catatan_kejadian' => 'Tidak ada kejadian khusus.',
            'hadir' => [],
        ])->assertRedirect();

        $ba = \App\Models\UjianBeritaAcara::where('id_ruangan', $this->ruangan->uuid)->where('id_sesi', $this->sesi->uuid)->firstOrFail();
        $this->assertSame(1, $ba->jumlah_hadir);
        $this->assertSame('Tidak ada kejadian khusus.', $ba->catatan_kejadian);
        $this->assertTrue($ba->ujianList->contains('uuid', $this->ujian->uuid), 'Mapel yg dicentang harus tercatat di pivot ujianList.');
    }

    /** Multi-mapel dicentang sekaligus (checkbox) -> SATU dokumen Berita Acara gabungan, bukan banyak dokumen terpisah. */
    public function test_guru_centang_multi_mapel_tersimpan_sbg_satu_berita_acara_gabungan(): void
    {
        $pelajaranKedua = Pelajaran::create(['nama' => 'IPA', 'kkm' => 75]);
        $ujianKedua = Ujian::create([
            'id_pelajaran' => $pelajaranKedua->uuid, 'created_by' => $this->admin->uuid, 'id_ujian_paket' => $this->paket->uuid,
            'judul' => 'PAS IPA', 'jenis' => 'pas', 'target_nilai' => 'pas', 'durasi_menit' => 60, 'status' => 'published',
        ]);
        UjianJadwal::create([
            'id_ujian_paket' => $this->paket->uuid, 'id_ujian' => $ujianKedua->uuid, 'id_sesi' => $this->sesi->uuid,
            'tanggal' => now()->toDateString(), 'jam_mulai' => '00:00', 'jam_selesai' => '23:59',
        ]);

        $this->actingAs($this->guruBebas)->post(route('ujian.ruangan.sesi.simpan', [$this->ruangan, $this->sesi]), [
            'id_ujian' => [$this->ujian->uuid, $ujianKedua->uuid], 'catatan_kejadian' => 'Sesi gabungan.', 'hadir' => [],
        ])->assertRedirect();

        $ba = \App\Models\UjianBeritaAcara::where('id_ruangan', $this->ruangan->uuid)->where('id_sesi', $this->sesi->uuid)->firstOrFail();
        $this->assertCount(1, \App\Models\UjianBeritaAcara::where('id_ruangan', $this->ruangan->uuid)->where('id_sesi', $this->sesi->uuid)->get(), 'Harus satu dokumen gabungan, bukan dua terpisah.');
        $this->assertSame(2, $ba->ujianList()->count());
        $this->assertTrue($ba->ujianList->contains('uuid', $this->ujian->uuid));
        $this->assertTrue($ba->ujianList->contains('uuid', $ujianKedua->uuid));
    }

    /** Bug report FL: berita acara berdasarkan SESI, bukan cuma "pilih guru scan" — auto-fill pengawas dari scan diuji terpisah di UjianRuanganScanTest. */
    public function test_guru_bisa_pilih_pengawas_manual_di_form_berita_acara(): void
    {
        $guruLain = Guru::create(['id_login' => User::create(['username' => 'guru_pengawas_manual', 'password' => Hash::make('rahasia123'), 'access' => 'guru'])->uuid, 'nama' => 'Guru Pengawas Manual', 'nik' => '9777777777', 'jk' => 'L', 'face_descriptor' => [0.1, 0.2]]);

        $this->actingAs($this->guruBebas)->post(route('ujian.ruangan.sesi.simpan', [$this->ruangan, $this->sesi]), [
            'id_ujian' => [$this->ujian->uuid],
            'id_guru_pengawas' => $guruLain->uuid,
            'catatan_kejadian' => 'Diisi manual.',
            'hadir' => [],
        ])->assertRedirect();

        $this->assertDatabaseHas('ujian_berita_acara', [
            'id_ruangan' => $this->ruangan->uuid, 'id_sesi' => $this->sesi->uuid, 'id_guru_pengawas' => $guruLain->uuid,
        ]);
    }

    public function test_simpan_berita_acara_sesi_yang_tak_terjadwal_hari_ini_ditolak(): void
    {
        $ujianLain = Ujian::create([
            'id_pelajaran' => Pelajaran::create(['nama' => 'IPS', 'kkm' => 75])->uuid, 'created_by' => $this->admin->uuid,
            'judul' => 'Ujian Tak Terjadwal', 'jenis' => 'pas', 'target_nilai' => 'pas', 'durasi_menit' => 60,
        ]);

        $this->actingAs($this->guruBebas)->post(route('ujian.ruangan.sesi.simpan', [$this->ruangan, $this->sesi]), [
            'id_ujian' => [$ujianLain->uuid], 'catatan_kejadian' => 'Coba injeksi mapel asing.', 'hadir' => [],
        ])->assertSessionHasErrors('id_ujian.0');

        $this->assertDatabaseMissing('ujian_berita_acara_ujian', ['id_ujian' => $ujianLain->uuid]);
    }

    public function test_cetak_pdf_berita_acara_render_tanpa_error(): void
    {
        $this->actingAs($this->guruBebas)->post(route('ujian.ruangan.sesi.simpan', [$this->ruangan, $this->sesi]), [
            'id_ujian' => [$this->ujian->uuid], 'jumlah_hadir' => 1, 'jumlah_tidak_hadir' => 0,
            'catatan_kejadian' => 'Aman terkendali.', 'hadir' => [],
        ]);
        $ba = \App\Models\UjianBeritaAcara::where('id_ruangan', $this->ruangan->uuid)->where('id_sesi', $this->sesi->uuid)->firstOrFail();

        $res = $this->actingAs($this->guruBebas)->get(route('ujian.ruangan.beritaAcara.cetak', [$this->ruangan, $ba]));
        $res->assertOk();
        $this->assertSame('application/pdf', $res->headers->get('Content-Type'));
    }

    public function test_cetak_pdf_daftar_hadir_render_tanpa_error(): void
    {
        $res = $this->actingAs($this->guruBebas)->get(route('ujian.ruangan.sesi.hadir.cetak', [$this->ruangan, $this->sesi]));
        $res->assertOk();
        $this->assertSame('application/pdf', $res->headers->get('Content-Type'));
    }

    public function test_simpan_berita_acara_dua_kali_di_hari_sama_memperbarui_bukan_dobel(): void
    {
        $this->actingAs($this->guruBebas)->post(route('ujian.ruangan.sesi.simpan', [$this->ruangan, $this->sesi]), ['id_ujian' => [$this->ujian->uuid], 'catatan_kejadian' => 'Draf awal.', 'hadir' => []]);
        $this->actingAs($this->guruBebas)->post(route('ujian.ruangan.sesi.simpan', [$this->ruangan, $this->sesi]), ['id_ujian' => [$this->ujian->uuid], 'catatan_kejadian' => 'Draf final.', 'hadir' => []]);

        $this->assertSame(1, \App\Models\UjianBeritaAcara::where('id_ruangan', $this->ruangan->uuid)->where('id_sesi', $this->sesi->uuid)->count());
        $this->assertDatabaseHas('ujian_berita_acara', ['id_ruangan' => $this->ruangan->uuid, 'id_sesi' => $this->sesi->uuid, 'catatan_kejadian' => 'Draf final.']);
    }

    public function test_halaman_monitor_render_tanpa_error_utk_guru_bebas(): void
    {
        $this->actingAs($this->guruBebas)->get(route('ujian.ruangan.monitor', $this->ruangan))
            ->assertOk()
            ->assertSee($this->ruangan->nama)
            ->assertSee('Siswa Ruangan Monitor');
    }

    /**
     * Bug report FL (revisi): token di pemantauan HARUS tampilkan SELURUH tingkat & mapel
     * yg ujian hari itu di paket ini — bukan cuma kelas yg kebetulan jadi peserta ruangan
     * ini. Tambah kelas tingkat 8 (di luar roster ruangan ini sama sekali) dgn token beda —
     * harus tetap ikut muncul, dikelompokkan per tingkat.
     */
    /** Keputusan FL 13-12-2026: token ruangan dicabut — pemantauan hanya menampilkan token per mapel. */
    public function test_halaman_monitor_hanya_menampilkan_token_mapel_tanpa_token_ruangan(): void
    {
        $this->actingAs($this->guruBebas)->get(route('ujian.ruangan.monitor', $this->ruangan))
            ->assertOk()
            ->assertSee('Token Ujian Hari Ini')
            ->assertSee('RUANGTOKEN')
            ->assertDontSee('Token Masuk Ruangan Ini')
            ->assertDontSee('Token cadangan');
    }

    /**
     * Bug report FL (revisi): token di pemantauan HARUS tampilkan SELURUH tingkat & mapel
     * yg ujian hari itu di paket ini — bukan cuma kelas yg kebetulan jadi peserta ruangan
     * ini. Tambah kelas tingkat 8 (di luar roster ruangan ini sama sekali) dgn token beda —
     * harus tetap ikut muncul, dikelompokkan per tingkat.
     */
    public function test_halaman_monitor_menampilkan_token_seluruh_tingkat_bukan_cuma_roster_ruangan(): void
    {
        $kelas8 = Kelas::create(['tingkat' => 8, 'kelas' => 'C']);
        UjianKelas::create(['id_ujian' => $this->ujian->uuid, 'id_kelas' => $kelas8->uuid, 'token_masuk' => 'TOKENTINGKAT8']);

        $this->actingAs($this->guruBebas)->get(route('ujian.ruangan.monitor', $this->ruangan))
            ->assertOk()
            ->assertSee('Token Ujian Hari Ini')
            ->assertSee('RUANGTOKEN')
            ->assertSee('TOKENTINGKAT8')
            ->assertSee('Kelas 8');
    }

    /**
     * Permintaan FL 30-11-2026: kartu token "Pendidikan Agama dan Budi Pekerti" muncul 5x tanpa
     * beda, padahal ujiannya dibagi Islam/Buddha/Kristen. Sekarang: satu kartu per mapel; mapel
     * yg py beberapa varian ujian dipecah per varian dgn nama variannya (dari judul ujian).
     */
    public function test_kartu_token_dipecah_per_varian_agama_dan_digabung_per_mapel(): void
    {
        $k7 = Kelas::where('tingkat', 7)->where('kelas', 'A')->firstOrFail();
        $k8 = Kelas::create(['tingkat' => 8, 'kelas' => 'A']);
        $agama = Pelajaran::create(['nama' => 'Pendidikan Agama dan Budi Pekerti', 'kkm' => 75]);
        $inggris = Pelajaran::create(['nama' => 'Bahasa Inggris', 'kkm' => 75]);

        $this->buatUjianTerjadwal($agama, 'PAS001 - Pendidikan Agama Buddha Kelas 7', [[$k7, 'BUDDHA7']]);
        $this->buatUjianTerjadwal($agama, 'PAS002 - Pendidikan Agama Buddha Kelas 8', [[$k8, 'BUDDHA8']]);
        $this->buatUjianTerjadwal($agama, 'PAS004 - Pendidikan Agama Kristen', [[$k7, 'KRISTEN7'], [$k8, 'KRISTEN8']]);
        $this->buatUjianTerjadwal($agama, 'PAS005 - Pendidikan Agama Islam', [[$k7, 'ISLAM7'], [$k8, 'ISLAM8']]);
        $this->buatUjianTerjadwal($inggris, 'PAS021 - Bahasa Inggris Kelas 7', [[$k7, 'INGGRIS7']]);
        $this->buatUjianTerjadwal($inggris, 'PAS022 - Bahasa Inggris Kelas 8', [[$k8, 'INGGRIS8']]);

        $res = $this->actingAs($this->guruBebas)->get(route('ujian.ruangan.monitor', $this->ruangan));
        $res->assertOk();
        $html = $res->getContent();

        // Agama: 3 kartu bernama varian, token per tingkat terkumpul di kartu variannya.
        $res->assertSeeInOrder(['Pendidikan Agama Buddha', 'BUDDHA7', 'BUDDHA8'], false);
        $res->assertSeeInOrder(['Pendidikan Agama Islam', 'ISLAM7', 'ISLAM8'], false);
        $res->assertSeeInOrder(['Pendidikan Agama Kristen', 'KRISTEN7', 'KRISTEN8'], false);
        $this->assertSame(0, substr_count($html, '>Pendidikan Agama dan Budi Pekerti</p>'), 'nama mapel umum tak boleh muncul sbg kartu token');

        // Bahasa Inggris (cuma 1 varian): SATU kartu bernama mapel, kelas 7 & 8 di dalamnya.
        $this->assertSame(1, substr_count($html, '>Bahasa Inggris</p>'));
        $res->assertSeeInOrder(['Bahasa Inggris', 'INGGRIS7', 'INGGRIS8'], false);
        // Mapel tanpa varian dari setUp tetap pakai nama mapelnya.
        $res->assertSee('RUANGTOKEN');
    }

    /**
     * Permintaan FL 30-11-2026: daftar hadir default "-" (bukan Alpa) sampai siswa scan. Dulu
     * default Alpa ikut TERSIMPAN saat BA disimpan, dan scan QR tak menimpa status yg sudah ada
     * → siswa yg scan belakangan tetap tercatat alpa.
     */
    public function test_daftar_hadir_default_strip_tak_tersimpan_alpa_lalu_hadir_setelah_scan(): void
    {
        $userBelumScan = User::create(['username' => 'siswa_belum_scan', 'password' => Hash::make('rahasia123'), 'access' => 'siswa']);
        $kelas7A = Kelas::where('tingkat', 7)->where('kelas', 'A')->firstOrFail();
        $siswaBelumScan = Siswa::create(['id_login' => $userBelumScan->uuid, 'id_kelas' => $kelas7A->uuid, 'nama' => 'Siswa Belum Scan', 'nis' => '7302', 'jk' => 'P', 'face_descriptor' => [0.1, 0.2]]);
        $this->ruangan->peserta()->create(['id_siswa' => $siswaBelumScan->uuid]);

        $res = $this->actingAs($this->guruBebas)->get(route('ujian.ruangan.monitor', $this->ruangan));
        $res->assertOk();
        // Siswa setUp sudah mulai ujian → Hadir otomatis; siswa baru belum apa-apa → "-".
        $this->assertSame(1, substr_count($res->getContent(), '<option value="" selected>-</option>'));
        $res->assertDontSee('<option value="alpa" selected>', false);

        // BA disimpan saat siswa itu masih "-" → TAK ada baris daftar hadir (bukan alpa).
        $this->actingAs($this->guruBebas)->post(route('ujian.ruangan.sesi.simpan', [$this->ruangan, $this->sesi]), [
            'id_ujian' => [$this->ujian->uuid], 'jumlah_hadir' => 1, 'jumlah_tidak_hadir' => 1,
            'hadir' => [['id_siswa' => $siswaBelumScan->uuid, 'status' => '', 'keterangan' => '']],
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('ujian_daftar_hadir', ['id_siswa' => $siswaBelumScan->uuid]);

        // Siswa datang belakangan & scan QR ruangan → tercatat Hadir.
        $this->actingAs($userBelumScan)->get(route('ujian.ruangan.scan', $this->ruangan))->assertOk();
        $this->assertDatabaseHas('ujian_daftar_hadir', [
            'id_siswa' => $siswaBelumScan->uuid, 'id_sesi' => $this->sesi->uuid, 'status' => 'hadir',
        ]);

        // Sudah tercatat → opsi "-" tak ditawarkan lagi utknya.
        $res2 = $this->actingAs($this->guruBebas)->get(route('ujian.ruangan.monitor', $this->ruangan));
        $this->assertSame(0, substr_count($res2->getContent(), '<option value="" selected>-</option>'));
    }

    /**
     * Permintaan FL 01-12-2026: Jumlah Hadir/Tidak Hadir di form BA monitor ruangan ikut berubah
     * otomatis saat status siswa di Daftar Hadir diubah. Logika hitungnya JS (kehadiranBa), jadi
     * di sini dipastikan pemasangannya: form terhubung & setiap baris diberi tanda peserta sesi.
     */
    public function test_form_ba_monitor_menghitung_ulang_jumlah_hadir_dari_daftar_hadir(): void
    {
        // Siswa kelas yg TIDAK diujikan sesi ini → baris ada, tapi tak ikut dihitung.
        $kelasLain = Kelas::create(['tingkat' => 9, 'kelas' => 'Z']);
        $userLain = User::create(['username' => 'siswa_kelas_tak_ikut', 'password' => Hash::make('rahasia123'), 'access' => 'siswa']);
        $siswaLain = Siswa::create(['id_login' => $userLain->uuid, 'id_kelas' => $kelasLain->uuid, 'nama' => 'Siswa Tak Ikut', 'nis' => '9901', 'jk' => 'L', 'face_descriptor' => [0.1, 0.2]]);
        $this->ruangan->peserta()->create(['id_siswa' => $siswaLain->uuid]);

        $res = $this->actingAs($this->guruBebas)->get(route('ujian.ruangan.monitor', $this->ruangan));
        $res->assertOk();
        $res->assertSee('x-data="kehadiranBa(1)"', false); // 1 peserta seharusnya (kelas 7A)
        $res->assertSee('@change="cekPerubahan($event, $el)"', false);
        $res->assertSee('function kehadiranBa(seharusnya)', false);
        $res->assertSee('ikut berubah saat status siswa diubah');
        $html = $res->getContent();
        // Atribut pada <select> (diakhiri ">") — bukan teks selector di kode JS-nya.
        $this->assertSame(1, substr_count($html, 'data-eligible="1">'), 'hanya siswa kelas 7A yg dihitung');
        $this->assertSame(1, substr_count($html, 'data-eligible="0">'), 'siswa kelas lain tak dihitung');
    }

    public function test_status_daftar_hadir_tetap_bisa_diisi_manual(): void
    {
        $this->actingAs($this->guruBebas)->post(route('ujian.ruangan.sesi.simpan', [$this->ruangan, $this->sesi]), [
            'id_ujian' => [$this->ujian->uuid],
            'hadir' => [['id_siswa' => $this->siswaUser->siswa?->uuid ?? Siswa::where('id_login', $this->siswaUser->uuid)->value('uuid'), 'status' => 'sakit', 'keterangan' => 'Demam']],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertDatabaseHas('ujian_daftar_hadir', ['id_sesi' => $this->sesi->uuid, 'status' => 'sakit', 'keterangan' => 'Demam']);

        // Status tak dikenal tetap ditolak.
        $this->actingAs($this->guruBebas)->post(route('ujian.ruangan.sesi.simpan', [$this->ruangan, $this->sesi]), [
            'id_ujian' => [$this->ujian->uuid],
            'hadir' => [['id_siswa' => Siswa::where('id_login', $this->siswaUser->uuid)->value('uuid'), 'status' => 'bolos']],
        ])->assertSessionHasErrors('hadir.0.status');
    }

    /** Ujian terjadwal HARI INI di sesi setUp, dgn mapel & judul bebas (utk uji kartu token). */
    private function buatUjianTerjadwal(Pelajaran $pelajaran, string $judul, array $tokenPerKelas): Ujian
    {
        $ujian = Ujian::create([
            'id_pelajaran' => $pelajaran->uuid, 'created_by' => $this->admin->uuid, 'id_ujian_paket' => $this->paket->uuid,
            'judul' => $judul, 'jenis' => 'pas', 'target_nilai' => 'pas', 'durasi_menit' => 60, 'status' => 'published',
        ]);
        foreach ($tokenPerKelas as [$kelas, $token]) {
            UjianKelas::create(['id_ujian' => $ujian->uuid, 'id_kelas' => $kelas->uuid, 'token_masuk' => $token]);
        }
        UjianJadwal::create([
            'id_ujian_paket' => $this->paket->uuid, 'id_ujian' => $ujian->uuid, 'id_sesi' => $this->sesi->uuid,
            'tanggal' => now()->toDateString(), 'jam_mulai' => '00:00', 'jam_selesai' => '23:59',
        ]);

        return $ujian;
    }

    public function test_nama_varian_ujian_dari_judul(): void
    {
        $kasus = [
            'PAS001 - Pendidikan Agama Buddha Kelas 7' => 'Pendidikan Agama Buddha',
            'PAS005 - Pendidikan Agama Islam'          => 'Pendidikan Agama Islam',
            'PTS-02: Matematika Kelas VIII'            => 'Matematika',
            'PAS Matematika'                           => 'PAS Matematika',
            'Bab 1 - Pecahan'                          => 'Bab 1 - Pecahan',
            'Bahasa Inggris (Kelas 9)'                 => 'Bahasa Inggris',
        ];
        foreach ($kasus as $judul => $harapan) {
            $this->assertSame($harapan, (new Ujian(['judul' => $judul]))->namaVarian(), $judul);
        }
    }

    private function buatGuru(string $username, string $nama, string $nik): Guru
    {
        $user = User::create(['username' => $username, 'password' => Hash::make('rahasia123'), 'access' => 'guru']);

        return Guru::create(['id_login' => $user->uuid, 'nama' => $nama, 'nik' => $nik, 'jk' => 'L', 'face_descriptor' => [0.1, 0.2]]);
    }

    /**
     * Permintaan FL 30-11-2026: nama pengawas di Berita Acara harus BISA DIEDIT — dulu begitu
     * tercatat dari scan QR ruangan, tampil read-only. Sekarang selalu dropdown, pengawas
     * tercatat terpilih otomatis (jadi simpan ulang tanpa menyentuh dropdown tak mengosongkannya).
     */
    public function test_pengawas_tercatat_terpilih_di_dropdown_dan_bisa_diganti(): void
    {
        $guruPengawas = $this->buatGuru('guru_pengawas_tercatat', 'Guru Pengawas Tercatat', '9333300003');
        $guruPengganti = $this->buatGuru('guru_pengawas_pengganti', 'Guru Pengganti', '9333300004');
        UjianBeritaAcara::where('id_ruangan', $this->ruangan->uuid)->delete(); // BA otomatis dari scan di setUp
        UjianBeritaAcara::create([
            'id_ruangan' => $this->ruangan->uuid, 'id_sesi' => $this->sesi->uuid,
            'tanggal' => now()->toDateString(), 'id_guru_pengawas' => $guruPengawas->uuid,
        ]);

        $res = $this->actingAs($this->guruBebas)->get(route('ujian.ruangan.monitor', $this->ruangan));
        $res->assertOk();
        $res->assertDontSee('<input type="hidden" name="id_guru_pengawas"', false); // tak lagi read-only
        $this->assertMatchesRegularExpression('/<option value="' . $guruPengawas->uuid . '"\s+selected>Guru Pengawas Tercatat/', $res->getContent());
        $res->assertSee('bisa diganti bila pengawasnya berbeda');

        // Simpan ulang dgn pilihan bawaan (pengawas tercatat) → tetap.
        $this->actingAs($this->guruBebas)->post(route('ujian.ruangan.sesi.simpan', [$this->ruangan, $this->sesi]), [
            'id_ujian' => [$this->ujian->uuid], 'id_guru_pengawas' => $guruPengawas->uuid, 'catatan_kejadian' => 'Cek ulang.', 'hadir' => [],
        ])->assertRedirect();
        $this->assertDatabaseHas('ujian_berita_acara', ['id_sesi' => $this->sesi->uuid, 'id_guru_pengawas' => $guruPengawas->uuid]);

        // Diganti ke guru lain → tersimpan.
        $this->actingAs($this->guruBebas)->post(route('ujian.ruangan.sesi.simpan', [$this->ruangan, $this->sesi]), [
            'id_ujian' => [$this->ujian->uuid], 'id_guru_pengawas' => $guruPengganti->uuid, 'catatan_kejadian' => 'Ganti pengawas.', 'hadir' => [],
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('ujian_berita_acara', ['id_sesi' => $this->sesi->uuid, 'id_guru_pengawas' => $guruPengganti->uuid]);
    }

    public function test_pengawas_entri_manual_lama_juga_bisa_diganti(): void
    {
        $guruPengawas = $this->buatGuru('guru_pengawas_manual', 'Pengawas Manual Lama', '9333300005');
        $guruPengganti = $this->buatGuru('guru_pengganti_manual', 'Pengganti Manual', '9333300006');
        $ba = $this->buatBaManualLama();
        $ba->update(['id_guru_pengawas' => $guruPengawas->uuid]);

        $res = $this->actingAs($this->guruBebas)->get(route('ujian.ruangan.monitor', $this->ruangan));
        $this->assertMatchesRegularExpression('/<option value="' . $guruPengawas->uuid . '"\s+selected>Pengawas Manual Lama/', $res->getContent());

        $this->actingAs($this->guruBebas)->post(route('ujian.ruangan.beritaAcara.adhoc', [$this->ruangan, $ba]), [
            'id_pelajaran' => $this->ujian->id_pelajaran, 'id_guru_pengawas' => $guruPengganti->uuid, 'hadir' => [],
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('ujian_berita_acara', ['uuid' => $ba->uuid, 'id_guru_pengawas' => $guruPengganti->uuid]);
    }

    /** Daftar guru di-cache 5 menit — pengawas yg belum masuk cache tetap harus terpilih, bukan hilang saat disimpan. */
    public function test_pengawas_di_luar_daftar_guru_tercache_tetap_terpilih(): void
    {
        $guruBaru = $this->buatGuru('guru_pengawas_baru', 'Guru Baru Belum Tercache', '9333300007');
        UjianBeritaAcara::where('id_ruangan', $this->ruangan->uuid)->delete(); // BA otomatis dari scan di setUp
        UjianBeritaAcara::create([
            'id_ruangan' => $this->ruangan->uuid, 'id_sesi' => $this->sesi->uuid,
            'tanggal' => now()->toDateString(), 'id_guru_pengawas' => $guruBaru->uuid,
        ]);
        \Illuminate\Support\Facades\Cache::put('guru_list_ordered', Guru::where('uuid', '!=', $guruBaru->uuid)->orderBy('nama')->get(), 300);

        $res = $this->actingAs($this->guruBebas)->get(route('ujian.ruangan.monitor', $this->ruangan));
        $this->assertMatchesRegularExpression('/<option value="' . $guruBaru->uuid . '"\s+selected>Guru Baru Belum Tercache/', $res->getContent());
    }

    public function test_wajib_scan_qr_hitung_jumlah_hadir_default_dari_scan(): void
    {
        $this->paket->update(['wajib_scan_qr' => true]);
        $this->ruangan->peserta()->create(['id_siswa' => $this->siswaLuarRoster->uuid]);

        $this->actingAs($this->siswaUser)->get(route('ujian.ruangan.scan', $this->ruangan))->assertOk();

        $res = $this->actingAs($this->guruBebas)->get(route('ujian.ruangan.monitor', $this->ruangan));
        $res->assertOk();
        $res->assertViewHas('sesiHariIni', fn ($list) => $list->first()->jumlahHadirDefault === 1);
    }

    public function test_wajib_scan_qr_nonaktif_hitung_jumlah_hadir_default_dari_yang_sudah_mulai_ujian(): void
    {
        // $this->attempt (setUp) sudah dibuat via token TANPA scan sama sekali — paket ini
        // defaultnya wajib_scan_qr=false, jadi "sudah mulai ujian" adalah satu2nya sinyal.
        $res = $this->actingAs($this->guruBebas)->get(route('ujian.ruangan.monitor', $this->ruangan));
        $res->assertOk();
        $res->assertViewHas('sesiHariIni', fn ($list) => $list->first()->jumlahHadirDefault === 1);
    }

    public function test_wajib_scan_qr_aktif_mengabaikan_attempt_tanpa_scan(): void
    {
        // $this->attempt dibuat SEBELUM toggle ini — buktikan mode wajib_scan_qr=true
        // TAK PERNAH melirik UjianAttempt sama sekali, murni dari baris hadir hasil scan.
        $this->paket->update(['wajib_scan_qr' => true]);

        $res = $this->actingAs($this->guruBebas)->get(route('ujian.ruangan.monitor', $this->ruangan));
        $res->assertOk();
        $res->assertViewHas('sesiHariIni', fn ($list) => $list->first()->jumlahHadirDefault === 0);
    }

    /** Entri BA manual LAMA (dibuat sebelum tombolnya dihapus): sesi tanpa jadwal + BA di ruangan ini. */
    private function buatBaManualLama(?UjianRuangan $ruangan = null): UjianBeritaAcara
    {
        $sesiManual = UjianSesi::create([
            'id_ujian_paket' => $this->paket->uuid, 'tanggal' => now()->toDateString(),
            'jam_mulai' => '13:00', 'jam_selesai' => '14:00', 'label' => 'Ad-hoc',
        ]);
        $ba = UjianBeritaAcara::create([
            'id_ruangan' => ($ruangan ?? $this->ruangan)->uuid, 'id_sesi' => $sesiManual->uuid,
            'tanggal' => now()->toDateString(), 'jam_mulai_aktual' => '13:00', 'jam_selesai_aktual' => '14:00',
            'catatan_kejadian' => 'Ditambah manual.',
        ]);
        $ba->ujianList()->sync([$this->ujian->uuid]);

        return $ba;
    }

    /**
     * Permintaan FL 27-11-2026: tombol "Tambah Berita Acara" dihapus — BA otomatis mengikuti
     * sesi terjadwal. Entri manual LAMA tetap tampil seragam (tanpa label ad-hoc) & bisa diedit.
     */
    public function test_tombol_tambah_berita_acara_dihapus_entri_manual_lama_tetap_tampil(): void
    {
        $this->buatBaManualLama();

        $res = $this->actingAs($this->guruBebas)->get(route('ujian.ruangan.monitor', $this->ruangan));
        $res->assertOk();
        $res->assertDontSee('Tambah Berita Acara');
        $res->assertDontSee("modalTerbuka = 'adhoc-new'", false);
        $res->assertDontSee('Berita Acara Baru');
        $res->assertDontSee('Ad-hoc');
        $res->assertDontSee('AD-HOC');
        // Mapel yg sama muncul dua kali (sesi terjadwal + entri manual lama) — keduanya bisa diedit.
        $res->assertSee('Matematika');
        $res->assertSee('Edit Berita Acara');
    }

    public function test_membuat_berita_acara_manual_baru_ditolak_tanpa_membuat_sesi(): void
    {
        $jumlahSesi = UjianSesi::count();

        // Tab lama yg masih menampilkan modal "Berita Acara Baru" lalu submit.
        $this->actingAs($this->guruBebas)
            ->from(route('ujian.ruangan.monitor', $this->ruangan))
            ->post(route('ujian.ruangan.beritaAcara.adhoc', $this->ruangan), [
                'id_ujian' => [$this->ujian->uuid], 'jam_mulai_aktual' => '13:00', 'jam_selesai_aktual' => '14:00',
                'catatan_kejadian' => 'Coba tambah manual.', 'hadir' => [],
            ])
            ->assertRedirect(route('ujian.ruangan.monitor', $this->ruangan))
            ->assertSessionHas('error');

        $this->assertSame($jumlahSesi, UjianSesi::count(), 'Tak boleh ada sesi tanpa jadwal baru (sumber baris "Tanpa Jadwal" di Rekap).');
        $this->assertDatabaseMissing('ujian_berita_acara', ['catatan_kejadian' => 'Coba tambah manual.']);
    }

    public function test_entri_manual_lama_tetap_bisa_diedit_tapi_tidak_dari_ruangan_lain(): void
    {
        $ba = $this->buatBaManualLama();

        $this->actingAs($this->guruBebas)->post(route('ujian.ruangan.beritaAcara.adhoc', [$this->ruangan, $ba]), [
            'id_pelajaran' => $this->ujian->id_pelajaran, 'jam_mulai_aktual' => '13:00', 'jam_selesai_aktual' => '14:30',
            'catatan_kejadian' => 'Sudah dikoreksi.', 'hadir' => [],
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('ujian_berita_acara', ['uuid' => $ba->uuid, 'catatan_kejadian' => 'Sudah dikoreksi.']);

        // BA milik ruangan lain tak boleh diedit lewat URL ruangan ini.
        $ruangLain = UjianRuangan::create(['id_ujian_paket' => $this->paket->uuid, 'nama' => 'Ruang Lain']);
        $baLain = $this->buatBaManualLama($ruangLain);
        $this->actingAs($this->guruBebas)->post(route('ujian.ruangan.beritaAcara.adhoc', [$this->ruangan, $baLain]), [
            'id_pelajaran' => $this->ujian->id_pelajaran, 'catatan_kejadian' => 'Diubah dari ruangan salah.', 'hadir' => [],
        ])->assertNotFound();
        $this->assertDatabaseHas('ujian_berita_acara', ['uuid' => $baLain->uuid, 'catatan_kejadian' => 'Ditambah manual.']);
    }

    /** Ujian tambahan di paket yg sama (tiap tingkat = ujian sendiri walau mapelnya sama). */
    private function buatUjianLain(string $namaMapel, array $kelasList): Ujian
    {
        $pelajaran = Pelajaran::firstOrCreate(['nama' => $namaMapel], ['kkm' => 75]);
        $ujian = Ujian::create([
            'id_pelajaran' => $pelajaran->uuid, 'created_by' => $this->admin->uuid, 'id_ujian_paket' => $this->paket->uuid,
            'judul' => 'PAS ' . $namaMapel . ' ' . $kelasList[0]->tingkat, 'jenis' => 'pas', 'target_nilai' => 'pas',
            'durasi_menit' => 60, 'status' => 'published',
        ]);
        foreach ($kelasList as $kelas) {
            UjianKelas::create(['id_ujian' => $ujian->uuid, 'id_kelas' => $kelas->uuid, 'token_masuk' => strtoupper(\Illuminate\Support\Str::random(8))]);
        }

        return $ujian;
    }

    /**
     * Permintaan FL 27-11-2026: di modal Edit Berita Acara mapelnya "cukup 1" — dulu daftar
     * centang semua ujian paket ("Budaya Melayu" 3x, "Koding" 2x, bisa pilih >1).
     */
    public function test_modal_edit_ba_manual_lama_pilih_satu_mapel_tanpa_nama_dobel(): void
    {
        $kelas7A = Kelas::where('tingkat', 7)->where('kelas', 'A')->firstOrFail();
        $kelas8A = Kelas::create(['tingkat' => 8, 'kelas' => 'A']);
        $kelas9A = Kelas::create(['tingkat' => 9, 'kelas' => 'A']);
        $this->buatUjianLain('Matematika', [$kelas8A]);        // mapel sama, ujian kelas 8
        $this->buatUjianLain('Budaya Melayu', [$kelas7A]);
        $this->buatUjianLain('Budaya Melayu', [$kelas8A]);
        $this->buatUjianLain('Fisika Khusus Sembilan', [$kelas9A]); // tak diikuti kelas peserta ruangan ini
        $this->buatBaManualLama();

        $res = $this->actingAs($this->guruBebas)->get(route('ujian.ruangan.monitor', $this->ruangan));
        $res->assertOk();
        $res->assertDontSee('Bisa Pilih');
        $res->assertSee('name="id_pelajaran"', false);
        $html = $res->getContent();
        $this->assertSame(1, substr_count($html, '>Matematika</option>'));
        $this->assertSame(1, substr_count($html, '>Budaya Melayu</option>'));
        $res->assertDontSee('Fisika Khusus Sembilan');
        // Mapel yg tersimpan di BA sudah terpilih.
        $this->assertMatchesRegularExpression('/<option value="' . preg_quote($this->ujian->id_pelajaran, '/') . '"\s+selected/', $html);
    }

    public function test_simpan_satu_mapel_dipetakan_ke_ujian_mapel_itu_sesuai_kelas_peserta_ruangan(): void
    {
        $kelas8A = Kelas::create(['tingkat' => 8, 'kelas' => 'A']);
        $ujianMtk8 = $this->buatUjianLain('Matematika', [$kelas8A]);
        $ba = $this->buatBaManualLama();
        $ba->ujianList()->sync([$this->ujian->uuid, $ujianMtk8->uuid]); // data lama: 2 ujian Matematika tercentang

        $kirim = fn () => $this->actingAs($this->guruBebas)->post(route('ujian.ruangan.beritaAcara.adhoc', [$this->ruangan, $ba]), [
            'id_pelajaran' => $this->ujian->id_pelajaran, 'jam_mulai_aktual' => '13:00', 'jam_selesai_aktual' => '14:00',
            'jumlah_hadir' => 1, 'jumlah_tidak_hadir' => 0, 'hadir' => [],
        ])->assertRedirect()->assertSessionHasNoErrors();

        // Ruang 1 cuma berisi siswa 7A → hanya ujian Matematika kelas 7 yg tersimpan.
        $kirim();
        $this->assertEqualsCanonicalizing([$this->ujian->uuid], $ba->fresh()->ujianList->pluck('uuid')->all());

        // Ruang campuran 7A + 8A → ujian Matematika kelas 7 & 8 ikut, tapi mapelnya tetap satu.
        $user8 = User::create(['username' => 'siswa_ruang_campuran', 'password' => Hash::make('rahasia123'), 'access' => 'siswa']);
        $siswa8 = Siswa::create(['id_login' => $user8->uuid, 'id_kelas' => $kelas8A->uuid, 'nama' => 'Siswa Kelas 8', 'nis' => '8301', 'jk' => 'P', 'face_descriptor' => [0.1, 0.2]]);
        $this->ruangan->peserta()->create(['id_siswa' => $siswa8->uuid]);
        $kirim();
        $baBaru = $ba->fresh()->load('ujianList.pelajaran');
        $this->assertEqualsCanonicalizing([$this->ujian->uuid, $ujianMtk8->uuid], $baBaru->ujianList->pluck('uuid')->all());
        $this->assertSame('Matematika', $baBaru->mapelNama());
    }

    public function test_simpan_ba_manual_lama_tolak_mapel_di_luar_paket_atau_kosong(): void
    {
        $ba = $this->buatBaManualLama();
        $mapelLuar = Pelajaran::create(['nama' => 'Mapel Luar Paket', 'kkm' => 75]);

        $this->actingAs($this->guruBebas)->post(route('ujian.ruangan.beritaAcara.adhoc', [$this->ruangan, $ba]), [
            'id_pelajaran' => $mapelLuar->uuid, 'catatan_kejadian' => 'Mapel salah.', 'hadir' => [],
        ])->assertSessionHasErrors('id_pelajaran');

        // Form lama (centang id_ujian[]) dari tab yg belum di-refresh.
        $this->actingAs($this->guruBebas)->post(route('ujian.ruangan.beritaAcara.adhoc', [$this->ruangan, $ba]), [
            'id_ujian' => [$this->ujian->uuid], 'catatan_kejadian' => 'Form lama.', 'hadir' => [],
        ])->assertSessionHasErrors('id_pelajaran');

        $this->assertDatabaseHas('ujian_berita_acara', ['uuid' => $ba->uuid, 'catatan_kejadian' => 'Ditambah manual.']);
        $this->assertEqualsCanonicalizing([$this->ujian->uuid], $ba->fresh()->ujianList->pluck('uuid')->all());
    }

    public function test_rekap_tidak_tampilkan_nama_mapel_dobel(): void
    {
        $kelas8A = Kelas::create(['tingkat' => 8, 'kelas' => 'A']);
        $ujianMtk8 = $this->buatUjianLain('Matematika', [$kelas8A]);
        $ba = $this->buatBaManualLama();
        $ba->ujianList()->sync([$this->ujian->uuid, $ujianMtk8->uuid]);

        $res = $this->actingAs($this->admin)->get(route('ujian.rekap.index', ['tanggal' => now()->toDateString(), 'paket_id' => $this->paket->uuid]));
        $res->assertOk();
        $res->assertSee('Matematika');
        $res->assertDontSee('Matematika, Matematika');
    }

    /**
     * Teks PDF tak bisa di-assert langsung — tangkap data yg dikirim ke partial cetak lewat
     * view composer, lalu partial-nya dirender ulang sbg HTML biasa utk dicek isinya.
     */
    private function tangkapPartial(string $view): \ArrayObject
    {
        $tangkapan = new \ArrayObject();
        \Illuminate\Support\Facades\View::composer($view, function ($v) use ($tangkapan) {
            $tangkapan->append($v->getData());
        });

        return $tangkapan;
    }

    /**
     * Laporan FL 27-11-2026: cetak BA entri manual lama tertulis "Ruang 1 — Sesi Ad-hoc" &
     * "Jumlah Peserta Seharusnya: 0 siswa" (padahal 12 hadir). Sesi manual tak py jadwal →
     * hitungan lama jatuh ke jadwal kosong. Harus dari mapel yg dicentang di BA.
     */
    public function test_cetak_ba_entri_manual_lama_tanpa_label_ad_hoc_dan_peserta_seharusnya_dari_mapel_ba(): void
    {
        $ba = $this->buatBaManualLama();
        $tangkapan = $this->tangkapPartial('ujian.ruangan._beritaAcaraBody');

        $this->actingAs($this->guruBebas)->get(route('ujian.ruangan.beritaAcara.cetak', [$this->ruangan, $ba]))->assertOk();

        $this->assertCount(1, $tangkapan);
        $data = $tangkapan[0];
        // Ruang 1 = 1 peserta kelas 7A; mapel BA (PAS Matematika) diujikan ke 7A → 1, bukan 0.
        $this->assertSame(1, $data['jumlahSeharusnya']);
        $html = view('ujian.ruangan._beritaAcaraBody', $data)->render();
        $this->assertStringNotContainsString('Ad-hoc', $html);
        $this->assertStringContainsString('Ruang 1', $html);
        $this->assertStringContainsString('1 siswa', $html);
    }

    public function test_cetak_ba_sesi_terjadwal_tetap_tampilkan_label_dan_hitungan_dari_jadwal(): void
    {
        $this->sesi->update(['label' => '1']);
        $this->actingAs($this->guruBebas)->post(route('ujian.ruangan.sesi.simpan', [$this->ruangan, $this->sesi]), [
            'id_ujian' => [$this->ujian->uuid], 'jumlah_hadir' => 1, 'jumlah_tidak_hadir' => 0, 'hadir' => [],
        ]);
        $ba = UjianBeritaAcara::where('id_ruangan', $this->ruangan->uuid)->where('id_sesi', $this->sesi->uuid)->firstOrFail();
        $tangkapan = $this->tangkapPartial('ujian.ruangan._beritaAcaraBody');

        $this->actingAs($this->guruBebas)->get(route('ujian.ruangan.beritaAcara.cetak', [$this->ruangan, $ba]))->assertOk();

        $this->assertSame(1, $tangkapan[0]['jumlahSeharusnya']);
        $this->assertStringContainsString('Ruang 1 — Sesi 1', view('ujian.ruangan._beritaAcaraBody', $tangkapan[0])->render());
    }

    public function test_cetak_daftar_hadir_entri_manual_lama_tanpa_label_ad_hoc(): void
    {
        $ba = $this->buatBaManualLama();
        $tangkapan = $this->tangkapPartial('ujian.ruangan._hadirBody');

        $this->actingAs($this->guruBebas)->get(route('ujian.ruangan.beritaAcara.hadir.cetak', [$this->ruangan, $ba]))->assertOk();

        $this->assertCount(1, $tangkapan);
        $html = view('ujian.ruangan._hadirBody', $tangkapan[0])->render();
        $this->assertStringNotContainsString('Ad-hoc', $html);
        $this->assertStringContainsString('Ruang 1', $html);
    }

    public function test_cetak_bulk_ba_rekap_entri_manual_lama_peserta_seharusnya_dari_mapel_ba(): void
    {
        $this->buatBaManualLama();
        $tangkapan = $this->tangkapPartial('ujian.ruangan._beritaAcaraBody');

        $this->actingAs($this->admin)->get(route('ujian.rekap.cetakBulkBa', [
            'tanggal' => now()->toDateString(), 'paket_id' => $this->paket->uuid,
        ]))->assertOk();

        $this->assertCount(1, $tangkapan);
        $this->assertSame(1, $tangkapan[0]['jumlahSeharusnya']);
        $this->assertStringNotContainsString('Ad-hoc', view('ujian.ruangan._beritaAcaraBody', $tangkapan[0])->render());
    }

    public function test_label_tampil_sembunyikan_ad_hoc_saja(): void
    {
        foreach (['Ad-hoc' => null, 'AD-HOC' => null, 'adhoc' => null, 'Ad hoc' => null, '' => null, '1' => '1', '2' => '2', 'Pagi' => 'Pagi'] as $label => $harapan) {
            $this->assertSame($harapan, (new UjianSesi(['label' => (string) $label]))->labelTampil(), "label '{$label}'");
        }
        $this->assertNull((new UjianSesi())->labelTampil());
    }

    public function test_daftar_ruangan_saya_tampilkan_tombol_scan_walau_cuma_satu_ruangan(): void
    {
        // TIDAK auto-redirect walau cuma 1 ruangan — guru harus tetap lihat & tap sendiri
        // tombol "Scan & Masuk"-nya (pemicu catatPengawasSesiAktif()), bukan dilompati
        // diam-diam ke monitor tanpa pernah menyentuh langkah scan-nya.
        $this->actingAs($this->guruBebas)->get(route('ujian.ruangan.saya'))
            ->assertOk()
            ->assertSee($this->ruangan->nama)
            ->assertSee(route('ujian.ruangan.scan', $this->ruangan), false);
    }

    /**
     * Laporan FL 01-12-2026: urutan "Ruang 1, Ruang 10, Ruang 2" (urutan huruf) → harus alami
     * "Ruang 1, 2, … 10". Juga jadwal di kartu ruangan: satu baris per mapel+jam (dulu mapel
     * sama tampil berkali-kali krn ujian kelas 7/8/9 terpisah).
     */
    public function test_daftar_ruangan_saya_urut_alami_dan_jadwal_tak_dobel(): void
    {
        $this->ruangan->update(['nama' => 'Ruang 1 Kenari']);
        UjianRuangan::create(['id_ujian_paket' => $this->paket->uuid, 'nama' => 'Ruang 10 Elang']);
        UjianRuangan::create(['id_ujian_paket' => $this->paket->uuid, 'nama' => 'Ruang 2 Merpati']);

        // Ujian kedua utk mapel yg SAMA (Matematika kelas 8) di sesi yg sama → jangan jadi 2 baris.
        $kelas8 = Kelas::create(['tingkat' => 8, 'kelas' => 'A']);
        $ujian8 = Ujian::create([
            'id_pelajaran' => $this->ujian->id_pelajaran, 'created_by' => $this->admin->uuid, 'id_ujian_paket' => $this->paket->uuid,
            'judul' => 'PAS Matematika 8', 'jenis' => 'pas', 'target_nilai' => 'pas', 'durasi_menit' => 60, 'status' => 'published',
        ]);
        UjianKelas::create(['id_ujian' => $ujian8->uuid, 'id_kelas' => $kelas8->uuid, 'token_masuk' => 'TOKENMTK8']);
        UjianJadwal::create([
            'id_ujian_paket' => $this->paket->uuid, 'id_ujian' => $ujian8->uuid, 'id_sesi' => $this->sesi->uuid,
            'tanggal' => now()->toDateString(), 'jam_mulai' => '00:00', 'jam_selesai' => '23:59',
        ]);

        $res = $this->actingAs($this->admin)->get(route('ujian.ruangan.saya'));
        $res->assertOk();
        $res->assertSeeInOrder(['Ruang 1 Kenari', 'Ruang 2 Merpati', 'Ruang 10 Elang']);

        // Kartu ruangan pertama (Ruang 1): "Matematika" cukup sekali walau ada ujian kelas 7 & 8.
        $html = $res->getContent();
        $kartuRuang1 = substr($html, strpos($html, 'Ruang 1 Kenari'), strpos($html, 'Ruang 2 Merpati') - strpos($html, 'Ruang 1 Kenari'));
        $this->assertSame(1, substr_count($kartuRuang1, 'Matematika'));
    }

    public function test_urutan_alami_nama_ruangan(): void
    {
        $urut = UjianRuangan::urutkan(collect(['Ruang 10', 'ruang 2', 'Ruang 1', 'Lab Komputer', 'Ruang 11'])
            ->map(fn ($n) => new UjianRuangan(['nama' => $n])))->pluck('nama')->all();

        $this->assertSame(['Lab Komputer', 'Ruang 1', 'ruang 2', 'Ruang 10', 'Ruang 11'], $urut);
    }

    public function test_daftar_ruangan_saya_kosong_kalau_tak_ada_ruangan_berjadwal_hari_ini(): void
    {
        // Guru baru, tanpa relasi apa pun — daftar ruangan bergantung pada jadwal HARI INI
        // secara sistem-lebar (bukan per-guru lagi), jadi hapus jadwal fixture dulu.
        UjianJadwal::query()->delete();

        $this->actingAs($this->guruBebas)->get(route('ujian.ruangan.saya'))
            ->assertOk()
            ->assertViewHas('ruanganList', fn ($list) => $list->isEmpty());
    }

    /**
     * Bug report FL: satu ruangan bisa berisi siswa lintas kelas/tingkat yg diuji mata
     * pelajaran BERBEDA hari yg sama (mis. kelas 7A ujian Matematika, kelas 7B ujian
     * Bahasa Indonesia, keduanya "hari ini") — poll() harus menampilkan baris TERPISAH
     * per (siswa, mapel) dgn label mapel yg benar, supaya pengawas bisa reset-kunci
     * tepat sasaran, dan filter `?mapel=` harus mempersempit sesuai pilihan.
     */
    public function test_roster_lintas_mapel_tampil_terpisah_dgn_label_mapel_yang_benar(): void
    {
        $pelajaranLain = Pelajaran::create(['nama' => 'Bahasa Indonesia', 'kkm' => 75]);
        $kelasLain2 = Kelas::create(['tingkat' => 8, 'kelas' => 'A']);
        $ujianLain = Ujian::create([
            'id_pelajaran' => $pelajaranLain->uuid, 'created_by' => $this->admin->uuid, 'id_ujian_paket' => $this->paket->uuid,
            'judul' => 'PAS Bahasa Indonesia', 'jenis' => 'pas', 'target_nilai' => 'pas', 'durasi_menit' => 60, 'status' => 'published',
        ]);
        $soalLain = UjianSoal::create(['id_ujian' => $ujianLain->uuid, 'tipe' => 'mcq', 'teks_soal' => '?', 'poin' => 10, 'urutan' => 1]);
        UjianSoalOpsi::create(['id_soal' => $soalLain->uuid, 'teks_opsi' => 'A', 'is_benar' => true, 'urutan' => 1]);
        UjianSoalOpsi::create(['id_soal' => $soalLain->uuid, 'teks_opsi' => 'B', 'is_benar' => false, 'urutan' => 2]);
        UjianKelas::create(['id_ujian' => $ujianLain->uuid, 'id_kelas' => $kelasLain2->uuid, 'token_masuk' => 'BINDOTOKEN']);
        UjianJadwal::create([
            'id_ujian_paket' => $this->paket->uuid, 'id_ujian' => $ujianLain->uuid,
            'tanggal' => now()->toDateString(), 'jam_mulai' => '00:00', 'jam_selesai' => '23:59',
        ]);

        $siswaLain2User = User::create(['username' => 'siswa_bindo_ruangan', 'password' => Hash::make('rahasia123'), 'access' => 'siswa']);
        $siswaLain2 = Siswa::create(['id_login' => $siswaLain2User->uuid, 'id_kelas' => $kelasLain2->uuid, 'nama' => 'Siswa Bindo', 'nis' => '8101', 'jk' => 'L', 'face_descriptor' => [0.1, 0.2]]);
        $this->ruangan->peserta()->create(['id_siswa' => $siswaLain2->uuid]);
        $this->actingAs($siswaLain2User)->post(route('ujian.siswa.start', $ujianLain), ['token' => 'BINDOTOKEN'])->assertRedirect();

        $res = $this->actingAs($this->guruBebas)->getJson(route('ujian.ruangan.poll', $this->ruangan));
        $res->assertOk();
        $peserta = collect($res->json('peserta'));

        $this->assertCount(2, $peserta, 'Dua siswa dari dua mapel berbeda harus tampil sbg dua baris terpisah.');
        $barisMatematika = $peserta->firstWhere('nama', 'Siswa Ruangan Monitor');
        $barisBindo = $peserta->firstWhere('nama', 'Siswa Bindo');
        $this->assertSame('Matematika', $barisMatematika['mapel']);
        $this->assertSame('Bahasa Indonesia', $barisBindo['mapel']);
        $this->assertSame('in_progress', $barisBindo['status']);

        $mapelOpsi = collect($res->json('mapelOpsi'))->pluck('label');
        $this->assertTrue($mapelOpsi->contains(fn ($l) => str_contains($l, 'Matematika')));
        $this->assertTrue($mapelOpsi->contains(fn ($l) => str_contains($l, 'Bahasa Indonesia')));

        // Filter ?mapel= mempersempit ke ujian itu saja.
        $resFilter = $this->actingAs($this->guruBebas)->getJson(route('ujian.ruangan.poll', $this->ruangan) . '?mapel=' . $ujianLain->uuid);
        $pesertaFilter = collect($resFilter->json('peserta'));
        $this->assertCount(1, $pesertaFilter);
        $this->assertSame('Siswa Bindo', $pesertaFilter->first()['nama']);
    }

    /**
     * Kasus kritis: SATU siswa yg kelasnya diuji DUA mata pelajaran di hari yg sama (mis.
     * Matematika pagi + IPA siang) harus tampil sbg DUA baris dgn attempt masing2 — versi
     * lama poll() (keyBy id_siswa saja) menimpa jadi SATU baris & menyembunyikan salah satu
     * attempt sepenuhnya dari pengawas, bikin reset-kunci mapel yg "hilang" itu mustahil.
     */
    public function test_satu_siswa_dua_mapel_hari_sama_tampil_dua_baris_terpisah(): void
    {
        $pelajaranKedua = Pelajaran::create(['nama' => 'IPA', 'kkm' => 75]);
        $ujianKedua = Ujian::create([
            'id_pelajaran' => $pelajaranKedua->uuid, 'created_by' => $this->admin->uuid, 'id_ujian_paket' => $this->paket->uuid,
            'judul' => 'PAS IPA', 'jenis' => 'pas', 'target_nilai' => 'pas', 'durasi_menit' => 60, 'status' => 'published',
        ]);
        $soalKedua = UjianSoal::create(['id_ujian' => $ujianKedua->uuid, 'tipe' => 'mcq', 'teks_soal' => '?', 'poin' => 10, 'urutan' => 1]);
        UjianSoalOpsi::create(['id_soal' => $soalKedua->uuid, 'teks_opsi' => 'A', 'is_benar' => true, 'urutan' => 1]);
        UjianSoalOpsi::create(['id_soal' => $soalKedua->uuid, 'teks_opsi' => 'B', 'is_benar' => false, 'urutan' => 2]);
        // SAMA kelas dgn ujian Matematika ($this->attempt) — siswa Ruangan Monitor ini jg diuji IPA hari ini.
        $ukKedua = UjianKelas::create(['id_ujian' => $ujianKedua->uuid, 'id_kelas' => $this->attempt->ujianKelas->id_kelas, 'token_masuk' => 'IPATOKEN']);
        UjianJadwal::create([
            'id_ujian_paket' => $this->paket->uuid, 'id_ujian' => $ujianKedua->uuid,
            'tanggal' => now()->toDateString(), 'jam_mulai' => '00:00', 'jam_selesai' => '23:59',
        ]);
        $this->actingAs($this->siswaUser)->post(route('ujian.siswa.start', $ujianKedua), ['token' => 'IPATOKEN'])->assertRedirect();
        $attemptIpa = UjianAttempt::where('id_ujian_kelas', $ukKedua->uuid)->where('id_siswa', $this->siswaUser->uuid)->firstOrFail();
        $attemptIpa->update(['dikunci' => true]);

        $res = $this->actingAs($this->guruBebas)->getJson(route('ujian.ruangan.poll', $this->ruangan));
        $res->assertOk();
        $barisSiswaIni = collect($res->json('peserta'))->where('nama', 'Siswa Ruangan Monitor');

        $this->assertCount(2, $barisSiswaIni, 'Siswa yg sama dgn 2 mapel hari ini harus dapat 2 baris, bukan 1 baris yg menimpa salah satunya.');
        $mapelnya = $barisSiswaIni->pluck('mapel')->sort()->values()->all();
        $this->assertSame(['IPA', 'Matematika'], $mapelnya);

        $barisIpa = $barisSiswaIni->firstWhere('mapel', 'IPA');
        $this->assertTrue($barisIpa['dikunci'], 'Attempt IPA yg terkunci harus tetap terlihat & bisa direset, tak boleh tertimpa attempt Matematika.');
        $this->assertSame($attemptIpa->uuid, $barisIpa['attempt_uuid']);

        // Reset kunci mapel IPA lewat baris itu TIDAK boleh menyentuh attempt Matematika.
        $this->actingAs($this->guruBebas)
            ->post(route('ujian.ruangan.bukaKunci', [$this->ruangan, $attemptIpa]))
            ->assertRedirect();
        $this->assertFalse($attemptIpa->fresh()->dikunci);
        $this->assertFalse($this->attempt->fresh()->dikunci, 'Attempt Matematika tak pernah dikunci sejak awal — reset IPA tak boleh mengubahnya.');
    }

    /**
     * Bug report FL: tabel live jangan penuh baris "Belum Mulai" tiap kali roster dipecah
     * per mapel — HANYA siswa yg SUDAH mulai mengerjakan yg boleh tampil di sini (roster
     * lengkap ada di Daftar Hadir di bawahnya, itu tanggung jawab berbeda).
     */
    public function test_siswa_yang_belum_mulai_tidak_tampil_di_poll_tapi_muncul_begitu_mulai(): void
    {
        // Peserta baru di roster, kelasnya SAMA dgn Siswa Ruangan Monitor (jadi py ujian
        // Matematika relevan hari ini) — tapi belum pernah start() sama sekali.
        $siswaBelumMulaiUser = User::create(['username' => 'siswa_belum_mulai_ruangan', 'password' => Hash::make('rahasia123'), 'access' => 'siswa']);
        $siswaBelumMulai = Siswa::create([
            'id_login' => $siswaBelumMulaiUser->uuid, 'id_kelas' => $this->attempt->ujianKelas->id_kelas,
            'nama' => 'Siswa Belum Mulai', 'nis' => '7302', 'jk' => 'L', 'face_descriptor' => [0.1, 0.2],
        ]);
        $this->ruangan->peserta()->create(['id_siswa' => $siswaBelumMulai->uuid]);

        $res = $this->actingAs($this->guruBebas)->getJson(route('ujian.ruangan.poll', $this->ruangan));
        $res->assertOk();
        $nama = collect($res->json('peserta'))->pluck('nama');
        $this->assertTrue($nama->contains('Siswa Ruangan Monitor'), 'Yg sudah mulai (dari setUp) tetap harus tampil.');
        $this->assertFalse($nama->contains('Siswa Belum Mulai'), 'Yg belum mulai sama sekali TIDAK boleh tampil di tabel live.');

        // Begitu dia mulai, langsung muncul di poll berikutnya.
        $this->actingAs($siswaBelumMulaiUser)->post(route('ujian.siswa.start', $this->ujian), ['token' => 'RUANGTOKEN'])->assertRedirect();

        $res2 = $this->actingAs($this->guruBebas)->getJson(route('ujian.ruangan.poll', $this->ruangan));
        $nama2 = collect($res2->json('peserta'))->pluck('nama');
        $this->assertTrue($nama2->contains('Siswa Belum Mulai'), 'Setelah start(), siswa itu harus langsung muncul di tabel live.');
    }

    /**
     * Token ujian hari ini HANYA menampilkan ujian yang dijadwalkan hari ini.
     * Ujian lain di paket yang sama yang dijadwalkan di hari lain (mis. besok/lusa) TIDAK boleh muncul.
     */
    public function test_token_ujian_hari_ini_hanya_menampilkan_mapel_terjadwal_hari_ini_bukan_mapel_besok(): void
    {
        // Ujian Matematika sudah terjadwal hari ini di setUp().
        // Buat Ujian Bahasa Indonesia di paket yang sama, tetapi dijadwalkan BESOK.
        $pelajaranBesok = Pelajaran::create(['nama' => 'Bahasa Indonesia', 'kkm' => 75]);
        $ujianBesok = Ujian::create([
            'id_pelajaran' => $pelajaranBesok->uuid, 'created_by' => $this->admin->uuid, 'id_ujian_paket' => $this->paket->uuid,
            'judul' => 'PAS Bahasa Indonesia', 'jenis' => 'pas', 'target_nilai' => 'pas', 'durasi_menit' => 60, 'status' => 'published',
        ]);
        $kelas = Kelas::where('tingkat', 7)->first();
        UjianKelas::create(['id_ujian' => $ujianBesok->uuid, 'id_kelas' => $kelas->uuid, 'token_masuk' => 'TOKENBESOK']);

        $sesiBesok = UjianSesi::create([
            'id_ujian_paket' => $this->paket->uuid, 'tanggal' => now()->addDay()->toDateString(),
            'jam_mulai' => '08:00', 'jam_selesai' => '10:00',
        ]);
        UjianJadwal::create([
            'id_ujian_paket' => $this->paket->uuid, 'id_ujian' => $ujianBesok->uuid, 'id_sesi' => $sesiBesok->uuid,
            'tanggal' => now()->addDay()->toDateString(), 'jam_mulai' => '08:00', 'jam_selesai' => '10:00',
        ]);

        // Halaman monitor ruangan HARI INI harus menampilkan token Matematika, dan TIDAK BOLEH menampilkan token Bahasa Indonesia besok
        $this->actingAs($this->guruBebas)->get(route('ujian.ruangan.monitor', $this->ruangan))
            ->assertOk()
            ->assertSee('RUANGTOKEN')
            ->assertDontSee('TOKENBESOK')
            ->assertDontSee('PAS Bahasa Indonesia');
    }
}
