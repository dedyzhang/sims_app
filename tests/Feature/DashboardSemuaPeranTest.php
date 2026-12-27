<?php

namespace Tests\Feature;

use App\Models\{Absensi, Agenda, Guru, Jadwal, Kelas, Orangtua, P3Temp, Pelajaran, PresensiGuru, RolePermission, Setting, Siswa, User, Walikelas};
use App\Support\{DashboardPanel, ModulAktif};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Dashboard semua peran bergaya panel admin: siapa melihat panel apa, izin & modul, kalender kehadiran. */
class DashboardSemuaPeranTest extends TestCase
{
    use RefreshDatabase;

    private const PRIBADI = ['guru_hari_ini', 'guru_jadwal', 'guru_kehadiran'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 12, 16)->setTime(9, 0)); // Rabu
        Setting::set('wajib_daftar_wajah', '0');
        Setting::set('waktu_terlambat_guru', '07:30');
        RolePermission::query()->delete();
        RolePermission::clearCache();
    }

    private function akun(string $access, bool $guru = false): User
    {
        $user = User::create(['username' => 'peran_'.$access.'_'.Str::random(6), 'access' => $access, 'password' => bcrypt('dummy')]);
        if ($guru) {
            Guru::create(['nama' => 'Guru Uji '.$access, 'id_login' => $user->uuid, 'nik' => 'PRN'.Str::random(8)]);
        }

        return $user->fresh();
    }

    private function izin(string $role, string ...$permissions): void
    {
        foreach ($permissions as $p) {
            RolePermission::create(['role' => $role, 'permission' => $p]);
        }
        RolePermission::clearCache();
    }

    private function modul(string $kode, bool $aktif): void
    {
        Setting::set(ModulAktif::settingKey($kode), $aktif ? '1' : '0');
    }

    private function html(User $user): string
    {
        return $this->actingAs($user->fresh())->get(route('dashboard'))->assertOk()->getContent();
    }

    /** @return list<string> Blok yang dirender dan tidak disembunyikan. */
    private function blok(string $html): array
    {
        preg_match_all('/data-block="([a-z_]+)"/', Str::after($html, 'id="dashGrid"'), $m);

        return array_values(array_unique($m[1]));
    }

    private function jadikanWali(User $user, int $siswa = 3): Kelas
    {
        $kelas = Kelas::create(['tingkat' => 8, 'kelas' => 'D']);
        Walikelas::create(['id_kelas' => $kelas->uuid, 'id_guru' => $user->guru->uuid]);
        for ($i = 0; $i < $siswa; $i++) {
            Siswa::create(['id_login' => $this->akun('siswa')->uuid, 'id_kelas' => $kelas->uuid, 'nama' => 'Murid '.$i, 'nis' => 'PR-'.$i, 'jk' => 'L']);
        }

        return $kelas;
    }

    public static function peranStaf(): array
    {
        $mengajar = self::PRIBADI;

        return [
            'guru' => ['guru', [], $mengajar],
            'wali kelas' => ['walikelas', [], $mengajar],
            'humas' => ['humas', [], $mengajar],
            'kurikulum tanpa izin agenda' => ['kurikulum', [], [...$mengajar, 'ringkasan_sekolah']],
            'kurikulum' => ['kurikulum', ['manage_agenda'], [...$mengajar, 'ringkasan_sekolah', 'tindak_lanjut']],
            'kesiswaan' => ['kesiswaan', ['manage_disiplin', 'manage_absensi'], [...$mengajar, 'kesiswaan_hari_ini']],
            'kesiswaan tanpa izin' => ['kesiswaan', [], $mengajar],
            'sarpras' => ['sarpras', ['manage_sarpras'], [...$mengajar, 'sarpras_panel']],
            'tendik' => ['tendik', [], ['guru_presensi', 'guru_kehadiran']],
            'bendahara' => ['bendahara', [], ['guru_presensi', 'guru_kehadiran']],
            'guru dengan izin sarpras' => ['guru', ['manage_sarpras'], [...$mengajar, 'sarpras_panel']],
        ];
    }

    #[DataProvider('peranStaf')]
    public function test_panel_mengikuti_peran_dan_izin(string $access, array $izin, array $harap): void
    {
        $this->izin($access, ...$izin);
        $html = $this->html($this->akun($access, guru: true));

        $this->assertSame($harap, $this->blok($html));
        $this->assertStringContainsString('class="menu-hp', $html);
        $this->assertStringNotContainsString('guru_kelas', implode($this->blok($html)));
    }

    /** Total panel absensi = siswa AKTIF (punya kelas atau belum), sama untuk semua peran; alumni tak ikut. */
    public function test_total_panel_absensi_sama_untuk_semua_peran(): void
    {
        $kelas = Kelas::create(['tingkat' => 8, 'kelas' => 'D']);
        foreach (['kelas' => $kelas->uuid, 'baru1' => null, 'baru2' => null, 'alumni' => null, 'kemarin' => $kelas->uuid] as $nis => $idKelas) {
            $s = Siswa::create(['id_login' => $this->akun('siswa')->uuid, 'id_kelas' => $idKelas, 'nama' => 'Murid '.$nis, 'nis' => 'TT-'.$nis, 'jk' => 'L',
                'status' => $nis === 'alumni' ? 'lulus' : 'aktif']);
            if ($nis !== 'alumni') {
                Absensi::create(['id_siswa' => $s->uuid, 'id_kelas' => $idKelas, 'status' => 'hadir',
                    'tanggal' => $nis === 'kemarin' ? today()->subDay()->toDateString() : today()->toDateString()]);
            }
        }
        // Baris yang tersimpan beserta jam (SQLite) tetap terhitung hari ini.
        \Illuminate\Support\Facades\DB::table('absensis')->where('id_siswa', Siswa::where('nis', 'TT-baru1')->value('uuid'))->update(['tanggal' => today()->toDateString().' 00:00:00']);

        foreach (['kesiswaan', 'guru'] as $peran) {
            $this->izin($peran, 'manage_absensi');
            \App\Support\TickerStats::clear();
            $html = $this->html($this->akun($peran, guru: true));
            $this->assertStringContainsString('<b class="rk-hadir">3</b><span class="rk-dari">/ 4</span>', $html, $peran);
            $this->assertStringContainsString('4 siswa aktif', $html, $peran);
        }
    }

    public function test_akun_tanpa_data_guru_hanya_menu_dan_tetap_bisa_atur_tema(): void
    {
        foreach (['tendik', 'guru', 'sekretaris'] as $access) {
            $html = $this->html($this->akun($access));
            $this->assertSame([], $this->blok($html), $access);
            $this->assertStringContainsString('class="menu-hp', $html);
            $this->assertStringContainsString('function dashLayout()', $html);
        }
    }

    public function test_modul_mati_menghilangkan_panel_atau_bagiannya_saja(): void
    {
        $guru = $this->akun('guru', guru: true);

        $this->modul('agenda', false);
        $html = $this->html($guru);
        $this->assertSame(self::PRIBADI, $this->blok($html));
        $this->assertStringNotContainsString('<div class="rk-h">Agenda</div>', $html);

        $this->modul('absensi', false);
        $this->assertSame(['guru_jadwal'], $this->blok($this->html($guru)));

        $this->modul('akademik', false);
        $this->assertSame([], $this->blok($this->html($guru)));
    }

    public function test_kelas_saya_mengikuti_relasi_wali_dan_tautannya_mengikuti_izin(): void
    {
        foreach (['kurikulum', 'kesiswaan', 'sarpras', 'guru'] as $access) {
            $wali = $this->akun($access, guru: true);
            $kelas = $this->jadikanWali($wali);
            $murid = Siswa::where('id_kelas', $kelas->uuid)->get();
            Absensi::create(['id_siswa' => $murid[0]->uuid, 'id_kelas' => $kelas->uuid, 'tanggal' => today()->toDateString(), 'status' => 'sakit']);
            $html = $this->html($wali);
            $this->assertContains('guru_kelas', $this->blok($html), $access);
            $panel = Str::before(Str::after($html, 'aria-label="Kelas Saya Hari Ini"'), '</section>');
            $this->assertStringContainsString('3 siswa', $panel);
            $this->assertMatchesRegularExpression('~Belum absen</b>.*?rk-baris-n">2</b>~s', $panel);
            Siswa::query()->delete();
            Walikelas::query()->delete();
            Kelas::query()->delete();
        }

        $wali = $this->akun('guru', guru: true);
        $kelas = $this->jadikanWali($wali);
        Setting::set('jenis_aturan', 'p3');
        P3Temp::create(['id_siswa' => Siswa::where('id_kelas', $kelas->uuid)->value('uuid'), 'yang_mengajukan' => 'guru', 'id_pengajuan' => $wali->uuid,
            'tanggal' => today()->toDateString(), 'jenis' => 'prestasi', 'deskripsi' => 'Uji', 'status' => 'belum', 'poin' => 1]);

        // Tanpa izin kedisiplinan: tautan menuju poin kelasnya, dan halaman itu benar-benar terbuka.
        $tujuan = route('p3.siswa.index', ['lingkup' => 'kelas']);
        $html = $this->html($wali);
        $this->assertStringContainsString('href="'.$tujuan.'"', $html);
        $this->assertStringNotContainsString('href="'.route('p3.temp.index').'" class="rk-lihat"', $html);
        $this->get($tujuan)->assertOk();
        $this->get(route('walikelas.siswa.index'))->assertOk();
        $this->get(route('absensi.index', ['kelas' => $kelas->uuid]))->assertOk();

        $this->izin('guru', 'manage_disiplin');
        $this->assertStringContainsString('href="'.route('p3.temp.index').'" class="rk-lihat"', $this->html($wali));

        // Modul disiplin mati: hanya bagian poin yang hilang.
        $this->modul('disiplin', false);
        $html = $this->html($wali);
        $this->assertStringContainsString('aria-label="Kelas Saya Hari Ini"', $html);
        $this->assertStringNotContainsString('Pengajuan P3', $html);
    }

    public function test_kalender_staf_menandai_terlambat_beserta_jam_masuk(): void
    {
        $tendik = $this->akun('tendik', guru: true);
        foreach ([['2026-12-14', 'hadir', '07:12:00'], ['2026-12-15', 'hadir', '07:42:00'], ['2026-12-16', 'izin', null], ['2026-11-30', 'alpa', null]] as [$tgl, $status, $masuk]) {
            PresensiGuru::create(['id_guru' => $tendik->guru->uuid, 'tanggal' => $tgl, 'status' => $status, 'jam_masuk' => $masuk]);
        }
        $html = Str::after($this->html($tendik), 'data-kehadiran-saya');

        $this->assertStringContainsString('aria-label="Senin, 14 Desember 2026: Hadir tepat waktu, masuk 07.12"', $html);
        $this->assertStringContainsString('aria-label="Selasa, 15 Desember 2026: Terlambat, masuk 07.42, batas 07.30"', $html);
        $this->assertMatchesRegularExpression('~class="kh-tgl kh-telat"[^>]*Selasa, 15 Desember[^>]*>15<small>07.42</small>~s', $html);
        $this->assertMatchesRegularExpression('~aria-label="Rabu, 16 Desember 2026: Izin"\s+aria-current="date"~', $html);
        $this->assertSame(31, substr_count(Str::before($html, '</section>'), '<button type="button"'));
        $this->assertMatchesRegularExpression('~<b>2</b> dari 3 hari hadir.*?1 kali terlambat~s', $html);
    }

    public function test_admin_dan_kepala_punya_kalender_bila_terhubung_data_guru(): void
    {
        $this->izin('kepala', 'manage_absensi', 'manage_agenda', 'manage_disiplin', 'manage_sarpras');
        foreach (['admin', 'kepala'] as $access) {
            $this->assertStringNotContainsString('data-kehadiran-saya', $this->html($this->akun($access)));
            $user = $this->akun($access, guru: true);
            $html = $this->html($user);
            $this->assertSame(1, substr_count($html, 'data-kehadiran-saya'), $access);
            $this->assertStringContainsString('data-analisis-siswa', $html);

            $user->preference()->updateOrCreate([], ['dashboard_hidden' => ['guru_kehadiran']]);
            $this->assertStringNotContainsString('data-kehadiran-saya', $this->html($user));
        }
    }

    public function test_admin_punya_panel_hari_ini_saya_bila_terhubung_data_guru(): void
    {
        $panel = 'aria-label="Hari Ini Saya"';
        $this->assertStringNotContainsString($panel, $this->html($this->akun('admin')));

        $user = $this->akun('admin', guru: true);
        PresensiGuru::create(['id_guru' => $user->guru->uuid, 'tanggal' => now()->toDateString(), 'status' => 'hadir', 'jam_masuk' => '07:41:00']);
        $html = $this->html($user);
        $this->assertSame(1, substr_count($html, $panel));
        $isi = Str::before(Str::after($html, $panel), '</section>');
        $this->assertStringContainsString('Terlambat', $isi);
        $this->assertStringContainsString('07.41', $isi);

        // Kalender disembunyikan: panel hari ini tetap tampil, dan sebaliknya.
        $user->preference()->updateOrCreate([], ['dashboard_hidden' => ['guru_kehadiran']]);
        $this->assertStringContainsString($panel, $this->html($user));
        $user->preference()->updateOrCreate([], ['dashboard_hidden' => ['guru_presensi']]);
        $html = $this->html($user);
        $this->assertStringNotContainsString($panel, $html);
        $this->assertStringContainsString('data-kehadiran-saya', $html);

        $this->modul('absensi', false);
        $user->preference()->update(['dashboard_hidden' => []]);
        $this->assertStringNotContainsString($panel, $this->html($user));
    }

    public function test_kepala_melihat_absensi_siswa_dan_tindak_lanjut_sesuai_izin(): void
    {
        $kepala = $this->akun('kepala', guru: true);
        $guru = $this->akun('guru', guru: true);
        $kelas = Kelas::create(['tingkat' => 7, 'kelas' => 'A']);
        $mapel = Pelajaran::create(['nama' => 'IPA', 'kode' => 'IPA']);
        $jadwal = Jadwal::create(['id_guru' => $guru->guru->uuid, 'id_kelas' => $kelas->uuid, 'id_pelajaran' => $mapel->uuid, 'hari' => 3, 'jam_ke' => 1, 'jam_mulai' => '07:00', 'jam_selesai' => '07:40']);
        Agenda::create(['tanggal' => today()->toDateString(), 'id_jadwal' => $jadwal->uuid, 'id_guru' => $guru->guru->uuid, 'id_kelas' => $kelas->uuid, 'id_pelajaran' => $mapel->uuid,
            'pembahasan' => 'x', 'metode' => 'x', 'proses' => 'selesai', 'kegiatan' => 'x', 'validasi' => 'belum']);

        $this->assertStringNotContainsString('data-panel-kepala', $this->html($kepala));
        $this->assertStringNotContainsString('href="'.route('presensi-guru.index').'" class="rk-pn"', $this->html($kepala));

        $this->izin('kepala', 'manage_absensi', 'manage_agenda', 'manage_disiplin');
        $html = $this->html($kepala);
        foreach (['data-panel-kepala', 'aria-label="Absensi Siswa Hari Ini"', 'aria-label="Perlu Ditindaklanjuti"', 'Pengajuan P3', 'href="'.route('presensi-guru.index').'" class="rk-pn"'] as $teks) {
            $this->assertStringContainsString($teks, $html);
        }
        $this->assertMatchesRegularExpression('~Agenda menunggu validasi</b>.*?rk-baris-n">1</b>~s', $html);

        // Halaman kelola siswa/kelas khusus admin: kepala melihat analisisnya tanpa tautan buntu.
        $analisis = Str::before(Str::after($html, 'data-analisis-siswa'), '</section>');
        $this->assertStringContainsString('1 rombel', $analisis);
        $this->assertStringNotContainsString('<a href', $analisis);

        // Admin tidak berubah: panel pemantauan tidak ikut muncul.
        $this->assertStringNotContainsString('data-panel-kepala', $this->html($this->akun('admin', guru: true)));
    }

    public function test_siswa_dan_ortu_melihat_panel_baru_dan_modul_mati_menghilangkannya(): void
    {
        Setting::set('jenis_aturan', 'poin');
        $kelas = Kelas::create(['tingkat' => 8, 'kelas' => 'D']);
        $siswa = $this->akun('siswa');
        $anak = Siswa::create(['id_login' => $siswa->uuid, 'id_kelas' => $kelas->uuid, 'nama' => 'Anak Uji', 'nis' => 'PR-90', 'jk' => 'P']);
        $ortu = $this->akun('orangtua');
        Orangtua::create(['id_login' => $ortu->uuid, 'id_siswa' => $anak->uuid]);
        $semua = ['siswa_hari_ini', 'siswa_jadwal', 'siswa_absensi', 'siswa_poin', 'siswa_podium'];

        foreach ([$siswa, $ortu] as $user) {
            $html = $this->html($user);
            $this->assertSame($semua, $this->blok($html));
            $this->assertSame($user === $ortu, Str::contains($html, '<b>Anak Uji · 8D</b>'));
        }
        Setting::set('jenis_aturan', 'p3');
        $this->assertSame(array_slice($semua, 0, 4), $this->blok($this->html($siswa)));
        $this->modul('disiplin', false);
        $this->modul('absensi', false);
        $this->assertSame(['siswa_jadwal'], $this->blok($this->html($ortu)));
    }

    public function test_panel_tanpa_pasangan_melebar_dan_pilihan_sembunyi_lama_tetap_berlaku(): void
    {
        $panel = ['guru_hari_ini', 'guru_jadwal', 'guru_kehadiran', 'guru_kelas'];
        $lebar = DashboardPanel::lebar($panel);
        $this->assertSame(['col-span-12 lg:col-span-5', 'col-span-12 lg:col-span-7', 'col-span-12 lg:col-span-6', 'col-span-12 lg:col-span-6'], array_values($lebar));
        $this->assertSame('col-span-12', DashboardPanel::lebar($panel, ['guru_kelas'])['guru_kehadiran']);

        $this->assertSame([], DashboardPanel::tersembunyi(['guru_agenda'], $panel));
        $this->assertSame(['guru_hari_ini'], DashboardPanel::tersembunyi(['guru_agenda', 'guru_presensi'], $panel));
        // Tata letak lama: panel baru masuk ke posisi bawaannya, urutan pilihan pengguna dipertahankan.
        $this->assertSame($panel, DashboardPanel::urutkan(null, $panel));
        $this->assertSame($panel, DashboardPanel::urutkan(['guru_jadwal', 'guru_presensi', 'guru_agenda'], $panel));
        $this->assertSame(['guru_hari_ini', 'guru_kelas', 'guru_jadwal', 'guru_kehadiran'], DashboardPanel::urutkan(['guru_kelas', 'guru_jadwal'], $panel));
        // Pasangan yang terpisah karena digeser melebar penuh.
        $this->assertSame(['col-span-12'], array_values(array_unique(DashboardPanel::lebar(['guru_hari_ini', 'guru_kelas', 'guru_jadwal', 'guru_kehadiran']))));
    }

    public function test_jam_beruntun_digabung_dan_bisa_disimpan_sebagai_tata_letak(): void
    {
        $guru = $this->akun('guru', guru: true);
        $kelas = Kelas::create(['tingkat' => 9, 'kelas' => 'C']);
        $mapel = Pelajaran::create(['nama' => 'IPS Uji', 'kode' => 'IPS']);
        foreach ([[1, '07:00', '07:40'], [2, '07:40', '08:20'], [5, '10:00', '10:40']] as [$jp, $a, $b]) {
            Jadwal::create(['id_guru' => $guru->guru->uuid, 'id_kelas' => $kelas->uuid, 'id_pelajaran' => $mapel->uuid, 'hari' => 3, 'jam_ke' => $jp, 'jam_mulai' => $a, 'jam_selesai' => $b]);
        }
        $html = $this->html($guru);
        $this->assertStringContainsString('Kelas 9C · JP 1–2', $html);
        $this->assertSame(2, substr_count($html, 'data-start="'));
        $this->assertStringContainsString('0 <small>/ 1 terisi</small>', $html);

        $this->postJson(route('dashboard.layout'), ['layout' => array_keys(DashboardPanel::LABEL), 'hidden' => ['guru_kehadiran']])->assertOk();
    }
}
