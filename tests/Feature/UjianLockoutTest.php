<?php

namespace Tests\Feature;

use App\Models\Guru;
use App\Models\Kelas;
use App\Models\Ngajar;
use App\Models\Pelajaran;
use App\Models\Siswa;
use App\Models\Ujian;
use App\Models\UjianAttempt;
use App\Models\UjianKelas;
use App\Models\UjianSoal;
use App\Models\UjianSoalOpsi;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Fase 3 modul Ujian: keluar layar penuh / ganti tab -> attempt terkunci + tercatat
 * di ujian_pelanggaran, dan selama terkunci endpoint jawab/kumpul wajib 403.
 * Reset-kunci oleh guru (UjianMonitorController) baru dibangun Fase 5 — belum diuji di sini.
 */
class UjianLockoutTest extends TestCase
{
    use RefreshDatabase;

    private Ujian $ujian;
    private UjianAttempt $attempt;
    private User $siswaUser;
    private UjianSoal $soal;

    protected function setUp(): void
    {
        parent::setUp();
        $pelajaran = Pelajaran::create(['nama' => 'Matematika', 'kkm' => 75]);
        $kelas = Kelas::create(['tingkat' => 7, 'kelas' => 'A']);

        $guruUser = User::create(['username' => 'guru_lock', 'password' => Hash::make('rahasia123'), 'access' => 'guru']);
        $guru = Guru::create(['id_login' => $guruUser->uuid, 'nama' => 'Guru Lock', 'nik' => '2222222222', 'jk' => 'L', 'face_descriptor' => [0.1, 0.2]]);
        Ngajar::create(['id_guru' => $guru->uuid, 'id_pelajaran' => $pelajaran->uuid, 'id_kelas' => $kelas->uuid]);

        $this->ujian = Ujian::create([
            'id_pelajaran' => $pelajaran->uuid, 'created_by' => $guruUser->uuid,
            'judul' => 'PTS Kunci', 'jenis' => 'pts', 'target_nilai' => 'pts',
            'durasi_menit' => 60, 'status' => 'published',
        ]);
        $this->soal = UjianSoal::create(['id_ujian' => $this->ujian->uuid, 'tipe' => 'mcq', 'teks_soal' => '2+2=?', 'poin' => 10, 'urutan' => 1]);
        UjianSoalOpsi::create(['id_soal' => $this->soal->uuid, 'teks_opsi' => '4', 'is_benar' => true, 'urutan' => 1]);
        UjianSoalOpsi::create(['id_soal' => $this->soal->uuid, 'teks_opsi' => '5', 'is_benar' => false, 'urutan' => 2]);

        $ujianKelas = UjianKelas::create(['id_ujian' => $this->ujian->uuid, 'id_kelas' => $kelas->uuid, 'token_masuk' => 'TOKENLOCK']);

        $this->siswaUser = User::create(['username' => 'siswa_lock', 'password' => Hash::make('rahasia123'), 'access' => 'siswa']);
        Siswa::create(['id_login' => $this->siswaUser->uuid, 'id_kelas' => $kelas->uuid, 'nama' => 'Siswa Lock', 'nis' => '5001', 'jk' => 'L', 'face_descriptor' => [0.1, 0.2]]);

        $this->actingAs($this->siswaUser)->post(route('ujian.siswa.start', $this->ujian), ['token' => 'TOKENLOCK'])->assertRedirect();
        $this->attempt = UjianAttempt::where('id_siswa', $this->siswaUser->uuid)->firstOrFail();
    }

    public function test_keluar_fullscreen_mengunci_attempt_dan_mencatat_pelanggaran(): void
    {
        $this->actingAs($this->siswaUser)
            ->postJson(route('ujian.siswa.keluar', [$this->ujian, $this->attempt]), ['tipe' => 'keluar_fullscreen'])
            ->assertOk()->assertJson(['ok' => true]);

        $this->attempt->refresh();
        $this->assertTrue($this->attempt->dikunci);
        $this->assertDatabaseHas('ujian_pelanggaran', [
            'id_attempt' => $this->attempt->uuid, 'id_siswa' => $this->siswaUser->uuid, 'tipe' => 'keluar_fullscreen',
        ]);
    }

