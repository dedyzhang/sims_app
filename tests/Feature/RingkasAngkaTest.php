<?php

namespace Tests\Feature;

use App\Models\{Guru, PresensiGuru, Setting, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Panel ringkas dashboard HP (admin/kepala): pengganti 12 kartu angka di layar < lg. */
class RingkasAngkaTest extends TestCase
{
    use RefreshDatabase;

    private function akun(string $access, array $hidden = []): User
    {
        Setting::set('wajib_daftar_wajah', '0');
        $user = User::create(['username' => 'ringkas_'.$access.'_'.Str::random(6), 'access' => $access, 'password' => bcrypt('dummy')]);
        if ($hidden) {
            $user->preference()->create(['dashboard_hidden' => $hidden]);
        }

        return $user;
    }

    /** HTML panel ringkas saja (dari penanda panel sampai panel Analisis Siswa / grid kartu). */
    private function panel(User $user): string
    {
        $html = $this->actingAs($user)->get(route('dashboard'))->assertOk()->getContent();
        if (! Str::contains($html, 'data-ringkas-angka')) {
            return '';
        }
        $panel = Str::between($html, 'data-ringkas-angka', 'id="dashGrid"');

        return Str::contains($panel, 'data-analisis-siswa') ? Str::before($panel, 'data-analisis-siswa') : $panel;
    }

    private function assertUrut(string $haystack, array $urutan): void
    {
        $pos = 0;
        foreach ($urutan as $teks) {
            $ketemu = strpos($haystack, $teks, $pos);
            $this->assertNotFalse($ketemu, "Tidak ditemukan (berurutan): {$teks}");
            $pos = $ketemu + strlen($teks);
        }
    }

    public function test_admin_melihat_tiga_panel_lengkap_dengan_angka_presensi(): void
    {
        Setting::set('waktu_terlambat_guru', '07:30');
        $guru = collect(range(1, 5))->map(fn ($i) => Guru::create(['nama' => "Guru Uji {$i}", 'nik' => "RKHP0{$i}"]));
        $hariIni = now()->toDateString();
        PresensiGuru::create(['id_guru' => $guru[0]->uuid, 'tanggal' => $hariIni, 'jam_masuk' => '07:10', 'status' => 'hadir']);
        PresensiGuru::create(['id_guru' => $guru[1]->uuid, 'tanggal' => $hariIni, 'jam_masuk' => '07:45', 'status' => 'hadir']);
        PresensiGuru::create(['id_guru' => $guru[2]->uuid, 'tanggal' => $hariIni, 'status' => 'izin']);

        $panel = $this->panel($this->akun('admin'));

        $this->assertUrut($panel, [
            'Ringkasan Sekolah', 'Semester Aktif', '>5<', 'Guru', 'Kelas', 'Siswa',
            route('presensi-guru.index'), 'Presensi Guru Hari Ini', '>2<', '/ 5', 'guru sudah presensi',
            'data-seg="tepat" style="flex-grow:1;', 'data-seg="terlambat" style="flex-grow:1;',
            'data-seg="tidak-hadir" style="flex-grow:1;', 'data-seg="belum" style="flex-grow:2;',
            'Terlambat', '>1 <small>guru</small>', 'Melewati jam 07:30',
            'Izin / Sakit / Alpa', '>1 <small>guru</small>', '1 izin &bull; 0 sakit &bull; 0 alpa',
            'Belum Presensi', '>2 <small>guru</small>', 'Belum absen hari ini',
            'Sarana &amp; Prasarana', route('sarpras.aset.index'), 'Total Aset', route('sarpras.kerusakan.index'),
            'Kerusakan Terbuka', route('sarpras.peminjaman.index'), 'menunggu approval',
            route('sarpras.pengadaan.index'), 'sudah disetujui',
        ]);
    }

    public function test_bilah_tidak_mewarnai_kategori_yang_kartunya_disembunyikan(): void
    {
        Setting::set('waktu_terlambat_guru', '07:30');
        $guru = collect(range(1, 4))->map(fn ($i) => Guru::create(['nama' => "Guru Bilah {$i}", 'nik' => "RKBL0{$i}"]));
        $hariIni = now()->toDateString();
        PresensiGuru::create(['id_guru' => $guru[0]->uuid, 'tanggal' => $hariIni, 'jam_masuk' => '07:10', 'status' => 'hadir']);
        PresensiGuru::create(['id_guru' => $guru[1]->uuid, 'tanggal' => $hariIni, 'jam_masuk' => '07:45', 'status' => 'hadir']);
        PresensiGuru::create(['id_guru' => $guru[2]->uuid, 'tanggal' => $hariIni, 'status' => 'sakit']);

        $panel = $this->panel($this->akun('admin', ['presensi_terlambat', 'presensi_tidak_hadir']));

        // Terlambat dilebur ke hijau (2 hadir), sakit tetap memakan tempat tapi tanpa warna, belum tetap abu.
        $this->assertStringContainsString('data-seg="tepat" style="flex-grow:2;" class="rk-warna-tepat"', $panel);
        $this->assertStringNotContainsString('data-seg="terlambat"', $panel);
        $this->assertMatchesRegularExpression('/data-seg="tidak-hadir" style="flex-grow:1;"( class="")?><\/span>/', $panel);
        $this->assertStringContainsString('data-seg="belum" style="flex-grow:1;" class="rk-warna-belum"', $panel);
    }

    public function test_blok_yang_disembunyikan_tidak_tampil_di_panel(): void
    {
        $panel = $this->panel($this->akun('admin', [
            'presensi_terlambat', 'sarpras_aset', 'sarpras_kerusakan', 'sarpras_peminjaman', 'sarpras_pengadaan',
        ]));

        $this->assertStringContainsString('Presensi Guru Hari Ini', $panel);
        $this->assertStringContainsString('Belum absen hari ini', $panel);
        $this->assertStringNotContainsString('Melewati jam', $panel);
        $this->assertStringNotContainsString('Sarana &amp; Prasarana', $panel);
    }

    public function test_semua_blok_angka_disembunyikan_maka_panel_tidak_dirender(): void
    {
        $panel = $this->panel($this->akun('kepala', [
            'ringkasan_siswa', 'ringkasan_guru', 'ringkasan_kelas', 'ringkasan_tahun',
            'presensi_hadir', 'presensi_terlambat', 'presensi_tidak_hadir', 'presensi_belum',
            'sarpras_aset', 'sarpras_kerusakan', 'sarpras_peminjaman', 'sarpras_pengadaan',
        ]));

        $this->assertSame('', $panel);
    }

    public function test_kartu_angka_dan_blok_analisis_ditandai_sembunyi_di_luar_atur_tata_letak(): void
    {
        $html = $this->actingAs($this->akun('admin'))->get(route('dashboard'))->assertOk()->getContent();
        $grid = Str::after($html, 'id="dashGrid"');

        // 12 kartu angka + 3 blok siswa (panel Analisis Siswa); tak ada blok lain lagi di dashboard admin.
        $this->assertSame(15, substr_count($grid, 'dash-ringkas-kartu'));
        $this->assertSame(15, substr_count($grid, 'class="dash-block '));
    }

    public function test_panel_tampil_juga_di_laptop_dan_berjajar_sesuai_jumlah_panel(): void
    {
        $tiga = $this->panel($this->akun('admin'));
        $akar = Str::before($tiga, '>');
        $this->assertStringNotContainsString('lg:hidden', $akar);
        $this->assertStringContainsString('lg:grid-cols-2 xl:grid-cols-[minmax(0,4fr)_minmax(0,5fr)_minmax(0,5fr)]', $akar);
        $this->assertMatchesRegularExpression('/<section class="rk-pn lg:col-span-2 xl:col-span-1"[^>]*aria-label="Sarana dan Prasarana"/', $tiga);

        $dua = Str::before($this->panel($this->akun('admin', [
            'sarpras_aset', 'sarpras_kerusakan', 'sarpras_peminjaman', 'sarpras_pengadaan',
        ])), '>');
        $this->assertStringContainsString('lg:grid-cols-2', $dua);
        $this->assertStringNotContainsString('xl:grid-cols-', $dua);
    }

    public function test_simpan_tata_letak_tahu_daftar_kartu_angka_untuk_muat_ulang_panel(): void
    {
        $html = $this->actingAs($this->akun('admin'))->get(route('dashboard'))->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/ringkasBlocks: (\[[^\]]*\])/', $html);
        preg_match('/ringkasBlocks: (\[[^\]]*\])/', $html, $m);
        $daftar = json_decode($m[1], true);
        $this->assertCount(15, $daftar);
        $this->assertContains('sarpras_pengadaan', $daftar);
        $this->assertContains('sebaran', $daftar);
    }

    public function test_kotak_generate_kuota_tidak_tampil_lagi_di_dashboard_admin(): void
    {
        $this->actingAs($this->akun('admin'))->get(route('dashboard'))->assertOk()
            ->assertDontSee('Generate Kuota')
            ->assertDontSee('request tersisa');
    }

    public function test_peran_lain_tidak_mendapat_panel_ringkas(): void
    {
        $user = $this->akun('guru');
        Guru::create(['nama' => 'Guru Biasa', 'id_login' => $user->uuid, 'nik' => 'RKHP99']);

        $this->actingAs($user)->get(route('dashboard'))->assertOk()->assertDontSee('data-ringkas-angka', false);
    }
}
