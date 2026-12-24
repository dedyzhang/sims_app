<?php

namespace Tests\Feature;

use App\Models\{Guru, Kelas, Setting, Siswa, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Dashboard admin/kepala: panel "Analisis Siswa" (gabungan Komposisi + Siswa per Tingkat + Sebaran
 * per Kelas), panel Menu menggantikan Tautan Cepat di laptop, dan blok piket tidak lagi tampil.
 */
class AnalisisSiswaTest extends TestCase
{
    use RefreshDatabase;

    private int $nis = 70000;

    private function akun(string $access, array $hidden = []): User
    {
        Setting::set('wajib_daftar_wajah', '0');
        $user = User::create(['username' => 'analisis_'.$access.'_'.Str::random(6), 'access' => $access, 'password' => bcrypt('dummy')]);
        if ($hidden) {
            $user->preference()->create(['dashboard_hidden' => $hidden]);
        }

        return $user;
    }

    /** Satu kelas berisi $l siswa laki-laki dan $p siswa perempuan (data dummy). */
    private function kelas(string $tingkat, string $nama, int $l, int $p): void
    {
        $kelas = Kelas::create(['tingkat' => $tingkat, 'kelas' => $nama]);
        foreach (['L' => $l, 'P' => $p] as $jk => $jumlah) {
            for ($i = 0; $i < $jumlah; $i++) {
                $this->nis++;
                $user = User::create(['username' => 'anl_siswa_'.$this->nis, 'access' => 'siswa', 'password' => bcrypt('dummy')]);
                Siswa::create(['id_login' => $user->uuid, 'id_kelas' => $kelas->uuid, 'nama' => 'Siswa Uji '.$this->nis, 'nis' => (string) $this->nis, 'jk' => $jk]);
            }
        }
    }

    private function dashboard(User $user): string
    {
        return $this->actingAs($user)->get(route('dashboard'))->assertOk()->getContent();
    }

    /** HTML panel Analisis Siswa saja (dari penandanya sampai grid blok). */
    private function panel(User $user): string
    {
        $html = $this->dashboard($user);

        return Str::contains($html, 'data-analisis-siswa') ? Str::between($html, 'data-analisis-siswa', 'id="dashGrid"') : '';
    }

    /** Atribut class elemen akar panel Menu. */
    private function kelasMenu(string $html): string
    {
        $this->assertMatchesRegularExpression('/<section x-data="menuHp\(\)".*?class="(menu-hp[^"]*)"/s', $html);
        preg_match('/<section x-data="menuHp\(\)".*?class="(menu-hp[^"]*)"/s', $html, $m);

        return $m[1];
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

    public function test_admin_melihat_komposisi_tingkat_dan_kelas_dalam_satu_panel(): void
    {
        $this->kelas('7', 'A', 2, 1);
        $this->kelas('7', 'B', 1, 1);
        $this->kelas('8', 'A', 0, 2);

        $panel = $this->panel($this->akun('admin'));

        $this->assertUrut($panel, [
            'Analisis Siswa', '7 siswa', route('kelas.index'), '3 rombel', '2 tingkat', route('siswa.index'),
            '>7<', 'siswa aktif', 'style="flex-grow:3;', 'style="flex-grow:4;',
            'Laki-laki', '>3<', '43%', 'Perempuan', '>4<', '57%',
            'Tingkat 7', 'data-tingkat-jumlah', '>5<',
            '7A', 'style="width:100%;"', '>3<', '7B', '>2<',
            'Tingkat 8', 'data-tingkat-jumlah', '>2<', '8A', '>2<',
            route('siswa.create'), 'Tambah Siswa', route('guru.create'), 'Tambah Guru', route('kelas.setKelas'), 'Set Kelas',
        ]);
        $this->assertStringContainsString('7A: 3 siswa, 2 laki-laki, 1 perempuan', $panel);
    }

    public function test_tingkat_diurutkan_alami_dan_kelas_kosong_tetap_tampil(): void
    {
        $this->kelas('10', 'A', 1, 0);
        $this->kelas('9', 'A', 0, 1);
        $this->kelas('9', 'B', 0, 0);

        $panel = $this->panel($this->akun('admin'));

        $this->assertUrut($panel, ['Tingkat 9', '9A', '9B', 'Tingkat 10', '10A']);
        $this->assertStringContainsString('9B: 0 siswa, 0 laki-laki, 0 perempuan', $panel);
    }

    public function test_bagian_yang_bloknya_disembunyikan_tidak_tampil(): void
    {
        $this->kelas('7', 'A', 2, 1);

        $tanpaKomposisi = $this->panel($this->akun('admin', ['recent_komposisi']));
        $this->assertStringNotContainsString('siswa aktif', $tanpaKomposisi);
        $this->assertStringNotContainsString('Tambah Siswa', $tanpaKomposisi);
        $this->assertStringContainsString('Tingkat 7', $tanpaKomposisi);
        $this->assertStringContainsString('7A:', $tanpaKomposisi);

        $tanpaKelas = $this->panel($this->akun('admin', ['sebaran']));
        $this->assertStringContainsString('data-tingkat-jumlah', $tanpaKelas);
        $this->assertStringNotContainsString('7A:', $tanpaKelas);

        $tanpaTingkat = $this->panel($this->akun('admin', ['recent_tingkat']));
        $this->assertStringContainsString('Tingkat 7', $tanpaTingkat);
        $this->assertStringContainsString('7A:', $tanpaTingkat);
        $this->assertStringNotContainsString('data-tingkat-jumlah', $tanpaTingkat);
    }

    public function test_ketiga_blok_disembunyikan_maka_panel_tidak_dirender(): void
    {
        $this->kelas('7', 'A', 1, 1);

        $this->assertSame('', $this->panel($this->akun('kepala', ['recent_komposisi', 'recent_tingkat', 'sebaran'])));
    }

    public function test_tanpa_data_kelas_panel_memberi_keterangan(): void
    {
        $this->assertStringContainsString('Belum ada data kelas', $this->panel($this->akun('admin')));
    }

    public function test_panel_menu_menggantikan_tautan_cepat_di_laptop(): void
    {
        foreach (['admin', 'kepala'] as $peran) {
            $html = $this->dashboard($this->akun($peran));
            $this->assertStringNotContainsString('lg:hidden', $this->kelasMenu($html), "Panel Menu {$peran} harus tampil di laptop");
            $this->assertStringNotContainsString('data-block="quicklinks"', $html);
            $this->assertStringNotContainsString('Tautan Cepat', $html);
            $this->assertStringContainsString('data-analisis-siswa', $html);
        }

        $guru = $this->akun('guru');
        Guru::create(['nama' => 'Guru Biasa', 'id_login' => $guru->uuid, 'nik' => 'ANLS01']);
        $html = $this->dashboard($guru);
        $this->assertStringNotContainsString('lg:hidden', $this->kelasMenu($html), 'Panel Menu semua peran tampil di laptop');
        $this->assertStringNotContainsString('data-analisis-siswa', $html);
    }

    public function test_blok_ketidakhadiran_guru_dan_tugas_tidak_ada_di_dashboard_admin(): void
    {
        $html = $this->dashboard($this->akun('admin'));

        $this->assertStringNotContainsString('data-block="piket_guru_tidak_hadir"', $html);
        $this->assertStringNotContainsString('Ketidakhadiran Guru', $html);
    }

    public function test_tiga_blok_lama_hanya_muncul_saat_atur_tata_letak(): void
    {
        $grid = Str::after($this->dashboard($this->akun('admin')), 'id="dashGrid"');

        foreach (['recent_komposisi', 'recent_tingkat', 'sebaran'] as $blok) {
            $this->assertMatchesRegularExpression('/class="dash-block [^"]*dash-ringkas-kartu[^"]*"\s+data-block="'.$blok.'"/', $grid);
        }
    }
}