    public function test_ganti_tab_juga_mengunci_dengan_tipe_berbeda(): void
    {
        $this->actingAs($this->siswaUser)
            ->postJson(route('ujian.siswa.keluar', [$this->ujian, $this->attempt]), ['tipe' => 'ganti_tab'])
            ->assertOk();

        $this->assertDatabaseHas('ujian_pelanggaran', ['id_attempt' => $this->attempt->uuid, 'tipe' => 'ganti_tab']);
        $this->assertTrue($this->attempt->fresh()->dikunci);
    }

    public function test_saat_terkunci_jawab_dan_kumpul_ditolak(): void
    {
        $this->attempt->update(['dikunci' => true]);

        $this->actingAs($this->siswaUser)->postJson(route('ujian.siswa.jawab', [$this->ujian, $this->attempt]), [
            'id_soal' => $this->soal->uuid, 'id_opsi_dipilih' => $this->soal->opsi()->first()->uuid,
        ])->assertForbidden();

        $this->actingAs($this->siswaUser)->postJson(route('ujian.siswa.submit', [$this->ujian, $this->attempt]))->assertForbidden();

        $this->assertDatabaseMissing('ujian_jawaban', ['id_attempt' => $this->attempt->uuid, 'id_soal' => $this->soal->uuid]);
    }

    public function test_lapor_keluar_dua_kali_tidak_dobel_catat_pelanggaran(): void
    {
        $this->actingAs($this->siswaUser)->postJson(route('ujian.siswa.keluar', [$this->ujian, $this->attempt]), ['tipe' => 'keluar_fullscreen'])->assertOk();
        $this->actingAs($this->siswaUser)->postJson(route('ujian.siswa.keluar', [$this->ujian, $this->attempt]), ['tipe' => 'keluar_fullscreen'])->assertOk();

        $this->assertSame(1, \App\Models\UjianPelanggaran::where('id_attempt', $this->attempt->uuid)->count());
    }

    public function test_siswa_lain_tidak_bisa_lapor_keluar_utk_attempt_orang(): void
    {
        $siswaLain = User::create(['username' => 'siswa_lock_lain', 'password' => Hash::make('rahasia123'), 'access' => 'siswa']);
        Siswa::create(['id_login' => $siswaLain->uuid, 'id_kelas' => $this->attempt->ujianKelas->id_kelas, 'nama' => 'Siswa Lain', 'nis' => '5002', 'jk' => 'L', 'face_descriptor' => [0.1, 0.2]]);

        $this->actingAs($siswaLain)
            ->postJson(route('ujian.siswa.keluar', [$this->ujian, $this->attempt]), ['tipe' => 'keluar_fullscreen'])
            ->assertForbidden();

        $this->assertFalse($this->attempt->fresh()->dikunci);
    }

    /** Temuan LOW 05-12-2026: attempt ujian A lewat URL ujian B ditolak 404 tanpa efek samping. */
    public function test_attempt_lewat_url_ujian_lain_ditolak_404_tanpa_efek(): void
    {
        $ujianLain = $this->ujianWajibShell(Ujian::KLIEN_BEBAS);
        $token = \App\Services\UjianHeartbeat::daftarkanPerangkat($this->attempt, 'browser-1')['token'];
        $siswa = $this->actingAs($this->siswaUser)->withHeaders(['X-Perangkat-Token' => $token]);

        $siswa->postJson(route('ujian.siswa.keluar', [$ujianLain, $this->attempt]), ['tipe' => 'ganti_tab'])->assertNotFound();
        $siswa->postJson(route('ujian.siswa.submit', [$ujianLain, $this->attempt]))->assertNotFound();
        $siswa->get(route('ujian.siswa.kerjakan', [$ujianLain, $this->attempt]))->assertNotFound();
        $siswa->get(route('ujian.siswa.hasil', [$ujianLain, $this->attempt]))->assertNotFound();

        $this->attempt->refresh();
        $this->assertFalse($this->attempt->dikunci);
        $this->assertSame(UjianAttempt::STATUS_IN_PROGRESS, $this->attempt->status);
        $this->assertSame(0, \App\Models\UjianPelanggaran::where('id_attempt', $this->attempt->uuid)->count());

        // URL yg benar tetap jalan.
        $siswa->postJson(route('ujian.siswa.submit', [$this->ujian, $this->attempt]))->assertOk();
    }

