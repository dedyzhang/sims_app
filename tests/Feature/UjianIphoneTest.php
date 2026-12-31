<?php

namespace Tests\Feature;

use App\Models\Kelas;
use App\Models\Pelajaran;
use App\Models\Siswa;
use App\Models\Ujian;
use App\Models\UjianAttempt;
use App\Models\UjianKelas;
use App\Models\UjianPaket;
use App\Models\UjianSoal;
use App\Models\UjianSoalOpsi;
use App\Models\User;
use App\Support\ExamKey;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Aplikasi ujian SIMS di iPhone (Exam Key flavor 'ios'). Sakelar ujian_shell.ios_aktif mati secara
 * bawaan: perilaku lama harus persis sama sampai sekolah menyalakannya. Data dummy saja.
 */
class UjianIphoneTest extends TestCase
{
    use RefreshDatabase;

    private const SAFARI = 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_7 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Mobile/15E148';
    private const APLIKASI = self::SAFARI . ' SIMS-SMP-ExamIOS/1';
    private const ANDROID = 'Mozilla/5.0 (Linux; Android 14; wv) Chrome/131.0 Mobile Safari/537.36 SIMS-SMP-Exam/1';

    private User $siswa;
    private UjianPaket $paket;
    private Ujian $ujian;
    private UjianSoal $soal;

    protected function setUp(): void
    {
        parent::setUp();
        config(['ujian_shell.ios_aktif' => true, 'ujian_shell.versi_minimum_ios' => 1]);

        $admin = User::create(['username' => 'admin_ios', 'password' => Hash::make('rahasia123'), 'access' => 'admin']);
        $kelas = Kelas::create(['tingkat' => 8, 'kelas' => 'I']);
        $this->siswa = User::create(['username' => 'siswa_ios', 'password' => Hash::make('rahasia123'), 'access' => 'siswa']);
        Siswa::create(['id_login' => $this->siswa->uuid, 'id_kelas' => $kelas->uuid, 'nama' => 'Siswa Dummy iPhone', 'nis' => '8811', 'jk' => 'L', 'face_descriptor' => [0.1, 0.2]]);
        $this->paket = UjianPaket::create(['nama' => 'PTS iPhone', 'jenis' => 'pts', 'created_by' => $admin->uuid]);
        $this->ujian = Ujian::create([
            'id_pelajaran' => Pelajaran::create(['nama' => 'IPA', 'kkm' => 75])->uuid, 'created_by' => $admin->uuid,
            'id_ujian_paket' => $this->paket->uuid, 'judul' => 'PTS iPhone', 'jenis' => 'pts', 'target_nilai' => 'pts',
            'durasi_menit' => 60, 'status' => 'published',
        ]);
        $this->soal = UjianSoal::create(['id_ujian' => $this->ujian->uuid, 'tipe' => 'mcq', 'teks_soal' => 'Soal dummy iPhone', 'poin' => 10, 'urutan' => 1]);
        UjianSoalOpsi::create(['id_soal' => $this->soal->uuid, 'teks_opsi' => 'Benar', 'is_benar' => true, 'urutan' => 1]);
        UjianKelas::create(['id_ujian' => $this->ujian->uuid, 'id_kelas' => $kelas->uuid, 'token_masuk' => '123456']);
    }

    private function kebijakan(string $nilai): void
    {
        $this->paket->update(['kebijakan_klien' => $nilai]);
        $this->ujian = $this->ujian->fresh();
    }

    private function mulai(string $ua)
    {
        return $this->actingAs($this->siswa)->withHeader('User-Agent', $ua)
            ->postJson(route('ujian.siswa.start', $this->ujian), ['token' => '123456']);
    }

    private function attempt(): UjianAttempt
    {
        return UjianAttempt::create([
            'id_ujian_kelas' => UjianKelas::where('id_ujian', $this->ujian->uuid)->value('uuid'),
            'id_siswa' => $this->siswa->uuid, 'urutan_soal' => [$this->soal->uuid],
            'status' => UjianAttempt::STATUS_IN_PROGRESS, 'mulai_pada' => now(), 'batas_waktu_pada' => now()->addHour(),
        ]);
    }

    private function handshake(UjianAttempt $attempt, string $flavor = 'ios', string $ua = self::APLIKASI, int $versi = 1)
    {
        return $this->actingAs($this->siswa)->postJson(route('ujian.siswa.shell', [$this->ujian, $attempt]), [
            'device_id' => 'iphone-dummy-01', 'app_version' => $versi, 'flavor' => $flavor,
        ], ['User-Agent' => $ua]);
    }

    private function buka(UjianAttempt $attempt, string $key, string $ua = self::APLIKASI)
    {
        return $this->actingAs($this->siswa)->withCookie('sims_ek', $key)->withHeader('User-Agent', $ua)
            ->get(route('ujian.siswa.kerjakan', [$this->ujian, $attempt]))->assertOk();
    }

    public function test_sakelar_mati_secara_bawaan(): void
    {
        $this->assertFalse((require config_path('ujian_shell.php'))['ios_aktif']);
    }

