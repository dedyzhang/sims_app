<?php

namespace Tests\Feature;

use App\Models\Guru;
use App\Models\User;
use App\Sarpras\Exports\PeminjamanBarangExport;
use App\Sarpras\Exports\PeminjamanRuanganExport;
use App\Sarpras\Models\Aset;
use App\Sarpras\Models\Denah;
use App\Sarpras\Models\DenahRuangan;
use App\Sarpras\Models\KategoriAset;
use App\Sarpras\Models\Peminjaman;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Maatwebsite\Excel\Facades\Excel;
use Tests\TestCase;

class SarprasPeminjamanExportTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::create([
            'username' => 'admin_sarpras_export',
            'password' => Hash::make('secret'),
            'access' => 'superadmin',
        ]);
    }

    private function teacher(): User
    {
        $user = User::create([
            'username' => 'guru_peminjam',
            'password' => Hash::make('secret'),
            'access' => 'guru',
        ]);

        Guru::create([
            'id_login' => $user->uuid,
            'nama' => 'Budi Santoso, S.Pd.',
            'nik' => '1985010101',
            'jk' => 'L',
        ]);

        return $user;
    }

    private function room(): DenahRuangan
    {
        $denah = Denah::create(['nama' => 'Gedung Utama', 'gambar_path' => 'utama.png']);

        return DenahRuangan::create([
            'denah_id' => $denah->id,
            'kode' => 'MM',
            'nama' => 'Ruang Multimedia',
            'gedung' => 'A',
            'lantai' => 2,
            'pos_x' => 10,
            'pos_y' => 10,
            'status' => 'tersedia',
            'kapasitas' => 40,
        ]);
    }

    private function aset(DenahRuangan $room): Aset
    {
        $kategori = KategoriAset::create(['nama' => 'Elektronik']);

        return Aset::create([
            'kategori_id' => $kategori->id,
            'ruangan_id' => $room->id,
            'kode' => 'AST-PROY-01',
            'nama' => 'Proyektor Epson',
            'kondisi' => 'baik',
            'status' => 'aktif',
            'nilai_perolehan' => 5000000,
        ]);
    }

    public function test_user_can_export_peminjaman_ruangan_excel(): void
    {
        Excel::fake();

        $admin = $this->admin();
        $room = $this->room();
        $guru = $this->teacher();

        Peminjaman::create([
            'kode' => 'BKG-2026-001',
            'peminjam_id' => $guru->uuid,
            'ruangan_id' => $room->id,
            'keperluan' => 'Olimpiade Matematika',
            'mulai' => Carbon::parse('2026-09-23 11:00'),
            'selesai' => Carbon::parse('2026-09-23 13:00'),
            'tgl_pinjam' => '2026-09-23',
            'tgl_kembali_rencana' => '2026-09-23',
            'status' => 'dikembalikan',
            'disetujui_oleh' => $admin->uuid,
            'disetujui_pada' => now(),
        ]);

        $response = $this->actingAs($admin)->get(route('sarpras.peminjaman.export.ruangan'));
        $response->assertOk();

        $expectedName = 'arsip-peminjaman-ruangan-' . now()->format('Ymd') . '.xlsx';
        Excel::assertDownloaded($expectedName, function (PeminjamanRuanganExport $export) {
            $data = $export->collection();
            $this->assertCount(1, $data);
            $mapped = $export->map($data->first());
            $this->assertSame('BKG-2026-001', $mapped[1]);
            $this->assertStringContainsString('MM - Ruang Multimedia', $mapped[2]);
            $this->assertSame('Budi Santoso, S.Pd.', $mapped[3]);
            $this->assertSame('Olimpiade Matematika', $mapped[5]);
            $this->assertSame('Selesai', $mapped[9]);

            return true;
        });
    }

    public function test_user_can_export_peminjaman_barang_excel(): void
    {
        Excel::fake();

        $admin = $this->admin();
        $room = $this->room();
        $guru = $this->teacher();
        $aset = $this->aset($room);

        $peminjaman = Peminjaman::create([
            'kode' => 'PJM-2026-001',
            'peminjam_id' => $guru->uuid,
            'keperluan' => 'Presentasi Pembelajaran',
            'mulai' => Carbon::parse('2026-09-24 08:00'),
            'selesai' => Carbon::parse('2026-09-24 10:00'),
            'tgl_pinjam' => '2026-09-24',
            'tgl_kembali_rencana' => '2026-09-24',
            'status' => 'dipinjam',
            'disetujui_oleh' => $admin->uuid,
            'disetujui_pada' => now(),
        ]);

        $peminjaman->items()->create([
            'aset_id' => $aset->id,
            'qty' => 1,
            'kondisi_pinjam' => 'baik',
        ]);

        $response = $this->actingAs($admin)->get(route('sarpras.peminjaman.export.barang'));
        $response->assertOk();

        $expectedName = 'arsip-peminjaman-barang-' . now()->format('Ymd') . '.xlsx';
        Excel::assertDownloaded($expectedName, function (PeminjamanBarangExport $export) {
            $data = $export->collection();
            $this->assertCount(1, $data);
            $mapped = $export->map($data->first());
            $this->assertSame('PJM-2026-001', $mapped[1]);
            $this->assertSame('Budi Santoso, S.Pd.', $mapped[2]);
            $this->assertStringContainsString('Proyektor Epson', $mapped[4]);
            $this->assertSame(1, $mapped[5]);
            $this->assertSame('Presentasi Pembelajaran', $mapped[6]);
            $this->assertSame('Dipinjam', $mapped[10]);

            return true;
        });
    }

    public function test_laporan_export_peminjaman_ruangan_and_barang(): void
    {
        Excel::fake();

        $admin = $this->admin();

        $respRuangan = $this->actingAs($admin)->get(route('sarpras.laporan.peminjaman-ruangan.excel'));
        $respRuangan->assertOk();
        Excel::assertDownloaded('arsip-peminjaman-ruangan-' . now()->format('Ymd') . '.xlsx');

        $respBarang = $this->actingAs($admin)->get(route('sarpras.laporan.peminjaman-barang.excel'));
        $respBarang->assertOk();
        Excel::assertDownloaded('arsip-peminjaman-barang-' . now()->format('Ymd') . '.xlsx');
    }

    public function test_peminjaman_index_view_renders_export_buttons(): void
    {
        $admin = $this->admin();

        // Cek tab ruangan
        $responseRuangan = $this->actingAs($admin)->get(route('sarpras.peminjaman.index', ['tab' => 'ruangan']));
        $responseRuangan->assertOk();
        $responseRuangan->assertSee(route('sarpras.peminjaman.export.ruangan'));
        $responseRuangan->assertSee('Ekspor Excel');

        // Cek tab barang
        $responseBarang = $this->actingAs($admin)->get(route('sarpras.peminjaman.index', ['tab' => 'barang']));
        $responseBarang->assertOk();
        $responseBarang->assertSee(route('sarpras.peminjaman.export.barang'));
        $responseBarang->assertSee('Ekspor Excel');
    }

    public function test_riwayat_detail_dan_ekspor_ruangan_mengikuti_scope_peminjam(): void
    {
        Excel::fake();
        $admin = $this->admin();
        $guru = $this->teacher();
        $room = $this->room();
        $base = [
            'ruangan_id' => $room->id,
            'mulai' => '2026-09-23 07:00', 'selesai' => '2026-09-23 08:00',
            'tgl_pinjam' => '2026-09-23', 'tgl_kembali_rencana' => '2026-09-23',
            'status' => 'dipinjam',
        ];
        $own = Peminjaman::create($base + ['kode' => 'PJ-OWN', 'peminjam_id' => $guru->uuid, 'keperluan' => 'Kegiatan sendiri']);
        $other = Peminjaman::create($base + ['kode' => 'PJ-OTHER', 'peminjam_id' => $admin->uuid, 'keperluan' => 'Kegiatan privat lain']);
        $params = ['tab' => 'ruangan', 'tanggal_timeline' => '2026-09-23'];
        $history = route('sarpras.peminjaman.index', $params);
        $otherDetail = route('sarpras.peminjaman.show', $other);

        $this->actingAs($guru)->get($history)->assertOk()
            ->assertSee('Kegiatan sendiri')->assertSee('07:00 - 08:00')
            ->assertDontSee('Kegiatan privat lain')->assertDontSee($otherDetail);
        $this->get($otherDetail)->assertForbidden();
        $this->get(route('sarpras.peminjaman.show', $own))->assertOk();
        // User-supplied borrower arguments must not widen export scope.
        $this->get(route('sarpras.peminjaman.export.ruangan', ['peminjam_id' => $admin->uuid]))->assertOk();
        $filename = 'arsip-peminjaman-ruangan-'.now()->format('Ymd').'.xlsx';
        Excel::assertDownloaded($filename, fn (PeminjamanRuanganExport $e) => $e->collection()->pluck('kode')->all() === ['PJ-OWN']);

        $this->actingAs($admin)->get($history)->assertOk()->assertSee($otherDetail);
        $this->get($otherDetail)->assertOk();
        $this->get(route('sarpras.peminjaman.export.ruangan'))->assertOk();
        Excel::assertDownloaded($filename, fn (PeminjamanRuanganExport $e) => $e->collection()->pluck('kode')->sort()->values()->all() === ['PJ-OTHER', 'PJ-OWN']);
    }

    public function test_tab_barang_dan_ekspor_menyertakan_pinjaman_campuran_bukan_ruangan_saja(): void
    {
        Excel::fake();
        $admin = $this->admin();
        $room = $this->room();
        $aset = $this->aset($room);
        $base = [
            'peminjam_id' => $admin->uuid, 'ruangan_id' => $room->id,
            'mulai' => '2026-09-23 07:00', 'selesai' => '2026-09-23 08:00',
            'tgl_pinjam' => '2026-09-23', 'tgl_kembali_rencana' => '2026-09-23', 'status' => 'dipinjam',
        ];
        Peminjaman::create($base + ['kode' => 'PJ-ROOM', 'keperluan' => 'Ruangan saja']);
        $mixed = Peminjaman::create($base + ['kode' => 'PJ-MIXED', 'keperluan' => 'Ruangan dan proyektor']);
        $mixed->items()->create(['aset_id' => $aset->id, 'qty' => 1]);
        $this->actingAs($admin)->get(route('sarpras.peminjaman.index', ['tab' => 'barang']))->assertOk()
            ->assertSee('Ruangan dan proyektor')->assertDontSee('Ruangan saja');
        $this->get(route('sarpras.peminjaman.export.barang'))->assertOk();
        Excel::assertDownloaded('arsip-peminjaman-barang-'.now()->format('Ymd').'.xlsx',
            fn (PeminjamanBarangExport $e) => $e->collection()->pluck('kode')->all() === ['PJ-MIXED']);
    }

    public function test_antrean_dashboard_mengikuti_tab_dan_pemilik(): void
    {
        $admin = $this->admin();
        $guru = $this->teacher();
        $room = $this->room();
        foreach (['barang', 'campuran', 'ruang', 'lain'] as $jenis) {
            $pinjam = Peminjaman::create([
                'kode' => $jenis, 'keperluan' => $jenis, 'status' => 'diajukan',
                'peminjam_id' => $jenis === 'lain' ? $admin->uuid : $guru->uuid,
                'ruangan_id' => $jenis === 'barang' ? null : $room->id,
                'tgl_pinjam' => '2026-09-24', 'tgl_kembali_rencana' => '2026-09-24',
            ]);
            if ($jenis === 'campuran') {
                $pinjam->items()->create(['aset_id' => $this->aset($room)->id, 'qty' => 1]);
            }
        }
        $barang = route('sarpras.peminjaman.index', ['status' => 'diajukan']);
        $ruang = route('sarpras.peminjaman.index', ['tab' => 'ruangan', 'status' => 'diajukan']);
        foreach ([[$admin, 3], [$guru, 2]] as [$user, $jumlah]) {
            $res = $this->actingAs($user)->get(route('sarpras.dashboard'))->assertOk();
            $counts = collect($res->viewData('antreanKerja'))->pluck('count', 'url');
            $this->assertSame(2, $counts->get($barang));
            $this->assertSame($jumlah, $counts->get($ruang));
            $res->assertSee($ruang);
        }
    }

    public function test_riwayat_berhalaman_mempertahankan_filter_dan_antrean(): void
    {
        $admin = $this->admin();
        $room = $this->room();
        $aset = $this->aset($room);
        $this->actingAs($admin);
        foreach (range(1, 26) as $i) {
            $p = Peminjaman::create([
                'kode' => 'P-'.$i, 'peminjam_id' => $admin->uuid, 'ruangan_id' => $room->id,
                'keperluan' => 'Tes '.$i, 'status' => 'diajukan',
                'mulai' => '2026-09-24 07:00', 'selesai' => '2026-09-24 08:00',
                'tgl_pinjam' => '2026-09-24', 'tgl_kembali_rencana' => '2026-09-24',
            ]);
            $p->items()->create(['aset_id' => $aset->id, 'qty' => 1]);
            \App\Sarpras\Models\LaporanKerusakan::create([
                'kode' => 'K-'.$i, 'pelapor_id' => $admin->uuid, 'ruangan_id' => $room->id,
                'deskripsi' => 'Kerusakan '.$i, 'status' => 'dilaporkan', 'urgensi' => 'tinggi',
            ]);
        }
        foreach (['barang' => 'peminjaman', 'ruangan' => 'riwayatRuangan', 'kerusakan' => 'laporan'] as $tab => $key) {
            $url = $tab === 'kerusakan' ? route('sarpras.kerusakan.index', ['status' => 'terbuka'])
                : route('sarpras.peminjaman.index', ['tab' => $tab, 'status' => 'diajukan']);
            $res = $this->get($url)->assertOk();
            $page = $res->viewData($key);
            $this->assertCount(25, $page);
            $res->assertSee($page->nextPageUrl());
            $this->assertStringContainsString('status=', $page->nextPageUrl());
            $next = $this->get($page->nextPageUrl())->assertOk();
            $last = $next->viewData($key);
            $this->assertCount(1, $last);
            $this->assertNotContains($last->first()->id, $page->pluck('id'));
            if ($tab === 'ruangan') {
                $this->assertCount(26, $next->viewData('pending'));
            }
            if ($tab === 'barang') {
                $this->assertSame(1, (int) $last->first()->items_count);
            }
        }
    }

    public function test_ekspor_xlsx_membaca_riwayat_dan_pengguna_sekali(): void
    {
        $guru = $this->teacher();
        Peminjaman::create([
            'kode' => 'PJM-QUERY', 'peminjam_id' => $guru->uuid, 'disetujui_oleh' => $guru->uuid,
            'keperluan' => 'Arsip barang lama', 'tgl_pinjam' => '2026-09-24',
            'tgl_kembali_rencana' => '2026-09-24', 'status' => 'dikembalikan',
        ]);

        DB::flushQueryLog();
        DB::enableQueryLog();
        try {
            $xlsx = Excel::raw(new PeminjamanBarangExport(userId: $guru->uuid, canKelola: false), 'Xlsx');
            $queries = collect(DB::getQueryLog())->pluck('query');
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }

        $this->assertStringStartsWith('PK', $xlsx);
        $this->assertCount(1, $queries->filter(fn ($sql) => str_contains($sql, 'from "sarpras_peminjaman"')));
        $this->assertCount(1, $queries->filter(fn ($sql) => str_contains($sql, 'from "users"')));
    }

    public function test_ekspor_arsip_menampilkan_nama_siswa_tanpa_query_per_baris(): void
    {
        $kelas = \App\Models\Kelas::create(['tingkat' => 7, 'kelas' => 'A']);
        foreach ([1, 2] as $i) {
            $user = User::create(['username' => 'siswa_arsip_'.$i, 'password' => Hash::make('secret'), 'access' => 'siswa']);
            \App\Models\Siswa::create(['id_login' => $user->uuid, 'id_kelas' => $kelas->uuid,
                'nama' => 'Siswa Arsip '.$i, 'nis' => 'ARS-'.$i, 'jk' => 'P']);
            Peminjaman::create(['kode' => 'PJM-S'.$i, 'peminjam_id' => $user->uuid, 'keperluan' => 'Arsip '.$i,
                'tgl_pinjam' => '2026-09-24', 'tgl_kembali_rencana' => '2026-09-24', 'status' => 'dikembalikan']);
        }

        DB::flushQueryLog();
        DB::enableQueryLog();
        try {
            $export = new PeminjamanBarangExport(userId: null, canKelola: true);
            $names = $export->collection()->map(fn ($row) => $export->map($row)[2])->sort()->values()->all();
            $queries = collect(DB::getQueryLog())->pluck('query');
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }

        $this->assertSame(['Siswa Arsip 1', 'Siswa Arsip 2'], $names);
        $this->assertCount(1, $queries->filter(fn ($sql) => str_contains($sql, 'from "siswa"')));
    }
}
