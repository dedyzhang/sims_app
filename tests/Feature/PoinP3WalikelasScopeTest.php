<?php

namespace Tests\Feature;

use App\Models\Guru;
use App\Models\Kelas;
use App\Models\RolePermission;
use App\Models\Sekretaris;
use App\Models\Siswa;
use App\Models\User;
use App\Models\Walikelas;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * User yang PUNYA DUA peran sekaligus (kesiswaan + wali kelas). Kedua menu membuka route yg
 * sama (poin.siswa.index / p3.siswa.index), dibedakan lewat param ?lingkup=kelas:
 * - menu Wali Kelas "Poin/P3 Siswa Kelas" (?lingkup=kelas) → kelasnya SAJA (regresi lama:
 *   dulu menu ini malah menampilkan semua siswa);
 * - menu Poin & Aturan / P3 Kedisiplinan "Poin/P3 Siswa" (tanpa param) → SEMUA siswa
 *   (permintaan FL 08-12-2026: "jika sudah diberi akses, maka bisa melihat seluruh siswa";
 *   sebelumnya terkunci ke kelasnya karena status wali kelas didahulukan).
 * Wali kelas TANPA izin manage_disiplin tetap kelasnya saja, apa pun param URL-nya.
 */
class PoinP3WalikelasScopeTest extends TestCase
{
    use RefreshDatabase;

    private function dualRoleWalikelas(Kelas $kelas): User
    {
        $user = User::create([
            'username' => 'kesiswaan_wali_' . $kelas->uuid,
            'password' => Hash::make('password'),
            'access'   => 'kesiswaan',
        ]);
        $guru = Guru::create([
            'id_login'        => $user->getKey(),
            'nama'            => 'Kesiswaan Sekaligus Wali',
            'nik'             => 'KSW' . $kelas->uuid,
            'face_descriptor' => [array_map(fn ($i) => $i % 2 === 0 ? 1.0 : -1.0, range(0, 63))],
        ]);
        Walikelas::create(['id_kelas' => $kelas->uuid, 'id_guru' => $guru->uuid]);
        RolePermission::firstOrCreate(['role' => 'kesiswaan', 'permission' => 'manage_disiplin']);

        return $user;
    }

    public function test_poin_kesiswaan_wali_kelas_menu_poin_lihat_semua_menu_wali_hanya_kelasnya(): void
    {
        $kelasSaya = Kelas::create(['tingkat' => 7, 'kelas' => 'G']);
        $kelasLain = Kelas::create(['tingkat' => 7, 'kelas' => 'H']);
        $user = $this->dualRoleWalikelas($kelasSaya);

        $siswaSaya = Siswa::create(['nama' => 'Siswa Kelas Saya Poin', 'nis' => 'POIN001', 'jk' => 'L', 'id_kelas' => $kelasSaya->uuid]);
        $siswaLain = Siswa::create(['nama' => 'Siswa Kelas Lain Poin', 'nis' => 'POIN002', 'jk' => 'P', 'id_kelas' => $kelasLain->uuid]);

        // Menu Poin & Aturan → "Poin Siswa": seluruh siswa.
        $semua = $this->actingAs($user)->get(route('poin.siswa.index'))->assertOk();
        $semua->assertSee('Siswa Kelas Saya Poin');
        $semua->assertSee('Siswa Kelas Lain Poin');

        // Menu Wali Kelas → "Poin Siswa Kelas": kelasnya saja, termasuk saat mencari.
        $kelas = $this->actingAs($user)->get(route('poin.siswa.index', ['lingkup' => 'kelas']))->assertOk();
        $kelas->assertSee('Siswa Kelas Saya Poin');
        $kelas->assertDontSee('Siswa Kelas Lain Poin');
        $kelas->assertSee('name="lingkup" value="kelas"', false);
        $this->actingAs($user)->get(route('poin.siswa.index', ['lingkup' => 'kelas', 'search' => 'Poin']))
            ->assertOk()->assertSee('Siswa Kelas Saya Poin')->assertDontSee('Siswa Kelas Lain Poin');

        // Detail & cetak: punya izin kelola → siswa kelas lain pun boleh.
        $this->actingAs($user)->get(route('poin.siswa.show', $siswaSaya))->assertOk();
        $this->actingAs($user)->get(route('poin.siswa.show', $siswaLain))->assertOk();
        $this->actingAs($user)->get(route('poin.siswa.print', $siswaLain))->assertOk();
    }

