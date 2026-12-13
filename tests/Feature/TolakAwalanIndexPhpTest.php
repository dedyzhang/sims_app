<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * Laporan tim Android 13-12-2026: /index.php/ujian/... lolos dari pengenalan alamat ujian di aplikasi
 * Android. Setiap alamat kini punya satu bentuk: GET/HEAD berawalan /index.php → 301 tanpa awalan,
 * metode lain → 404. Server vars SCRIPT_NAME/SCRIPT_FILENAME meniru front controller public/index.php.
 */
class TolakAwalanIndexPhpTest extends TestCase
{
    private function server(string $script = '/index.php'): array
    {
        return ['SCRIPT_NAME' => $script, 'SCRIPT_FILENAME' => public_path('index.php'), 'PHP_SELF' => $script];
    }

    public function test_get_halaman_ujian_berawalan_index_php_dialihkan_tanpa_awalan(): void
    {
        $res = $this->call('GET', '/index.php/ujian/saya', [], [], [], $this->server());

        $res->assertStatus(301);
        $this->assertSame('/ujian/saya', $res->headers->get('Location'));
    }

    public function test_query_string_ikut_dibawa(): void
    {
        $res = $this->call('GET', '/index.php/ujian/saya?tab=hasil&hal=2', [], [], [], $this->server());

        $res->assertStatus(301);
        $this->assertSame('/ujian/saya?hal=2&tab=hasil', $res->headers->get('Location'));
    }

    public function test_kirim_form_berawalan_index_php_ditolak_404(): void
    {
        $this->call('POST', '/index.php/ujian/apa-saja/mulai', ['token' => '123456'], [], [], $this->server())
            ->assertNotFound();
    }

    public function test_api_mobile_berawalan_index_php_tetap_dijawab_json(): void
    {
        $res = $this->call('POST', '/index.php/api/mobile/auth/login', [], [], [], $this->server());

        $res->assertNotFound();
        $this->assertStringContainsString('application/json', (string) $res->headers->get('Content-Type'));
    }

    public function test_tidak_bisa_dipakai_mengalihkan_ke_situs_lain(): void
    {
        foreach (['http://localhost/index.php//situs-lain.example', 'http://localhost/index.php/%5Csitus-lain.example'] as $uri) {
            $res = $this->call('GET', $uri, [], [], [], $this->server());
            $res->assertStatus(301);
            $lokasi = (string) $res->headers->get('Location');
            $this->assertStringStartsWith('/', $lokasi, $uri);
            $this->assertStringStartsNotWith('//', $lokasi, $uri);
            $this->assertStringStartsNotWith('/\\', $lokasi, $uri);
        }
    }

    public function test_alamat_biasa_tidak_disentuh(): void
    {
        $res = $this->call('GET', '/ujian/saya', [], [], [], $this->server());

        $this->assertNotSame(301, $res->getStatusCode());
        $res->assertRedirect(route('login')); // belum login → ke login, alur biasa
    }

    public function test_instalasi_subfolder_tetap_jalan_dan_awalannya_dibuang(): void
    {
        $res = $this->call('GET', '/sims/index.php/ujian/saya', [], [], [], $this->server('/sims/index.php'));
        $res->assertStatus(301);
        $this->assertSame('/sims/ujian/saya', $res->headers->get('Location'));

        // Alamat lengkap: alamat relatif di panggilan kedua dibangun dari request sebelumnya (masih
        // berawalan /sims/index.php) oleh url() bawaan tes.
        $biasa = $this->call('GET', 'http://localhost/sims/ujian/saya', [], [], [], $this->server('/sims/index.php'));
        $this->assertNotSame(301, $biasa->getStatusCode());
    }
}