    /** URL ujian wajib-shell lain tak boleh mengunci attempt ini (bukti_shell_hilang) sebelum 404. */
    public function test_jawab_lanjut_sinkron_lewat_url_ujian_wajib_shell_lain_404_tanpa_mengunci(): void
    {
        $ujianShell = $this->ujianWajibShell();
        $token = \App\Services\UjianHeartbeat::daftarkanPerangkat($this->attempt, 'browser-1')['token'];
        $siswa = $this->actingAs($this->siswaUser)->withHeaders(['X-Perangkat-Token' => $token]);
        $opsi = $this->soal->opsi()->first()->uuid;

        $siswa->postJson(route('ujian.siswa.jawab', [$ujianShell, $this->attempt]), ['id_soal' => $this->soal->uuid, 'id_opsi_dipilih' => $opsi])->assertNotFound();
        $siswa->postJson(route('ujian.siswa.sinkronBatch', [$ujianShell, $this->attempt]), ['jawaban' => [['id_soal' => $this->soal->uuid, 'id_opsi_dipilih' => $opsi]]])->assertNotFound();
        $siswa->postJson(route('ujian.siswa.lanjut', [$ujianShell, $this->attempt]), [])->assertNotFound();

        $this->assertFalse($this->attempt->fresh()->dikunci);
        $this->assertSame(0, \App\Models\UjianPelanggaran::where('id_attempt', $this->attempt->uuid)->count());
        $this->assertDatabaseMissing('ujian_jawaban', ['id_attempt' => $this->attempt->uuid]);
    }

    /**
     * Ujian wajib aplikasi ujian Android di kelas yg sama dgn setUp; token TOKENSHELL. Perangkat diatur
     * per PAKET (FL 13-12-2026) → ujian dimasukkan ke paket ber-kebijakan itu (tanpa wajib scan QR).
     */
    private function ujianWajibShell(string $kebijakan = Ujian::KLIEN_SHELL_ANDROID): Ujian
    {
        $paket = \App\Models\UjianPaket::create([
            'nama' => 'Paket Shell Dummy', 'jenis' => 'pts', 'created_by' => $this->ujian->created_by, 'kebijakan_klien' => $kebijakan,
        ]);
        $ujian = Ujian::create([
            'id_pelajaran' => $this->ujian->id_pelajaran, 'created_by' => $this->ujian->created_by, 'id_ujian_paket' => $paket->uuid,
            'judul' => 'PTS Shell', 'jenis' => 'pts', 'target_nilai' => 'pts',
            'durasi_menit' => 60, 'status' => 'published',
        ]);
        $soal = UjianSoal::create(['id_ujian' => $ujian->uuid, 'tipe' => 'mcq', 'teks_soal' => '3+3=?', 'poin' => 10, 'urutan' => 1]);
        UjianSoalOpsi::create(['id_soal' => $soal->uuid, 'teks_opsi' => '6', 'is_benar' => true, 'urutan' => 1]);
        UjianKelas::create(['id_ujian' => $ujian->uuid, 'id_kelas' => $this->attempt->ujianKelas->id_kelas, 'token_masuk' => 'TOKENSHELL']);

        return $ujian;
    }

    /**
     * Temuan uji shell 05-12-2026 (MEDIUM): mulai ujian wajib-shell dari browser biasa dulu membuat
     * attempt in_progress & menjalankan timer padahal soal tak bisa dikerjakan di browser itu.
     */
    public function test_mulai_ujian_wajib_shell_dari_browser_biasa_ditolak_tanpa_attempt(): void
    {
        $ujian = $this->ujianWajibShell();

        $this->actingAs($this->siswaUser)
            ->withHeader('User-Agent', 'Mozilla/5.0 (Linux; Android 14) Chrome/131.0 Mobile Safari/537.36')
            ->post(route('ujian.siswa.start', $ujian), ['token' => 'TOKENSHELL'])
            ->assertRedirect()->assertSessionHasErrors('token');
        $this->actingAs($this->siswaUser)
            ->withHeader('User-Agent', 'Mozilla/5.0 Chrome/131.0')
            ->postJson(route('ujian.siswa.start', $ujian), ['token' => 'TOKENSHELL'])
            ->assertForbidden()->assertJsonPath('aplikasi_ujian_wajib', true);

        $this->assertSame(0, UjianAttempt::whereHas('ujianKelas', fn ($q) => $q->where('id_ujian', $ujian->uuid))->count());
    }

