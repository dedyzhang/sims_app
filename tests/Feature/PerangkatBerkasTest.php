<?php

namespace Tests\Feature;

use App\Models\Guru;
use App\Models\Kelas;
use App\Models\Ngajar;
use App\Models\Pelajaran;
use App\Models\PerangkatAjar;
use App\Models\PerangkatKisi;
use App\Models\PerangkatOnline;
use App\Models\RolePermission;
use App\Models\Semester;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Daftar perangkat yang sudah disahkan di halaman Berkas Perangkat Guru. */
class PerangkatBerkasTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Semester::create(['semester' => 1, 'tahun' => '2026/2027', 'aktif' => true]);
        foreach (['kurikulum', 'kepala'] as $peran) {
            RolePermission::create(['role' => $peran, 'permission' => 'manage_perangkat']);
        }
    }

    private function orang(string $peran, string $nama): User
    {
        $u = User::create(['username' => 'pb_'.Str::random(8), 'password' => Hash::make('password'), 'access' => $peran]);
        Guru::create(['id_login' => $u->uuid, 'nama' => $nama, 'nik' => Str::random(8), 'jk' => 'P', 'face_descriptor' => [0.1]]);

        return $u;
    }

    private function perangkat(User $u, string $mapel, string $status, string $tahun = '2026/2027'): PerangkatOnline
    {
        $m = Pelajaran::firstOrCreate(['nama' => $mapel], ['kode' => Str::upper(Str::random(4)), 'urutan' => 1, 'jp' => 3, 'kkm' => 75]);
        $p = PerangkatOnline::create(['id_guru' => $u->guru->uuid, 'id_pelajaran' => $m->uuid, 'tingkat' => 7, 'tahun' => $tahun, 'jp_per_minggu' => 3, 'cp' => []]);
        $p->forceFill(['status' => $status, 'diajukan_pada' => now(), 'disahkan_pada' => $status === 'disahkan' ? now() : null])->save();

        return $p;
    }

    private function kisi(PerangkatOnline $p, string $jenis, string $status): PerangkatKisi
    {
        $k = PerangkatKisi::create(['id_perangkat' => $p->uuid, 'semester' => 1, 'jenis_penilaian' => $jenis, 'urutan' => 1]);
        $k->forceFill(['status' => $status])->save();

        return $k;
    }

    private function mengajar(User $u, string $mapel, int $tingkat, string $kelas = 'A'): void
    {
        $m = Pelajaran::firstOrCreate(['nama' => $mapel], ['kode' => Str::upper(Str::random(4)), 'urutan' => 1, 'jp' => 3, 'kkm' => 75]);
        Ngajar::create(['id_guru' => $u->guru->uuid, 'id_pelajaran' => $m->uuid, 'id_kelas' => Kelas::firstOrCreate(['tingkat' => $tingkat, 'kelas' => $kelas])->uuid]);
    }

    public function test_semua_guru_tampil_dengan_persentase(): void
    {
        $satu = $this->orang('guru', 'Guru Satu');
        // Dua rombel satu tingkat tetap satu perangkat.
        foreach ([['Bahasa Inggris', 7, 'A'], ['Bahasa Inggris', 7, 'B'], ['Bahasa Inggris', 8, 'A'], ['Matematika', 7, 'A']] as $x) {
            $this->mengajar($satu, ...$x);
        }
        $sah = $this->perangkat($satu, 'Bahasa Inggris', 'disahkan');
        $draf = $this->perangkat($satu, 'Matematika', 'draf');
        $dua = $this->orang('guru', 'Guru Dua');
        $this->mengajar($dua, 'Matematika', 7);
        $aju = $this->perangkat($dua, 'Matematika', 'diajukan');
        $tiga = $this->orang('guru', 'Guru Tiga');
        $this->mengajar($tiga, 'Prakarya', 9);
        $this->perangkat($tiga, 'Prakarya', 'disahkan')->update(['tingkat' => 9]);
        $this->orang('bendahara', 'Aaa Bendahara');

        $daftar = $this->actingAs($this->orang('admin', 'Zzz Admin'))->get(route('perangkat.index'))->assertOk()
            ->assertSee('5 guru, 2 dari 5 perangkat disahkan')->assertSee('1 dari 3 perangkat disahkan')->assertSee('33%')->assertSee('Menunggu diperiksa')->assertSee('Belum diajukan')->assertSee('Belum ada mapel yang diajar')
            ->assertSee($sah->uuid)->assertDontSee($draf->uuid)->assertDontSee($aju->uuid)
            ->viewData('daftar');
        $this->assertSame(['Guru Dua' => 0, 'Guru Satu' => 33, 'Guru Tiga' => 100, 'Aaa Bendahara' => null, 'Zzz Admin' => null], $daftar->pluck('persen', 'nama')->all());
        $this->assertSame(['disahkan', 'belum', 'belum'], $daftar[1]['isi']->sortBy(fn ($b) => $b['mapel'].$b['tingkat'])->pluck('status')->all());
    }

    public function test_hanya_yang_disahkan_tampil_dan_bisa_dibuka(): void
    {
        $guru = $this->orang('guru', 'Guru Satu');
        $sah = $this->perangkat($guru, 'Bahasa Inggris', 'disahkan');
        $k = $this->kisi($sah, 'Sumatif Akhir Semester (SAS)', 'disahkan');
        $this->kisi($sah, 'Asesmen Formatif', 'diajukan');
        foreach (['Matematika' => 'draf', 'Informatika' => 'diajukan', 'Seni Budaya' => 'revisi'] as $mapel => $status) {
            $this->perangkat($guru, $mapel, $status);
        }
        $this->perangkat($guru, 'Prakarya', 'disahkan', '2025/2026');

        foreach (['admin', 'kurikulum', 'kepala'] as $peran) {
            $this->actingAs($this->orang($peran, "Orang $peran"));
            $this->get(route('perangkat.index'))->assertOk()->assertSee('Guru Satu')->assertSee('1 dari 1 perangkat disahkan')
                ->assertSee('Sumatif Akhir Semester (SAS)')->assertDontSee('Asesmen Formatif')
                ->assertDontSee('Matematika')->assertDontSee('Informatika')->assertDontSee('Seni Budaya')->assertDontSee('Prakarya');
            // Tombol kembali menuju halaman ini lagi, juga setelah berpindah bagian.
            $this->get(route('susun.edit', ['perangkat' => $sah, 'dari' => 'berkas']))->assertOk()
                ->assertSee('href="'.e(route('perangkat.index', ['tahun' => $sah->tahun, 'guru' => $sah->id_guru])).'"', false)
                ->assertSee('href="'.e(route('susun.edit', ['perangkat' => $sah, 'bagian' => 'tahunan', 'dari' => 'berkas'])).'"', false);
            $this->get(route('susun.edit', ['perangkat' => $sah, 'bagian' => 'kisi', 'k' => $k->uuid, 'dari' => 'berkas']))->assertOk();
        }
        $this->get(route('perangkat.index', ['tahun' => '2025/2026']))->assertOk()->assertSee('Prakarya')->assertDontSee('Bahasa Inggris');
    }

    public function test_dikelompokkan_per_guru_lalu_per_pelajaran(): void
    {
        $satu = $this->orang('guru', 'Guru Satu');
        $this->perangkat($this->orang('guru', 'Guru Dua'), 'Matematika', 'disahkan');
        $this->perangkat($satu, 'Matematika', 'disahkan');
        $this->perangkat($satu, 'Bahasa Inggris', 'disahkan')->update(['tingkat' => 8]);
        $this->perangkat($satu, 'Bahasa Inggris', 'disahkan');
        $html = $this->actingAs($this->orang('admin', 'Admin Satu'))->get(route('perangkat.index'))->assertOk()->assertSee('3 guru, 4 dari 4 perangkat disahkan')
            ->assertSeeInOrder(['Guru Dua', 'Guru Satu', 'Kelas VII', 'Kelas VIII'])->getContent();
        $this->assertSame(1, substr_count($html, '>Guru Satu</span>'));
        $this->assertSame(1, substr_count($html, '>Bahasa Inggris</h3>'));
        $this->assertSame(2, substr_count($html, '>Matematika</h3>'));
    }

    public function test_berkas_unggahan_tetap_ada(): void
    {
        $this->orang('guru', 'Guru Satu');
        PerangkatAjar::create(['perangkat' => 'Modul Ajar']);
        $this->actingAs($this->orang('admin', 'Admin Satu'))->get(route('perangkat.index'))->assertOk()->assertSee('Guru Satu')->assertDontSee('Modul Ajar');
        $this->get(route('perangkat.index', ['tahun' => '2020/2021']))->assertOk()->assertSee('Belum ada perangkat ajar yang disahkan')->assertDontSee('Guru Satu');
        $this->get(route('perangkat.index', ['tampil' => 'unggahan']))->assertOk()->assertSee('Modul Ajar')->assertSee('Guru Satu')->assertSee('Disahkan di aplikasi');
    }

    public function test_peran_pemantau_melihat_yang_disahkan_tanpa_kisi(): void
    {
        RolePermission::create(['role' => 'humas', 'permission' => 'manage_perangkat']);
        $guru = $this->orang('guru', 'Guru Satu');
        $sah = $this->perangkat($guru, 'Bahasa Inggris', 'disahkan');
        $k = $this->kisi($sah, 'Asesmen Rahasia', 'disahkan');
        $humas = $this->orang('humas', 'Orang Humas');
        $this->actingAs($humas)->get(route('perangkat.index'))->assertOk()->assertSee($sah->uuid)->assertDontSee('Asesmen Rahasia');

        foreach (['tujuan', 'kriteria', 'identitas', 'minggu', 'alur', 'tahunan', 'semester'] as $b) {
            $this->get(route('susun.edit', [$sah, $b]))->assertOk()->assertSee('Guru Satu')->assertSee('Lihat semua</button>', false)
                ->assertSee('href="'.e(route('perangkat.index', ['tahun' => $sah->tahun, 'guru' => $sah->id_guru])).'"', false)
                ->assertDontSee('Asesmen Rahasia')->assertDontSee($k->uuid)->assertDontSee(route('susun.edit', [$sah, 'kisi']))->assertDontSee(route('pengesahan.index'))
                ->assertDontSee('Buka kembali')->assertDontSee('Kirim TP ke Buku Guru');
        }
        $this->get(route('susun.cetak', [$sah, 'pdf', 'dok' => ['alur'], 'lihat' => 1]))->assertOk()->assertHeader('Content-Type', 'application/pdf');

        // Kisi-kisi dan soal tertutup lewat jalan mana pun.
        $this->get(route('susun.edit', [$sah, 'kisi']))->assertForbidden();
        $this->get(route('susun.edit', ['perangkat' => $sah, 'bagian' => 'kisi', 'k' => $k->uuid]))->assertForbidden();
        $this->get(route('susun.cetak', [$sah, 'pdf', 'k' => $k->uuid]))->assertForbidden();
        $this->get(route('susun.cetak', [$sah, 'pdf', 'dok' => ['kisi', 'soal']]))->assertRedirect()->assertSessionHas('error');

        // Hanya melihat.
        $this->get(route('pengesahan.index'))->assertForbidden();
        $this->post(route('susun.kembalikan', $sah), ['catatan' => 'x', 'versi' => $sah->versiAjuan()])->assertForbidden();
        $this->post(route('susun.kisi.kembalikan', [$sah, $k]), ['catatan' => 'x', 'versi' => $k->versiAjuan()])->assertForbidden();
        $this->put(route('susun.identitas', $sah), ['jp_per_minggu' => 5, 'cp' => []])->assertForbidden();
        $this->assertSame('disahkan', $sah->fresh()->status);

        foreach (['draf', 'diajukan', 'revisi'] as $i => $status) {
            $p = $this->perangkat($guru, "Mapel $i", $status);
            $this->get(route('susun.edit', $p))->assertRedirect(route('perangkat.index'));
            $this->get(route('susun.cetak', [$p, 'pdf']))->assertForbidden();
        }
        // Perangkat buatannya sendiri tetap lengkap dengan kisi-kisinya.
        $this->get(route('susun.edit', [$this->perangkat($humas, 'Prakarya', 'draf'), 'kisi']))->assertOk();
    }

    public function test_tanpa_izin_ditolak(): void
    {
        $guru = $this->orang('guru', 'Guru Satu');
        $sah = $this->perangkat($guru, 'Bahasa Inggris', 'disahkan');
        $this->actingAs($this->orang('guru', 'Guru Dua'))->get(route('perangkat.index'))->assertForbidden();
        $this->get(route('susun.edit', $sah))->assertForbidden();
    }

    public function test_jumlah_query_tidak_ikut_jumlah_perangkat(): void
    {
        $hitung = function (): array {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->get(route('perangkat.index'))->assertOk();

            return array_map(fn ($q) => $q['query'].json_encode($q['bindings']), DB::getQueryLog());
        };
        $isi = function (string $nama): void {
            $u = $this->orang('guru', $nama);
            foreach ([7, 8, 9] as $t) {
                $this->mengajar($u, "Mapel $nama", $t);
            }
            $this->kisi($this->perangkat($u, "Mapel $nama", 'disahkan'), 'Asesmen Sumatif', 'disahkan');
        };
        $this->actingAs($this->orang('admin', 'Admin Satu'));
        $isi('Guru 0');
        $hitung();
        $satu = $hitung();
        foreach (range(1, 12) as $i) {
            $isi("Guru $i");
        }
        $banyak = $hitung();
        $this->assertCount(count($satu), $banyak);
        $this->assertSame($banyak, array_values(array_unique($banyak)), 'Ada query yang dijalankan dua kali.');
    }
}
