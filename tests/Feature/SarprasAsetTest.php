<?php

namespace Tests\Feature;

use App\Models\User;
use App\Sarpras\Models\Aset;
use App\Sarpras\Models\Denah;
use App\Sarpras\Models\DenahRuangan;
use App\Sarpras\Models\KategoriAset;
use App\Sarpras\Models\SarprasModel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class SarprasAsetTest extends TestCase
{
    use RefreshDatabase;

    private function userSarpras(): User
    {
        return User::create([
            'username' => 'petugas_sarpras',
            'password' => Hash::make('password'),
            'access' => 'sarpras',
        ]);
    }

    public function test_penambahan_aset_berhasil_tanpa_error_ludensa(): void
    {
        $user = $this->userSarpras();

        $kategori = KategoriAset::create([
            'kode' => 'ELK',
            'nama' => 'Elektronik',
        ]);

        $denah = Denah::create([
            'nama' => 'Gedung A',
            'gambar_path' => 'gedung_a.png',
        ]);

        $ruangan = DenahRuangan::create([
            'denah_id' => $denah->id,
            'kode' => 'LAB-KOMP',
            'nama' => 'Laboratorium Komputer',
            'pos_x' => 10,
            'pos_y' => 10,
        ]);

        $response = $this->actingAs($user)->post('/sarpras/aset', [
            'kode' => 'AST-2026-001',
            'nama' => 'Laptop Lenovo ThinkPad',
            'kategori_id' => $kategori->id,
            'ruangan_id' => $ruangan->id,
            'merk' => 'Lenovo',
            'kondisi' => 'baik',
            'status' => 'aktif',
            'tgl_perolehan' => '2026-01-10',
            'nilai_perolehan' => 12500000,
            'masa_manfaat_tahun' => 5,
            'sumber_dana' => 'BOS Reguler',
            'spek_key' => ['RAM', 'Processor'],
            'spek_val' => ['16GB', 'Intel Core i7'],
        ]);

        $response->assertSessionHasNoErrors();

        $aset = Aset::where('kode', 'AST-2026-001')->first();
        $this->assertNotNull($aset);
        $response->assertRedirect(route('sarpras.aset.show', $aset));

        $this->assertEquals(SarprasModel::SCHOOL_ID, $aset->school_id);
        $this->assertEquals('Laptop Lenovo ThinkPad', $aset->nama);
        $this->assertEquals(12500000, $aset->nilai_perolehan);
        $this->assertEquals(['RAM' => '16GB', 'Processor' => 'Intel Core i7'], $aset->spesifikasi);
    }

    public function test_validasi_kode_aset_unik_per_sekolah(): void
    {
        $user = $this->userSarpras();

        Aset::create([
            'kode' => 'AST-EXISTING',
            'nama' => 'Proyektor BenQ',
            'kondisi' => 'baik',
            'status' => 'aktif',
            'nilai_perolehan' => 7500000,
        ]);

        $response = $this->actingAs($user)->post('/sarpras/aset', [
            'kode' => 'AST-EXISTING',
            'nama' => 'Proyektor Lain',
            'kondisi' => 'baik',
            'status' => 'aktif',
            'nilai_perolehan' => 5000000,
        ]);

        $response->assertSessionHasErrors(['kode']);
    }

    public function test_ekspor_excel_mengikuti_filter_inventaris_dan_ringkasan_tetap_mencakup_semua_aset(): void
    {
        $this->actingAs($this->userSarpras());
        $kategori = KategoriAset::create(['kode' => 'KAT-UJI', 'nama' => 'Kategori uji']);
        foreach ([
            ['PRO-01', 'Proyektor A', 'rusak_ringan', $kategori->id],
            ['PRO-02', 'Proyektor B', 'rusak_berat', $kategori->id],
            ['PRO-03', 'Proyektor C', 'baik', $kategori->id],
            ['PRO-04', 'Proyektor D', 'rusak_berat', null],
            ['MEJA-01', 'Meja uji', 'rusak_ringan', $kategori->id],
        ] as [$kode, $nama, $kondisi, $kategoriId]) {
            Aset::create(['kode' => $kode, 'nama' => $nama, 'kondisi' => $kondisi, 'kategori_id' => $kategoriId, 'nilai_perolehan' => 100]);
        }

        $filters = ['q' => 'Proyektor', 'kategori_id' => $kategori->id, 'kondisi' => 'rusak'];
        $url = route('sarpras.laporan.aset.excel', $filters);
        $queries = [];
        DB::listen(function ($query) use (&$queries) {
            $queries[] = strtolower($query->sql);
        });
        $this->get(route('sarpras.aset.index', $filters))->assertOk()
            ->assertViewHas('aset', fn ($aset) => $aset->pluck('kode')->sort()->values()->all() === ['PRO-01', 'PRO-02'])
            ->assertViewHas('totalAset', 5)
            ->assertViewHas('totalNilai', 500)
            ->assertSee('href="'.e($url).'"', false);
        $hitunganGlobal = array_filter($queries, fn ($sql) => str_contains($sql, 'count(*) as aggregate') && str_contains($sql, 'sarpras_aset'));
        $this->assertLessThanOrEqual(1, count($hitunganGlobal)); // Ticker dapat menghitung saat cache dingin.

        foreach ([$url => ['PRO-01', 'PRO-02'], route('sarpras.laporan.aset.excel') => ['MEJA-01', 'PRO-01', 'PRO-02', 'PRO-03', 'PRO-04']] as $exportUrl => $expected) {
            $response = $this->get($exportUrl)->assertOk();
            $buku = IOFactory::load($response->baseResponse->getFile()->getPathname());
            $baris = $buku->getActiveSheet()->toArray();
            $this->assertSame($expected, array_column(array_slice($baris, 1), 0));
            $buku->disconnectWorksheets();
        }
    }
}
