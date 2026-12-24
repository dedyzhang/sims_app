<?php

namespace Tests\Feature;

use App\Models\{Guru, Kelas, Setting, Siswa, User};
use App\Support\MenuHp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class MenuHpTest extends TestCase
{
    use RefreshDatabase;

    private function account(string $role): User
    {
        return User::create(['username' => 'menu_'.$role, 'access' => $role, 'password' => bcrypt('dummy')]);
    }

    public function test_pengguna_menyimpan_cara_tampil_menu(): void
    {
        $user = $this->account('guru');
        $other = $this->account('siswa');
        $user->preference()->create(['dashboard_theme' => 'fluent', 'primary_color' => '#123456']);
        $other->preference()->create(['menu_tampilan' => 'folder']);

        $this->actingAs($user)->patchJson(route('profile.preference.menu-tampilan'), [
            'menu_tampilan' => 'semua', 'user_uuid' => $other->uuid,
        ])->assertOk()->assertJson(['success' => true, 'menu_tampilan' => 'semua']);

        $this->assertDatabaseHas('user_preferences', ['user_uuid' => $user->uuid, 'menu_tampilan' => 'semua',
            'dashboard_theme' => 'fluent', 'primary_color' => '#123456']);
        $this->assertDatabaseHas('user_preferences', ['user_uuid' => $other->uuid, 'menu_tampilan' => 'folder']);
    }

    public function test_cara_tampil_tak_dikenal_ditolak(): void
    {
        $this->actingAs($this->account('guru'))
            ->patchJson(route('profile.preference.menu-tampilan'), ['menu_tampilan' => 'grid'])
            ->assertUnprocessable()->assertJsonValidationErrors('menu_tampilan');
    }

    public function test_pengguna_tanpa_preferensi_dapat_baris_default(): void
    {
        $user = $this->account('guru');

        $this->actingAs($user)->patchJson(route('profile.preference.menu-tampilan'), ['menu_tampilan' => 'folder'])
            ->assertOk();

        $this->assertDatabaseHas('user_preferences', ['user_uuid' => $user->uuid, 'menu_tampilan' => 'folder',
            'dashboard_theme' => 'windows11', 'primary_color' => '#2563eb']);
    }

    public function test_semua_rute_bawaan_dan_pengecualian_terdaftar(): void
    {
        $peran = ['siswa', 'orangtua', 'guru', 'walikelas', 'humas', 'kurikulum', 'kesiswaan', 'sarpras',
            'kepala', 'admin', 'superadmin', 'tendik', 'bendahara'];
        foreach ($peran as $access) {
            $this->assertNotEmpty(MenuHp::bawaanUntuk($access), $access);
            foreach (MenuHp::bawaanUntuk($access) as $route) {
                $this->assertTrue(Route::has($route), "$access: $route");
            }
        }
        foreach (MenuHp::DIKECUALIKAN as $route) {
            $this->assertTrue(Route::has($route), $route);
        }
        $this->assertSame([], MenuHp::bawaanUntuk('tak-dikenal'));
    }

    public function test_bawaan_siswa_berurutan(): void
    {
        $this->assertSame(['absen.qr', 'ujian.siswa.index', 'nilai.self'], array_slice(MenuHp::bawaanUntuk('siswa'), 0, 3));
    }

    public function test_dashboard_guru_memuat_panel_menu_dengan_cara_tampil_tersimpan(): void
    {
        Setting::set('wajib_daftar_wajah', '0');
        $user = $this->account('guru');
        Guru::create(['nama' => 'Guru Demo', 'id_login' => $user->uuid, 'nik' => 'MENU01']);

        $this->actingAs($user)->get(route('dashboard'))->assertOk()
            ->assertSee('data-menu-hp', false)->assertSee('data-mode="favorit"', false)
            ->assertSee(route('profile.preference.menu-tampilan'), false)
            ->assertSee('&quot;presensi-guru.self&quot;', false);

        $this->patchJson(route('profile.preference.menu-tampilan'), ['menu_tampilan' => 'folder'])->assertOk();
        $this->actingAs($user->fresh())->get(route('dashboard'))->assertOk()->assertSee('data-mode="folder"', false);
    }

    public function test_dashboard_siswa_dan_admin_memuat_panel_menu(): void
    {
        Setting::set('wajib_daftar_wajah', '0');
        $student = $this->account('siswa');
        $kelas = Kelas::create(['tingkat' => 8, 'kelas' => 'D']);
        Siswa::create(['id_login' => $student->uuid, 'id_kelas' => $kelas->uuid, 'nama' => 'Anak Demo', 'nis' => '90011', 'jk' => 'P']);

        $this->actingAs($student)->get(route('dashboard'))->assertOk()
            ->assertSee('data-menu-hp', false)->assertSee('&quot;absen.qr&quot;', false);

        $this->actingAs($this->account('admin'))->get(route('dashboard'))->assertOk()
            ->assertSee('data-menu-hp', false)->assertDontSee('data-block="quicklinks"', false);
    }
}
