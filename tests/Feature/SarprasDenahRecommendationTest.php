<?php

namespace Tests\Feature;

use App\Models\User;
use App\Sarpras\Models\Denah;
use App\Sarpras\Models\DenahRuangan;
use App\Sarpras\Models\Peminjaman;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class SarprasDenahRecommendationTest extends TestCase
{
    use RefreshDatabase;

    public function test_pengajuan_lama_yang_jamnya_sudah_lewat_tidak_dilabeli_menunggu(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 17)->setTime(18, 40));
        $user = User::create(['username' => 'lewat_denah_dummy', 'password' => Hash::make('dummy-only'), 'access' => 'superadmin']);
        $denah = Denah::create(['nama' => 'Lantai Lewat']);
        $ruang = DenahRuangan::create(['denah_id' => $denah->id, 'kode' => 'R-LEWAT', 'nama' => 'Ruang Lewat', 'status' => 'tersedia']);
        Peminjaman::create(['kode' => 'LEWAT-1', 'peminjam_id' => $user->uuid, 'ruangan_id' => $ruang->id, 'keperluan' => 'Dummy', 'status' => 'diajukan', 'mulai' => '2026-12-17 16:32:00', 'selesai' => '2026-12-17 16:52:00', 'tgl_pinjam' => '2026-12-17', 'tgl_kembali_rencana' => '2026-12-17']);

        $this->actingAs($user)->getJson(route('sarpras.denah.editor.data', $denah))->assertOk()
            ->assertJsonPath('ruangan.0.status', 'tersedia')
            ->assertJsonPath('ruangan.0.slots.0.label', 'Slot telah lewat');
    }

    public function test_mode_status_mendahulukan_merah_untuk_kerusakan_dan_membedakan_pemeliharaan(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 17)->setTime(9, 0));
        $user = User::create(['username' => 'warna_denah_dummy', 'password' => Hash::make('dummy-only'), 'access' => 'superadmin']);
        $denah = Denah::create(['nama' => 'Lantai Warna']);
        $rusak = DenahRuangan::create(['denah_id' => $denah->id, 'kode' => 'R-RUSAK', 'nama' => 'Ruang Rusak', 'status' => 'tersedia']);
        DenahRuangan::create(['denah_id' => $denah->id, 'kode' => 'R-PELIHARA', 'nama' => 'Ruang Pelihara', 'status' => 'maintenance']);
        \App\Sarpras\Models\LaporanKerusakan::create(['kode' => 'KR-WARNA-1', 'ruangan_id' => $rusak->id, 'pelapor_id' => $user->uuid, 'deskripsi' => 'Dummy', 'urgensi' => 'sedang', 'status' => 'dilaporkan']);

        $html = $this->actingAs($user)->get(route('sarpras.denah.show', $denah))->assertOk()
            ->assertSee('Ada kerusakan')->assertSee('Pemeliharaan')->getContent();
        // Merah khusus kerusakan; pemeliharaan memakai warna lain.
        $this->assertMatchesRegularExpression('~title="R-RUSAK[^"]*kerusakan terbuka"[^>]*data-status-warna="#b91c1c"~s', $html);
        $this->assertMatchesRegularExpression('~title="R-PELIHARA[^"]*"[^>]*data-status-warna="#be185d"~s', $html);
    }

    public function test_denah_dan_editor_menampilkan_jam_booking_lintas_hari_tanpa_query_per_ruangan(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 17)->setTime(9, 0));
        $user = User::create(['username' => 'operator_denah_dummy', 'password' => Hash::make('dummy-only'), 'access' => 'superadmin']);
        $denah = Denah::create(['nama' => 'Lantai Uji']);
        $ruang = DenahRuangan::create(['denah_id' => $denah->id, 'kode' => 'R-A', 'nama' => 'Lab Uji', 'status' => 'tersedia', 'warna' => '#172554']);
        DenahRuangan::create(['denah_id' => $denah->id, 'kode' => 'R-B', 'nama' => 'Ruang Kosong', 'status' => 'maintenance']);
        foreach ([['PINJAM-1', 'dipinjam', '2026-12-16 22:00:00', '2026-12-17 10:00:00'], ['PINJAM-2', 'diajukan', '2026-12-17 11:00:00', '2026-12-17 12:00:00'], ['PINJAM-3', 'ditolak', '2026-12-17 13:00:00', '2026-12-17 14:00:00']] as [$kode, $status, $mulai, $selesai]) {
            Peminjaman::create(['kode' => $kode, 'peminjam_id' => $user->uuid, 'ruangan_id' => $ruang->id, 'keperluan' => 'Privat dummy', 'status' => $status, 'mulai' => $mulai, 'selesai' => $selesai, 'tgl_pinjam' => substr($mulai, 0, 10), 'tgl_kembali_rencana' => substr($selesai, 0, 10)]);
        }

        $bookingQueries = 0;
        DB::listen(function ($query) use (&$bookingQueries) {
            if (str_contains($query->sql, 'sarpras_peminjaman') && str_contains($query->sql, 'ruangan_id')) {
                $bookingQueries++;
            }
        });
        $this->actingAs($user)->get(route('sarpras.denah.show', $denah))
            ->assertOk()->assertSee('16/12 22:00 – 17/12 10:00')->assertSee('11:00 – 12:00')
            ->assertSee('Sedang dipinjam')->assertSee('Menunggu persetujuan')
            ->assertDontSee('13:00 – 14:00')->assertDontSee('Privat dummy');
        $this->assertSame(1, $bookingQueries);
        $this->getJson(route('sarpras.denah.editor.data', $denah))->assertOk()
            ->assertJsonFragment(['label' => 'Sedang dipinjam', 'jam' => '16/12 22:00 – 17/12 10:00'])
            ->assertJsonFragment(['kode' => 'R-A', 'warna' => '#172554'])
            ->assertJsonMissing(['keperluan' => 'Privat dummy']);
        $this->assertSame(2, $bookingQueries);

        $this->getJson(route('sarpras.denah.editor.data', [$denah, 'tanggal' => '2026-12-18']))
            ->assertOk()->assertJsonPath('ruangan.0.slots', []);
        $this->assertSame(3, $bookingQueries);
        $kosong = Denah::create(['nama' => 'Lantai Kosong']);
        $this->getJson(route('sarpras.denah.editor.data', $kosong))->assertOk()->assertJsonPath('ruangan', []);
        $this->assertSame(3, $bookingQueries);
        $this->postJson(route('sarpras.ruangan.posisi', $ruang), ['pos_x' => 50, 'pos_y' => 50, 'warna' => '#fca5a5'])
            ->assertOk()->assertJsonPath('warna', '#fca5a5');
        $this->assertSame('#fca5a5', $ruang->fresh()->warna);
        $ruang->update(['pos_x' => 72]);
        $this->postJson(route('sarpras.ruangan.posisi', $ruang), ['warna' => '#abcdef'])
            ->assertOk()->assertJsonPath('warna', '#abcdef');
        $this->assertSame(72.0, (float) $ruang->fresh()->pos_x);
        $this->postJson(route('sarpras.ruangan.posisi', $ruang), ['pos_x' => 60, 'warna' => '#abcdef'])
            ->assertUnprocessable()->assertJsonValidationErrors('pos_y');
        $this->assertSame(3, $bookingQueries);
    }

    public function test_pindah_lantai_mempertahankan_tanggal_jadwal(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 17)->setTime(9, 0));
        $user = User::create(['username' => 'lantai_denah_dummy', 'password' => Hash::make('dummy-only'), 'access' => 'superadmin']);
        $lantai1 = Denah::create(['nama' => 'Lantai Uji 1', 'gedung' => 'Gedung Uji', 'lantai' => 1]);
        $lantai2 = Denah::create(['nama' => 'Lantai Uji 2', 'gedung' => 'Gedung Uji', 'lantai' => 2]);
        $ruang = DenahRuangan::create(['denah_id' => $lantai2->id, 'kode' => 'R-LANTAI-2', 'nama' => 'Ruang Lantai 2', 'status' => 'tersedia']);
        $tanggal = '2026-12-18';
        Peminjaman::create(['kode' => 'PINJAM-LANTAI-2', 'peminjam_id' => $user->uuid, 'ruangan_id' => $ruang->id, 'keperluan' => 'Dummy', 'status' => 'dipinjam', 'mulai' => "$tanggal 10:15:00", 'selesai' => "$tanggal 11:45:00", 'tgl_pinjam' => $tanggal, 'tgl_kembali_rencana' => $tanggal]);

        $urlLantai2 = route('sarpras.denah.show', [$lantai2, 'tanggal' => $tanggal]);
        $this->actingAs($user)->get(route('sarpras.denah.show', [$lantai1, 'tanggal' => $tanggal]))
            ->assertOk()->assertSee('href="'.$urlLantai2.'"', false);
        $this->get($urlLantai2)->assertOk()->assertSee('10:15 – 11:45');
    }

    public function test_editor_denah_hanya_untuk_pengelola(): void
    {
        $url = route('sarpras.denah.editor');
        $this->get($url)->assertRedirect(route('login'));

        $guru = User::create(['username' => 'guru_denah_dummy', 'password' => Hash::make('dummy-only'), 'access' => 'guru']);
        $this->actingAs($guru)->get($url)->assertForbidden();
        $denah = Denah::create(['nama' => 'Lantai Uji Izin']);
        $this->getJson(route('sarpras.denah.editor.data', $denah))->assertForbidden();
        $this->get(route('sarpras.denah.index'))->assertOk()->assertDontSee('Gambar Denah');

        $admin = User::create(['username' => 'admin_denah_dummy', 'password' => Hash::make('dummy-only'), 'access' => 'superadmin']);
        $this->actingAs($admin)->get(route('sarpras.denah.index'))->assertOk()->assertSee('Gambar Denah');
        $response = $this->get($url)->assertOk()->assertHeader('Content-Type', 'text/html; charset=UTF-8');
        $fileResponse = $response->baseResponse;
        $this->assertInstanceOf(\Symfony\Component\HttpFoundation\BinaryFileResponse::class, $fileResponse);
        $this->assertSame('denah-editor.html', $fileResponse->getFile()->getFilename());
    }

    public function test_halaman_denah_sekolah_menampilkan_standar_dan_status_ruangan(): void
    {
        $admin = User::create([
            'username' => 'sap_denah_rekomendasi',
            'password' => Hash::make('password'),
            'access' => 'superadmin',
        ]);

        $denah = Denah::create([
            'nama' => 'Gedung A - Lantai 1',
            'gedung' => 'Gedung A',
            'lantai' => '1',
        ]);

        DenahRuangan::create([
            'denah_id' => $denah->id,
            'kode' => 'A-101',
            'nama' => 'Kelas 7A',
            'status' => 'tersedia',
            'kapasitas' => 32,
        ]);

        DenahRuangan::create([
            'denah_id' => $denah->id,
            'kode' => 'LAB-IPA',
            'nama' => 'Laboratorium IPA',
            'status' => 'maintenance',
            'kapasitas' => 28,
        ]);

        $this->actingAs($admin)
            ->get('/sarpras/denah')
            ->assertOk()
            ->assertSee('Denah Sekolah')
            ->assertSee('Standar Denah Sekolah')
            ->assertSee('Rekomendasi Zona Warna')
            ->assertSee('Akademik')
            ->assertSee('Fasilitas Umum')
            ->assertSee('Area Risiko')
            ->assertSee('Gedung A - Lantai 1')
            ->assertSee('2 ruangan')
            ->assertSee('Tersedia')
            ->assertSee('Maintenance');
    }
}
