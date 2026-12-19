<?php

namespace Tests\Feature;

use App\Models\User;
use App\Sarpras\Models\Aset;
use App\Sarpras\Models\Denah;
use App\Sarpras\Models\DenahRuangan;
use App\Sarpras\Models\JadwalPemeliharaan;
use App\Sarpras\Models\KategoriAset;
use App\Sarpras\Models\LaporanKerusakan;
use App\Sarpras\Models\Peminjaman;
use App\Sarpras\Models\Perbaikan;
use App\Sarpras\Models\Pengadaan;
use App\Sarpras\Models\StokOpname;
use App\Sarpras\Models\StokOpnameItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class SarprasDashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_sarpras_menampilkan_ringkasan_operasional(): void
    {
        Carbon::setTestNow('2026-07-09 08:00:00');

        $admin = User::create([
            'username' => 'sap_dashboard',
            'password' => Hash::make('password'),
            'access' => 'superadmin',
        ]);

        $kategori = KategoriAset::create(['kode' => 'ELK', 'nama' => 'Elektronik']);
        $denah = Denah::create(['nama' => 'Gedung A - Lantai 1']);
        $ruangan = DenahRuangan::create([
            'denah_id' => $denah->id,
            'kode' => 'LAB-1',
            'nama' => 'Lab Komputer',
            'status' => 'tersedia',
            'kapasitas' => 32,
        ]);

        $aset = Aset::create([
            'kode' => 'AST-DASH-001',
            'nama' => 'Proyektor Lab',
            'kategori_id' => $kategori->id,
            'ruangan_id' => $ruangan->id,
            'kondisi' => 'rusak_ringan',
            'status' => 'perbaikan',
            'tgl_perolehan' => '2024-07-01',
            'nilai_perolehan' => 3000000,
            'masa_manfaat_tahun' => 5,
        ]);

        LaporanKerusakan::create([
            'kode' => 'KR-DASH-001',
            'aset_id' => $aset->id,
            'ruangan_id' => $ruangan->id,
            'pelapor_id' => $admin->uuid,
            'deskripsi' => 'Proyektor tidak menyala',
            'urgensi' => 'darurat',
            'status' => 'dilaporkan',
        ]);

        Peminjaman::create([
            'kode' => 'PJM-DASH-001',
            'peminjam_id' => $admin->uuid,
            'keperluan' => 'Kegiatan kelas',
            'tgl_pinjam' => '2026-07-09',
            'tgl_kembali_rencana' => '2026-07-10',
            'status' => 'diajukan',
        ]);

        Peminjaman::create([
            'kode' => 'PJM-RUANG-001',
            'peminjam_id' => $admin->uuid,
            'ruangan_id' => $ruangan->id,
            'keperluan' => 'Rapat sarpras',
            'mulai' => Carbon::parse('2026-07-09 10:00'),
            'selesai' => Carbon::parse('2026-07-09 11:00'),
            'tgl_pinjam' => '2026-07-09',
            'tgl_kembali_rencana' => '2026-07-09',
            'status' => 'diajukan',
        ]);

        Pengadaan::create([
            'kode' => 'PGD-DASH-001',
            'judul' => 'Pengadaan LCD',
            'diajukan_oleh' => $admin->uuid,
            'status' => 'diajukan',
            'total_estimasi' => 4500000,
        ]);

        Perbaikan::create([
            'kode' => 'PRB-DASH-001',
            'aset_id' => $aset->id,
            'deskripsi' => 'Servis proyektor',
            'status' => 'dikerjakan',
            'biaya' => 250000,
            'tgl_mulai' => '2026-07-09',
        ]);

        JadwalPemeliharaan::create([
            'aset_id' => $aset->id,
            'nama' => 'Cek proyektor bulanan',
            'interval_hari' => 30,
            'tgl_berikutnya' => '2026-07-09',
            'aktif' => true,
        ]);

        LaporanKerusakan::create([
            'kode' => 'KR-DASH-002',
            'aset_id' => $aset->id,
            'pelapor_id' => $admin->uuid,
            'deskripsi' => 'Kabel longgar',
            'urgensi' => 'rendah',
            'status' => 'diterima',
        ]);

        $queries = [];
        \Illuminate\Support\Facades\DB::listen(function ($q) use (&$queries) {
            $queries[] = $q->sql.' | '.json_encode($q->bindings);
        });

        $response = $this->actingAs($admin)
            ->get('/sarpras')
            ->assertOk()
            ->assertSee('Dashboard Sarana &amp; Prasarana', false)
            ->assertSee('Antrean Kerja Sarpras')
            ->assertSee('Persetujuan Menunggu')
            ->assertSee('Aset Perlu Tindakan')
            ->assertSee('Pemeliharaan 14 Hari')
            ->assertSee('Jadwal Ruangan Hari Ini')
            ->assertSee('Proyektor Lab')
            ->assertSee('Pengadaan LCD')
            ->assertSee('Rapat sarpras - sap_dashboard')
            ->assertSee('Lab Komputer')
            ->assertSee('Peminjaman Ruangan')
            ->assertViewHas('totalAset', 1)
            ->assertViewHas('asetBerisiko', 1)
            ->assertViewHas('kerusakanTerbuka', 2)
            ->assertViewHas('kerusakanDarurat', 1);
        $this->assertSame(1, $response->viewData('antreanKerja')[0]['count']);
        $this->assertSame('Lab Komputer', $response->viewData('asetPerluTindakan')->first()->ruangan?->nama);

        // Tidak ada query identik (SQL + binding) yang dijalankan dua kali dalam satu render.
        $duplikat = array_filter(array_count_values($queries), fn ($n) => $n > 1);
        $this->assertSame([], $duplikat);
    }

    public function test_laporan_aktivitas_menampilkan_halaman_log(): void
    {
        $admin = User::create([
            'username' => 'sap_laporan_redirect',
            'password' => Hash::make('password'),
            'access' => 'superadmin',
        ]);

        $this->actingAs($admin)
            ->get(route('sarpras.laporan.aktivitas'))
            ->assertOk()
            ->assertSee('Log Aktivitas');
    }

    public function test_dashboard_guru_hanya_menampilkan_laporan_yang_dapat_dibuka(): void
    {
        $guru = User::create(['username' => 'uji_dash_guru', 'password' => 'dummy-test-only', 'access' => 'guru']);
        $admin = User::create(['username' => 'uji_dash_admin', 'password' => 'dummy-test-only', 'access' => 'superadmin']);
        $denah = Denah::create(['nama' => 'Denah uji']);
        $ruangan = DenahRuangan::create(['denah_id' => $denah->id, 'kode' => 'RU-1', 'nama' => 'Ruang uji']);
        $milikGuru = LaporanKerusakan::create([
            'kode' => 'LK-UJI-GURU', 'ruangan_id' => $ruangan->id, 'pelapor_id' => $guru->uuid,
            'deskripsi' => 'Laporan milik guru uji', 'urgensi' => 'sedang', 'status' => 'dilaporkan',
        ]);
        $milikAdmin = LaporanKerusakan::create([
            'kode' => 'LK-UJI-ADMIN', 'ruangan_id' => $ruangan->id, 'pelapor_id' => $admin->uuid,
            'deskripsi' => 'Laporan privat admin uji', 'urgensi' => 'darurat', 'status' => 'dilaporkan',
        ]);
        $urlGuru = route('sarpras.kerusakan.show', $milikGuru);
        $urlAdmin = route('sarpras.kerusakan.show', $milikAdmin);

        $this->actingAs($guru)->get(route('sarpras.dashboard'))->assertOk()
            ->assertViewHas('kerusakanTerbuka', 1)->assertViewHas('kerusakanDarurat', 0)
            ->assertViewHas('kerusakanPerDenah', fn ($perDenah) => (int) $perDenah->get($denah->id) === 1)
            ->assertSee('href="'.$urlGuru.'"', false)->assertDontSee('href="'.$urlAdmin.'"', false)
            ->assertDontSee($milikAdmin->deskripsi);
        $this->get($urlGuru)->assertOk();
        $this->actingAs($admin)->get(route('sarpras.dashboard'))->assertOk()
            ->assertViewHas('kerusakanTerbuka', 2)->assertSee('href="'.$urlAdmin.'"', false);
    }

    public function test_stok_opname_store_membuat_item_untuk_semua_aset(): void
    {
        $sarpras = User::create([
            'username' => 'sap_stok_opname',
            'password' => Hash::make('password'),
            'access' => 'sarpras',
        ]);

        $kategori = KategoriAset::create(['kode' => 'ATK', 'nama' => 'ATK']);
        Aset::create([
            'kode' => 'AST-OP-1',
            'nama' => 'Kursi',
            'kategori_id' => $kategori->id,
            'kondisi' => 'baik',
            'status' => 'aktif',
            'nilai_perolehan' => 100000,
        ]);
        Aset::create([
            'kode' => 'AST-OP-2',
            'nama' => 'Meja',
            'kategori_id' => $kategori->id,
            'kondisi' => 'baik',
            'status' => 'aktif',
            'nilai_perolehan' => 200000,
        ]);

        $this->actingAs($sarpras)
            ->post('/sarpras/stok-opname', [
                'periode' => '2026-S1',
                'judul' => 'Opname Semester 1',
            ])
            ->assertRedirect();

        $opname = StokOpname::first();
        $this->assertNotNull($opname);
        $this->assertSame(2, StokOpnameItem::where('opname_id', $opname->id)->count());
    }
}