    public function test_p3_kesiswaan_wali_kelas_menu_p3_lihat_semua_menu_wali_hanya_kelasnya(): void
    {
        $kelasSaya = Kelas::create(['tingkat' => 8, 'kelas' => 'G']);
        $kelasLain = Kelas::create(['tingkat' => 8, 'kelas' => 'H']);
        $user = $this->dualRoleWalikelas($kelasSaya);

        $siswaSaya = Siswa::create(['nama' => 'Siswa Kelas Saya P3', 'nis' => 'P3001', 'jk' => 'L', 'id_kelas' => $kelasSaya->uuid]);
        $siswaLain = Siswa::create(['nama' => 'Siswa Kelas Lain P3', 'nis' => 'P3002', 'jk' => 'P', 'id_kelas' => $kelasLain->uuid]);

        $semua = $this->actingAs($user)->get(route('p3.siswa.index'))->assertOk();
        $semua->assertSee('Siswa Kelas Saya P3');
        $semua->assertSee('Siswa Kelas Lain P3');

        $kelas = $this->actingAs($user)->get(route('p3.siswa.index', ['lingkup' => 'kelas']))->assertOk();
        $kelas->assertSee('Siswa Kelas Saya P3');
        $kelas->assertDontSee('Siswa Kelas Lain P3');
        $kelas->assertSee('name="lingkup" value="kelas"', false);

        $this->actingAs($user)->get(route('p3.siswa.show', $siswaSaya))->assertOk();
        $this->actingAs($user)->get(route('p3.siswa.show', $siswaLain))->assertOk();
    }

    /** Wali kelas TANPA izin manage_disiplin tak bisa memperluas cakupan dgn membuang ?lingkup=kelas. */
    public function test_wali_kelas_biasa_tetap_kelasnya_saja_walau_tanpa_param_lingkup(): void
    {
        $kelasSaya = Kelas::create(['tingkat' => 9, 'kelas' => 'G']);
        $kelasLain = Kelas::create(['tingkat' => 9, 'kelas' => 'H']);
        $user = $this->waliKelasGuru($kelasSaya);

        Siswa::create(['nama' => 'Siswa Wali Biasa Saya', 'nis' => 'WB001', 'jk' => 'L', 'id_kelas' => $kelasSaya->uuid]);
        $siswaLain = Siswa::create(['nama' => 'Siswa Wali Biasa Lain', 'nis' => 'WB002', 'jk' => 'P', 'id_kelas' => $kelasLain->uuid]);

        foreach (['poin', 'p3'] as $modul) {
            foreach ([[], ['lingkup' => 'kelas'], ['lingkup' => 'semua']] as $param) {
                $this->actingAs($user)->get(route($modul.'.siswa.index', $param))->assertOk()
                    ->assertSee('Siswa Wali Biasa Saya')->assertDontSee('Siswa Wali Biasa Lain');
            }
            $this->actingAs($user)->get(route($modul.'.siswa.show', $siswaLain))->assertForbidden();
        }
        $this->actingAs($user)->get(route('poin.siswa.print', $siswaLain))->assertForbidden();
    }

    /** Link menu: Wali Kelas membawa ?lingkup=kelas, menu Poin & Aturan tidak. */
    public function test_menu_wali_kelas_membawa_lingkup_kelas_menu_disiplin_tidak(): void
    {
        $kelas = Kelas::create(['tingkat' => 7, 'kelas' => 'K']);
        $user = $this->dualRoleWalikelas($kelas);

        foreach (['p3', 'poin'] as $jenis) {
            \App\Models\Setting::set('jenis_aturan', $jenis);
            $html = $this->actingAs($user)->get(route('dashboard'))->getContent();
            $this->assertStringContainsString('href="'.route($jenis.'.siswa.index', ['lingkup' => 'kelas']).'"', $html, "Menu Wali Kelas ($jenis)");
            $this->assertStringContainsString('href="'.route($jenis.'.siswa.index').'"', $html, "Menu disiplin ($jenis) tanpa param");
        }
    }

    public function test_kesiswaan_murni_tanpa_wali_kelas_tetap_lihat_semua_siswa(): void
    {
        $kelasA = Kelas::create(['tingkat' => 9, 'kelas' => 'A']);
        $kelasB = Kelas::create(['tingkat' => 9, 'kelas' => 'B']);
        $siswaA = Siswa::create(['nama' => 'Siswa A Murni', 'nis' => 'MURNI001', 'jk' => 'L', 'id_kelas' => $kelasA->uuid]);
        $siswaB = Siswa::create(['nama' => 'Siswa B Murni', 'nis' => 'MURNI002', 'jk' => 'P', 'id_kelas' => $kelasB->uuid]);

        $user = User::create([
            'username' => 'kesiswaan_murni',
            'password' => Hash::make('password'),
            'access'   => 'kesiswaan',
        ]);
        RolePermission::firstOrCreate(['role' => 'kesiswaan', 'permission' => 'manage_disiplin']);

        $response = $this->actingAs($user)->get(route('poin.siswa.index'))->assertOk();
        $response->assertSee('Siswa A Murni');
        $response->assertSee('Siswa B Murni');

        $this->actingAs($user)->get(route('poin.siswa.show', $siswaA))->assertOk();
        $this->actingAs($user)->get(route('poin.siswa.show', $siswaB))->assertOk();
    }

