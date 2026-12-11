<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Audit pra-Google Play (10-12-2026): tautan yang tampil di menu/halaman harus bisa dibuka
 * oleh peran yang melihatnya (tidak berujung 403 "fitur tidak berfungsi").
 */
class AuditTautanPraPlayTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $access): User
    {
        return User::create(['username' => 'UJI-audit-' . $access, 'password' => Hash::make('password'), 'access' => $access]);
    }

    public function test_menu_pantau_lokasi_disembunyikan_bila_pin_sekolah_belum_diatur(): void
    {
        Setting::set('sekolah_lat', '');
        Setting::set('sekolah_lng', '');

        $this->assertFalse(\App\Support\PantauLokasi::menuTampil());
        $this->actingAs($this->user('admin'))->get('/dashboard')->assertOk()
            ->assertDontSee(route('pantau-lokasi.index'), false);
    }

    public function test_menu_pantau_lokasi_tampil_bila_pin_sekolah_diatur(): void
    {
        Setting::set('sekolah_lat', '-0.9177');
        Setting::set('sekolah_lng', '104.4602');

        $this->assertTrue(\App\Support\PantauLokasi::menuTampil());
    }

    public function test_route_pdf_kartu_saya_khusus_guru_dan_bukan_route_admin(): void
    {
        $this->assertSame(url('/kartu-saya/pdf'), route('kartu-guru.saya.pdf'));
        // Bukan guru → 403 dgn pesan jelas, bukan error server.
        $this->actingAs($this->user('kesiswaan'))->get(route('kartu-guru.saya.pdf'))->assertForbidden();
    }

    public function test_halaman_pengaturan_tidak_memanggil_init_peta_dua_kali(): void
    {
        $html = file_get_contents(resource_path('views/setting/index.blade.php'));
        $this->assertStringNotContainsString('x-init="init()"', $html);
    }
}
