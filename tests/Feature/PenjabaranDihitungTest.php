<?php

namespace Tests\Feature;

use App\Models\Guru;
use App\Models\Kelas;
use App\Models\Ngajar;
use App\Models\NilaiPenjabaran;
use App\Models\Pelajaran;
use App\Models\PenjabaranKomponen;
use App\Models\RaporKonfirmasi;
use App\Models\Semester;
use App\Models\Siswa;
use App\Models\User;
use App\Models\Walikelas;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Permintaan FL 08-12-2026: di Pengaturan → Nilai Penjabaran admin memilih komponen yg ikut
 * Jumlah & Rata-rata (satu pilihan utk keduanya). Pilihan itu HANYA berlaku di halaman input
 * nilai guru (rata-rata dari komponen terpilih yg terisi). Rapor tetap menjumlah & merata-rata
 * SEMUA komponen. Data dummy.
 */
class PenjabaranDihitungTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $guruUser;

    private Semester $semester;

    private Kelas $kelas;

    private Ngajar $ngajar;

    private Siswa $siswaA;

    private Siswa $siswaB;

    /** @var array<string, PenjabaranKomponen> */
    private array $k = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::create(['username' => 'admin_penj', 'password' => Hash::make('rahasia123'), 'access' => 'admin']);
        $this->semester = Semester::create(['tahun' => '2026/2027', 'semester' => 1, 'aktif' => true]);
        $this->kelas = Kelas::create(['tingkat' => 8, 'kelas' => 'PJ']);

        $wali = User::create(['username' => 'wali_penj', 'password' => Hash::make('rahasia123'), 'access' => 'guru']);
        $guruWali = Guru::create(['id_login' => $wali->uuid, 'nama' => 'Wali Penjabaran', 'nik' => '9860000001', 'jk' => 'P', 'face_descriptor' => [0.1, 0.2]]);
        Walikelas::create(['id_kelas' => $this->kelas->uuid, 'id_guru' => $guruWali->uuid]);

        $this->guruUser = User::create(['username' => 'guru_penj', 'password' => Hash::make('rahasia123'), 'access' => 'guru']);
        $guru = Guru::create(['id_login' => $this->guruUser->uuid, 'nama' => 'Guru Penjabaran', 'nik' => '9860000002', 'jk' => 'L', 'face_descriptor' => [0.1, 0.2]]);

        $pel = Pelajaran::create(['nama' => 'Bahasa Inggris Uji', 'kode' => 'BIU', 'urutan' => 1, 'kkm' => 75]);
        $this->ngajar = Ngajar::create(['id_guru' => $guru->uuid, 'id_pelajaran' => $pel->uuid, 'id_kelas' => $this->kelas->uuid, 'kkm' => 75]);

        $this->siswaA = Siswa::create(['id_kelas' => $this->kelas->uuid, 'nis' => '98601', 'nama' => 'Ani Penjabaran', 'jk' => 'P']);
        $this->siswaB = Siswa::create(['id_kelas' => $this->kelas->uuid, 'nis' => '98602', 'nama' => 'Budi Penjabaran', 'jk' => 'L']);

        // Listening & Speaking ikut dihitung di halaman guru; Reading & Writing tidak.
        foreach (['Listening' => true, 'Speaking' => true, 'Reading' => false, 'Writing' => false] as $i => $hitung) {
            $this->k[$i] = PenjabaranKomponen::create([
                'id_pelajaran' => $pel->uuid, 'nama' => $i, 'urutan' => count($this->k) + 1, 'dihitung' => $hitung,
            ]);
        }
    }

    private function nilai(Siswa $s, string $komponen, int $nilai): void
    {
        NilaiPenjabaran::create([
            'id_ngajar' => $this->ngajar->uuid, 'id_siswa' => $s->uuid, 'id_komponen' => $this->k[$komponen]->uuid,
            'id_semester' => $this->semester->id, 'nilai' => $nilai,
        ]);
    }

    private function halamanGuru(): string
    {
        return $this->actingAs($this->guruUser)->get(route('nilai.penjabaran', $this->ngajar->uuid))->assertOk()->getContent();
    }

    private function jml(Siswa $s): string
    {
        return '<span class="penj-jml" data-siswa="'.$s->uuid.'">';
    }

    private function rata(Siswa $s): string
    {
        return '<span class="penj-rata" data-siswa="'.$s->uuid.'" data-kkm="75">';
    }

    // ── Pengaturan ────────────────────────────────────────────────────────────────

    public function test_pengaturan_menyimpan_pilihan_dihitung_per_komponen(): void
    {
        $k = $this->k;
        $this->actingAs($this->admin)->post(route('setting.penjabaran.save'), [
            'k_uuid' => [$k['Listening']->uuid, $k['Speaking']->uuid, $k['Reading']->uuid, $k['Writing']->uuid, ''],
            'k_pelajaran' => array_fill(0, 5, $this->ngajar->id_pelajaran),
            'k_nama' => ['Listening', 'Speaking', 'Reading', 'Writing', 'Grammar'],
            'k_dihitung' => ['0', '1', '1', '0', '0'],
        ])->assertRedirect();

        $this->assertFalse($k['Listening']->fresh()->dihitung);
        $this->assertTrue($k['Speaking']->fresh()->dihitung);
        $this->assertTrue($k['Reading']->fresh()->dihitung);
        $this->assertFalse($k['Writing']->fresh()->dihitung);
        $this->assertFalse(PenjabaranKomponen::where('nama', 'Grammar')->firstOrFail()->dihitung, 'Komponen baru ikut pilihan admin.');
    }

    public function test_form_tanpa_pilihan_dihitung_dan_komponen_baru_bawaan_ikut_dihitung(): void
    {
        $baru = PenjabaranKomponen::create(['id_pelajaran' => $this->ngajar->id_pelajaran, 'nama' => 'Vocabulary', 'urutan' => 9]);
        $this->assertTrue($baru->dihitung);
        $this->assertTrue($baru->fresh()->dihitung, 'Default kolom DB = dihitung.');

        // Form lama (tanpa k_dihitung) → semua dianggap dihitung, sama dgn perilaku sebelumnya.
        $this->actingAs($this->admin)->post(route('setting.penjabaran.save'), [
            'k_uuid' => [$this->k['Reading']->uuid],
            'k_pelajaran' => [$this->ngajar->id_pelajaran],
            'k_nama' => ['Reading'],
        ])->assertRedirect();
        $this->assertTrue($this->k['Reading']->fresh()->dihitung);
    }

    public function test_halaman_pengaturan_menampilkan_pilihan_sigma(): void
    {
        $html = $this->actingAs($this->admin)->get(route('setting.penjabaran'))->assertOk()->getContent();
        $this->assertStringContainsString('name="k_dihitung[]"', $html);
        // Data komponen dikirim ke Alpine lewat @js (tanda kutip jadi \u0022).
        $this->assertStringContainsString('Listening\u0022,\u0022dihitung\u0022:true', $html);
        $this->assertStringContainsString('Reading\u0022,\u0022dihitung\u0022:false', $html);
    }

    // ── Halaman input nilai guru ──────────────────────────────────────────────────

    public function test_halaman_guru_jumlah_dan_rata_rata_hanya_dari_komponen_dipilih(): void
    {
        $this->nilai($this->siswaA, 'Listening', 80);
        $this->nilai($this->siswaA, 'Speaking', 90);
        $this->nilai($this->siswaA, 'Reading', 40);   // tidak dihitung di halaman guru
        $this->nilai($this->siswaA, 'Writing', 50);   // tidak dihitung di halaman guru

        $html = $this->halamanGuru();

        $this->assertStringContainsString($this->jml($this->siswaA).'170</span>', $html);
        $this->assertStringContainsString($this->rata($this->siswaA).'85</span>', $html);
        $this->assertStringContainsString('(Listening, Speaking)', $html, 'Guru diberi tahu komponen mana yg dihitung.');
        // 2 siswa × 4 komponen: semua sel tetap tampil & bisa diisi; 2 siswa × 2 komponen ikut dihitung.
        $this->assertSame(4 * 2, preg_match_all('/<div class="nilai-cell"[^>]*data-hitung="[01]"/', $html));
        $this->assertSame(2 * 2, preg_match_all('/<div class="nilai-cell"[^>]*data-hitung="1"/', $html));
    }

    public function test_rata_rata_hanya_dari_komponen_dipilih_yang_terisi_dan_dibulatkan_2_desimal(): void
    {
        $this->nilai($this->siswaA, 'Listening', 70);   // Speaking kosong → rata-rata = 70, bukan 35
        $this->nilai($this->siswaB, 'Listening', 80);
        $this->nilai($this->siswaB, 'Speaking', 81);

        $html = $this->halamanGuru();

        $this->assertStringContainsString($this->jml($this->siswaA).'70</span>', $html);
        $this->assertStringContainsString($this->rata($this->siswaA).'70</span>', $html);
        $this->assertStringContainsString($this->jml($this->siswaB).'161</span>', $html);
        $this->assertStringContainsString($this->rata($this->siswaB).'80.5</span>', $html);
    }

    public function test_siswa_tanpa_nilai_komponen_dipilih_tampil_strip(): void
    {
        $this->nilai($this->siswaB, 'Reading', 95); // hanya komponen yg tidak dihitung

        $html = $this->halamanGuru();
        $this->assertStringContainsString($this->jml($this->siswaB).'–</span>', $html);
        $this->assertStringContainsString($this->rata($this->siswaB).'–</span>', $html);
    }

    public function test_tanpa_komponen_dipilih_kolom_jumlah_tidak_tampil(): void
    {
        PenjabaranKomponen::query()->update(['dihitung' => false]);
        $this->nilai($this->siswaA, 'Listening', 80);

        $html = $this->halamanGuru();
        $this->assertStringNotContainsString('penj-jml', $html);
        $this->assertStringNotContainsString('penj-rata', $html);
        $this->assertStringContainsString('Admin belum memilih komponen', $html);
    }

    public function test_rata_rata_di_bawah_kktp_ditandai_merah(): void
    {
        $this->nilai($this->siswaA, 'Listening', 60);
        $this->nilai($this->siswaA, 'Speaking', 70);

        $this->assertMatchesRegularExpression(
            '/<td class="[^"]*avg-below[^"]*">\s*'.preg_quote($this->rata($this->siswaA), '/').'65<\/span>/',
            $this->halamanGuru()
        );
    }

    // ── Rapor: tetap SEMUA komponen ───────────────────────────────────────────────

    public function test_rapor_tetap_menjumlah_dan_merata_rata_semua_komponen(): void
    {
        $this->nilai($this->siswaA, 'Listening', 80);
        $this->nilai($this->siswaA, 'Speaking', 90);
        $this->nilai($this->siswaA, 'Reading', 40);
        $this->nilai($this->siswaA, 'Writing', 50);
        RaporKonfirmasi::create(['id_ngajar' => $this->ngajar->uuid, 'id_semester' => $this->semester->id]);

        $html = $this->actingAs($this->admin)
            ->get(route('cetak.rapor', ['kelas' => $this->kelas->uuid, 'siswa' => $this->siswaA->uuid]))
            ->assertOk()->getContent();

        // 80+90+40+50 = 260, rata-rata 65 — bukan 170 / 85 seperti di halaman guru.
        $this->assertStringContainsString('<td colspan="2"><b>Jumlah</b></td><td style="text-align:center"><b>260</b></td>', $html);
        $this->assertStringContainsString('<td colspan="2"><b>Rata-rata</b></td><td style="text-align:center"><b>65</b></td>', $html);
        $this->assertStringContainsString('Writing', $html, 'Komponen yg tidak dihitung di halaman guru tetap tercetak di rapor.');
    }
}