    public function test_mulai_ujian_wajib_shell_dari_aplikasi_ujian_sd_dan_smp_diterima(): void
    {
        foreach (['SIMS-SMP-Exam/1', 'SIMS-SD-Exam/1'] as $penanda) {
            $ujian = $this->ujianWajibShell();
            $this->actingAs($this->siswaUser)
                ->withHeader('User-Agent', 'Mozilla/5.0 (Linux; Android 14; wv) Chrome/131.0 Mobile Safari/537.36 ' . $penanda)
                ->post(route('ujian.siswa.start', $ujian), ['token' => 'TOKENSHELL'])
                ->assertRedirect()->assertSessionHasNoErrors();
            $this->assertSame(1, UjianAttempt::whereHas('ujianKelas', fn ($q) => $q->where('id_ujian', $ujian->uuid))->count());
        }
    }

    public function test_halaman_terkunci_berpenanda_untuk_lanjut_otomatis_setelah_dibuka(): void
    {
        $this->attempt->update(['dikunci' => true]);
        $this->actingAs($this->siswaUser)->get(route('ujian.siswa.kerjakan', [$this->ujian, $this->attempt]))
            ->assertOk()->assertSee('data-ujian-terkunci', false)->assertSee('lanjut otomatis');

        $this->attempt->update(['dikunci' => false]);
        $this->actingAs($this->siswaUser)->get(route('ujian.siswa.kerjakan', [$this->ujian, $this->attempt]))
            ->assertOk()->assertDontSee('data-ujian-terkunci', false);
    }

    public function test_halaman_terkunci_tanpa_token_perangkat_tahu_kunci_dibuka_lewat_status(): void
    {
        \App\Services\UjianHeartbeat::daftarkanPerangkat($this->attempt, 'browser-hp');
        $status = route('ujian.siswa.status', [$this->ujian, $this->attempt]);

        $this->attempt->update(['dikunci' => true]);
        $this->actingAs($this->siswaUser)->get(route('ujian.siswa.kerjakan', [$this->ujian, $this->attempt]))
            ->assertOk()->assertSee('data-ujian-terkunci', false)->assertSee($this->attempt->uuid . '\/status', false);
        $this->getJson($status)->assertOk()->assertJson(['perangkat_aktif' => false, 'dikunci' => true, 'kunci_terbuka' => false]);

        // Perangkat tanpa token tetap dianggap terkunci oleh halaman soal; hanya 'kunci_terbuka' yg berubah.
        $this->attempt->update(['dikunci' => false]);
        $this->getJson($status)->assertOk()->assertJson(['perangkat_aktif' => false, 'dikunci' => true, 'kunci_terbuka' => true]);
    }

    public function test_mulai_ujian_bebas_dari_browser_biasa_tetap_boleh(): void
    {
        // setUp sudah memulai ujian kebijakan 'bebas' dari klien tanpa penanda aplikasi ujian.
        $this->assertSame(UjianAttempt::STATUS_IN_PROGRESS, $this->attempt->status);
    }

    public function test_overlay_terkunci_di_halaman_kerjakan_memantau_buka_kunci(): void
    {
        // L-1 uji ulang 05-12-2026: overlay "Ujian Terkunci" (kunci di sisi klien sebelum muat ulang)
        // harus lanjut sendiri setelah pengawas membuka kunci, bukan menunggu tombol Muat Ulang.
        $this->actingAs($this->siswaUser)->get(route('ujian.siswa.kerjakan', [$this->ujian, $this->attempt]))
            ->assertOk()
            ->assertSee('jadwalkanCekBukaKunci', false)
            ->assertSee('_kunciTerkonfirmasi', false);
    }