    public function test_sakelar_mati_menolak_aplikasi_iphone_seperti_browser_biasa(): void
    {
        config(['ujian_shell.ios_aktif' => false]);
        $this->mulai(self::APLIKASI)->assertForbidden()->assertJsonPath('layar_penuh_tidak_didukung', true)
            ->assertJsonPath('message', fn ($m) => ! str_contains($m, 'Android atau iPhone'));
        $this->assertSame(0, UjianAttempt::count());

        $this->kebijakan(Ujian::KLIEN_TERKUNCI);
        $this->assertSame(['play', 'kiosk', 'seb'], $this->ujian->flavorKlienDiizinkan());
        $this->mulai(self::APLIKASI)->assertForbidden()->assertJsonPath('aplikasi_ujian_wajib', true);
        $attempt = $this->attempt();
        $this->handshake($attempt)->assertForbidden()->assertCookieMissing('sims_ek');
        $this->assertNull(ExamKey::periksa(ExamKey::terbitkan($attempt, 'iphone-dummy-01', 1, 'ios'), $attempt));
    }

    public function test_aplikasi_iphone_bisa_mulai_safari_tetap_ditolak(): void
    {
        foreach ([Ujian::KLIEN_BEBAS => 'layar_penuh_tidak_didukung', Ujian::KLIEN_TERKUNCI => 'aplikasi_ujian_wajib'] as $kebijakan => $penanda) {
            UjianAttempt::query()->delete();
            $this->kebijakan($kebijakan);
            $this->mulai(self::SAFARI)->assertForbidden()->assertJsonPath($penanda, true)
                ->assertJsonPath('message', fn ($m) => str_contains($m, 'Android atau iPhone'));
            $this->assertSame(0, UjianAttempt::count(), $kebijakan);
            $this->mulai(self::APLIKASI)->assertOk()->assertJsonPath('ok', true);
            $this->assertSame(1, UjianAttempt::count(), $kebijakan);
        }
    }

    public function test_kebijakan_khusus_android_kiosk_dan_seb_tetap_menolak_iphone(): void
    {
        foreach ([Ujian::KLIEN_SHELL_ANDROID, Ujian::KLIEN_KIOSK_ANDROID, Ujian::KLIEN_SEB_IOS] as $kebijakan) {
            $this->kebijakan($kebijakan);
            $this->mulai(self::APLIKASI)->assertForbidden()->assertJsonPath('aplikasi_ujian_wajib', true);
            $attempt = $this->attempt();
            $this->handshake($attempt)->assertForbidden()->assertCookieMissing('sims_ek');
            $this->buka($attempt, ExamKey::terbitkan($attempt, 'iphone-dummy-01', 1, 'ios'))->assertDontSee('Soal dummy iPhone');
        }
    }

    public function test_handshake_membuka_soal_hanya_di_aplikasi_iphone(): void
    {
        $this->kebijakan(Ujian::KLIEN_TERKUNCI);
        $attempt = $this->attempt();
        $key = $this->handshake($attempt)->assertOk()->json('exam_key');

        $this->assertSame('ios', ExamKey::periksa($key, $attempt)['flavor']);
        $this->assertTrue($this->buka($attempt, $key)->assertSee('Soal dummy iPhone')->viewData('klienTerkunci'));
        // Cookie yang sama dari Safari, portal, atau aplikasi Android tidak membuka soal.
        foreach ([self::SAFARI, self::ANDROID] as $ua) {
            $this->buka($attempt, $key, $ua)->assertDontSee('Soal dummy iPhone');
        }
    }

    public function test_klien_disahkan_tidak_dicatat_tanpa_layar_penuh(): void
    {
        $attempt = $this->attempt();
        $key = $this->handshake($attempt)->assertOk()->json('exam_key');
        $this->buka($attempt, $key)->assertSee('klienTerkunci: true', false)
            ->assertSee('this._tanpaFs = !this.fsDidukung && !cfg.klienTerkunci;', false)
            ->assertSee('} else if (!window.SimsExamShell || cfg.klienTerkunci) {', false);
    }

    public function test_flavor_harus_sesuai_penanda_dan_versi_iphone_dihitung_terpisah(): void
    {
        $attempt = $this->attempt();
        $this->handshake($attempt, 'play')->assertUnprocessable();
        $this->handshake($attempt, 'ios', self::ANDROID)->assertUnprocessable();
        $this->handshake($attempt, 'ios', self::SAFARI)->assertForbidden();

        config(['ujian_shell.versi_minimum' => 50]);
        $this->handshake($attempt)->assertOk(); // versi minimum Android tidak berlaku utk iPhone
        $this->handshake($attempt, 'play', self::ANDROID)->assertStatus(426);
        config(['ujian_shell.versi_minimum' => 1, 'ujian_shell.versi_minimum_ios' => 3]);
        $this->handshake($attempt)->assertStatus(426);
        $this->handshake($attempt, 'ios', self::APLIKASI, 3)->assertOk();
        $this->handshake($attempt, 'play', self::ANDROID)->assertOk();
    }

    public function test_akses_terpandu_dilepas_mengunci_ujian(): void
    {
        $attempt = $this->attempt();
        $key = $this->handshake($attempt)->assertOk()->json('exam_key');
        $token = $this->buka($attempt, $key)->viewData('perangkatToken');

        $this->actingAs($this->siswa)->withCookie('sims_ek', $key)->withHeaders(['User-Agent' => self::APLIKASI, 'X-Perangkat-Token' => $token])
            ->postJson(route('ujian.siswa.keluar', [$this->ujian, $attempt]), ['tipe' => 'pin_dilepas'])->assertOk();
        $this->assertTrue($attempt->fresh()->isLocked());
    }
}
