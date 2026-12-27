<?php

namespace Tests\Feature;

use App\Models\Guru;
use App\Models\KalenderPendidikan;
use App\Models\Semester;
use App\Models\User;
use App\Support\MingguEfektif;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class KalenderPendidikanTest extends TestCase
{
    use RefreshDatabase;

    private const TAHUN = '2026/2027';

    private function user(string $access, bool $guru = false): User
    {
        $u = User::create(['username' => 'kp_'.$access.Str::random(4), 'password' => Hash::make('password'), 'access' => $access]);
        if ($guru) {
            Guru::create(['id_login' => $u->uuid, 'nama' => 'Guru Contoh', 'nik' => Str::random(8), 'jk' => 'L', 'face_descriptor' => [0.1]]);
        }

        return $u;
    }

    private function kegiatan(string $mulai, ?string $selesai = null, array $lain = []): KalenderPendidikan
    {
        return KalenderPendidikan::create($lain + ['tahun' => self::TAHUN, 'mulai' => $mulai, 'selesai' => $selesai ?? $mulai, 'nama' => 'Kegiatan', 'jenis' => 'libur', 'efektif' => false]);
    }

    /** Hari tidak efektif dari kalender pendidikan 2026/2027 milik sekolah. */
    private function kalenderSekolah(): void
    {
        foreach ([
            ['2026-06-29', '2026-07-10'], ['2026-07-13', '2026-07-15'], ['2026-08-17'], ['2026-08-25'],
            ['2026-12-01', '2026-12-08'], ['2026-12-09', '2026-12-18'], ['2026-12-21', '2027-01-01'], ['2027-01-05'],
            ['2027-02-08', '2027-02-17'], ['2027-03-09'], ['2027-03-10', '2027-03-19'], ['2027-03-26'],
            ['2027-05-06'], ['2027-05-17'], ['2027-06-01'], ['2027-06-02', '2027-06-09'], ['2027-06-14', '2027-06-18'], ['2027-06-21', '2027-06-30'],
        ] as $r) {
            $this->kegiatan($r[0], $r[1] ?? null);
        }
        $this->kegiatan('2027-04-01', '2027-06-30', ['nama' => 'ASAJ dan kelulusan', 'tingkat' => [9]]);
    }

    public function test_hitungan_sama_dengan_excel_sekolah(): void
    {
        $this->kalenderSekolah();
        $b = MingguEfektif::perBulan(MingguEfektif::daftar(self::TAHUN, 7));

        $this->assertSame([7, 8, 9, 10, 11, 12, 1, 2, 3, 4, 5, 6], array_column($b, 'bulan'));
        $this->assertSame([5, 4, 5, 4, 4, 5, 4, 4, 5, 4, 4, 5], array_column($b, 'kalender'));
        $this->assertSame([2, 4, 5, 4, 4, 0, 4, 2, 3, 4, 4, 0], array_column($b, 'efektif'));
    }

    public function test_kegiatan_khusus_tingkat_hanya_mengurangi_tingkat_itu(): void
    {
        $this->kalenderSekolah();
        $genap = fn (int $t) => count(array_filter(MingguEfektif::daftar(self::TAHUN, $t), fn ($m) => $m['semester'] === 2 && $m['efektif']));

        $this->assertSame(17, $genap(8));
        $this->assertSame(9, $genap(9));
    }

    public function test_batas_tiga_hari_dan_kegiatan_efektif_tidak_mengurangi(): void
    {
        $minggu = fn () => collect(MingguEfektif::daftar(self::TAHUN, 7))->first(fn ($m) => $m['senin']->toDateString() === '2026-10-05');

        $this->kegiatan('2026-10-05', '2026-10-06', ['nama' => 'Libur dua hari']);
        $this->assertTrue($minggu()['efektif']);
        $this->kegiatan('2026-10-06', '2026-10-06', ['nama' => 'Tumpang tindih']);
        $this->assertSame(3, $minggu()['hari'], 'Hari yang sama tidak boleh dihitung dua kali');
        $this->kegiatan('2026-10-07', '2026-10-09', ['efektif' => true]);
        $this->assertTrue($minggu()['efektif']);
        $this->kegiatan('2026-10-07', '2026-10-07', ['nama' => 'Libur ketiga']);
        $this->assertFalse($minggu()['efektif']);
        $this->assertSame('Libur dua hari', $minggu()['keterangan']);
    }

    public function test_tahun_lain_juga_lengkap_dua_belas_bulan(): void
    {
        foreach (['2024/2025', '2025/2026', '2027/2028', '2030/2031'] as $t) {
            $d = MingguEfektif::daftar($t, 7);
            $this->assertCount(12, MingguEfektif::perBulan($d), $t);
            $this->assertContains(count($d), [52, 53], $t);
        }
    }

    public function test_kurikulum_bisa_tambah_ubah_hapus_tanpa_setelan_izin(): void
    {
        $k = $this->user('kurikulum');
        $isi = ['tahun' => self::TAHUN, 'nama' => 'Libur Imlek', 'mulai' => '2027-02-08', 'selesai' => '2027-02-17', 'jenis' => 'libur', 'efektif' => 0];

        $this->actingAs($k)->post(route('kalpen.store'), $isi)->assertSessionHasNoErrors()->assertRedirect();
        $row = KalenderPendidikan::sole();
        $this->assertNull($row->tingkat);

        $this->put(route('kalpen.update', $row), ['nama' => 'ASAJ', 'selesai' => '', 'tingkat' => ['9']] + $isi)->assertSessionHasNoErrors();
        $row->refresh();
        $this->assertSame(['ASAJ', '2027-02-08', [9]], [$row->nama, $row->selesai->toDateString(), $row->tingkat]);

        $this->get(route('kalpen.index', ['tahun' => self::TAHUN]))->assertOk()->assertSee('ASAJ')->assertSee('hanya kelas IX')->assertSee('Tambah kegiatan');
        $this->delete(route('kalpen.destroy', $row))->assertRedirect();
        $this->assertSame(0, KalenderPendidikan::count());
    }

    public function test_guru_hanya_melihat_dan_siswa_ditolak(): void
    {
        $row = $this->kegiatan('2026-08-17');
        $isi = ['tahun' => self::TAHUN, 'nama' => 'X', 'mulai' => '2026-08-17', 'jenis' => 'libur', 'efektif' => 0];

        $this->actingAs($this->user('guru', true))->get(route('kalpen.index', ['tahun' => self::TAHUN]))->assertOk()->assertDontSee('Tambah kegiatan');
        $this->post(route('kalpen.store'), $isi)->assertForbidden();
        $this->put(route('kalpen.update', $row), $isi)->assertForbidden();
        $this->delete(route('kalpen.destroy', $row))->assertForbidden();

        foreach (['siswa', 'orangtua'] as $a) {
            $this->actingAs($this->user($a))->get(route('kalpen.index'))->assertForbidden();
            $this->post(route('kalpen.store'), $isi)->assertForbidden();
        }
        $this->assertSame(1, KalenderPendidikan::count());
    }

    public function test_izin_bawaan_kurikulum_terlihat_di_tabel_hak_akses(): void
    {
        $this->actingAs($this->user('superadmin'))->get(route('setting.roles'))->assertOk()
            ->assertSee('Mengesahkan Perangkat Ajar')->assertSee('Selalu aktif')
            ->assertDontSee('perms[kurikulum][sahkan_perangkat]', false)->assertSee('perms[kepala][sahkan_perangkat]', false);
    }

    public function test_menu_perangkat_ajar_satu_grup_sesuai_peran(): void
    {
        $menu = function (User $u): array {
            $html = $this->actingAs($u)->get(route('dashboard'))->assertOk()->getContent();
            preg_match_all('/data-nav-route="([^"]+)"/', $html, $m);

            return array_values(array_intersect(array_unique($m[1]), ['kalpen.index', 'perangkat.index', 'perangkat.self', 'rpm.index']));
        };

        $this->assertSame(['kalpen.index', 'perangkat.self', 'rpm.index'], $menu($this->user('guru', true)));
        $this->assertSame(['kalpen.index', 'perangkat.index', 'rpm.index'], $menu($this->user('admin')));
        $this->assertSame([], $menu($this->user('siswa')));
    }

    public function test_isian_salah_ditolak_dan_isian_lama_kembali(): void
    {
        $this->actingAs($this->user('kurikulum'));
        $isi = ['tahun' => self::TAHUN, 'nama' => 'Libur Panjang', 'mulai' => '2027-02-08', 'jenis' => 'libur', 'efektif' => 0];

        $this->post(route('kalpen.store'), ['selesai' => '2027-02-01'] + $isi)->assertSessionHasErrors('selesai');
        $this->post(route('kalpen.store'), ['mulai' => '2028-02-01'] + $isi)->assertSessionHasErrors('mulai');
        $this->post(route('kalpen.store'), ['jenis' => 'lain'] + $isi)->assertSessionHasErrors('jenis');
        $this->post(route('kalpen.store'), ['tingkat' => ['99']] + $isi)->assertSessionHasErrors('tingkat.0');
        $this->post(route('kalpen.store'), ['tahun' => '2026/2030'] + $isi)->assertStatus(422);
        $this->from(route('kalpen.index'))->followingRedirects()->post(route('kalpen.store'), ['selesai' => '2027-02-01'] + $isi)->assertSee('Libur Panjang');
        $this->assertSame(0, KalenderPendidikan::count());
    }

    public function test_tahun_bawaan_mengikuti_semester_aktif(): void
    {
        Semester::query()->update(['aktif' => false]);
        Semester::clearCache();
        Semester::create(['semester' => 2, 'tahun' => '2025/2026', 'aktif' => true]);
        $this->assertSame('2025/2026', MingguEfektif::tahunAktif());
    }

    public function test_satu_perangkat_per_guru_mapel_tingkat_tahun(): void
    {
        $r = fn () => ['uuid' => (string) Str::uuid(), 'id_guru' => 'g', 'id_pelajaran' => 'p', 'tingkat' => 7, 'tahun' => self::TAHUN];
        DB::table('perangkat_ajar')->insert($r());
        $this->expectException(QueryException::class);
        DB::table('perangkat_ajar')->insert($r());
    }
}
