<?php

namespace Tests\Feature;

use App\Models\Guru;
use App\Models\Kelas;
use App\Models\Ngajar;
use App\Models\Pelajaran;
use App\Models\RaporKonfirmasi;
use App\Models\Semester;
use App\Models\Setting;
use App\Models\Siswa;
use App\Models\User;
use App\Models\Walikelas;
use App\Support\ModulAktif;
use App\Support\UrutanRapor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Js;
use Tests\TestCase;

/**
 * Permintaan FL 10-12-2026: admin mengatur urutan Ekstrakurikuler / Ketidakhadiran / Kokurikuler
 * di rapor (Pengaturan → Penilaian). Tabel nilai tetap pertama; Keputusan & ttd tetap terakhir. Data dummy.
 */
class UrutanBagianRaporTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Kelas $kelas;

    private Siswa $siswa;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::create(['username' => 'admin_urutan', 'password' => Hash::make('rahasia123'), 'access' => 'admin']);
    }

    /** Kelas + 1 siswa + 1 mapel terkonfirmasi; modul Kokurikuler ON supaya ketiga bagian tercetak. */
    private function siapkanRapor(int $semester = 1): void
    {
        Setting::set(ModulAktif::settingKey('kokurikuler'), '1');
        $sem = Semester::create(['tahun' => '2026/2027', 'semester' => $semester, 'aktif' => true]);
        $this->kelas = Kelas::create(['tingkat' => 8, 'kelas' => 'UR']);
        $wali = User::create(['username' => 'wali_urutan', 'password' => Hash::make('rahasia123'), 'access' => 'guru']);
        $guru = Guru::create(['id_login' => $wali->uuid, 'nama' => 'Wali Urutan', 'nik' => '9860000001', 'jk' => 'P', 'face_descriptor' => [0.1, 0.2]]);
        Walikelas::create(['id_kelas' => $this->kelas->uuid, 'id_guru' => $guru->uuid]);
        $this->siswa = Siswa::create(['id_kelas' => $this->kelas->uuid, 'nis' => '98601', 'nama' => 'Siswa Urutan', 'jk' => 'L']);
        $p = Pelajaran::create(['nama' => 'Matematika Urutan', 'urutan' => 1, 'kkm' => 75]);
        $ng = Ngajar::create(['id_guru' => $guru->uuid, 'id_pelajaran' => $p->uuid, 'id_kelas' => $this->kelas->uuid, 'kkm' => 75]);
        RaporKonfirmasi::create(['id_ngajar' => $ng->uuid, 'id_semester' => $sem->id]);
    }

    /** Posisi judul tiap bagian di HTML rapor, urut dari atas. */
    private function urutanTercetak(): array
    {
        $html = $this->actingAs($this->admin)
            ->get(route('cetak.rapor', ['kelas' => $this->kelas->uuid, 'siswa' => $this->siswa->uuid]))
            ->assertOk()->getContent();

        $pos = [];
        foreach (['nilai' => 'Matematika Urutan', 'ekskul' => '<div class="sub-h">Ekstrakurikuler</div>', 'ketidakhadiran' => '<div class="sub-h">Ketidakhadiran</div>', 'kokurikuler' => '<div class="sub-h">Kokurikuler</div>', 'keputusan' => '<b>Keputusan :</b>', 'ttd' => 'Orang Tua / Wali Murid'] as $k => $penanda) {
            $p = strpos($html, $penanda);
            if ($p !== false) {
                $pos[$k] = $p;
            }
        }
        asort($pos);

        return array_keys($pos);
    }

    public function test_bawaan_urutan_sama_seperti_sebelumnya(): void
    {
        $this->assertSame(['ekskul', 'ketidakhadiran', 'kokurikuler'], UrutanRapor::urutan());

        $this->siapkanRapor();
        $this->assertSame(['nilai', 'ekskul', 'ketidakhadiran', 'kokurikuler', 'ttd'], $this->urutanTercetak());
    }

    public function test_admin_simpan_urutan_dan_rapor_mengikuti(): void
    {
        $this->siapkanRapor();

        $this->actingAs($this->admin)
            ->post(route('setting.urutanRapor'), ['urutan' => ['kokurikuler', 'ketidakhadiran', 'ekskul']])
            ->assertRedirect(route('setting.index', ['tab' => 'penilaian']))->assertSessionHas('success');

        $this->assertSame(['kokurikuler', 'ketidakhadiran', 'ekskul'], UrutanRapor::urutan());
        $this->assertSame(['nilai', 'kokurikuler', 'ketidakhadiran', 'ekskul', 'ttd'], $this->urutanTercetak());
    }

    public function test_semester_dua_keputusan_tetap_terakhir_sebelum_ttd(): void
    {
        $this->siapkanRapor(2);
        UrutanRapor::simpan(['ketidakhadiran', 'kokurikuler', 'ekskul']);

        $this->assertSame(['nilai', 'ketidakhadiran', 'kokurikuler', 'ekskul', 'keputusan', 'ttd'], $this->urutanTercetak());
    }

    public function test_modul_kokurikuler_off_bagiannya_tetap_tak_dicetak(): void
    {
        $this->siapkanRapor();
        Setting::set(ModulAktif::settingKey('kokurikuler'), '0');
        UrutanRapor::simpan(['kokurikuler', 'ketidakhadiran', 'ekskul']);

        $this->assertSame(['nilai', 'ketidakhadiran', 'ekskul', 'ttd'], $this->urutanTercetak());
    }

    public function test_input_tak_valid_ditolak_dan_urutan_lama_tetap(): void
    {
        UrutanRapor::simpan(['ketidakhadiran', 'ekskul', 'kokurikuler']);

        foreach ([
            ['ekskul', 'ekskul', 'kokurikuler'],          // kembar
            ['ekskul', 'ketidakhadiran'],                 // kurang satu
            ['ekskul', 'ketidakhadiran', 'nilai'],        // bagian asing (nilai tak boleh dipindah)
            'ekskul,ketidakhadiran,kokurikuler',          // bukan array
        ] as $urutan) {
            $this->actingAs($this->admin)->post(route('setting.urutanRapor'), ['urutan' => $urutan])
                ->assertSessionHasErrors();
        }

        $this->assertSame(['ketidakhadiran', 'ekskul', 'kokurikuler'], UrutanRapor::urutan());
    }

    public function test_guru_tidak_bisa_mengubah_urutan(): void
    {
        $guru = User::create(['username' => 'guru_urutan', 'password' => Hash::make('rahasia123'), 'access' => 'guru']);
        Guru::create(['id_login' => $guru->uuid, 'nama' => 'Guru Urutan', 'nik' => '9860000009', 'jk' => 'L', 'face_descriptor' => [0.1, 0.2]]);

        $res = $this->actingAs($guru)->post(route('setting.urutanRapor'), ['urutan' => ['kokurikuler', 'ketidakhadiran', 'ekskul']]);
        $this->assertContains($res->status(), [302, 403]);
        $this->assertSame(['ekskul', 'ketidakhadiran', 'kokurikuler'], UrutanRapor::urutan(), 'Urutan tak boleh berubah oleh guru.');
    }

    public function test_nilai_setting_rusak_tetap_lengkap_tiga_bagian(): void
    {
        Setting::set(UrutanRapor::KEY, 'kokurikuler, asal,kokurikuler,');
        $this->assertSame(['kokurikuler', 'ekskul', 'ketidakhadiran'], UrutanRapor::urutan());
    }

    public function test_halaman_pengaturan_menampilkan_kartu_urutan(): void
    {
        UrutanRapor::simpan(['kokurikuler', 'ekskul', 'ketidakhadiran']);

        $this->actingAs($this->admin)->get(route('setting.index'))->assertOk()
            ->assertSee('Urutan Bagian Rapor')
            ->assertSee(route('setting.urutanRapor'), false)
            // x-data memuat urutan tersimpan persis seperti yg dirender @js()
            ->assertSee('urutan: '.Js::from(['kokurikuler', 'ekskul', 'ketidakhadiran'])->toHtml(), false);
    }
}
