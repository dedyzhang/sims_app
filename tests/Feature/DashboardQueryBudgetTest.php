<?php

namespace Tests\Feature;

use App\Models\{Guru, Jadwal, Kelas, Orangtua, Pelajaran, Setting, Siswa, User};
use App\Support\TickerStats;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DashboardQueryBudgetTest extends TestCase
{
    use RefreshDatabase;

    private function account(string $role): User
    {
        return User::create(['username' => 'demo_'.$role, 'access' => $role, 'password' => bcrypt('dummy')]);
    }

    private function startLog(): void
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
    }

    private function reads(string $table): int
    {
        return collect(DB::getQueryLog())->filter(fn ($row) => str_contains(
            str_replace(['"', '`'], '', strtolower($row['query'])), 'from '.$table.' '
        ) || str_ends_with(str_replace(['"', '`'], '', strtolower($row['query'])), 'from '.$table))->count();
    }

    public function test_ticker_uses_two_aggregates_and_keeps_role_counts(): void
    {
        foreach (['admin', 'tendik', 'guru', 'orangtua', 'siswa'] as $role) {
            $this->account($role)->forceFill(['last_seen_at' => now()])->save();
        }
        $this->account('kepala')->forceFill(['last_seen_at' => now()->subMinutes(5)])->save();
        $total = Siswa::count();
        TickerStats::clear();
        $this->startLog();
        $stats = TickerStats::raw();
        $this->assertSame($total, $stats['siswa']);
        $this->assertSame([1, 2, 1, 1], [$stats['onlineAdmin'], $stats['onlineGuru'], $stats['onlineSiswa'], $stats['onlineOrangTua']]);
        $this->assertSame([1, 1], [$this->reads('siswa'), $this->reads('users')]);
    }

    public function test_student_and_parent_share_daily_attendance_with_history(): void
    {
        Setting::set('wajib_daftar_wajah', '0');
        $student = $this->account('siswa');
        $parent = $this->account('orangtua');
        $kelas = Kelas::create(['tingkat' => 8, 'kelas' => 'D']);
        $child = Siswa::create(['id_login' => $student->uuid, 'id_kelas' => $kelas->uuid,
            'nama' => 'Anak Demo', 'nis' => '90001', 'jk' => 'P']);
        Orangtua::create(['id_login' => $parent->uuid, 'id_siswa' => $child->uuid]);
        \App\Models\Absensi::create(['id_siswa' => $child->uuid, 'tanggal' => today()->toDateString(),
            'status' => 'hadir', 'jam_masuk' => '07:17:00']);
        foreach ([$student, $parent] as $account) {
            $this->startLog();
            $this->actingAs($account)->get(route('dashboard'))->assertOk()->assertSee('07:17')->assertSee('Anak Demo');
            $this->assertSame(1, $this->reads('absensis'));
            if ($account === $parent) {
                $this->assertSame(1, $this->reads('orangtua'));
            }
            $this->postJson(route('dashboard.layout'), ['layout' => ['siswa_poin'],
                'hidden' => ['siswa_hari_ini', 'siswa_absensi', 'siswa_jadwal']])->assertOk();
            $this->startLog();
            $this->actingAs($account->fresh())->get(route('dashboard'))->assertOk()->assertDontSee('07:17');
            $this->assertSame([0, 0], [$this->reads('absensis'), $this->reads('jadwals')]);
        }
    }

    public function test_disabled_piket_does_not_offer_a_dead_link_to_scheduled_teacher(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 14)->setTime(9, 0));
        Setting::set('wajib_daftar_wajah', '0');
        Setting::set('fitur_piket_aktif', '0');
        $user = $this->account('guru');
        $guru = Guru::create(['nama' => 'Guru Demo', 'id_login' => $user->uuid, 'nik' => 'PIKET01']);
        \App\Models\JadwalPiket::create(['id_guru' => $guru->uuid, 'hari' => 1]);
        $this->startLog();
        $this->actingAs($user)->get(route('dashboard'))->assertOk()->assertDontSee('Kelola Ketidakhadiran');
        $this->assertSame(0, $this->reads('jadwal_piket'));
    }

    public function test_parent_self_pages_read_parent_link_once(): void
    {
        Setting::set('jenis_aturan', 'poin');
        Setting::set(\App\Support\ModulAktif::settingKey('disiplin'), '1');
        $parent = $this->account('orangtua');
        $kelas = Kelas::create(['tingkat' => 8, 'kelas' => 'D']);
        $child = Siswa::create(['id_login' => $this->account('siswa')->uuid, 'id_kelas' => $kelas->uuid,
            'nama' => 'Anak Demo', 'nis' => '90002', 'jk' => 'P']);
        Orangtua::create(['id_login' => $parent->uuid, 'id_siswa' => $child->uuid]);
        foreach (['nilai.self', 'poin.self', 'p3.self'] as $route) {
            if ($route === 'p3.self') {
                Setting::set('jenis_aturan', 'p3');
            }
            $this->startLog();
            $this->actingAs($parent->fresh())->get(route($route))->assertOk()->assertSee('Anak Demo');
            $this->assertSame(1, $this->reads('orangtua'), $route);
        }
    }

    public function test_parent_lookup_and_settings_are_not_repeated(): void
    {
        $user = $this->account('orangtua');
        Setting::set('sosmed_aktif', '1');
        $this->startLog();
        $this->actingAs($user)->get(route('dashboard'))->assertOk();
        $this->assertSame([1, 0], [$this->reads('orangtua'), $this->reads('settings')]);
    }

    public function test_schedule_shared_in_reverse_order_and_hidden_widgets_skipped(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 14)->setTime(9, 0));
        Setting::set('wajib_daftar_wajah', '0');
        $user = $this->account('guru');
        $guru = Guru::create(['nama' => 'Guru Demo', 'id_login' => $user->uuid, 'nik' => 'DASH01']);
        $kelas = Kelas::create(['tingkat' => 8, 'kelas' => 'D']);
        $mapel = Pelajaran::create(['nama' => 'IPA Demo', 'kode' => 'IPA-D']);
        $first = Jadwal::create(['id_guru' => $guru->uuid, 'id_kelas' => $kelas->uuid, 'id_pelajaran' => $mapel->uuid,
            'hari' => 1, 'jam_ke' => 1, 'jam_mulai' => '07:00', 'jam_selesai' => '07:40']);
        Jadwal::create(['id_guru' => $guru->uuid, 'id_kelas' => $kelas->uuid, 'id_pelajaran' => $mapel->uuid,
            'hari' => 1, 'jam_ke' => 2, 'jam_mulai' => '07:40', 'jam_selesai' => '08:20']);
        \App\Models\PresensiGuru::create(['id_guru' => $guru->uuid, 'tanggal' => today()->toDateString(), 'status' => 'hadir']);
        $blocks = ['guru_hari_ini', 'guru_jadwal', 'guru_kehadiran'];
        $this->actingAs($user);
        foreach ([[], ['guru_jadwal'], ['guru_hari_ini'], $blocks, []] as $hidden) {
            $this->postJson(route('dashboard.layout'), ['layout' => array_values(array_diff($blocks, $hidden)), 'hidden' => $hidden])->assertOk();
            $this->startLog();
            $page = $this->actingAs($user->fresh())->get(route('dashboard'))->assertOk();
            $agenda = !in_array('guru_hari_ini', $hidden);
            $schedule = !in_array('guru_jadwal', $hidden);
            $this->assertSame((int) ($agenda || $schedule), $this->reads('jadwals'));
            $this->assertSame((int) $agenda, $this->reads('agendas'));
            $this->assertSame((int) (bool) array_diff(['guru_hari_ini', 'guru_kehadiran'], $hidden), $this->reads('presensi_gurus'));
            $agenda ? $page->assertSee($schedule ? 'Belum diisi: Kelas 8D' : 'Belum diisi 1 kelas') : $page->assertDontSee('Belum diisi');
            $schedule ? $page->assertSee('IPA Demo') : $page->assertDontSee('IPA Demo');
            $page->assertDontSee('Masuk tepat waktu'); // tanpa jam masuk
            $this->assertSame($schedule && $agenda ? 1 : 0, substr_count($page->getContent(), 'jadwal='.$first->uuid));
        }
        Setting::set('fitur_agenda_aktif', '0');
        Setting::set('fitur_absensi_aktif', '0');
        $this->startLog();
        $this->actingAs($user->fresh())->get(route('dashboard'))->assertOk()->assertSee('IPA Demo')
            ->assertDontSee('Isi agenda')->assertDontSee('href="'.route('presensi-guru.self').'"', false);
        $this->assertSame([0, 0], [$this->reads('agendas'), $this->reads('presensi_gurus')]);
    }
}