    private function waliKelasGuru(Kelas $kelas): User
    {
        $user = User::create([
            'username' => 'wali_guru_' . $kelas->uuid,
            'password' => Hash::make('password'),
            'access'   => 'guru',
        ]);
        $guru = Guru::create([
            'id_login'        => $user->getKey(),
            'nama'            => 'Wali Kelas Guru',
            'nik'             => 'WKG' . $kelas->uuid,
            'face_descriptor' => [array_map(fn ($i) => $i % 2 === 0 ? 1.0 : -1.0, range(0, 63))],
        ]);
        Walikelas::create(['id_kelas' => $kelas->uuid, 'id_guru' => $guru->uuid]);

        return $user;
    }

    /**
     * Fitur baru FL: "semua guru bisa mengajukan poin/P3 utk seluruh siswa" — SENGAJA beda
     * dari "Lihat ringkasan" (test_poin_siswa_index_..._hanya_lihat_kelasnya di atas). Halaman
     * AJUAN (poin.guru.index) TIDAK dibatasi kelas wali, walau guru yg login kebetulan wali kelas.
     */
    public function test_poin_guru_ajuan_wali_kelas_tetap_lihat_semua_siswa(): void
    {
        $kelasSaya = Kelas::create(['tingkat' => 7, 'kelas' => 'I']);
        $kelasLain = Kelas::create(['tingkat' => 7, 'kelas' => 'J']);
        $user = $this->waliKelasGuru($kelasSaya);

        Siswa::create(['nama' => 'Siswa Ajuan Kelas Saya', 'nis' => 'AJ001', 'jk' => 'L', 'id_kelas' => $kelasSaya->uuid]);
        Siswa::create(['nama' => 'Siswa Ajuan Kelas Lain', 'nis' => 'AJ002', 'jk' => 'P', 'id_kelas' => $kelasLain->uuid]);

        $response = $this->actingAs($user)->get(route('poin.guru.index'))->assertOk();
        $response->assertSee('Siswa Ajuan Kelas Saya');
        $response->assertSee('Siswa Ajuan Kelas Lain');
    }

    public function test_p3_guru_ajuan_wali_kelas_tetap_lihat_semua_siswa(): void
    {
        $kelasSaya = Kelas::create(['tingkat' => 8, 'kelas' => 'I']);
        $kelasLain = Kelas::create(['tingkat' => 8, 'kelas' => 'J']);
        $user = $this->waliKelasGuru($kelasSaya);

        Siswa::create(['nama' => 'Siswa Ajuan P3 Kelas Saya', 'nis' => 'AJP001', 'jk' => 'L', 'id_kelas' => $kelasSaya->uuid]);
        Siswa::create(['nama' => 'Siswa Ajuan P3 Kelas Lain', 'nis' => 'AJP002', 'jk' => 'P', 'id_kelas' => $kelasLain->uuid]);

        $response = $this->actingAs($user)->get(route('p3.guru.index'))->assertOk();
        $response->assertSee('Siswa Ajuan P3 Kelas Saya');
        $response->assertSee('Siswa Ajuan P3 Kelas Lain');
    }

    /** Regresi: sekretaris kelas (siswa, bukan guru) TETAP dibatasi ke kelasnya sendiri di ajuan — tak diminta diperluas. */
    public function test_sekretaris_ajuan_poin_dan_p3_tetap_dibatasi_kelasnya(): void
    {
        $kelasSaya = Kelas::create(['tingkat' => 9, 'kelas' => 'I']);
        $kelasLain = Kelas::create(['tingkat' => 9, 'kelas' => 'J']);
        $userSekretaris = User::create(['username' => 'sekretaris_ajuan', 'password' => Hash::make('x'), 'access' => 'siswa']);
        $sekretaris = Siswa::create([
            'id_login' => $userSekretaris->uuid, 'id_kelas' => $kelasSaya->uuid,
            'nama' => 'Sekretaris Ajuan', 'nis' => 'SEKAJ01', 'jk' => 'L', 'face_descriptor' => [0.1],
        ]);
        Sekretaris::create(['id_siswa' => $sekretaris->uuid, 'id_kelas' => $kelasSaya->uuid]);

        Siswa::create(['nama' => 'Siswa Sek Kelas Saya', 'nis' => 'SEKAJ02', 'jk' => 'L', 'id_kelas' => $kelasSaya->uuid]);
        Siswa::create(['nama' => 'Siswa Sek Kelas Lain', 'nis' => 'SEKAJ03', 'jk' => 'P', 'id_kelas' => $kelasLain->uuid]);

        $resPoin = $this->actingAs($userSekretaris)->get(route('poin.guru.index'))->assertOk();
        $resPoin->assertSee('Siswa Sek Kelas Saya');
        $resPoin->assertDontSee('Siswa Sek Kelas Lain');

        $resP3 = $this->actingAs($userSekretaris)->get(route('p3.guru.index'))->assertOk();
        $resP3->assertSee('Siswa Sek Kelas Saya');
        $resP3->assertDontSee('Siswa Sek Kelas Lain');
    }
}