    public function test_widget_ai_asisten_tidak_tampil_di_halaman_ujian_siswa(): void
    {
        // L-2: tombol "AI Asisten SIMS" tak boleh muncul di halaman ujian walau Mode Ujian global mati.
        // Sejak perbaikan review Play (10-12-2026) widget AI generatif memang tak lagi tampil utk siswa
        // di halaman mana pun (route ai.chat.* menolak siswa → widget rusak). Kontrol: guru tetap melihatnya.
        $this->assertFalse(\App\Support\ModeUjian::aktif());
        $widget = 'x-data="aiAssistant()"';

        $guru = \App\Models\User::create(['username' => 'UJI-guru-widget', 'password' => \Illuminate\Support\Facades\Hash::make('password'), 'access' => 'guru']);
        $this->actingAs($guru)->get('/dashboard')->assertOk()->assertSee($widget, false);

        $this->actingAs($this->siswaUser)->get(route('ujian.siswa.index'))
            ->assertOk()->assertDontSee($widget, false);

        $this->actingAs($this->siswaUser)->get(route('ujian.siswa.kerjakan', [$this->ujian, $this->attempt]))
            ->assertOk()->assertDontSee($widget, false);
        $this->actingAs($this->siswaUser)->get(route('ujian.siswa.gate', $this->ujian))
            ->assertDontSee($widget, false);

        $this->attempt->update(['dikunci' => true]);
        $this->actingAs($this->siswaUser)->get(route('ujian.siswa.kerjakan', [$this->ujian, $this->attempt]))
            ->assertOk()->assertSee('data-ujian-terkunci', false)->assertDontSee($widget, false);
    }

    public function test_endpoint_ai_chat_tetap_menolak_siswa(): void
    {
        $this->actingAs($this->siswaUser)->getJson('/ai/chat/history')->assertForbidden();
    }

    private const UA_IPHONE_SAFARI = 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_7 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.7 Mobile/15E148 Safari/604.1';
    private const UA_CHROME_DESKTOP = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Safari/537.36';
    private const UA_SHELL_SMP = 'Mozilla/5.0 (Linux; Android 14; wv) Chrome/131.0 Mobile Safari/537.36 SIMS-SMP-Exam/1';

    private function jumlahAttempt(Ujian $ujian): int
    {
        return UjianAttempt::whereHas('ujianKelas', fn ($q) => $q->where('id_ujian', $ujian->uuid))->count();
    }

    /** T11-1 (uji iOS 05-12-2026): wajib_seb_ios dari browser biasa dulu membuat attempt & timer. */
    public function test_mulai_ujian_wajib_seb_dari_browser_biasa_ditolak_tanpa_attempt(): void
    {
        $ujian = $this->ujianWajibShell(Ujian::KLIEN_SEB_IOS);

        foreach ([self::UA_IPHONE_SAFARI, self::UA_CHROME_DESKTOP, self::UA_SHELL_SMP] as $ua) {
            $this->actingAs($this->siswaUser)->withHeader('User-Agent', $ua)
                ->postJson(route('ujian.siswa.start', $ujian), ['token' => 'TOKENSHELL'])
                ->assertForbidden()->assertJsonPath('aplikasi_ujian_wajib', true)
                ->assertJsonPath('message', fn ($m) => str_contains($m, 'Safe Exam Browser'));
        }
        $this->actingAs($this->siswaUser)->withHeader('User-Agent', self::UA_IPHONE_SAFARI)
            ->post(route('ujian.siswa.start', $ujian), ['token' => 'TOKENSHELL'])
            ->assertRedirect()->assertSessionHasErrors('token');

        $this->assertSame(0, $this->jumlahAttempt($ujian));
    }

