<?php

namespace Tests\Feature;

use App\Models\Kelas;
use App\Models\Orangtua;
use App\Models\Setting;
use App\Models\Siswa;
use App\Models\User;
use App\Support\ModulAktif;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class DashboardSiswaDisiplinLinkTest extends TestCase
{
    use RefreshDatabase;

    public function test_tautan_detail_mengikuti_modul_disiplin_untuk_siswa_dan_orang_tua(): void
    {
        $student = User::create(['username' => 'dash_disiplin_siswa', 'password' => Hash::make('x'), 'access' => 'siswa']);
        $parent = User::create(['username' => 'dash_disiplin_ortu', 'password' => Hash::make('x'), 'access' => 'orangtua']);
        $kelas = Kelas::create(['tingkat' => 7, 'kelas' => 'A']);
        $siswa = Siswa::create([
            'id_login' => $student->uuid, 'id_kelas' => $kelas->uuid,
            'nama' => 'Siswa Demo Disiplin', 'nis' => 'DS-UJI-01', 'jk' => 'L', 'face_descriptor' => [0.1],
        ]);
        Orangtua::create(['id_login' => $parent->uuid, 'id_siswa' => $siswa->uuid]);

        foreach ([$student, $parent] as $user) {
            $this->actingAs($user);
            foreach (['p3', 'poin'] as $jenis) {
                Setting::set('jenis_aturan', $jenis);
                $detail = route($jenis.'.self');
                $label = $jenis === 'poin' ? 'Poin Kedisiplinan' : 'P3 Kedisiplinan';

                Setting::set(ModulAktif::settingKey('disiplin'), '0');
                $this->get(route('dashboard'))->assertOk()->assertDontSee('aria-label="'.$label.'"', false)
                    ->assertDontSee('href="'.$detail.'"', false);
                $this->get($detail)->assertForbidden();

                Setting::set(ModulAktif::settingKey('disiplin'), '1');
                $html = $this->get(route('dashboard'))->assertOk()->assertSee('aria-label="'.$label.'"', false)->getContent();
                $this->assertMatchesRegularExpression('~<a[^>]*href="'.preg_quote($detail, '~').'"[^>]*>\s*Detail~', $html);
                $this->get($detail)->assertOk();
            }
        }
    }
}
