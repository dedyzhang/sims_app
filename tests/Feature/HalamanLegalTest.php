<?php

namespace Tests\Feature;

use App\Models\Langganan;
use App\Models\User;
use App\Support\ModeUjian;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** Halaman kebijakan privasi & hapus data wajib publik untuk Google Play. */
class HalamanLegalTest extends TestCase
{
    use RefreshDatabase;

    public function test_tamu_bisa_membuka_kedua_halaman(): void
    {
        $this->get('/kebijakan-privasi')->assertOk()
            ->assertSee('Kebijakan Privasi')
            ->assertSee('templat wajah')
            ->assertSee('Firebase')
            ->assertSee(route('legal.hapus-data'), false);

        $this->get('/hapus-data')->assertOk()
            ->assertSee('Cara mengajukan')
            ->assertSee('Data yang tetap disimpan');
    }

    public function test_nama_aplikasi_dan_paket_per_sekolah(): void
    {
        config(['privasi.nama_aplikasi' => 'SMP Maitreyawira Tanjungpinang', 'privasi.paket_android' => 'id.sch.maitreyawira.smp']);

        $this->get('/kebijakan-privasi')->assertOk()
            ->assertSee('SMP Maitreyawira Tanjungpinang')
            ->assertSee('id.sch.maitreyawira.smp');
        $this->get('/hapus-data')->assertOk()->assertSee('SMP Maitreyawira Tanjungpinang');
    }

    public function test_kontak_dari_config_tampil_dan_di_escape(): void
    {
        config(['privasi.email' => 'privasi@sekolah.test', 'privasi.whatsapp' => '<b>0812</b>']);

        $this->get('/hapus-data')->assertOk()
            ->assertSee('mailto:privasi@sekolah.test', false)
            ->assertSee('&lt;b&gt;0812&lt;/b&gt;', false);
    }

    public function test_tetap_terbuka_saat_langganan_kadaluarsa(): void
    {
        Langganan::create([
            'durasi_bulan' => 1,
            'mulai_pada' => now()->subMonths(3)->toDateString(),
            'berakhir_pada' => now()->subMonths(2)->toDateString(),
            'status' => 'aktif',
        ]);

        $this->get('/kebijakan-privasi')->assertOk();
        $this->get('/hapus-data')->assertOk();
    }

    public function test_siswa_saat_mode_ujian_tidak_dialihkan(): void
    {
        $siswa = User::create(['username' => 'UJI-legal-siswa', 'password' => Hash::make('password'), 'access' => 'siswa']);
        ModeUjian::aktifkan();

        try {
            $this->actingAs($siswa)->get('/kebijakan-privasi')->assertOk();
            $this->actingAs($siswa)->get('/hapus-data')->assertOk();
        } finally {
            ModeUjian::nonaktifkan();
        }
    }

    public function test_profil_menautkan_kebijakan_privasi_dan_hapus_data(): void
    {
        $u = \App\Models\User::create(['username' => 'UJI-legal-profil', 'password' => \Illuminate\Support\Facades\Hash::make('password'), 'access' => 'siswa']);
        $this->actingAs($u)->get('/profile')->assertOk()
            ->assertSee(route('legal.privasi'), false)
            ->assertSee(route('legal.hapus-data'), false)
            ->assertSee('Hapus Akun &amp; Data', false);
    }
}
