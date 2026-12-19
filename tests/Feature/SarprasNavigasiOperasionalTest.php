<?php

namespace Tests\Feature;

use App\Models\User;
use App\Sarpras\Models\Aset;
use App\Sarpras\Models\JadwalPemeliharaan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SarprasNavigasiOperasionalTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::create(['username' => 'sarpras_nav_dummy', 'password' => 'dummy-test-only', 'access' => 'superadmin']));
    }

    public function test_filter_aset_rusak_mencakup_ringan_dan_berat_saja(): void
    {
        foreach (['rusak_ringan', 'rusak_berat', 'baik', 'hilang'] as $kondisi) {
            Aset::create(['kode' => $kondisi, 'nama' => 'Dummy '.$kondisi, 'kondisi' => $kondisi, 'status' => 'aktif']);
        }

        $this->get(route('sarpras.aset.index', ['kondisi' => 'rusak']))
            ->assertOk()->assertViewHas('aset', fn ($aset) => $aset->pluck('kondisi')->sort()->values()->all() === ['rusak_berat', 'rusak_ringan']);
        $this->get(route('sarpras.dashboard'))->assertSee('href="'.route('sarpras.aset.index', ['kondisi' => 'rusak']).'"', false);
    }

    public function test_pemeliharaan_jatuh_tempo_hanya_memuat_jadwal_aktif_yang_sudah_jatuh_tempo_termasuk_hari_ini(): void
    {
        $aset = Aset::create(['kode' => 'JDW-1', 'nama' => 'Aset Dummy', 'kondisi' => 'baik', 'status' => 'aktif']);
        foreach ([['Lewat', -1, true], ['Hari ini', 0, true], ['Besok', 1, true], ['Nonaktif', -1, false]] as [$nama, $hari, $aktif]) {
            JadwalPemeliharaan::create(['nama' => $nama, 'aset_id' => $aset->id, 'interval_hari' => 30, 'tgl_berikutnya' => today()->addDays($hari), 'aktif' => $aktif]);
        }
        $url = route('sarpras.jadwal.index', ['filter' => 'jatuh_tempo']);
        $this->get($url)->assertOk()->assertSee('Hanya jadwal jatuh tempo')
            ->assertViewHas('jadwal', fn ($jadwal) => $jadwal->pluck('nama')->all() === ['Lewat', 'Hari ini']);
        $this->get(route('sarpras.dashboard'))->assertSee('href="'.$url.'"', false);
        $this->get(route('sarpras.perbaikan.index', ['filter' => 'jatuh_tempo']))
            ->assertOk()->assertViewHas('jadwal', fn ($jadwal) => $jadwal->pluck('nama')->all() === ['Lewat', 'Hari ini']);
    }

    public function test_kartu_jatuh_tempo_tidak_mengarah_ke_halaman_terlarang_untuk_staf(): void
    {
        $jadwalUrl = route('sarpras.jadwal.index', ['filter' => 'jatuh_tempo']);
        $guru = User::create(['username' => 'guru_nav_dummy', 'password' => 'dummy-test-only', 'access' => 'guru']);
        $html = $this->actingAs($guru)->get(route('sarpras.dashboard'))->assertOk()->getContent();

        $this->assertStringNotContainsString('href="'.$jadwalUrl.'"', $html);
        $this->get($jadwalUrl)->assertForbidden(); // alasan link tidak boleh tampil untuk staf
        $url = route('sarpras.perbaikan.index', ['filter' => 'jatuh_tempo']);
        $this->assertMatchesRegularExpression('~href="'.preg_quote($url, '~').'"[^>]*>(?:(?!</a>).)*Pemeliharaan jatuh tempo~s', $html);
        $this->get($url)->assertOk();
    }

    public function test_tombol_mutasi_hanya_terlihat_untuk_pengguna_yang_dapat_membukanya(): void
    {
        $url = route('sarpras.mutasi.index');
        $this->get(route('sarpras.laporan.index'))->assertOk()->assertSee('href="'.$url.'"', false);
        $guru = User::create(['username' => 'uji_mutasi_guru', 'password' => 'dummy-test-only', 'access' => 'guru']);
        $this->actingAs($guru)->get(route('sarpras.laporan.index'))->assertOk()->assertDontSee('href="'.$url.'"', false);
    }

    public function test_shortcut_denah_membuka_daftar_bukan_formulir_baru(): void
    {
        $html = $this->get(route('sarpras.dashboard'))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('~href="'.preg_quote(route('sarpras.denah.index'), '~').'"[^>]*>(?:(?!</a>).)*Kelola Denah~s', $html);
    }

    public function test_laporan_memisahkan_tautan_kategori_dan_supplier(): void
    {
        $this->get(route('sarpras.laporan.index'))->assertOk()
            ->assertSee('href="'.route('sarpras.kategori.index').'"', false)
            ->assertSee('href="'.route('sarpras.supplier.index').'"', false)
            ->assertDontSee('Kategori & Supplier');
    }

    public function test_dashboard_membedakan_persetujuan_pengadaan_dan_antrean_pinjam_lama(): void
    {
        $this->get(route('sarpras.dashboard'))->assertOk()
            ->assertSee('Peminjaman lama menunggu persetujuan')
            ->assertSee('Pengajuan baru langsung tercatat jika tersedia.')
            ->assertSee('href="'.route('sarpras.pengadaan.index', ['status' => 'diajukan']).'"', false)
            ->assertSee('href="'.route('sarpras.peminjaman.index', ['status' => 'diajukan']).'"', false)
            ->assertDontSee('Peminjaman menunggu approval');
        $this->get(route('sarpras.peminjaman.create'))->assertOk()->assertSee('Pinjam Barang atau Ruangan');
    }
}