    public function test_mulai_ujian_wajib_seb_dari_safe_exam_browser_diterima(): void
    {
        $lewatUa = $this->ujianWajibShell(Ujian::KLIEN_SEB_IOS);
        $this->actingAs($this->siswaUser)->withHeader('User-Agent', self::UA_IPHONE_SAFARI . ' SEB/3.6')
            ->post(route('ujian.siswa.start', $lewatUa), ['token' => 'TOKENSHELL'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(1, $this->jumlahAttempt($lewatUa));

        // SEB dengan UA bawaan diubah tetap mengirim header hash konfigurasi.
        $lewatHeader = $this->ujianWajibShell(Ujian::KLIEN_SEB_IOS);
        $this->actingAs($this->siswaUser)
            ->withHeaders(['User-Agent' => self::UA_CHROME_DESKTOP, 'X-SafeExamBrowser-ConfigKeyHash' => str_repeat('a', 64)])
            ->post(route('ujian.siswa.start', $lewatHeader), ['token' => 'TOKENSHELL'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(1, $this->jumlahAttempt($lewatHeader));
    }

    public function test_mulai_ujian_wajib_klien_terkunci_terima_shell_atau_seb_tolak_browser_biasa(): void
    {
        $ujian = $this->ujianWajibShell(Ujian::KLIEN_TERKUNCI);
        $this->actingAs($this->siswaUser)->withHeader('User-Agent', self::UA_CHROME_DESKTOP)
            ->postJson(route('ujian.siswa.start', $ujian), ['token' => 'TOKENSHELL'])
            ->assertForbidden()->assertJsonPath('aplikasi_ujian_wajib', true);
        $this->assertSame(0, $this->jumlahAttempt($ujian));

        foreach ([self::UA_SHELL_SMP, self::UA_IPHONE_SAFARI . ' SEB/3.6'] as $ua) {
            $ujian = $this->ujianWajibShell(Ujian::KLIEN_TERKUNCI);
            $this->actingAs($this->siswaUser)->withHeader('User-Agent', $ua)
                ->post(route('ujian.siswa.start', $ujian), ['token' => 'TOKENSHELL'])
                ->assertRedirect()->assertSessionHasNoErrors();
            $this->assertSame(1, $this->jumlahAttempt($ujian), $ua);
        }
    }

    /** T11-2: iPhone/iPod tak punya Fullscreen API → ujian bebas tak bisa lolos gerbang; jangan buat attempt. */
    public function test_mulai_ujian_bebas_dari_browser_iphone_ditolak_tanpa_attempt(): void
    {
        $ujian = $this->ujianWajibShell(Ujian::KLIEN_BEBAS);
        $iphone = [
            self::UA_IPHONE_SAFARI,
            'Mozilla/5.0 (iPhone; CPU iPhone OS 18_7 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) CriOS/131.0 Mobile/15E148 Safari/604.1',
            'Mozilla/5.0 (iPod touch; CPU iPhone OS 16_7 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/16.6 Mobile/15E148 Safari/604.1',
        ];
        foreach ($iphone as $ua) {
            $this->actingAs($this->siswaUser)->withHeader('User-Agent', $ua)
                ->postJson(route('ujian.siswa.start', $ujian), ['token' => 'TOKENSHELL'])
                ->assertForbidden()->assertJsonPath('layar_penuh_tidak_didukung', true);
        }
        $this->actingAs($this->siswaUser)->withHeader('User-Agent', self::UA_IPHONE_SAFARI)
            ->post(route('ujian.siswa.start', $ujian), ['token' => 'TOKENSHELL'])
            ->assertRedirect()->assertSessionHasErrors('token');
        $this->assertSame(0, $this->jumlahAttempt($ujian));
    }

    public function test_mulai_ujian_bebas_dari_laptop_android_ipad_dan_seb_iphone_tetap_boleh(): void
    {
        foreach ([
            self::UA_CHROME_DESKTOP,
            'Mozilla/5.0 (Linux; Android 14) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Mobile Safari/537.36',
            // iPadOS memakai UA desktop & mendukung Fullscreen API.
            'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.7 Safari/605.1.15',
            self::UA_IPHONE_SAFARI . ' SEB/3.6',
            self::UA_SHELL_SMP,
        ] as $ua) {
            $ujian = $this->ujianWajibShell(Ujian::KLIEN_BEBAS);
            $this->actingAs($this->siswaUser)->withHeader('User-Agent', $ua)
                ->post(route('ujian.siswa.start', $ujian), ['token' => 'TOKENSHELL'])
                ->assertRedirect()->assertSessionHasNoErrors();
            $this->assertSame(1, $this->jumlahAttempt($ujian), $ua);
        }
    }

    /** T11-3: bola "Asisten Sekolah" (chat ke admin) tak boleh tampil di halaman ujian siswa. */
    public function test_bola_asisten_sekolah_tidak_tampil_di_halaman_ujian_siswa(): void
    {
        $this->assertFalse(\App\Support\ModeUjian::aktif());
        $bola = 'x-data="chatFab()"';

        $this->actingAs($this->siswaUser)->get(route('ujian.siswa.index'))
            ->assertOk()->assertSee($bola, false); // kontrol: di luar ujian tetap ada

        $this->actingAs($this->siswaUser)->get(route('ujian.siswa.gate', $this->ujian))->assertDontSee($bola, false);
        $this->actingAs($this->siswaUser)->get(route('ujian.siswa.kerjakan', [$this->ujian, $this->attempt]))
            ->assertOk()->assertDontSee($bola, false);

        $this->attempt->update(['dikunci' => true]);
        $this->actingAs($this->siswaUser)->get(route('ujian.siswa.kerjakan', [$this->ujian, $this->attempt]))
            ->assertOk()->assertSee('data-ujian-terkunci', false)->assertDontSee($bola, false);
    }
}
