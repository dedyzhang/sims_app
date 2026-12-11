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
use App\Models\UjianSesi;
use App\Models\UjianSoal;
use App\Models\UjianSoalOpsi;
use App\Models\User;
use App\Services\UjianHeartbeat;
use App\Support\KlaimPengawas;
use App\Support\TokenRuangan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Perbaikan anti-curang ujian (P0–P2): pembahasan bocor, pengawas tanpa scan, token per ruangan,
 * satu perangkat aktif per attempt, konflik jawaban dua perangkat, dan heartbeat dari cache.
 */
class UjianAntiCurangTest extends TestCase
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

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::create(['username' => 'admin_ac', 'password' => Hash::make('rahasia123'), 'access' => 'admin']);
        $this->paket = UjianPaket::create(['nama' => 'PAS AC', 'jenis' => 'pas', 'created_by' => $this->admin->uuid]);
        $this->ruangan = UjianRuangan::create(['id_ujian_paket' => $this->paket->uuid, 'nama' => 'Ruang AC 1']);
        $this->ruanganLain = UjianRuangan::create(['id_ujian_paket' => $this->paket->uuid, 'nama' => 'Ruang AC 2']);

        $this->kelas = Kelas::create(['tingkat' => 7, 'kelas' => 'A']);
        $this->siswaUser = User::create(['username' => 'siswa_ac', 'password' => Hash::make('rahasia123'), 'access' => 'siswa']);
        $this->siswa = Siswa::create(['id_login' => $this->siswaUser->uuid, 'id_kelas' => $this->kelas->uuid, 'nama' => 'Siswa AC', 'nis' => '7701', 'jk' => 'L', 'face_descriptor' => [0.1, 0.2]]);
        $this->ruangan->peserta()->create(['id_siswa' => $this->siswa->uuid]);

        $this->guruUser = User::create(['username' => 'guru_ac', 'password' => Hash::make('rahasia123'), 'access' => 'guru']);
        Guru::create(['id_login' => $this->guruUser->uuid, 'nama' => 'Guru AC', 'nik' => '9100000001', 'jk' => 'L', 'face_descriptor' => [0.1, 0.2]]);

        $this->sesi = UjianSesi::create(['id_ujian_paket' => $this->paket->uuid, 'tanggal' => now()->toDateString(), 'jam_mulai' => '00:00', 'jam_selesai' => '23:59', 'label' => 'Sesi 1']);
    }

    /** Mapel terjadwal hari ini di sesi test; kelas siswa diizinkan mulai sekarang. */
    private function buatUjian(string $token, string $judul = 'Matematika'): Ujian
    {
        $ujian = Ujian::create([
            'id_pelajaran' => Pelajaran::create(['nama' => $judul, 'kkm' => 75])->uuid,
            'created_by' => $this->admin->uuid, 'id_ujian_paket' => $this->paket->uuid,
            'judul' => 'PAS ' . $judul, 'jenis' => 'pas', 'target_nilai' => 'pas',
            'durasi_menit' => 60, 'status' => 'published',
        ]);
        $soal = UjianSoal::create(['id_ujian' => $ujian->uuid, 'tipe' => 'mcq', 'teks_soal' => '1+1=?', 'poin' => 10, 'urutan' => 1]);
        UjianSoalOpsi::create(['id_soal' => $soal->uuid, 'teks_opsi' => '2', 'is_benar' => true, 'urutan' => 1]);
        UjianSoalOpsi::create(['id_soal' => $soal->uuid, 'teks_opsi' => '3', 'is_benar' => false, 'urutan' => 2]);

        UjianKelas::create([
            'id_ujian' => $ujian->uuid, 'id_kelas' => $this->kelas->uuid, 'token_masuk' => $token,
            'dibuka_mulai' => now()->subHour(), 'dibuka_sampai' => now()->addHours(6),
        ]);
        UjianJadwal::create(['id_ujian_paket' => $this->paket->uuid, 'id_ujian' => $ujian->uuid, 'id_sesi' => $this->sesi->uuid, 'tanggal' => now()->toDateString(), 'jam_mulai' => '00:00', 'jam_selesai' => '23:59']);

        return $ujian;
    }

    private function uk(Ujian $ujian): UjianKelas
    {
        return UjianKelas::where('id_ujian', $ujian->uuid)->firstOrFail();
    }

    private function attempt(Ujian $ujian, array $extra = []): UjianAttempt
    {
        return UjianAttempt::create(array_merge([
            'id_ujian_kelas' => $this->uk($ujian)->uuid, 'id_siswa' => $this->siswaUser->uuid,
            'urutan_soal' => [], 'status' => UjianAttempt::STATUS_IN_PROGRESS,
            'mulai_pada' => now(), 'batas_waktu_pada' => now()->addMinutes(60),
        ], $extra));
    }

    // ── P0-1 pembahasan ─────────────────────────────────────────────────────────

    public function test_pembahasan_tidak_bocor_selama_ujian_masih_terbit(): void
    {
        $ujian = $this->buatUjian('TK1');
        $ujian->update(['tampilkan_pembahasan' => true]);
        $attempt = $this->attempt($ujian, ['status' => UjianAttempt::STATUS_DINILAI, 'total_skor' => 100]);

        $this->actingAs($this->siswaUser)->get(route('ujian.siswa.hasil', [$ujian, $attempt]))
            ->assertOk()->assertDontSee('Pembahasan')->assertDontSee('1+1=?');
    }

    public function test_pembahasan_tampil_setelah_ujian_ditutup(): void
    {
        $ujian = $this->buatUjian('TK2');
        $ujian->update(['tampilkan_pembahasan' => true]);
        $attempt = $this->attempt($ujian, ['status' => UjianAttempt::STATUS_DINILAI, 'total_skor' => 100]);
        $ujian->update(['status' => 'closed']);

        $this->actingAs($this->siswaUser)->get(route('ujian.siswa.hasil', [$ujian, $attempt]))
            ->assertOk()->assertSee('Pembahasan')->assertSee('1+1=?');
    }

    public function test_pembahasan_tampil_bila_jendela_semua_kelas_sudah_lewat(): void
    {
        $ujian = $this->buatUjian('TK3');
        $ujian->update(['tampilkan_pembahasan' => true]);
        $this->uk($ujian)->update(['dibuka_sampai' => now()->subMinute()]);
        $attempt = $this->attempt($ujian, ['status' => UjianAttempt::STATUS_DINILAI, 'total_skor' => 100]);

        $this->actingAs($this->siswaUser)->get(route('ujian.siswa.hasil', [$ujian, $attempt]))
            ->assertOk()->assertSee('1+1=?');
    }

    public function test_halaman_hasil_dan_kerjakan_tidak_di_cache_browser(): void
    {
        $ujian = $this->buatUjian('TK4');
        $attempt = $this->attempt($ujian, ['status' => UjianAttempt::STATUS_DINILAI, 'total_skor' => 0]);

        $hasil = $this->actingAs($this->siswaUser)->get(route('ujian.siswa.hasil', [$ujian, $attempt]));
        $this->assertStringContainsString('no-store', (string) $hasil->headers->get('Cache-Control'));

        $kerjakan = $this->actingAs($this->siswaUser)->get(route('ujian.siswa.kerjakan', [$ujian, $this->attempt($ujian, ['id_siswa' => $this->siswaUser->uuid, 'id_ujian_kelas' => $this->uk($ujian)->uuid])]));
        $kerjakan->assertOk();
        $this->assertStringContainsString('no-store', (string) $kerjakan->headers->get('Cache-Control'));
    }

    // ── P0-2 pengawas & token ruangan ───────────────────────────────────────────

    public function test_guru_tanpa_scan_ditolak_monitor_dan_buka_kunci(): void
    {
        $ujian = $this->buatUjian('TK5');
        $attempt = $this->attempt($ujian, ['dikunci' => true]);

        $this->actingAs($this->guruUser)->get(route('ujian.ruangan.monitor', $this->ruangan))->assertForbidden();
        $this->actingAs($this->guruUser)->post(route('ujian.ruangan.bukaKunci', [$this->ruangan, $attempt]))->assertForbidden();
        $this->assertTrue($attempt->fresh()->isLocked());
    }

    public function test_guru_dengan_scan_qr_boleh_monitor_dan_buka_kunci(): void
    {
        $ujian = $this->buatUjian('TK6');
        $attempt = $this->attempt($ujian, ['dikunci' => true]);

        $this->actingAs($this->guruUser)->get(\App\Support\KlaimPengawas::urlScan($this->ruangan))
            ->assertRedirect(route('ujian.ruangan.monitor', $this->ruangan));

        $this->actingAs($this->guruUser)->get(route('ujian.ruangan.monitor', $this->ruangan))->assertOk();
        $this->actingAs($this->guruUser)->post(route('ujian.ruangan.bukaKunci', [$this->ruangan, $attempt]))->assertRedirect();
        $this->assertFalse($attempt->fresh()->isLocked());
        $this->assertDatabaseHas('activity_log', ['description' => 'Buka kunci siswa oleh pengawas']);
    }

    public function test_klaim_pengawas_terikat_ruangan_dan_guru(): void
    {
        $this->actingAs($this->guruUser)->get(\App\Support\KlaimPengawas::urlScan($this->ruangan));

        $this->actingAs($this->guruUser)->get(route('ujian.ruangan.monitor', $this->ruanganLain))->assertForbidden();
    }

    public function test_admin_tetap_boleh_monitor_tanpa_scan(): void
    {
        $this->actingAs($this->admin)->get(route('ujian.ruangan.monitor', $this->ruangan))->assertOk();
    }

    public function test_token_ruangan_dipakai_siswa_peserta_dan_token_kelas_lama_ditolak(): void
    {
        $ujian = $this->buatUjian('KELAS1');
        $tokenRuangan = TokenRuangan::untuk($this->ruangan->uuid, now()->toDateString(), $this->sesi->uuid);

        $this->actingAs($this->siswaUser)->post(route('ujian.siswa.start', $ujian), ['token' => 'KELAS1']);
        $this->assertSame(0, UjianAttempt::count());

        $this->actingAs($this->siswaUser)->post(route('ujian.siswa.start', $ujian), ['token' => $tokenRuangan])->assertRedirect();
        $this->assertSame(1, UjianAttempt::count());
    }

    public function test_token_ruangan_lain_di_paket_sama_ditolak(): void
    {
        $ujian = $this->buatUjian('KELAS2');
        $tokenRuanganLain = TokenRuangan::untuk($this->ruanganLain->uuid, now()->toDateString(), $this->sesi->uuid);

        $this->actingAs($this->siswaUser)->post(route('ujian.siswa.start', $ujian), ['token' => $tokenRuanganLain]);
        $this->assertSame(0, UjianAttempt::count());
    }

    public function test_token_ruangan_berganti_antar_hari_dan_sesi(): void
    {
        $sesiLain = UjianSesi::create(['id_ujian_paket' => $this->paket->uuid, 'tanggal' => now()->toDateString(), 'jam_mulai' => '08:00', 'jam_selesai' => '09:00', 'label' => 'Sesi 2']);
        $r = $this->ruangan->uuid;
        $hari1 = now()->toDateString();
        $hari2 = now()->addDay()->toDateString();

        $this->assertNotSame(TokenRuangan::untuk($r, $hari1, $this->sesi->uuid), TokenRuangan::untuk($r, $hari2, $this->sesi->uuid));
        $this->assertNotSame(TokenRuangan::untuk($r, $hari1, $this->sesi->uuid), TokenRuangan::untuk($r, $hari1, $sesiLain->uuid));
        $this->assertMatchesRegularExpression('/^[A-HJ-NP-Z2-9]{6}$/', TokenRuangan::untuk($r, $hari1, $this->sesi->uuid));
    }

    public function test_klaim_pengawas_kedaluwarsa_ditolak(): void
    {
        $this->assertFalse(KlaimPengawas::sah($this->guruUser, $this->ruangan));
    }

    // ── P1-4/P1-5 heartbeat & perangkat aktif ───────────────────────────────────

    public function test_perangkat_baru_mengalihkan_perangkat_lama(): void
    {
        $ujian = $this->buatUjian('HB1');
        $attempt = $this->attempt($ujian);

        $lama = UjianHeartbeat::daftarkanPerangkat($attempt, 'browser-hp');
        $baru = UjianHeartbeat::daftarkanPerangkat($attempt, 'browser-laptop');

        $this->assertTrue($baru['bentrok']);
        $this->assertFalse(UjianHeartbeat::perangkatAktif($attempt->uuid, $lama['token']));
        $this->assertTrue(UjianHeartbeat::perangkatAktif($attempt->uuid, $baru['token']));
    }

    public function test_tab_baru_di_browser_sama_bukan_bentrok(): void
    {
        $ujian = $this->buatUjian('HB2');
        $attempt = $this->attempt($ujian);

        UjianHeartbeat::daftarkanPerangkat($attempt, 'browser-sama');
        $tabBaru = UjianHeartbeat::daftarkanPerangkat($attempt, 'browser-sama');

        $this->assertFalse($tabBaru['bentrok']);
    }

    public function test_status_menolak_perangkat_lama_dan_membalas_kunci_dari_cache(): void
    {
        $ujian = $this->buatUjian('HB3');
        $attempt = $this->attempt($ujian);
        $lama = UjianHeartbeat::daftarkanPerangkat($attempt, 'browser-hp');
        UjianHeartbeat::daftarkanPerangkat($attempt, 'browser-laptop');

        $this->actingAs($this->siswaUser)
            ->withHeaders(['X-Perangkat-Token' => $lama['token']])
            ->getJson(route('ujian.siswa.status', [$ujian, $attempt]))
            ->assertOk()->assertJsonPath('perangkat_aktif', false);
    }

    public function test_status_membaca_cache_tanpa_query_attempt(): void
    {
        $ujian = $this->buatUjian('HB4');
        $attempt = $this->attempt($ujian);
        $token = UjianHeartbeat::daftarkanPerangkat($attempt, 'browser-1')['token'];

        // Hangatkan cache (dilakukan otomatis oleh event saved), lalu ukur heartbeat berikutnya.
        $queries = [];
        DB::listen(function ($q) use (&$queries) { $queries[] = $q->sql; });

        $this->actingAs($this->siswaUser)
            ->withHeaders(['X-Perangkat-Token' => $token])
            ->getJson(route('ujian.siswa.status', [$ujian, $attempt]))
            ->assertOk()->assertJsonPath('perangkat_aktif', true)->assertJsonPath('status', 'in_progress');

        $menyentuhAttempt = array_filter($queries, fn ($sql) => str_contains($sql, 'ujian_attempts'));
        $this->assertSame([], array_values($menyentuhAttempt));
    }

    public function test_kunci_dari_perangkat_lain_terbaca_heartbeat(): void
    {
        $ujian = $this->buatUjian('HB5');
        $attempt = $this->attempt($ujian);
        $token = UjianHeartbeat::daftarkanPerangkat($attempt, 'browser-1')['token'];

        $attempt->update(['dikunci' => true]); // mis. pengawas/guru lain mengunci lewat jalur normal

        $this->actingAs($this->siswaUser)
            ->withHeaders(['X-Perangkat-Token' => $token])
            ->getJson(route('ujian.siswa.status', [$ujian, $attempt]))
            ->assertJsonPath('dikunci', true);
    }

    public function test_tanpa_layar_penuh_dicatat_sekali(): void
    {
        $ujian = $this->buatUjian('HB6');
        $attempt = $this->attempt($ujian);
        $token = UjianHeartbeat::daftarkanPerangkat($attempt, 'browser-ios')['token'];

        for ($i = 0; $i < 3; $i++) {
            $this->actingAs($this->siswaUser)
                ->withHeaders(['X-Perangkat-Token' => $token])
                ->getJson(route('ujian.siswa.status', [$ujian, $attempt]) . '?tf=1');
        }

        $this->assertSame(1, UjianPelanggaran::where('id_attempt', $attempt->uuid)->where('tipe', 'tanpa_layar_penuh')->count());
    }

    public function test_sinkron_dari_perangkat_lama_ditolak_409(): void
    {
        $ujian = $this->buatUjian('HB7');
        $attempt = $this->attempt($ujian);
        $lama = UjianHeartbeat::daftarkanPerangkat($attempt, 'browser-hp')['token'];
        UjianHeartbeat::daftarkanPerangkat($attempt, 'browser-laptop');

        $soal = UjianSoal::where('id_ujian', $ujian->uuid)->firstOrFail();
        $this->actingAs($this->siswaUser)
            ->withHeaders(['X-Perangkat-Token' => $lama])
            ->postJson(route('ujian.siswa.sinkronBatch', [$ujian, $attempt]), ['jawaban' => [['id_soal' => $soal->uuid]]])
            ->assertStatus(409)->assertJsonPath('perangkat_lain', true);
    }

    // ── P0-3 konflik jawaban dua perangkat ──────────────────────────────────────

    public function test_jawaban_basi_dari_perangkat_tidak_menimpa_jawaban_server(): void
    {
        $ujian = $this->buatUjian('HB8');
        $attempt = $this->attempt($ujian);
        $token = UjianHeartbeat::daftarkanPerangkat($attempt, 'browser-1')['token'];

        $soal = UjianSoal::where('id_ujian', $ujian->uuid)->firstOrFail();
        [$opsiBenar, $opsiSalah] = UjianSoalOpsi::where('id_soal', $soal->uuid)->orderBy('urutan')->pluck('uuid')->all();

        // Server sudah punya jawaban BARU (opsi benar), ditulis 5 menit lalu.
        UjianJawaban::create(['id_attempt' => $attempt->uuid, 'id_soal' => $soal->uuid, 'id_opsi_dipilih' => $opsiBenar, 'dijawab_pada' => now()->subMinutes(5)]);

        // Perangkat basi mengirim jawaban yg dibuat 1 jam lalu (opsi salah).
        $this->actingAs($this->siswaUser)
            ->withHeaders(['X-Perangkat-Token' => $token])
            ->postJson(route('ujian.siswa.sinkronBatch', [$ujian, $attempt]), ['jawaban' => [[
                'id_soal' => $soal->uuid, 'id_opsi_dipilih' => $opsiSalah,
                'dijawab_ms' => now()->subHour()->getTimestampMs(),
            ]]])->assertOk()
            ->assertJsonPath('count', 0)
            // Klien menyelaraskan tampilan dari salinan server ini & tidak mengirim ulang (R3).
            ->assertJsonPath('ditolak.0.id_soal', $soal->uuid)
            ->assertJsonPath('ditolak.0.id_opsi_dipilih', $opsiBenar);

        $this->assertSame($opsiBenar, UjianJawaban::where('id_attempt', $attempt->uuid)->where('id_soal', $soal->uuid)->value('id_opsi_dipilih'));
    }

    public function test_jawaban_lebih_baru_dari_perangkat_menimpa_server(): void
    {
        $ujian = $this->buatUjian('HB9');
        $attempt = $this->attempt($ujian);
        $token = UjianHeartbeat::daftarkanPerangkat($attempt, 'browser-1')['token'];

        $soal = UjianSoal::where('id_ujian', $ujian->uuid)->firstOrFail();
        [$opsiBenar, $opsiSalah] = UjianSoalOpsi::where('id_soal', $soal->uuid)->orderBy('urutan')->pluck('uuid')->all();
        UjianJawaban::create(['id_attempt' => $attempt->uuid, 'id_soal' => $soal->uuid, 'id_opsi_dipilih' => $opsiBenar, 'dijawab_pada' => now()->subHour()]);

        $this->actingAs($this->siswaUser)
            ->withHeaders(['X-Perangkat-Token' => $token])
            ->postJson(route('ujian.siswa.sinkronBatch', [$ujian, $attempt]), ['jawaban' => [[
                'id_soal' => $soal->uuid, 'id_opsi_dipilih' => $opsiSalah,
                'dijawab_ms' => now()->subMinute()->getTimestampMs(),
            ]]])->assertOk()->assertJsonPath('versi', 1);

        $this->assertSame($opsiSalah, UjianJawaban::where('id_attempt', $attempt->uuid)->where('id_soal', $soal->uuid)->value('id_opsi_dipilih'));
    }

    /**
     * Regresi uji shell 05-12-2026: browser mengirim dijawab_ms PECAHAN (Date.now() + koreksi jam
     * dari performance.timeOrigin), mis. 1796441250844.7. Dulu divalidasi 'integer' -> 422 ->
     * jawaban tak pernah tersimpan -> skor 0. Harus diterima, dibulatkan, dan terhitung saat kumpul.
     */
    public function test_dijawab_ms_pecahan_diterima_dan_jawaban_terhitung(): void
    {
        $ujian = $this->buatUjian('HB10');
        $attempt = $this->attempt($ujian);
        $token = UjianHeartbeat::daftarkanPerangkat($attempt, 'browser-1')['token'];

        $soal = UjianSoal::where('id_ujian', $ujian->uuid)->firstOrFail();
        $opsiBenar = UjianSoalOpsi::where('id_soal', $soal->uuid)->where('is_benar', true)->value('uuid');
        $msPecahan = now()->subSeconds(30)->getTimestampMs() + 0.7;

        $this->actingAs($this->siswaUser)
            ->withHeaders(['X-Perangkat-Token' => $token])
            ->postJson(route('ujian.siswa.sinkronBatch', [$ujian, $attempt]), ['jawaban' => [[
                'id_soal' => $soal->uuid, 'id_opsi_dipilih' => $opsiBenar, 'dijawab_ms' => $msPecahan,
            ]]])->assertOk()->assertJsonPath('count', 1);

        $this->assertSame($opsiBenar, UjianJawaban::where('id_attempt', $attempt->uuid)->where('id_soal', $soal->uuid)->value('id_opsi_dipilih'));

        $this->actingAs($this->siswaUser)
            ->withHeaders(['X-Perangkat-Token' => $token])
            ->postJson(route('ujian.siswa.submit', [$ujian, $attempt]))->assertOk();

        $this->assertEquals(10, (float) $attempt->fresh()->skor_objektif);
    }

    public function test_dijawab_pada_dari_perangkat_disimpan_dalam_zona_waktu_app(): void
    {
        $this->assertSame('Asia/Jakarta', config('app.timezone'));
        $ujian = $this->buatUjian('TZ1');
        $attempt = $this->attempt($ujian);
        $token = UjianHeartbeat::daftarkanPerangkat($attempt, 'browser-1')['token'];
        $soal = UjianSoal::where('id_ujian', $ujian->uuid)->firstOrFail();
        $opsi = UjianSoalOpsi::where('id_soal', $soal->uuid)->value('uuid');
        $ms = now()->subMinutes(2)->getTimestampMs();

        $this->actingAs($this->siswaUser)
            ->withHeaders(['X-Perangkat-Token' => $token])
            ->postJson(route('ujian.siswa.sinkronBatch', [$ujian, $attempt]), ['jawaban' => [[
                'id_soal' => $soal->uuid, 'id_opsi_dipilih' => $opsi, 'dijawab_ms' => $ms,
            ]]])->assertOk()->assertJsonPath('count', 1);

        // Kolom datetime tanpa zona: harus jam lokal app, bukan jam UTC.
        $mentah = \Illuminate\Support\Facades\DB::table('ujian_jawaban')->where('id_attempt', $attempt->uuid)->value('dijawab_pada');
        $this->assertSame(\Carbon\Carbon::createFromTimestampMs($ms)->setTimezone('Asia/Jakarta')->format('Y-m-d H:i:s'), $mentah);
        // Epoch tetap sama (presisi detik kolom datetime).
        $tersimpan = UjianJawaban::where('id_attempt', $attempt->uuid)->first()->dijawab_pada;
        $this->assertSame(intdiv($ms, 1000) * 1000, $tersimpan->getTimestampMs());
    }

    public function test_jawaban_basi_tidak_menimpa_jawaban_baru_yang_juga_dari_perangkat(): void
    {
        $ujian = $this->buatUjian('TZ2');
        $attempt = $this->attempt($ujian);
        $token = UjianHeartbeat::daftarkanPerangkat($attempt, 'browser-1')['token'];
        $soal = UjianSoal::where('id_ujian', $ujian->uuid)->firstOrFail();
        [$opsiBenar, $opsiSalah] = UjianSoalOpsi::where('id_soal', $soal->uuid)->orderBy('urutan')->pluck('uuid')->all();
        $kirim = fn (string $opsi, int $ms) => $this->actingAs($this->siswaUser)
            ->withHeaders(['X-Perangkat-Token' => $token])
            ->postJson(route('ujian.siswa.sinkronBatch', [$ujian, $attempt]), ['jawaban' => [[
                'id_soal' => $soal->uuid, 'id_opsi_dipilih' => $opsi, 'dijawab_ms' => $ms,
            ]]]);

        // Jawaban baru (5 menit lalu) lewat sinkron, lalu antrean basi (1 jam lalu) menyusul.
        $kirim($opsiBenar, now()->subMinutes(5)->getTimestampMs())->assertOk()->assertJsonPath('count', 1);
        $kirim($opsiSalah, now()->subHour()->getTimestampMs())->assertOk()->assertJsonPath('count', 0);

        $this->assertSame($opsiBenar, UjianJawaban::where('id_attempt', $attempt->uuid)->where('id_soal', $soal->uuid)->value('id_opsi_dipilih'));
    }

    public function test_kunci_kelas_token_tetap_dipakai_siswa_tanpa_ruangan(): void
    {
        $siswaTanpaRuangan = User::create(['username' => 'siswa_tanpa_ruang', 'password' => Hash::make('rahasia123'), 'access' => 'siswa']);
        Siswa::create(['id_login' => $siswaTanpaRuangan->uuid, 'id_kelas' => $this->kelas->uuid, 'nama' => 'Tanpa Ruang', 'nis' => '7702', 'jk' => 'L', 'face_descriptor' => [0.1, 0.2]]);
        $ujian = $this->buatUjian('KELASX');

        $this->actingAs($siswaTanpaRuangan)->post(route('ujian.siswa.start', $ujian), ['token' => 'KELASX'])->assertRedirect();
        $this->assertSame(1, UjianAttempt::where('id_siswa', $siswaTanpaRuangan->uuid)->count());
    }

    // ── Revisi 1 ────────────────────────────────────────────────────────────────

    public function test_url_scan_tanpa_tanda_tangan_tidak_memberi_klaim_pengawas(): void
    {
        $ujian = $this->buatUjian('RV1');
        $attempt = $this->attempt($ujian, ['dikunci' => true]);

        // Cukup tahu UUID ruangan (URL polos) -> ditolak dgn pesan scan QR fisik.
        $this->actingAs($this->guruUser)->get(route('ujian.ruangan.scan', $this->ruangan))
            ->assertForbidden()
            ->assertSee('Scan QR yang tertempel di ruangan');
        $this->actingAs($this->guruUser)->get(route('ujian.ruangan.monitor', $this->ruangan))->assertForbidden();
        $this->actingAs($this->guruUser)->post(route('ujian.ruangan.bukaKunci', [$this->ruangan, $attempt]))->assertForbidden();
        $this->assertTrue($attempt->fresh()->isLocked());
        $this->assertDatabaseMissing('ujian_berita_acara', ['id_ruangan' => $this->ruangan->uuid]);
        $this->assertDatabaseHas('activity_log', ['description' => 'Scan pengawas ditolak: URL tanpa tanda tangan']);
    }

    public function test_url_scan_dengan_tanda_tangan_ruangan_lain_ditolak(): void
    {
        $this->buatUjian('RV2');
        $urlLain = KlaimPengawas::urlScan($this->ruanganLain);
        // Tanda tangan ruangan lain ditempel ke ruangan ini -> tak sah.
        $palsu = str_replace($this->ruanganLain->uuid, $this->ruangan->uuid, $urlLain);

        $this->actingAs($this->guruUser)->get($palsu)->assertForbidden();
        $this->actingAs($this->guruUser)->get(route('ujian.ruangan.monitor', $this->ruangan))->assertForbidden();
    }

    public function test_siswa_tetap_bisa_scan_qr_lama_tanpa_tanda_tangan(): void
    {
        $this->buatUjian('RV3');

        $this->actingAs($this->siswaUser)->get(route('ujian.ruangan.scan', $this->ruangan))->assertOk();
        $this->assertDatabaseHas('ujian_daftar_hadir', ['id_siswa' => $this->siswa->uuid, 'id_ruangan' => $this->ruangan->uuid, 'status' => 'hadir']);
    }

    public function test_halaman_dan_cetak_qr_ruangan_memakai_url_bertanda_tangan(): void
    {
        $url = KlaimPengawas::urlScan($this->ruangan);
        $this->assertStringContainsString('signature=', $url);

        $this->actingAs($this->admin)->get(route('ujian.paket.ruangan.show', [$this->paket, $this->ruangan]))
            ->assertOk()->assertSee($url);
        $this->actingAs($this->admin)->get(route('ujian.paket.ruangan.cetak', [$this->paket, $this->ruangan]))
            ->assertOk()->assertSee('signature=', false);
    }

    public function test_status_id_attempt_bukan_uuid_404_tanpa_query(): void
    {
        $ujian = $this->buatUjian('RV4');

        DB::flushQueryLog();
        DB::enableQueryLog();
        $res = $this->actingAs($this->siswaUser)->getJson(route('ujian.siswa.status', [$ujian->uuid, 'bukan-uuid-acak']));
        $queries = collect(DB::getQueryLog())->pluck('query');
        DB::disableQueryLog();

        $res->assertNotFound();
        $this->assertFalse($queries->contains(fn ($q) => str_contains($q, 'ujian_attempts')), 'Probe ID acak tak boleh menyentuh ujian_attempts.');
    }

    public function test_kerjakan_membawa_waktu_jawab_server_per_soal(): void
    {
        $ujian = $this->buatUjian('RV5');
        $soal = UjianSoal::where('id_ujian', $ujian->uuid)->firstOrFail();
        $attempt = $this->attempt($ujian, ['urutan_soal' => [$soal->uuid]]);
        $dijawab = now()->subMinutes(3)->startOfSecond();
        UjianJawaban::create(['id_attempt' => $attempt->uuid, 'id_soal' => $soal->uuid, 'id_opsi_dipilih' => null, 'dijawab_pada' => $dijawab]);

        $this->actingAs($this->siswaUser)->get(route('ujian.siswa.kerjakan', [$ujian, $attempt]))
            ->assertOk()
            ->assertSee('waktuJawabServer', false)
            ->assertSee((string) $dijawab->getTimestampMs(), false);
    }
}
