<?php

namespace Tests\Feature;

use App\Models\Guru;
use App\Models\Kelas;
use App\Models\Pelajaran;
use App\Models\Siswa;
use App\Models\Ujian;
use App\Models\UjianAttempt;
use App\Models\UjianJadwal;
use App\Models\UjianJawaban;
use App\Models\UjianKelas;
use App\Models\UjianPaket;
use App\Models\UjianPelanggaran;
use App\Models\UjianRuangan;
use App\Models\UjianRuanganPengawas;
use App\Models\UjianSesi;
use App\Models\UjianSoal;
use App\Models\UjianSoalOpsi;
use App\Models\User;
use App\Support\KlaimPengawas;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Exam hardening (laporan uji 11 temuan, 2026-12-04): navigasi satu arah di server (01), kunci
 * transaksional lintas perangkat (03), penugasan pengawas + satu klaim per guru (06), dan
 * jalan pintas tanpa layar penuh dihapus utk browser biasa (10). Data dummy saja.
 */
class UjianHardeningTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private UjianPaket $paket;
    private Kelas $kelas;
    private UjianRuangan $ruangan;
    private UjianRuangan $ruanganLain;
    private UjianSesi $sesi;
    private User $siswaUser;
    private Siswa $siswa;
    private User $guruUser;
    private Guru $guru;
    private User $guruLainUser;
    private Guru $guruLain;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::create(['username' => 'admin_hd', 'password' => Hash::make('rahasia123'), 'access' => 'admin']);
        $this->paket = UjianPaket::create(['nama' => 'PAS HD', 'jenis' => 'pas', 'created_by' => $this->admin->uuid]);
        $this->ruangan = UjianRuangan::create(['id_ujian_paket' => $this->paket->uuid, 'nama' => 'Ruang HD 1']);
        $this->ruanganLain = UjianRuangan::create(['id_ujian_paket' => $this->paket->uuid, 'nama' => 'Ruang HD 2']);

        $this->kelas = Kelas::create(['tingkat' => 8, 'kelas' => 'B']);
        $this->siswaUser = User::create(['username' => 'siswa_hd', 'password' => Hash::make('rahasia123'), 'access' => 'siswa']);
        $this->siswa = Siswa::create(['id_login' => $this->siswaUser->uuid, 'id_kelas' => $this->kelas->uuid, 'nama' => 'Siswa Dummy HD', 'nis' => '8801', 'jk' => 'P', 'face_descriptor' => [0.1, 0.2]]);
        $this->ruangan->peserta()->create(['id_siswa' => $this->siswa->uuid]);

        $this->guruUser = User::create(['username' => 'guru_hd', 'password' => Hash::make('rahasia123'), 'access' => 'guru']);
        $this->guru = Guru::create(['id_login' => $this->guruUser->uuid, 'nama' => 'Guru Dummy HD', 'nik' => '9200000001', 'jk' => 'L', 'face_descriptor' => [0.1, 0.2]]);
        $this->guruLainUser = User::create(['username' => 'guru_hd2', 'password' => Hash::make('rahasia123'), 'access' => 'guru']);
        $this->guruLain = Guru::create(['id_login' => $this->guruLainUser->uuid, 'nama' => 'Guru Dummy HD 2', 'nik' => '9200000002', 'jk' => 'P', 'face_descriptor' => [0.1, 0.2]]);

        $this->sesi = UjianSesi::create(['id_ujian_paket' => $this->paket->uuid, 'tanggal' => now()->toDateString(), 'jam_mulai' => '00:00', 'jam_selesai' => '23:59', 'label' => 'Sesi 1']);
    }

    /** @return array{0: Ujian, 1: list<UjianSoal>} */
    private function buatUjian(string $navigasi = 'bebas', int $jumlahSoal = 3, string $kebijakan = 'bebas'): array
    {
        $ujian = Ujian::create([
            'id_pelajaran' => Pelajaran::create(['nama' => 'IPA ' . uniqid(), 'kkm' => 75])->uuid,
            'created_by' => $this->admin->uuid, 'id_ujian_paket' => $this->paket->uuid,
            'judul' => 'PAS IPA', 'jenis' => 'pas', 'target_nilai' => 'pas',
            'durasi_menit' => 60, 'status' => 'published',
        ]);
        // (FL 13-12-2026) 'navigasi' tak lagi fillable — ditulis langsung utk mensimulasikan data ujian LAMA.
        $ujian->forceFill(['navigasi' => $navigasi])->save();
        // Perangkat diatur per PAKET; semua ujian tes ini ada di $this->paket (dipakai berurutan per tes).
        $this->paket->update(['kebijakan_klien' => $kebijakan]);
        $soal = [];
        for ($i = 1; $i <= $jumlahSoal; $i++) {
            $s = UjianSoal::create(['id_ujian' => $ujian->uuid, 'tipe' => 'mcq', 'teks_soal' => "Soal dummy nomor {$i}", 'poin' => 10, 'urutan' => $i]);
            UjianSoalOpsi::create(['id_soal' => $s->uuid, 'teks_opsi' => 'Benar', 'is_benar' => true, 'urutan' => 1]);
            UjianSoalOpsi::create(['id_soal' => $s->uuid, 'teks_opsi' => 'Salah', 'is_benar' => false, 'urutan' => 2]);
            $soal[] = $s;
        }
        UjianKelas::create([
            'id_ujian' => $ujian->uuid, 'id_kelas' => $this->kelas->uuid, 'token_masuk' => 'TKHD',
            'dibuka_mulai' => now()->subHour(), 'dibuka_sampai' => now()->addHours(6),
        ]);
        UjianJadwal::create(['id_ujian_paket' => $this->paket->uuid, 'id_ujian' => $ujian->uuid, 'id_sesi' => $this->sesi->uuid, 'tanggal' => now()->toDateString(), 'jam_mulai' => '00:00', 'jam_selesai' => '23:59']);

        return [$ujian, $soal];
    }

    private function attempt(Ujian $ujian, array $soal, array $extra = []): UjianAttempt
    {
        return UjianAttempt::create(array_merge([
            'id_ujian_kelas' => UjianKelas::where('id_ujian', $ujian->uuid)->value('uuid'),
            'id_siswa' => $this->siswaUser->uuid,
            'urutan_soal' => array_map(fn ($s) => $s->uuid, $soal),
            'status' => UjianAttempt::STATUS_IN_PROGRESS,
            'mulai_pada' => now(), 'batas_waktu_pada' => now()->addMinutes(60),
        ], $extra));
    }

    private function opsiBenar(UjianSoal $soal): string
    {
        return $soal->opsi()->where('is_benar', true)->value('uuid');
    }

    // ── 01 navigasi satu arah ─────────────────────────────────────────────────────

    /** FL 13-12-2026: pilihan navigasi dihapus — ujian lama yg tersimpan 'satu_arah' ikut bebas. */
    public function test_ujian_lama_satu_arah_kini_bebas_semua_soal_terkirim(): void
    {
        [$ujian, $soal] = $this->buatUjian('satu_arah');
        $this->assertSame('satu_arah', $ujian->fresh()->navigasi); // data lama tetap ada di kolom
        $attempt = $this->attempt($ujian, $soal, ['posisi_soal' => 1]);

        $res = $this->actingAs($this->siswaUser)->get(route('ujian.siswa.kerjakan', [$ujian, $attempt]))->assertOk();
        $this->assertCount(3, $res->viewData('soalTampil'));
        $this->assertFalse($res->viewData('satuArah'));
        $res->assertSee('Soal dummy nomor 1')->assertSee('Soal dummy nomor 3');
    }

    public function test_bebas_kerjakan_tetap_mengirim_semua_soal(): void
    {
        [$ujian, $soal] = $this->buatUjian('bebas');
        $attempt = $this->attempt($ujian, $soal);

        $res = $this->actingAs($this->siswaUser)->get(route('ujian.siswa.kerjakan', [$ujian, $attempt]))->assertOk();
        $this->assertCount(3, $res->viewData('soalTampil'));
    }

    public function test_ujian_lama_satu_arah_siswa_bisa_kembali_ke_soal_sebelumnya(): void
    {
        [$ujian, $soal] = $this->buatUjian('satu_arah');
        $attempt = $this->attempt($ujian, $soal, ['posisi_soal' => 1]);

        // Soal 1 (sudah "dilewati" menurut posisi lama) tetap bisa dijawab & diubah.
        $this->actingAs($this->siswaUser)->postJson(route('ujian.siswa.sinkronBatch', [$ujian, $attempt]), [
            'jawaban' => [['id_soal' => $soal[0]->uuid, 'id_opsi_dipilih' => $this->opsiBenar($soal[0])]],
        ])->assertOk();
        $this->actingAs($this->siswaUser)->postJson(route('ujian.siswa.jawab', [$ujian, $attempt]), [
            'id_soal' => $soal[2]->uuid, 'id_opsi_dipilih' => $this->opsiBenar($soal[2]),
        ])->assertOk();

        $this->assertDatabaseHas('ujian_jawaban', ['id_attempt' => $attempt->uuid, 'id_soal' => $soal[0]->uuid]);
        $this->assertDatabaseHas('ujian_jawaban', ['id_attempt' => $attempt->uuid, 'id_soal' => $soal[2]->uuid]);
    }

    public function test_endpoint_lanjut_satu_arah_ditolak_juga_untuk_ujian_lama_satu_arah(): void
    {
        [$ujian, $soal] = $this->buatUjian('satu_arah');
        $attempt = $this->attempt($ujian, $soal);

        $this->actingAs($this->siswaUser)->postJson(route('ujian.siswa.lanjut', [$ujian, $attempt]), [
            'dari' => 0, 'jawaban' => ['id_soal' => $soal[0]->uuid, 'id_opsi_dipilih' => $this->opsiBenar($soal[0])],
        ])->assertStatus(422);
        $this->assertSame(0, $attempt->fresh()->posisi_soal);
        $this->assertDatabaseMissing('ujian_jawaban', ['id_attempt' => $attempt->uuid]);
    }

    public function test_lanjut_ditolak_untuk_ujian_navigasi_bebas(): void
    {
        [$ujian, $soal] = $this->buatUjian('bebas');
        $attempt = $this->attempt($ujian, $soal);

        $this->actingAs($this->siswaUser)->postJson(route('ujian.siswa.lanjut', [$ujian, $attempt]), ['dari' => 0])->assertStatus(422);
        $this->assertSame(0, $attempt->fresh()->posisi_soal);
    }

    public function test_attempt_ujian_satu_arah_tidak_bisa_lewat_url_ujian_lain(): void
    {
        [$ujianSatuArah, $soal] = $this->buatUjian('satu_arah');
        [$ujianBebas] = $this->buatUjian('bebas');
        $attempt = $this->attempt($ujianSatuArah, $soal, ['posisi_soal' => 2]);

        $this->actingAs($this->siswaUser)->postJson(route('ujian.siswa.sinkronBatch', [$ujianBebas, $attempt]), [
            'jawaban' => [['id_soal' => $soal[0]->uuid, 'id_opsi_dipilih' => $this->opsiBenar($soal[0])]],
        ])->assertNotFound();
        $this->assertDatabaseMissing('ujian_jawaban', ['id_attempt' => $attempt->uuid]);
    }

    public function test_siswa_lain_tidak_bisa_lanjut_attempt_orang(): void
    {
        [$ujian, $soal] = $this->buatUjian('satu_arah');
        $attempt = $this->attempt($ujian, $soal);
        $lain = User::create(['username' => 'siswa_hd_lain', 'password' => Hash::make('rahasia123'), 'access' => 'siswa']);
        Siswa::create(['id_login' => $lain->uuid, 'id_kelas' => $this->kelas->uuid, 'nama' => 'Siswa Dummy Lain', 'nis' => '8802', 'jk' => 'L', 'face_descriptor' => [0.1, 0.2]]);

        $this->actingAs($lain)->postJson(route('ujian.siswa.lanjut', [$ujian, $attempt]), ['dari' => 0])->assertForbidden();
        $this->assertSame(0, $attempt->fresh()->posisi_soal);
    }

    /** Form lama/kiriman manual 'navigasi' & 'kebijakan_klien' ke pengaturan ujian diabaikan. */
    public function test_form_pengaturan_ujian_mengabaikan_navigasi_dan_perangkat(): void
    {
        [$ujian, $soal] = $this->buatUjian('bebas');
        $this->attempt($ujian, $soal);

        $this->actingAs($this->admin)->post(route('ujian.update', $ujian), [
            'judul' => 'PAS IPA', 'jenis' => 'pas', 'durasi_menit' => 60, 'mode_skor' => 'rata_rata',
            'navigasi' => 'satu_arah', 'kebijakan_klien' => 'wajib_kiosk_android',
        ])->assertSessionHasNoErrors();
        $this->assertSame('bebas', $ujian->fresh()->navigasi);
        $this->assertSame('bebas', $ujian->fresh()->kebijakan_klien);
        $this->assertSame('bebas', $this->paket->fresh()->kebijakan_klien);
        $this->assertFalse($ujian->fresh()->wajibShell());
    }

    public function test_halaman_pengaturan_tanpa_navigasi_dan_perangkat_mengikuti_paket(): void
    {
        [$ujian] = $this->buatUjian('satu_arah', 3, 'wajib_kiosk_android');
        $this->actingAs($this->admin)->get(route('ujian.pengaturan.edit', $ujian))->assertOk()
            ->assertDontSee('Navigasi Soal')->assertDontSee('name="navigasi"', false)->assertDontSee('name="kebijakan_klien"', false)
            ->assertSee('Wajib perangkat kiosk sekolah (Android)')->assertSee('Mengikuti pengaturan paket ujian');

        $ujian->update(['id_ujian_paket' => null]);
        $this->actingAs($this->admin)->get(route('ujian.pengaturan.edit', $ujian->fresh()))->assertOk()
            ->assertSee('tidak masuk paket ujian, jadi perangkat selalu bebas');
    }

    // ── 03 kunci transaksional ────────────────────────────────────────────────────

    public function test_terkunci_sinkron_lanjut_ditolak_dan_laporan_ganda_tidak_dobel(): void
    {
        [$ujian, $soal] = $this->buatUjian('satu_arah');
        $attempt = $this->attempt($ujian, $soal);

        $this->actingAs($this->siswaUser)->postJson(route('ujian.siswa.keluar', [$ujian, $attempt]), ['tipe' => 'ganti_tab'])->assertOk();
        $this->actingAs($this->siswaUser)->postJson(route('ujian.siswa.keluar', [$ujian, $attempt]), ['tipe' => 'blur_jendela'])->assertOk();
        $this->assertSame(1, UjianPelanggaran::where('id_attempt', $attempt->uuid)->count());

        $this->actingAs($this->siswaUser)->postJson(route('ujian.siswa.sinkronBatch', [$ujian, $attempt]), [
            'jawaban' => [['id_soal' => $soal[0]->uuid, 'id_opsi_dipilih' => $this->opsiBenar($soal[0])]],
        ])->assertForbidden();
        // Endpoint satu-arah mati (navigasi selalu bebas, FL 13-12-2026) → tetap tak menyimpan apa pun.
        $this->actingAs($this->siswaUser)->postJson(route('ujian.siswa.lanjut', [$ujian, $attempt]), ['dari' => 0])->assertStatus(422);
        $this->assertSame(0, $attempt->fresh()->posisi_soal);
        $this->assertDatabaseMissing('ujian_jawaban', ['id_attempt' => $attempt->uuid]);
    }

    public function test_tipe_pelanggaran_asing_ditolak_422(): void
    {
        [$ujian, $soal] = $this->buatUjian();
        $attempt = $this->attempt($ujian, $soal);

        $this->actingAs($this->siswaUser)->postJson(route('ujian.siswa.keluar', [$ujian, $attempt]), ['tipe' => 'apa_saja'])->assertStatus(422);
        $this->assertFalse($attempt->fresh()->isLocked());
    }

    // ── 06 penugasan pengawas & satu klaim ───────────────────────────────────────

    public function test_tanpa_penugasan_guru_yang_scan_boleh_mengawasi(): void
    {
        $this->buatUjian();
        $this->actingAs($this->guruUser)->get(KlaimPengawas::urlScan($this->ruangan))->assertRedirect();
        $this->actingAs($this->guruUser)->get(route('ujian.ruangan.monitor', $this->ruangan))->assertOk();
    }

    public function test_dengan_penugasan_hanya_guru_ditugaskan_yang_boleh(): void
    {
        $this->buatUjian();
        UjianRuanganPengawas::create(['id_ruangan' => $this->ruangan->uuid, 'id_guru' => $this->guru->uuid]);

        // Guru lain (tak ditugaskan) ditolak sejak scan & tak bisa memantau.
        $this->actingAs($this->guruLainUser)->get(KlaimPengawas::urlScan($this->ruangan))->assertForbidden();
        $this->actingAs($this->guruLainUser)->get(route('ujian.ruangan.monitor', $this->ruangan))->assertForbidden();

        // Guru yg ditugaskan tetap wajib scan.
        $this->actingAs($this->guruUser)->get(route('ujian.ruangan.monitor', $this->ruangan))->assertForbidden();
        $this->actingAs($this->guruUser)->get(KlaimPengawas::urlScan($this->ruangan))->assertRedirect();
        $this->actingAs($this->guruUser)->get(route('ujian.ruangan.monitor', $this->ruangan))->assertOk();
    }

    public function test_penugasan_sesi_lain_hari_tidak_berlaku_hari_ini(): void
    {
        $this->buatUjian();
        $sesiBesok = UjianSesi::create(['id_ujian_paket' => $this->paket->uuid, 'tanggal' => now()->addDay()->toDateString(), 'jam_mulai' => '07:00', 'jam_selesai' => '09:00']);
        UjianRuanganPengawas::create(['id_ruangan' => $this->ruangan->uuid, 'id_sesi' => $sesiBesok->uuid, 'id_guru' => $this->guru->uuid]);

        $this->actingAs($this->guruUser)->get(KlaimPengawas::urlScan($this->ruangan))->assertForbidden();
    }

    public function test_scan_ruangan_baru_mencabut_klaim_ruangan_lama(): void
    {
        $this->buatUjian();
        $this->actingAs($this->guruUser)->get(KlaimPengawas::urlScan($this->ruangan))->assertRedirect();
        $this->actingAs($this->guruUser)->get(KlaimPengawas::urlScan($this->ruanganLain))->assertRedirect();

        $this->actingAs($this->guruUser)->get(route('ujian.ruangan.monitor', $this->ruanganLain))->assertOk();
        $this->actingAs($this->guruUser)->get(route('ujian.ruangan.monitor', $this->ruangan))->assertForbidden();
    }

    public function test_pengawas_tak_bisa_buka_kunci_siswa_ruangan_lain(): void
    {
        [$ujian, $soal] = $this->buatUjian();
        $attempt = $this->attempt($ujian, $soal, ['dikunci' => true]);
        // Guru memegang klaim ruangan LAIN; siswa duduk di $this->ruangan.
        $this->actingAs($this->guruUser)->get(KlaimPengawas::urlScan($this->ruanganLain))->assertRedirect();

        $this->actingAs($this->guruUser)->post(route('ujian.ruangan.bukaKunci', [$this->ruanganLain, $attempt]))->assertNotFound();
        $this->actingAs($this->guruUser)->post(route('ujian.ruangan.bukaKunci', [$this->ruangan, $attempt]))->assertForbidden();
        $this->assertTrue($attempt->fresh()->isLocked());
    }

    public function test_admin_menugaskan_dan_menghapus_pengawas(): void
    {
        $this->actingAs($this->admin)->post(route('ujian.paket.ruangan.pengawas.store', [$this->paket, $this->ruangan]), [
            'id_guru' => $this->guru->uuid, 'id_sesi' => $this->sesi->uuid,
        ])->assertRedirect();
        $p = UjianRuanganPengawas::firstOrFail();
        $this->assertSame($this->sesi->uuid, $p->id_sesi);
        $this->actingAs($this->admin)->get(route('ujian.paket.ruangan.show', [$this->paket, $this->ruangan]))
            ->assertOk()->assertSee('Pengawas Ditugaskan (1)')->assertSee('Guru Dummy HD');

        // Sesi milik paket lain ditolak.
        $paketLain = UjianPaket::create(['nama' => 'Paket Lain', 'jenis' => 'pts', 'created_by' => $this->admin->uuid]);
        $sesiLain = UjianSesi::create(['id_ujian_paket' => $paketLain->uuid, 'tanggal' => now()->toDateString(), 'jam_mulai' => '07:00', 'jam_selesai' => '09:00']);
        $this->actingAs($this->admin)->post(route('ujian.paket.ruangan.pengawas.store', [$this->paket, $this->ruangan]), [
            'id_guru' => $this->guru->uuid, 'id_sesi' => $sesiLain->uuid,
        ])->assertStatus(422);

        // Guru biasa tak boleh menugaskan.
        $this->actingAs($this->guruUser)->post(route('ujian.paket.ruangan.pengawas.store', [$this->paket, $this->ruangan]), [
            'id_guru' => $this->guruUser->uuid,
        ])->assertForbidden();

        $this->actingAs($this->admin)->delete(route('ujian.paket.ruangan.pengawas.destroy', [$this->paket, $this->ruangan, $p->uuid]))->assertRedirect();
        $this->assertDatabaseCount('ujian_ruangan_pengawas', 0);
    }

    // ── 10 layar penuh + kebijakan klien (fase 3-4) ──────────────────────────────

    public function test_tanpa_jalan_pintas_di_ujian_bebas_dan_wajib_shell(): void
    {
        // Keputusan FL: ujian 'bebas' pun TANPA jalan pintas (browser biasa tak bisa mulai tanpa layar penuh).
        [$bebas, $soalB] = $this->buatUjian();
        $res = $this->actingAs($this->siswaUser)->get(route('ujian.siswa.kerjakan', [$bebas, $this->attempt($bebas, $soalB)]))
            ->assertOk()->assertDontSee('Lanjutkan tanpa layar penuh')->assertSee('Gunakan aplikasi ujian SIMS (Android)');
        $this->assertFalse($res->viewData('klienTerkunci'));

        [$wajib, $soalW] = $this->buatUjian('bebas', 2, 'wajib_shell_android');
        $att = $this->attempt($wajib, $soalW);
        // Tanpa Exam Key: gerbang, TANPA isi soal.
        $this->actingAs($this->siswaUser)->get(route('ujian.siswa.kerjakan', [$wajib, $att]))
            ->assertOk()->assertSee('Gunakan Aplikasi Ujian SIMS')->assertDontSee('Soal dummy nomor 1')
            ->assertDontSee('Lanjutkan tanpa layar penuh');
    }

    /** UA WebView browser ujian (ExamBrowserActivity) vs WebView portal biasa di aplikasi yg sama. */
    private const UA_UJIAN = 'Mozilla/5.0 (Linux; Android 14; wv) AppleWebKit/537.36 Chrome/120.0 Mobile Safari/537.36 SIMS-SMP-Exam/1';
    private const UA_PORTAL = 'Mozilla/5.0 (Linux; Android 14; wv) AppleWebKit/537.36 Chrome/120.0 Mobile Safari/537.36 SimsApp/12';

    private function handshake(Ujian $ujian, UjianAttempt $att, array $extra = [], string $ua = self::UA_UJIAN)
    {
        return $this->actingAs($this->siswaUser)->postJson(route('ujian.siswa.shell', [$ujian, $att]), array_merge([
            'device_id' => 'perangkat-dummy-01', 'app_version' => 1, 'flavor' => 'play',
        ], $extra), ['User-Agent' => $ua]);
    }

    public function test_handshake_menerbitkan_exam_key_dan_soal_baru_terkirim(): void
    {
        [$ujian, $soal] = $this->buatUjian('bebas', 2, 'wajib_shell_android');
        $att = $this->attempt($ujian, $soal);

        $hs = $this->handshake($ujian, $att)->assertOk();
        $key = $hs->json('exam_key');
        $hs->assertCookie('sims_ek', $key); // cookie HttpOnly utk muat ulang halaman
        $this->assertNotNull(\App\Support\ExamKey::periksa($key, $att), 'key sah');

        $res = $this->actingAs($this->siswaUser)->withHeader('X-Sims-Exam-Key', $key)
            ->get(route('ujian.siswa.kerjakan', [$ujian, $att]))->assertOk()->assertSee('Soal dummy nomor 1');
        $this->assertTrue($res->viewData('klienTerkunci'));
    }

    public function test_exam_key_terikat_attempt_dan_tidak_bisa_dipalsukan(): void
    {
        [$ujian, $soal] = $this->buatUjian('bebas', 2, 'wajib_shell_android');
        $att = $this->attempt($ujian, $soal);
        $att2 = $this->attempt($ujian, $soal);
        $key = $this->handshake($ujian, $att)->json('exam_key');

        $this->assertNull(\App\Support\ExamKey::periksa($key, $att2), 'key attempt lain');
        $this->assertNull(\App\Support\ExamKey::periksa($key . 'x', $att), 'tanda diubah');
        $this->assertNull(\App\Support\ExamKey::periksa('palsu.palsu', $att));
        // klienTerkunci tak bisa diaktifkan lewat parameter/header biasa.
        $this->actingAs($this->siswaUser)->withHeader('X-Sims-Shell', '1')
            ->get(route('ujian.siswa.kerjakan', [$ujian, $att]) . '?klien_terkunci=1')
            ->assertSee('Gunakan Aplikasi Ujian SIMS')->assertDontSee('Soal dummy nomor 1');
    }

    public function test_shell_di_ujian_bebas_mendapat_klien_terkunci_setelah_handshake(): void
    {
        [$ujian, $soal] = $this->buatUjian();
        $att = $this->attempt($ujian, $soal);
        $key = $this->handshake($ujian, $att)->assertOk()->json('exam_key');

        $res = $this->actingAs($this->siswaUser)->withHeader('X-Sims-Exam-Key', $key)
            ->get(route('ujian.siswa.kerjakan', [$ujian, $att]))->assertOk();
        $this->assertTrue($res->viewData('klienTerkunci'));
    }

    public function test_handshake_menolak_versi_lama_siswa_lain_dan_kiosk_play(): void
    {
        config(['ujian_shell.versi_minimum' => 5]);
        [$ujian, $soal] = $this->buatUjian('bebas', 2, 'wajib_kiosk_android');
        $att = $this->attempt($ujian, $soal);

        $this->handshake($ujian, $att, ['app_version' => 4, 'flavor' => 'kiosk'])->assertStatus(426);
        $this->handshake($ujian, $att, ['app_version' => 5, 'flavor' => 'play'])->assertForbidden();
        $this->handshake($ujian, $att, ['device_id' => 'x y!'])->assertStatus(422);
        $this->handshake($ujian, $att, ['app_version' => 5, 'flavor' => 'kiosk'])->assertOk();

        $lain = User::create(['username' => 'siswa_hd_h', 'password' => Hash::make('rahasia123'), 'access' => 'siswa']);
        Siswa::create(['id_login' => $lain->uuid, 'id_kelas' => $this->kelas->uuid, 'nama' => 'Siswa Dummy H', 'nis' => '8803', 'jk' => 'L', 'face_descriptor' => [0.1, 0.2]]);
        $this->actingAs($lain)->postJson(route('ujian.siswa.shell', [$ujian, $att]), ['device_id' => 'perangkat-dummy-02', 'app_version' => 5, 'flavor' => 'kiosk'], ['User-Agent' => self::UA_UJIAN])->assertForbidden();
    }

    public function test_key_play_ditolak_untuk_ujian_kiosk(): void
    {
        [$ujian, $soal] = $this->buatUjian('bebas', 2, 'wajib_kiosk_android');
        $att = $this->attempt($ujian, $soal);
        $keyPlay = \App\Support\ExamKey::terbitkan($att, 'perangkat-dummy-01', 1, 'play');

        $this->actingAs($this->siswaUser)->withHeader('X-Sims-Exam-Key', $keyPlay)
            ->get(route('ujian.siswa.kerjakan', [$ujian, $att]))->assertSee('Gunakan Aplikasi Ujian SIMS')->assertDontSee('Soal dummy nomor 1');
    }

    public function test_endpoint_isi_tanpa_exam_key_mengunci_dengan_bukti_shell_hilang(): void
    {
        [$ujian, $soal] = $this->buatUjian('bebas', 2, 'wajib_shell_android');
        $att = $this->attempt($ujian, $soal);

        $this->actingAs($this->siswaUser)->postJson(route('ujian.siswa.sinkronBatch', [$ujian, $att]), [
            'jawaban' => [['id_soal' => $soal[0]->uuid, 'id_opsi_dipilih' => $this->opsiBenar($soal[0])]],
        ])->assertForbidden();
        $this->assertTrue($att->fresh()->isLocked());
        $this->assertSame(1, UjianPelanggaran::where('id_attempt', $att->uuid)->where('tipe', 'bukti_shell_hilang')->count());
        $this->assertDatabaseMissing('ujian_jawaban', ['id_attempt' => $att->uuid]);

        // Dengan Exam Key sah (attempt baru) jawaban diterima.
        $att2 = $this->attempt($ujian, $soal);
        $key = $this->handshake($ujian, $att2)->json('exam_key');
        $this->actingAs($this->siswaUser)->withHeader('X-Sims-Exam-Key', $key)->postJson(route('ujian.siswa.sinkronBatch', [$ujian, $att2]), [
            'jawaban' => [['id_soal' => $soal[0]->uuid, 'id_opsi_dipilih' => $this->opsiBenar($soal[0])]],
        ])->assertOk();
    }

    public function test_tipe_pelanggaran_shell_diterima_mengunci_dan_berlabel(): void
    {
        foreach (['keluar_aplikasi', 'layar_terbagi', 'aplikasi_melayang', 'pin_dilepas'] as $tipe) {
            [$ujian, $soal] = $this->buatUjian();
            $att = $this->attempt($ujian, $soal);
            $this->actingAs($this->siswaUser)->postJson(route('ujian.siswa.keluar', [$ujian, $att]), ['tipe' => $tipe])->assertOk();
            $this->assertTrue($att->fresh()->isLocked(), $tipe);
            $p = UjianPelanggaran::where('id_attempt', $att->uuid)->firstOrFail();
            $this->assertNotSame($tipe, $p->tipeLabel(), "label $tipe");
        }
        $this->assertNotSame('bukti_shell_hilang', (new UjianPelanggaran(['tipe' => 'bukti_shell_hilang']))->tipeLabel());
    }

    /** FL 13-12-2026: perangkat diatur di PAKET & SENGAJA boleh diubah saat ujian berjalan (perangkat error → bebaskan). */
    public function test_perangkat_diatur_di_paket_dan_boleh_diubah_saat_ujian_berjalan(): void
    {
        [$ujian, $soal] = $this->buatUjian();
        $this->attempt($ujian, $soal); // ada siswa sedang mengerjakan
        $form = ['nama' => 'PAS HD', 'jenis' => 'pas', 'status' => 'berjalan'];

        $this->actingAs($this->admin)->post(route('ujian.paket.update', $this->paket), $form + ['kebijakan_klien' => 'wajib_kiosk_android'])->assertSessionHasNoErrors();
        $this->assertSame('wajib_kiosk_android', $this->paket->fresh()->kebijakan_klien);
        $this->assertSame(['kiosk'], $ujian->fresh()->flavorKlienDiizinkan()); // langsung berlaku

        // Perangkat bermasalah → panitia langsung membebaskan, walau masih ada yg mengerjakan.
        $this->actingAs($this->admin)->post(route('ujian.paket.update', $this->paket), $form + ['kebijakan_klien' => 'bebas'])->assertSessionHasNoErrors();
        $this->assertFalse($ujian->fresh()->wajibShell());

        // Edit paket tanpa field ini (mis. form lama) tidak mengubah aturan; nilai asing ditolak.
        $this->actingAs($this->admin)->post(route('ujian.paket.update', $this->paket), $form + ['kebijakan_klien' => 'wajib_seb_ios'])->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post(route('ujian.paket.update', $this->paket), $form)->assertSessionHasNoErrors();
        $this->assertSame('wajib_seb_ios', $this->paket->fresh()->kebijakan_klien);
        $this->actingAs($this->admin)->post(route('ujian.paket.update', $this->paket), $form + ['kebijakan_klien' => 'asal'])->assertSessionHasErrors('kebijakan_klien');
        $this->assertSame('wajib_seb_ios', $this->paket->fresh()->kebijakan_klien);

        // Setiap perubahan tercatat (siapa, dari → ke, berapa siswa sedang mengerjakan).
        $log = \Spatie\Activitylog\Models\Activity::where('log_name', 'ujian_paket')->where('description', 'Ubah perangkat yang diizinkan')->get()
            ->map(fn ($a) => [$a->properties['dari'], $a->properties['ke'], $a->properties['sedang_mengerjakan'], $a->causer_id])->all();
        $this->assertEqualsCanonicalizing([
            ['bebas', 'wajib_kiosk_android', 1, $this->admin->uuid],
            ['wajib_kiosk_android', 'bebas', 1, $this->admin->uuid],
            ['bebas', 'wajib_seb_ios', 1, $this->admin->uuid],
        ], $log);
    }

    public function test_ujian_di_luar_paket_selalu_bebas_dan_kolom_lama_ujian_diabaikan(): void
    {
        // Dlm paket bebas: kolom lama ujians.kebijakan_klien = wajib TIDAK berlaku.
        [$ujian, $soal] = $this->buatUjian();
        $ujian->forceFill(['kebijakan_klien' => 'wajib_shell_android'])->save();
        $this->assertFalse($ujian->fresh()->wajibShell());

        // Di luar paket: selalu bebas.
        $ujian->forceFill(['id_ujian_paket' => null])->save();
        $this->paket->update(['kebijakan_klien' => 'wajib_shell_android']);
        $ujian = $ujian->fresh();
        $this->assertSame('bebas', $ujian->kebijakanKlien());
        $this->assertNull($ujian->flavorKlienDiizinkan());
        $att = $this->attempt($ujian, $soal);
        $this->actingAs($this->siswaUser)->get(route('ujian.siswa.kerjakan', [$ujian, $att]))->assertOk()->assertSee('Soal dummy nomor 1');
    }

    public function test_paket_buat_dan_halaman_paket_menampilkan_pilihan_perangkat(): void
    {
        $this->actingAs($this->admin)->get(route('ujian.paket.create'))->assertOk()
            ->assertSee('name="kebijakan_klien"', false)->assertSee('Wajib Safe Exam Browser (iPhone/iPad/laptop)');
        $this->actingAs($this->admin)->post(route('ujian.paket.store'), ['nama' => 'PTS Dummy A', 'jenis' => 'pts', 'kebijakan_klien' => 'wajib_seb_ios'])->assertRedirect();
        $this->assertSame('wajib_seb_ios', UjianPaket::where('nama', 'PTS Dummy A')->value('kebijakan_klien'));
        $this->actingAs($this->admin)->post(route('ujian.paket.store'), ['nama' => 'PTS Dummy B', 'jenis' => 'pts'])->assertRedirect();
        $this->assertSame('bebas', UjianPaket::where('nama', 'PTS Dummy B')->value('kebijakan_klien'));

        [$ujian, $soal] = $this->buatUjian('bebas', 2, 'wajib_shell_android');
        $this->attempt($ujian, $soal);
        $res = $this->actingAs($this->admin)->get(route('ujian.paket.show', $this->paket))->assertOk()
            ->assertSee('name="kebijakan_klien"', false)->assertSee('Wajib aplikasi ujian SIMS (Android)');
        $this->assertSame(1, $res->viewData('sedangMengerjakan'));
    }

    // ── fase 5: kontrak shell Android ───────────────────────────────────────────

    public function test_laporan_shell_diterima_dgn_exam_key_walau_perangkat_halaman_terdaftar(): void
    {
        // Temuan uji live: skrip shell tak mengirim X-Perangkat-Token → sebelumnya 409 "perangkat lain"
        // sehingga pelanggaran dari shell tak pernah mengunci attempt.
        [$ujian, $soal] = $this->buatUjian('bebas', 3, 'wajib_shell_android');
        $att = $this->attempt($ujian, $soal);
        \App\Services\UjianHeartbeat::daftarkanPerangkat($att, 'browser-dummy', 'perangkat-dummy-01'); // perangkat halaman aktif + bertoken
        $key = $this->handshake($ujian, $att)->json('key') ?? \App\Support\ExamKey::terbitkan($att, 'perangkat-dummy-01', 1, 'play');
        $ev = '7b1c4a52-3d0e-4c57-9a55-0f6a1d2e3b44';

        // Tanpa Exam Key & tanpa token perangkat: tetap ditolak 409.
        $this->actingAs($this->siswaUser)->postJson(route('ujian.siswa.keluar', [$ujian, $att]), ['tipe' => 'pin_dilepas', 'event_id' => $ev])->assertStatus(409);
        // Dengan Exam Key sah (cookie sims_ek / header): diterima dan mengunci.
        $this->actingAs($this->siswaUser)->withHeader('X-Sims-Exam-Key', $key)
            ->postJson(route('ujian.siswa.keluar', [$ujian, $att]), ['tipe' => 'pin_dilepas', 'event_id' => $ev])
            ->assertOk()->assertJson(['ok' => true, 'event_id' => $ev]);
        $this->assertTrue($att->fresh()->isLocked());
    }

    public function test_laporan_shell_menggemakan_event_id_dan_idempoten(): void
    {
        [$ujian, $soal] = $this->buatUjian();
        $att = $this->attempt($ujian, $soal);
        $ev = '529b9fd1-808a-4fce-bd93-53bd6c8ceba6';
        for ($i = 0; $i < 3; $i++) {
            $this->actingAs($this->siswaUser)->postJson(route('ujian.siswa.keluar', [$ujian, $att]), ['tipe' => 'pin_dilepas', 'event_id' => $ev])
                ->assertOk()->assertJson(['ok' => true, 'event_id' => $ev]);
        }
        $this->assertSame(1, UjianPelanggaran::where('id_attempt', $att->uuid)->count());
        $this->assertSame('event:' . $ev, UjianPelanggaran::where('id_attempt', $att->uuid)->value('detail'));
        $this->actingAs($this->siswaUser)->postJson(route('ujian.siswa.keluar', [$ujian, $att]), ['tipe' => 'pin_dilepas', 'event_id' => 'bukan-uuid'])->assertStatus(422);
    }

    public function test_handshake_menolak_root_emulator_adb_tapi_developer_hanya_dicatat(): void
    {
        // Tetapkan eksplisit: .env lokal pengembang boleh melonggarkan (mis. uji di emulator).
        config(['ujian_shell.tolak_integritas' => ['root', 'emulator', 'adb']]);
        [$ujian, $soal] = $this->buatUjian();
        $att = $this->attempt($ujian, $soal);
        foreach (['root', 'emulator', 'adb'] as $m) {
            $this->handshake($ujian, $att, ['integritas' => [$m]])->assertForbidden()->assertJson(['integritas' => [$m]]);
        }
        $this->handshake($ujian, $att, ['integritas' => ['palsu']])->assertStatus(422);
        $this->handshake($ujian, $att, ['integritas' => ['developer']])->assertOk();
    }

    public function test_halaman_menyediakan_simsexampage_hanya_dengan_exam_key(): void
    {
        [$ujian, $soal] = $this->buatUjian();
        $att = $this->attempt($ujian, $soal);
        $key = $this->handshake($ujian, $att)->json('exam_key');
        $this->actingAs($this->siswaUser)->withHeader('X-Sims-Exam-Key', $key)
            ->get(route('ujian.siswa.kerjakan', [$ujian, $att]))->assertSee('window.SimsExamPage', false)->assertSee('klienTerkunci: true', false);
    }

    // ── fase 6: Safe Exam Browser (iPhone/iPad) ─────────────────────────────────

    private const BEK = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';

    private function buktiSeb(Ujian $ujian, UjianAttempt $att, string $bek = self::BEK): string
    {
        return hash('sha256', route('ujian.siswa.kerjakan', [$ujian, $att]) . $bek);
    }

    public function test_seb_bek_sah_menerbitkan_exam_key_seb_dan_membuka_soal(): void
    {
        config(['ujian_shell.seb_browser_exam_keys' => self::BEK . ' ' . str_repeat('c', 64)]);
        [$ujian, $soal] = $this->buatUjian('bebas', 2, 'wajib_seb_ios');
        $att = $this->attempt($ujian, $soal);

        $this->actingAs($this->siswaUser)->get(route('ujian.siswa.kerjakan', [$ujian, $att]))
            ->assertSee('Gunakan Safe Exam Browser')->assertDontSee('Soal dummy nomor 1');

        $res = $this->actingAs($this->siswaUser)->postJson(route('ujian.siswa.seb', [$ujian, $att]), ['bukti_seb' => $this->buktiSeb($ujian, $att)])->assertOk();
        $key = $res->json('exam_key');
        $this->assertSame('seb', \App\Support\ExamKey::periksa($key, $att)['flavor']);

        $view = $this->actingAs($this->siswaUser)->withHeader('X-Sims-Exam-Key', $key)
            ->get(route('ujian.siswa.kerjakan', [$ujian, $att]))->assertOk()->assertSee('Soal dummy nomor 1');
        $this->assertTrue($view->viewData('klienTerkunci'));
    }

    public function test_seb_bek_salah_attempt_lain_atau_belum_dikonfigurasi_ditolak(): void
    {
        [$ujian, $soal] = $this->buatUjian('bebas', 2, 'wajib_seb_ios');
        $att = $this->attempt($ujian, $soal);
        $att2 = $this->attempt($ujian, $soal);

        // Belum dikonfigurasi → jalur SEB nonaktif.
        $this->actingAs($this->siswaUser)->postJson(route('ujian.siswa.seb', [$ujian, $att]), ['bukti_seb' => $this->buktiSeb($ujian, $att)])->assertForbidden();

        config(['ujian_shell.seb_browser_exam_keys' => self::BEK]);
        $this->actingAs($this->siswaUser)->postJson(route('ujian.siswa.seb', [$ujian, $att]), ['bukti_seb' => $this->buktiSeb($ujian, $att, str_repeat('d', 64))])->assertForbidden();
        // Bukti utk attempt lain tak berlaku di attempt ini.
        $this->actingAs($this->siswaUser)->postJson(route('ujian.siswa.seb', [$ujian, $att]), ['bukti_seb' => $this->buktiSeb($ujian, $att2)])->assertForbidden();
        $this->actingAs($this->siswaUser)->postJson(route('ujian.siswa.seb', [$ujian, $att]), ['bukti_seb' => 'bukan-hex'])->assertStatus(422);
    }

    public function test_kebijakan_seb_dan_android_saling_menolak_klien_lain(): void
    {
        config(['ujian_shell.seb_browser_exam_keys' => self::BEK]);
        [$sebOnly, $soal] = $this->buatUjian('bebas', 2, 'wajib_seb_ios');
        $att = $this->attempt($sebOnly, $soal);
        $this->handshake($sebOnly, $att)->assertForbidden();
        $keyPlay = \App\Support\ExamKey::terbitkan($att, 'perangkat-dummy-01', 1, 'play');
        $this->actingAs($this->siswaUser)->withHeader('X-Sims-Exam-Key', $keyPlay)
            ->get(route('ujian.siswa.kerjakan', [$sebOnly, $att]))->assertDontSee('Soal dummy nomor 1');

        [$android, $soal2] = $this->buatUjian('bebas', 2, 'wajib_shell_android');
        $att2 = $this->attempt($android, $soal2);
        $this->actingAs($this->siswaUser)->postJson(route('ujian.siswa.seb', [$android, $att2]), ['bukti_seb' => $this->buktiSeb($android, $att2)])->assertForbidden();
        // Handshake Android tak bisa menerbitkan flavor 'seb'.
        $this->handshake($android, $att2, ['flavor' => 'seb'])->assertStatus(422);

        // Ujian 'bebas': SEB terverifikasi = klien terkunci (iPhone wajib SEB utk semua ujian).
        [$bebas, $soal3] = $this->buatUjian();
        $att3 = $this->attempt($bebas, $soal3);
        $this->actingAs($this->siswaUser)->postJson(route('ujian.siswa.seb', [$bebas, $att3]), ['bukti_seb' => $this->buktiSeb($bebas, $att3)])->assertOk();
    }

    public function test_exam_key_lewat_cookie_httponly_dan_tidak_dibocorkan_ke_halaman(): void
    {
        [$ujian, $soal] = $this->buatUjian('bebas', 2, 'wajib_shell_android');
        $att = $this->attempt($ujian, $soal);
        $key = $this->handshake($ujian, $att)->json('exam_key');

        $res = $this->actingAs($this->siswaUser)->withCookie('sims_ek', $key)->withHeader('X-Sims-Exam-Key', '')->withHeader('User-Agent', self::UA_UJIAN)
            ->get(route('ujian.siswa.kerjakan', [$ujian, $att]))->assertOk()->assertSee('Soal dummy nomor 1')->assertDontSee($key, false);
        $this->assertTrue($res->viewData('klienTerkunci'));
    }

    // ── revisi akhir: kebijakan gabungan + Exam Key terikat perangkat aktif ─────

    public function test_kebijakan_wajib_klien_terkunci_menerima_android_dan_seb_menolak_browser(): void
    {
        config(['ujian_shell.seb_browser_exam_keys' => self::BEK]);
        [$ujian, $soal] = $this->buatUjian('bebas', 2, 'wajib_klien_terkunci');
        $this->assertTrue($ujian->wajibShell());

        // Browser biasa: gerbang tanpa soal.
        $attB = $this->attempt($ujian, $soal);
        $this->actingAs($this->siswaUser)->get(route('ujian.siswa.kerjakan', [$ujian, $attB]))
            ->assertOk()->assertSee('Safe Exam Browser (iPhone/iPad)')->assertDontSee('Soal dummy nomor 1');

        // Android play.
        $attP = $this->attempt($ujian, $soal);
        $keyP = $this->handshake($ujian, $attP)->assertOk()->json('exam_key');
        $this->actingAs($this->siswaUser)->withHeader('X-Sims-Exam-Key', $keyP)
            ->get(route('ujian.siswa.kerjakan', [$ujian, $attP]))->assertSee('Soal dummy nomor 1');

        // SEB.
        $attS = $this->attempt($ujian, $soal);
        $keyS = $this->actingAs($this->siswaUser)->postJson(route('ujian.siswa.seb', [$ujian, $attS]), ['bukti_seb' => $this->buktiSeb($ujian, $attS)])->assertOk()->json('exam_key');
        $this->actingAs($this->siswaUser)->withHeader('X-Sims-Exam-Key', $keyS)
            ->get(route('ujian.siswa.kerjakan', [$ujian, $attS]))->assertSee('Soal dummy nomor 1');

        // Kiosk-only tetap menolak play; pengaturan menerima nilai baru.
        [$kiosk, $soalK] = $this->buatUjian('bebas', 2, 'wajib_kiosk_android');
        $this->handshake($kiosk, $this->attempt($kiosk, $soalK))->assertForbidden();
        $this->actingAs($this->admin)->post(route('ujian.paket.update', $this->paket), ['nama' => 'PAS HD', 'jenis' => 'pas', 'kebijakan_klien' => 'wajib_klien_terkunci'])->assertSessionHasNoErrors();
        $this->assertSame('wajib_klien_terkunci', $this->paket->fresh()->kebijakan_klien);
    }

    public function test_exam_key_terikat_perangkat_aktif_attempt(): void
    {
        [$ujian, $soal] = $this->buatUjian('bebas', 2, 'wajib_shell_android');
        $att = $this->attempt($ujian, $soal);
        $jawab = ['jawaban' => [['id_soal' => $soal[0]->uuid, 'id_opsi_dipilih' => $this->opsiBenar($soal[0])]]];
        $sinkron = fn (string $token, string $key) => $this->actingAs($this->siswaUser)
            ->withHeaders(['X-Perangkat-Token' => $token, 'X-Sims-Exam-Key' => $key])
            ->postJson(route('ujian.siswa.sinkronBatch', [$ujian, $att]), $jawab);

        // Perangkat A membuka halaman → perangkat aktif terikat ke Exam Key A.
        $keyA = $this->handshake($ujian, $att, ['device_id' => 'perangkat-dummy-A'])->json('exam_key');
        $tokenA = $this->actingAs($this->siswaUser)->withHeader('X-Sims-Exam-Key', $keyA)
            ->get(route('ujian.siswa.kerjakan', [$ujian, $att]))->viewData('perangkatToken');
        $sinkron($tokenA, $keyA)->assertOk();

        // Perangkat B (Exam Key sendiri) mengambil alih → perangkat A ditolak 409 (alur perangkat ganda).
        $keyB = $this->handshake($ujian, $att, ['device_id' => 'perangkat-dummy-B'])->json('exam_key');
        $tokenB = $this->actingAs($this->siswaUser)->withHeader('X-Sims-Exam-Key', $keyB)
            ->get(route('ujian.siswa.kerjakan', [$ujian, $att]))->viewData('perangkatToken');
        $sinkron($tokenA, $keyA)->assertStatus(409);
        $sinkron($tokenB, $keyB)->assertOk();
        $this->assertFalse($att->fresh()->isLocked());

        // Sesi perangkat B memakai Exam Key milik A = klien dimanipulasi → bukti_shell_hilang + kunci.
        $sinkron($tokenB, $keyA)->assertForbidden();
        $this->assertTrue($att->fresh()->isLocked());
        $this->assertSame(1, UjianPelanggaran::where('id_attempt', $att->uuid)->where('tipe', 'bukti_shell_hilang')->count());
    }

    // ── Laporan tim Android 13-12-2026: cookie sims_ek bocor ke WebView portal ────────────

    public function test_cookie_exam_key_dari_webview_portal_tidak_membuka_soal_dan_mengunci(): void
    {
        [$ujian, $soal] = $this->buatUjian('bebas', 2, 'wajib_shell_android');
        $att = $this->attempt($ujian, $soal);
        $key = $this->handshake($ujian, $att)->assertOk()->json('exam_key');

        // Cookie yg sama terkirim dari WebView portal (tempat cookie dibagi) → gerbang, tanpa soal.
        $this->actingAs($this->siswaUser)->withCookie('sims_ek', $key)->withHeader('User-Agent', self::UA_PORTAL)
            ->get(route('ujian.siswa.kerjakan', [$ujian, $att]))
            ->assertOk()->assertSee('Gunakan Aplikasi Ujian SIMS')->assertDontSee('Soal dummy nomor 1');

        // Kirim jawaban dari portal = klien tak sah → bukti_shell_hilang + kunci, jawaban tak disimpan.
        $this->actingAs($this->siswaUser)->withCookie('sims_ek', $key)->withHeader('User-Agent', self::UA_PORTAL)
            ->postJson(route('ujian.siswa.sinkronBatch', [$ujian, $att]), [
                'jawaban' => [['id_soal' => $soal[0]->uuid, 'id_opsi_dipilih' => $this->opsiBenar($soal[0])]],
            ])->assertForbidden();
        $this->assertTrue($att->fresh()->isLocked());
        $this->assertSame(1, UjianPelanggaran::where('id_attempt', $att->uuid)->where('tipe', 'bukti_shell_hilang')->count());
        $this->assertDatabaseMissing('ujian_jawaban', ['id_attempt' => $att->uuid]);
    }

    public function test_cookie_exam_key_di_ujian_bebas_dari_portal_tetap_wajib_layar_penuh(): void
    {
        [$ujian, $soal] = $this->buatUjian();
        $att = $this->attempt($ujian, $soal);
        $key = $this->handshake($ujian, $att)->assertOk()->json('exam_key');

        $portal = $this->actingAs($this->siswaUser)->withCookie('sims_ek', $key)->withHeader('User-Agent', self::UA_PORTAL)
            ->get(route('ujian.siswa.kerjakan', [$ujian, $att]))->assertOk();
        $this->assertFalse($portal->viewData('klienTerkunci'), 'portal tak boleh lolos gerbang layar penuh');

        $ujianApp = $this->actingAs($this->siswaUser)->withCookie('sims_ek', $key)->withHeader('User-Agent', self::UA_UJIAN)
            ->get(route('ujian.siswa.kerjakan', [$ujian, $att]))->assertOk();
        $this->assertTrue($ujianApp->viewData('klienTerkunci'));
    }

    public function test_handshake_ditolak_dari_webview_portal_atau_browser_biasa(): void
    {
        [$ujian, $soal] = $this->buatUjian('bebas', 2, 'wajib_shell_android');
        $att = $this->attempt($ujian, $soal);

        $this->handshake($ujian, $att, [], self::UA_PORTAL)->assertForbidden()->assertCookieMissing('sims_ek');
        $this->handshake($ujian, $att, [], 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome/120.0')->assertForbidden();
        $this->handshake($ujian, $att)->assertOk()->assertCookie('sims_ek');
    }

    public function test_cookie_exam_key_seb_hanya_sah_dari_safe_exam_browser(): void
    {
        [$ujian, $soal] = $this->buatUjian('bebas', 2, 'wajib_seb_ios');
        $att = $this->attempt($ujian, $soal);
        $keySeb = \App\Support\ExamKey::terbitkan($att, 'perangkat-dummy-01', 1, 'seb');

        $this->actingAs($this->siswaUser)->withCookie('sims_ek', $keySeb)->withHeader('User-Agent', self::UA_PORTAL)
            ->get(route('ujian.siswa.kerjakan', [$ujian, $att]))->assertDontSee('Soal dummy nomor 1');
        $this->actingAs($this->siswaUser)->withCookie('sims_ek', $keySeb)
            ->withHeader('User-Agent', 'Mozilla/5.0 (iPad; CPU OS 17_0 like Mac OS X) AppleWebKit/605.1.15 Mobile/15E148 SEB/3.4')
            ->get(route('ujian.siswa.kerjakan', [$ujian, $att]))->assertSee('Soal dummy nomor 1');
    }

    /** Exam Key lewat HEADER (jalur fetch/native shell) tak butuh UA: halaman portal tak bisa membaca cookie HttpOnly. */
    public function test_exam_key_lewat_header_tetap_diterima_tanpa_ua_browser_ujian(): void
    {
        [$ujian, $soal] = $this->buatUjian('bebas', 2, 'wajib_shell_android');
        $att = $this->attempt($ujian, $soal);
        $key = $this->handshake($ujian, $att)->assertOk()->json('exam_key');

        $this->actingAs($this->siswaUser)->withHeader('X-Sims-Exam-Key', $key)->withHeader('User-Agent', 'okhttp/4.12.0')
            ->get(route('ujian.siswa.kerjakan', [$ujian, $att]))->assertOk()->assertSee('Soal dummy nomor 1');
    }

    /**
     * throttle tanpa prefix memakai SATU hitungan per user untuk semua rute: polling status/sinkron
     * dulu menghabiskan jatah 10x/menit "Kumpulkan" & "Mulai", sehingga klik pertama siswa dijawab 429.
     */
    public function test_polling_ujian_tidak_menghabiskan_jatah_kumpulkan_dan_mulai(): void
    {
        [$ujian, $soal] = $this->buatUjian('bebas', 2);
        $att = $this->attempt($ujian, $soal);
        $this->actingAs($this->siswaUser);

        for ($i = 0; $i < 12; $i++) {
            $this->getJson(route('ujian.siswa.status', [$ujian, $att]))->assertOk();
        }

        $this->assertNotSame(429, $this->postJson(route('ujian.siswa.start', $ujian), ['token' => 'salah'])->status());
        $this->assertNotSame(429, $this->postJson(route('ujian.siswa.submit', [$ujian, $att]))->status());
    }

    public function test_kumpulkan_tetap_dibatasi_sepuluh_kali_per_menit(): void
    {
        [$ujian, $soal] = $this->buatUjian('bebas', 2);
        $att = $this->attempt($ujian, $soal);
        $this->actingAs($this->siswaUser);

        for ($i = 0; $i < 10; $i++) {
            $this->assertNotSame(429, $this->postJson(route('ujian.siswa.submit', [$ujian, $att]))->status());
        }
        $this->postJson(route('ujian.siswa.submit', [$ujian, $att]))->assertStatus(429);
    }
}
