<?php

namespace Tests\Feature;

use App\Models\User;
use App\Sarpras\Models\Denah;
use App\Sarpras\Models\DenahRuangan;
use App\Sarpras\Models\Aset;
use App\Sarpras\Models\KategoriAset;
use App\Sarpras\Models\Peminjaman;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class SarprasBookingTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::create(['username' => 'sap_booking', 'password' => Hash::make('x'), 'access' => 'superadmin']);
    }

    private function room(): DenahRuangan
    {
        // Jadwal jam pelajaran Rabu (2026-07-01): pelajaran terakhir selesai 13:00; ekskul sesudahnya
        // bukan jam mapel sehingga tidak memperpanjang batas booking. Migration mengisi jam default
        // (Senin–Sabtu s.d. 13:10), jadi dikosongkan dulu agar tes memegang jadwalnya sendiri.
        \App\Models\JamPelajaran::query()->delete();
        foreach ([[1, '07:00', '09:00', 'pelajaran'], [2, '09:00', '09:30', 'istirahat'], [3, '09:30', '13:00', 'pelajaran'], [4, '14:00', '16:00', 'ekskul']] as [$ke, $mulai, $selesai, $jenis]) {
            \App\Models\JamPelajaran::create(['hari' => 3, 'jam_ke' => $ke, 'urutan' => $ke, 'jam_mulai' => $mulai, 'jam_selesai' => $selesai, 'jenis' => $jenis]);
        }
        $denah = Denah::create(['nama' => 'Lantai 1', 'gambar_path' => 'x.png']);

        return DenahRuangan::create([
            'denah_id' => $denah->id, 'kode' => '7A', 'nama' => 'Kelas 7A',
            'pos_x' => 10, 'pos_y' => 10, 'status' => 'tersedia', 'kapasitas' => 32,
            'fasilitas' => ['Proyektor', 'AC'],
        ]);
    }

    public function test_peminjaman_ruangan_langsung_dipinjam_tanpa_persetujuan(): void
    {
        $this->travelTo(Carbon::parse('2026-07-01 06:00'));
        $room = $this->room();
        $admin = $this->admin();

        $this->actingAs($admin)->post('/sarpras/peminjaman-ruangan', [
            'ruangan_id' => $room->id,
            'keperluan' => 'Rapat Komite',
            'tanggal' => '2026-07-01',
            'jam_mulai' => '08:00',
            'jam_selesai' => '10:00',
        ])->assertRedirect();

        $this->assertDatabaseHas('sarpras_peminjaman', [
            'ruangan_id' => $room->id, 'keperluan' => 'Rapat Komite', 'status' => 'dipinjam',
            'disetujui_oleh' => $admin->uuid,
        ]);
    }

    public function test_booking_ruangan_dibuka_jam_enam_hanya_untuk_hari_ini_di_kedua_form(): void
    {
        $room = $this->room();
        $this->actingAs($this->admin());
        $quick = fn ($tanggal) => ['ruangan_id' => $room->id, 'keperluan' => 'Uji cepat', 'tanggal' => $tanggal, 'jam_mulai' => '08:00', 'jam_selesai' => '09:00'];
        $full = fn ($tanggal) => ['ruangan_id' => $room->id, 'keperluan' => 'Uji lengkap', 'mulai' => $tanggal.' 09:00', 'selesai' => $tanggal.' 10:00'];

        $queryBooking = 0;
        \Illuminate\Support\Facades\DB::listen(function ($query) use (&$queryBooking) {
            if (str_contains($query->sql, 'sarpras_peminjaman')) {
                $queryBooking++;
            }
        });

        foreach (['00:00', '05:59'] as $jam) {
            $this->travelTo(Carbon::parse('2026-07-01 '.$jam));
            $this->post('/sarpras/peminjaman-ruangan', $quick('2026-07-01'))->assertSessionHas('gagal');
            $this->post('/sarpras/peminjaman', $full('2026-07-01'))->assertSessionHas('gagal');
        }
        $this->assertSame(0, $queryBooking);
        $this->assertDatabaseCount('sarpras_peminjaman', 0);

        $this->travelTo(Carbon::parse('2026-07-01 06:00'));
        $this->post('/sarpras/peminjaman-ruangan', $quick('2026-07-02'))->assertSessionHas('gagal');
        $this->post('/sarpras/peminjaman', $full('2026-07-02'))->assertSessionHas('gagal');
        $this->post('/sarpras/peminjaman', array_replace($full('2026-07-01'), ['selesai' => '2026-07-02 01:00']))->assertSessionHas('gagal');
        $this->post('/sarpras/peminjaman-ruangan', array_replace($quick('2026-07-01'), ['jam_mulai' => '05:00']))->assertSessionHas('gagal');
        $this->assertDatabaseCount('sarpras_peminjaman', 0);

        $this->post('/sarpras/peminjaman-ruangan', $quick('2026-07-01'))->assertSessionHas('sukses');
        $this->post('/sarpras/peminjaman', $full('2026-07-01'))->assertSessionHas('sukses');
        $this->assertDatabaseCount('sarpras_peminjaman', 2);
        $this->assertSame(2, Peminjaman::where('status', 'dipinjam')->count());

        $room->update(['status' => 'digunakan']);
        $this->post('/sarpras/peminjaman', array_replace($full('2026-07-01'), ['mulai' => '2026-07-01 10:00', 'selesai' => '2026-07-01 11:00']))
            ->assertSessionHas('gagal', 'Ruangan sudah digunakan atau tidak tersedia.');
    }

    public function test_booking_ruangan_mengikuti_jadwal_pelajaran_hari_itu(): void
    {
        $room = $this->room();
        $this->actingAs($this->admin());
        $this->travelTo(Carbon::parse('2026-07-01 10:00'));
        $quick = fn ($mulai, $selesai, $keperluan, $tanggal = '2026-07-01') => ['ruangan_id' => $room->id, 'keperluan' => $keperluan, 'tanggal' => $tanggal, 'jam_mulai' => $mulai, 'jam_selesai' => $selesai];

        // Slot yang sedang berjalan dan berakhir tepat di akhir jam pelajaran terakhir (13:00) boleh.
        $this->post('/sarpras/peminjaman-ruangan', $quick('08:00', '11:00', 'Sedang berjalan'))->assertSessionHas('sukses');
        $this->post('/sarpras/peminjaman-ruangan', $quick('11:00', '13:00', 'Sampai akhir mapel'))->assertSessionHas('sukses');
        // Melewati 13:00 (termasuk jam ekskul), sudah selesai, sebelum 06:00, atau bentrok: ditolak.
        $this->post('/sarpras/peminjaman-ruangan', $quick('12:30', '13:01', 'Lewat jam'))
            ->assertSessionHas('gagal', 'Booking ruangan hari ini hanya sampai pukul 13:00, sesuai akhir jam pelajaran.');
        $this->post('/sarpras/peminjaman-ruangan', $quick('14:00', '15:00', 'Jam ekskul'))->assertSessionHas('gagal');
        $this->post('/sarpras/peminjaman-ruangan', $quick('06:30', '07:30', 'Sudah selesai'))->assertSessionHas('gagal');
        $this->post('/sarpras/peminjaman-ruangan', $quick('05:30', '09:00', 'Subuh'))->assertSessionHas('gagal');
        $this->post('/sarpras/peminjaman-ruangan', $quick('10:30', '12:00', 'Bentrok'))->assertSessionHas('gagal');
        $this->post('/sarpras/peminjaman', ['ruangan_id' => $room->id, 'keperluan' => 'Form lengkap lewat jam', 'mulai' => '2026-07-01 12:00', 'selesai' => '2026-07-01 14:00'])
            ->assertSessionHas('gagal');

        $this->assertSame(['Sampai akhir mapel', 'Sedang berjalan'], Peminjaman::orderBy('keperluan')->pluck('keperluan')->all());

        // Setelah jam pelajaran terakhir selesai, booking hari itu tutup.
        $this->travelTo(Carbon::parse('2026-07-01 13:30'));
        $this->post('/sarpras/peminjaman-ruangan', $quick('13:30', '14:00', 'Sore'))->assertSessionHas('gagal');
        $this->get('/sarpras/peminjaman?tab=ruangan')->assertOk()
            ->assertSee('Jam pelajaran hari ini sudah selesai, booking ruangan ditutup.')
            ->assertSee('disabled class="flex-1 py-2 rounded-xl bg-primary', false);
        // Hari tanpa jam pelajaran (Minggu) tidak bisa booking.
        $this->travelTo(Carbon::parse('2026-07-05 08:00'));
        $this->post('/sarpras/peminjaman-ruangan', $quick('09:00', '10:00', 'Minggu', '2026-07-05'))
            ->assertSessionHas('gagal', 'Hari ini tidak ada jadwal pelajaran, jadi booking ruangan ditutup.');
        $this->assertSame(2, Peminjaman::count());

        // Form cepat: default dari jam sekarang, dan dibatasi akhir jam pelajaran.
        $this->travelTo(Carbon::parse('2026-07-01 12:20'));
        $this->app['session.store']->forget('_old_input');
        $this->get('/sarpras/peminjaman?tab=ruangan')->assertOk()
            ->assertSee('name="jam_mulai" value="12:30"', false)
            ->assertSee('name="jam_selesai" value="13:00"', false)
            ->assertSee('max="13:00"', false);
    }

    public function test_ruangan_bentrok_ditolak(): void
    {
        $this->travelTo(Carbon::parse('2026-07-01 06:00'));
        $room = $this->room();
        $admin = $this->admin();

        Peminjaman::create([
            'kode' => 'PJM-TEST-1',
            'peminjam_id' => $admin->uuid,
            'ruangan_id' => $room->id,
            'keperluan' => 'Awal',
            'mulai' => Carbon::parse('2026-07-01 09:00'),
            'selesai' => Carbon::parse('2026-07-01 11:00'),
            'tgl_pinjam' => '2026-07-01',
            'tgl_kembali_rencana' => '2026-07-01',
            'status' => 'dipinjam',
        ]);

        $this->actingAs($admin)->post('/sarpras/peminjaman-ruangan', [
            'ruangan_id' => $room->id,
            'keperluan' => 'Bentrok',
            'tanggal' => '2026-07-01',
            'jam_mulai' => '08:00',
            'jam_selesai' => '10:00',
        ])->assertSessionHas('gagal', 'Ruangan sudah digunakan atau dipinjam pada rentang waktu tersebut.');

        $this->assertDatabaseMissing('sarpras_peminjaman', ['keperluan' => 'Bentrok']);
    }

    public function test_peminjaman_barang_langsung_dipinjam_dan_aset_ditandai_dipinjam(): void
    {
        $admin = $this->admin();
        $kategori = \App\Sarpras\Models\KategoriAset::create(['kode' => 'KAT-PJM', 'nama' => 'Elektronik']);
        $aset = \App\Sarpras\Models\Aset::create([
            'kode' => 'AST-PJM-001',
            'nama' => 'Proyektor',
            'kategori_id' => $kategori->id,
            'kondisi' => 'baik',
            'status' => 'aktif',
            'nilai_perolehan' => 1000000,
            'tgl_perolehan' => '2026-01-01',
            'masa_manfaat_tahun' => 5,
        ]);

        $this->actingAs($admin)->post('/sarpras/peminjaman', [
            'keperluan' => 'Presentasi kelas',
            'mulai' => '2026-07-04 08:00',
            'selesai' => '2026-07-04 10:00',
            'aset_id' => [$aset->id],
            'qty' => [$aset->id => 1],
        ])->assertRedirect();

        $this->assertDatabaseHas('sarpras_peminjaman', [
            'keperluan' => 'Presentasi kelas',
            'status' => 'dipinjam',
            'disetujui_oleh' => $admin->uuid,
        ]);
        $this->assertSame('dipinjam', $aset->fresh()->status);
    }

    public function test_setujui_dan_tolak_peminjaman_ruangan(): void
    {
        $this->travelTo(Carbon::parse('2026-07-01 08:00'));
        $room = $this->room();
        $admin = $this->admin();

        $p = Peminjaman::create([
            'kode' => 'PJM-T-1',
            'peminjam_id' => $admin->uuid,
            'ruangan_id' => $room->id,
            'keperluan' => 'Acara',
            'mulai' => Carbon::parse('2026-07-02 08:00'),
            'selesai' => Carbon::parse('2026-07-02 10:00'),
            'tgl_pinjam' => '2026-07-02',
            'tgl_kembali_rencana' => '2026-07-02',
            'status' => 'diajukan',
        ]);

        $this->actingAs($admin)->post('/sarpras/peminjaman/' . $p->id . '/setujui')->assertRedirect();
        $this->assertSame('dipinjam', $p->fresh()->status);

        $p2 = Peminjaman::create([
            'kode' => 'PJM-T-2',
            'peminjam_id' => $admin->uuid,
            'ruangan_id' => $room->id,
            'keperluan' => 'Acara 2',
            'mulai' => Carbon::parse('2026-07-03 08:00'),
            'selesai' => Carbon::parse('2026-07-03 10:00'),
            'tgl_pinjam' => '2026-07-03',
            'tgl_kembali_rencana' => '2026-07-03',
            'status' => 'diajukan',
        ]);
        $this->actingAs($admin)->post('/sarpras/peminjaman/' . $p2->id . '/tolak', [
            'alasan_tolak' => 'Bentrok jadwal',
        ])->assertRedirect();
        $this->assertSame('ditolak', $p2->fresh()->status);
    }

    public function test_approval_lama_menolak_slot_lewat_dan_ruangan_maintenance(): void
    {
        $this->travelTo(Carbon::parse('2026-07-01 10:00'));
        $room = $this->room();
        $admin = $this->admin();
        foreach (['08:00' => '09:00', '10:00' => '11:00'] as $mulai => $selesai) {
            $loan = Peminjaman::create([
                'kode' => 'PJM-LEGACY-'.$mulai, 'peminjam_id' => $admin->uuid,
                'ruangan_id' => $room->id, 'keperluan' => 'Pengajuan lama',
                'mulai' => '2026-07-01 '.$mulai, 'selesai' => '2026-07-01 '.$selesai,
                'tgl_pinjam' => '2026-07-01', 'tgl_kembali_rencana' => '2026-07-01', 'status' => 'diajukan',
            ]);
            if ($mulai === '10:00') {
                $room->update(['status' => 'maintenance']);
            }
            $this->actingAs($admin)->post(route('sarpras.peminjaman.setujui', $loan))->assertSessionHas('gagal');
            $this->assertSame('diajukan', $loan->fresh()->status);
        }
    }

    public function test_pengembalian_tidak_mengaktifkan_aset_yang_sedang_diperbaiki(): void
    {
        $admin = $this->admin();
        $kategori = KategoriAset::create(['kode' => 'KAT-RETURN', 'nama' => 'Elektronik']);
        $loan = Peminjaman::create([
            'kode' => 'PJM-RETURN', 'peminjam_id' => $admin->uuid, 'keperluan' => 'Tes pengembalian',
            'tgl_pinjam' => '2026-07-01', 'tgl_kembali_rencana' => '2026-07-01', 'status' => 'dipinjam',
        ]);
        $assets = [];
        foreach (['perbaikan', 'dipinjam', 'laporan-terbuka'] as $status) {
            $asset = Aset::create([
                'kode' => 'AST-RETURN-'.$status, 'nama' => $status, 'kategori_id' => $kategori->id,
                'kondisi' => 'baik', 'status' => $status === 'laporan-terbuka' ? 'dipinjam' : $status, 'nilai_perolehan' => 0,
            ]);
            $loan->items()->create(['aset_id' => $asset->id, 'qty' => 1]);
            $assets[$status] = $asset;
        }
        $assets['laporan-terbuka']->laporanKerusakan()->create([
            'kode' => 'KRS-RETURN', 'pelapor_id' => $admin->uuid, 'judul' => 'Laporan belum ditangani',
            'deskripsi' => 'Dummy', 'urgensi' => 'sedang', 'status' => 'diterima',
        ]);
        $this->actingAs($admin)->post(route('sarpras.peminjaman.kembalikan', $loan))->assertSessionHas('sukses');
        $this->assertSame('dikembalikan', $loan->fresh()->status);
        $this->assertSame('perbaikan', $assets['perbaikan']->fresh()->status);
        $this->assertSame('aktif', $assets['dipinjam']->fresh()->status);
        $this->assertSame('perbaikan', $assets['laporan-terbuka']->fresh()->status);
    }

    public function test_approval_lama_menggunakan_pemeriksaan_alokasi_aset_yang_sama(): void
    {
        $this->travelTo(Carbon::parse('2026-07-01 08:00'));
        $admin = $this->admin();
        $aset = Aset::create(['kode' => 'AST-PJM-LEGACY', 'nama' => 'Proyektor']);
        $pending = Peminjaman::create([
            'kode' => 'PJM-LEGACY-BARANG', 'peminjam_id' => $admin->uuid, 'keperluan' => 'Pinjam lama tanpa jam',
            'tgl_pinjam' => '2026-07-01', 'tgl_kembali_rencana' => '2026-07-01', 'status' => 'diajukan',
        ]);
        $pending->items()->create(['aset_id' => $aset->id, 'qty' => 1]);
        $this->actingAs($admin)->post(route('sarpras.peminjaman.store'), [
            'aset_id' => [$aset->id], 'keperluan' => 'Pengajuan bentrok',
            'mulai' => '2026-07-01 08:30', 'selesai' => '2026-07-01 09:00',
        ])->assertSessionHas('gagal');
        $this->assertSame('aktif', $aset->fresh()->status);
        $this->post(route('sarpras.peminjaman.setujui', $pending))->assertSessionHas('sukses');
        $this->assertSame('dipinjam', $aset->fresh()->status);

        // Aset sudah dialokasikan walaupun permintaan kedua mengambil hari lain.
        $this->post(route('sarpras.peminjaman.store'), [
            'aset_id' => [$aset->id], 'keperluan' => 'Pengajuan setelah alokasi',
            'mulai' => '2026-07-02 08:30', 'selesai' => '2026-07-02 09:00',
        ])->assertSessionHas('gagal');
        $this->assertDatabaseMissing('sarpras_peminjaman', ['keperluan' => 'Pengajuan setelah alokasi']);
    }

    public function test_timeline_memotong_slot_lintas_hari_dan_menampilkan_terlambat_sejak_jam_enam(): void
    {
        $room = $this->room();
        $admin = $this->admin();
        Peminjaman::create([
            'kode' => 'PJM-OVERNIGHT', 'peminjam_id' => $admin->uuid, 'ruangan_id' => $room->id,
            'keperluan' => 'Lintas hari', 'mulai' => '2026-06-30 22:00', 'selesai' => '2026-07-01 06:30',
            'tgl_pinjam' => '2026-06-30', 'tgl_kembali_rencana' => '2026-07-01', 'status' => 'terlambat',
        ]);
        $this->actingAs($admin)->get('/sarpras/peminjaman?tab=ruangan&tanggal_timeline=2026-07-01')->assertOk()
            ->assertSee('06:00 - 06:30')->assertSee('Status: Terlambat');
    }

    public function test_default_booking_terakhir_masih_valid_sebelum_batas(): void
    {
        $this->room();
        $this->travelTo(Carbon::parse('2026-07-01 12:59:30'));
        $this->actingAs($this->admin())->get('/sarpras/peminjaman?tab=ruangan')->assertOk()
            ->assertSee('name="jam_mulai" value="12:59"', false)
            ->assertSee('name="jam_selesai" value="13:00"', false);
    }

    public function test_booking_route_redirect_ke_peminjaman_ruangan(): void
    {
        $this->actingAs($this->admin())
            ->get('/sarpras/booking')
            ->assertRedirect(route('sarpras.peminjaman.index', ['tab' => 'ruangan']));
    }

    public function test_tab_ruangan_menampilkan_ringkasan_inventaris_kelas(): void
    {
        $room = $this->room();
        $admin = $this->admin();
        $kategori = KategoriAset::create(['kode' => 'KLS', 'nama' => 'Perlengkapan Kelas']);

        Aset::create([
            'kode' => 'INV-7A-001',
            'nama' => 'Proyektor Kelas',
            'kategori_id' => $kategori->id,
            'ruangan_id' => $room->id,
            'kondisi' => 'baik',
            'status' => 'aktif',
            'nilai_perolehan' => 2500000,
            'tgl_perolehan' => '2026-01-01',
            'masa_manfaat_tahun' => 5,
        ]);

        Aset::create([
            'kode' => 'INV-7A-002',
            'nama' => 'Kursi Siswa',
            'kategori_id' => $kategori->id,
            'ruangan_id' => $room->id,
            'kondisi' => 'rusak_ringan',
            'status' => 'aktif',
            'nilai_perolehan' => 150000,
            'tgl_perolehan' => '2026-01-01',
            'masa_manfaat_tahun' => 5,
        ]);

        $this->actingAs($admin)
            ->get('/sarpras/peminjaman?tab=ruangan')
            ->assertOk()
            ->assertSee('Inventaris kelas')
            ->assertSee('2 unit perlengkapan')
            ->assertSee('1 baik')
            ->assertSee('1 cek')
            ->assertSee('Proyektor Kelas')
            ->assertSee('Kursi Siswa')
            ->assertSee('Detail inventaris');
    }

    public function test_tab_barang_menyediakan_akses_kelola_inventaris_untuk_pengelola(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)
            ->get('/sarpras/peminjaman?tab=barang')
            ->assertOk()
            ->assertSee('Data Inventaris Sarpras')
            ->assertSee('Buka Inventaris')
            ->assertSee('Tambah Manual')
            ->assertSee('Impor Excel')
            ->assertSee('Unduh template Excel')
            ->assertSee('Proses Impor')
            ->assertSee('name="after_import"', false)
            ->assertSee('value="peminjaman_barang"', false);
    }

    public function test_tab_barang_tidak_menampilkan_aksi_kelola_inventaris_untuk_guru(): void
    {
        $guru = User::create([
            'username' => 'guru_barang_inventaris',
            'password' => Hash::make('password'),
            'access' => 'guru',
        ]);

        $this->actingAs($guru)
            ->get('/sarpras/peminjaman?tab=barang')
            ->assertOk()
            ->assertSee('Data Inventaris Sarpras')
            ->assertSee('Buka Inventaris')
            ->assertDontSee('Tambah Manual')
            ->assertDontSee('Impor Excel')
            ->assertDontSee('Proses Impor');
    }
}
