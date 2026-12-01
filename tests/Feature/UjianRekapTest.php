<?php

namespace Tests\Feature;

use App\Models\Kelas;
use App\Models\Siswa;
use App\Models\UjianBeritaAcara;
use App\Models\UjianDaftarHadir;
use App\Models\UjianPaket;
use App\Models\UjianRuangan;
use App\Models\UjianSesi;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Bug report FL: sesi "yatim" (jadwalnya sudah dihapus admin) sempat muncul jadi baris
 * hantu "AD-HOC/Tanpa Jadwal" di Rekap — membingungkan, seolah ada sesi terjadwal yg BA-nya
 * belum diisi padahal jadwalnya memang sudah dihapus. UjianRekapController::sesiPunyaData()
 * menyaring sesi yatim yg BENAR-BENAR kosong (tak py jadwal/BA/daftar hadir sama sekali),
 * tapi TETAP mempertahankan sesi yatim yg SUDAH terlanjur py data historis (BA/daftar hadir).
 */
class UjianRekapTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private UjianPaket $paket;
    private UjianRuangan $ruangan;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::create(['username' => 'admin_rekap', 'password' => Hash::make('rahasia123'), 'access' => 'admin']);
        $this->paket = UjianPaket::create(['nama' => 'PAS Rekap', 'jenis' => 'pas', 'created_by' => $this->admin->uuid]);
        $this->ruangan = UjianRuangan::create(['id_ujian_paket' => $this->paket->uuid, 'nama' => 'Ruang Rekap 1']);
    }

    public function test_sesi_yatim_tanpa_data_apa_pun_tidak_tampil_di_rekap(): void
    {
        // Sesi tanpa jadwal (sudah dihapus), tanpa BA, tanpa daftar hadir — benar2 kosong.
        UjianSesi::create([
            'id_ujian_paket' => $this->paket->uuid, 'tanggal' => now()->toDateString(),
            'jam_mulai' => '08:00', 'jam_selesai' => '10:00', 'label' => 'Yatim Kosong',
        ]);

        $res = $this->actingAs($this->admin)->get(route('ujian.rekap.index', ['tanggal' => now()->toDateString()]));
        $res->assertOk();
        $res->assertDontSee('Yatim Kosong');
        $res->assertSee('Tidak ada sesi di ruangan ini pada tanggal terpilih.');
    }

    public function test_sesi_yatim_yang_sudah_py_berita_acara_tetap_tampil(): void
    {
        $sesi = UjianSesi::create([
            'id_ujian_paket' => $this->paket->uuid, 'tanggal' => now()->toDateString(),
            'jam_mulai' => '08:00', 'jam_selesai' => '10:00',
        ]);
        UjianBeritaAcara::create([
            'id_ruangan' => $this->ruangan->uuid, 'id_sesi' => $sesi->uuid,
            'tanggal' => now()->toDateString(), 'jam_mulai_aktual' => '08:00', 'jam_selesai_aktual' => '10:00',
            'jumlah_hadir' => 5, 'jumlah_tidak_hadir' => 0,
        ]);

        $res = $this->actingAs($this->admin)->get(route('ujian.rekap.index', ['tanggal' => now()->toDateString()]));
        $res->assertOk();
        // Baris ini tetap tampil (sesi yatim tapi sudah py BA) — bukan collapse ke empty-state.
        // Badge "AD-HOC" sengaja dihapus (FL: tak mau ada konsep ad-hoc lagi).
        $res->assertDontSee('Tidak ada sesi di ruangan ini pada tanggal terpilih.');
        $res->assertDontSee('AD-HOC');
        $res->assertSee('5');
    }

    public function test_sesi_tanpa_jadwal_tanpa_ba_tidak_tampil_walau_ada_daftar_hadir(): void
    {
        // Permintaan FL 27-11-2026: baris "Tanpa Jadwal" (sesi tanpa jadwal + BA tak diisi di
        // ruangan itu) dihapus dari Rekap BA — isinya selalu kosong. Data daftar hadir TIDAK dihapus.
        $sesi = UjianSesi::create([
            'id_ujian_paket' => $this->paket->uuid, 'tanggal' => now()->toDateString(),
            'jam_mulai' => '08:00', 'jam_selesai' => '10:00',
        ]);
        $kelas = Kelas::create(['tingkat' => 7, 'kelas' => 'A']);
        $siswaUser = User::create(['username' => 'siswa_rekap_hadir', 'password' => Hash::make('rahasia123'), 'access' => 'siswa']);
        $siswa = Siswa::create(['id_login' => $siswaUser->uuid, 'id_kelas' => $kelas->uuid, 'nama' => 'Siswa Rekap Hadir', 'nis' => '7701', 'jk' => 'L', 'face_descriptor' => [0.1, 0.2]]);
        UjianDaftarHadir::create([
            'id_ruangan' => $this->ruangan->uuid, 'id_sesi' => $sesi->uuid,
            'id_siswa' => $siswa->uuid,
            'tanggal' => now()->toDateString(), 'status' => 'hadir',
        ]);

        $res = $this->actingAs($this->admin)->get(route('ujian.rekap.index', ['tanggal' => now()->toDateString()]));
        $res->assertOk();
        $res->assertDontSee('Tanpa Jadwal');
        $res->assertSee('Tidak ada sesi di ruangan ini pada tanggal terpilih.');
        $this->assertDatabaseHas('ujian_daftar_hadir', ['id_sesi' => $sesi->uuid, 'id_siswa' => $siswa->uuid]);
    }

    public function test_sesi_tanpa_jadwal_hanya_tampil_di_ruangan_yang_ba_nya_diisi(): void
    {
        // Kasus di layar FL: sesi tanpa jadwal, BA diisi di Ruang 1 saja → Ruang 1 tampil
        // (mapel dari BA, hadir 12/12), Ruang 2 TIDAK dapat baris "Tanpa Jadwal".
        $ruang2 = UjianRuangan::create(['id_ujian_paket' => $this->paket->uuid, 'nama' => 'Ruang Rekap 2']);
        $sesi = UjianSesi::create([
            'id_ujian_paket' => $this->paket->uuid, 'tanggal' => now()->toDateString(),
            'jam_mulai' => '08:00', 'jam_selesai' => '09:15',
        ]);
        UjianBeritaAcara::create([
            'id_ruangan' => $this->ruangan->uuid, 'id_sesi' => $sesi->uuid,
            'tanggal' => now()->toDateString(), 'jam_mulai_aktual' => '08:00', 'jam_selesai_aktual' => '09:15',
            'jumlah_hadir' => 12, 'jumlah_tidak_hadir' => 0,
        ]);

        $res = $this->actingAs($this->admin)->get(route('ujian.rekap.index', ['tanggal' => now()->toDateString()]));
        $res->assertOk();
        $res->assertDontSee('Tanpa Jadwal');
        // Ruang 1 tetap py barisnya (12 / 12), Ruang 2 jatuh ke empty-state.
        $res->assertSeeInOrder(['Ruang Rekap 1', '08:00 - 09:15', '12', 'Ruang Rekap 2', 'Tidak ada sesi di ruangan ini pada tanggal terpilih.']);

        $this->actingAs($this->admin)
            ->get(route('ujian.rekap.cetak', ['tanggal' => now()->toDateString()]))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
    }

    public function test_sesi_terjadwal_normal_tetap_tampil_walau_belum_py_ba(): void
    {
        $ujian = \App\Models\Ujian::create([
            'id_pelajaran' => \App\Models\Pelajaran::create(['nama' => 'Matematika Rekap', 'kkm' => 75])->uuid,
            'created_by' => $this->admin->uuid, 'id_ujian_paket' => $this->paket->uuid,
            'judul' => 'PAS Matematika Rekap', 'jenis' => 'pas', 'target_nilai' => 'pas', 'durasi_menit' => 60,
        ]);
        $sesi = UjianSesi::create([
            'id_ujian_paket' => $this->paket->uuid, 'tanggal' => now()->toDateString(),
            'jam_mulai' => '08:00', 'jam_selesai' => '10:00',
        ]);
        \App\Models\UjianJadwal::create([
            'id_ujian_paket' => $this->paket->uuid, 'id_ujian' => $ujian->uuid, 'id_sesi' => $sesi->uuid,
            'tanggal' => now()->toDateString(), 'jam_mulai' => '08:00', 'jam_selesai' => '10:00',
        ]);

        $res = $this->actingAs($this->admin)->get(route('ujian.rekap.index', ['tanggal' => now()->toDateString()]));
        $res->assertOk();
        $res->assertSee('Matematika Rekap');
        $res->assertSee('Belum ada data');
    }

    public function test_cetak_pdf_render_tanpa_error_dgn_sesi_yatim_kosong(): void
    {
        UjianSesi::create([
            'id_ujian_paket' => $this->paket->uuid, 'tanggal' => now()->toDateString(),
            'jam_mulai' => '08:00', 'jam_selesai' => '10:00',
        ]);

        $this->actingAs($this->admin)
            ->get(route('ujian.rekap.cetak', ['tanggal' => now()->toDateString()]))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
    }

    /** Command ujian:bersihkan-sesi-yatim — cuma hapus sesi yg BENAR-BENAR kosong (jadwal, BA, DAN daftar hadir semuanya absen), sisanya (BA/daftar hadir/jadwal ada) TIDAK disentuh. */
    public function test_command_bersihkan_sesi_yatim_hanya_hapus_yang_benar_benar_kosong(): void
    {
        $sesiKosong = UjianSesi::create([
            'id_ujian_paket' => $this->paket->uuid, 'tanggal' => now()->toDateString(),
            'jam_mulai' => '08:00', 'jam_selesai' => '10:00',
        ]);

        $sesiPyBa = UjianSesi::create([
            'id_ujian_paket' => $this->paket->uuid, 'tanggal' => now()->toDateString(),
            'jam_mulai' => '11:00', 'jam_selesai' => '13:00',
        ]);
        UjianBeritaAcara::create([
            'id_ruangan' => $this->ruangan->uuid, 'id_sesi' => $sesiPyBa->uuid,
            'tanggal' => now()->toDateString(), 'jam_mulai_aktual' => '11:00', 'jam_selesai_aktual' => '13:00',
            'jumlah_hadir' => 3, 'jumlah_tidak_hadir' => 0,
        ]);

        $sesiPyHadir = UjianSesi::create([
            'id_ujian_paket' => $this->paket->uuid, 'tanggal' => now()->toDateString(),
            'jam_mulai' => '14:00', 'jam_selesai' => '16:00',
        ]);
        $kelas = Kelas::create(['tingkat' => 7, 'kelas' => 'B']);
        $siswaUser = User::create(['username' => 'siswa_rekap_cmd', 'password' => Hash::make('rahasia123'), 'access' => 'siswa']);
        $siswa = Siswa::create(['id_login' => $siswaUser->uuid, 'id_kelas' => $kelas->uuid, 'nama' => 'Siswa Rekap Cmd', 'nis' => '7702', 'jk' => 'L', 'face_descriptor' => [0.1, 0.2]]);
        UjianDaftarHadir::create([
            'id_ruangan' => $this->ruangan->uuid, 'id_sesi' => $sesiPyHadir->uuid,
            'id_siswa' => $siswa->uuid, 'tanggal' => now()->toDateString(), 'status' => 'hadir',
        ]);

        $ujian = \App\Models\Ujian::create([
            'id_pelajaran' => \App\Models\Pelajaran::create(['nama' => 'IPA Rekap Cmd', 'kkm' => 75])->uuid,
            'created_by' => $this->admin->uuid, 'id_ujian_paket' => $this->paket->uuid,
            'judul' => 'PAS IPA Rekap Cmd', 'jenis' => 'pas', 'target_nilai' => 'pas', 'durasi_menit' => 60,
        ]);
        $sesiTerjadwal = UjianSesi::create([
            'id_ujian_paket' => $this->paket->uuid, 'tanggal' => now()->toDateString(),
            'jam_mulai' => '17:00', 'jam_selesai' => '19:00',
        ]);
        \App\Models\UjianJadwal::create([
            'id_ujian_paket' => $this->paket->uuid, 'id_ujian' => $ujian->uuid, 'id_sesi' => $sesiTerjadwal->uuid,
            'tanggal' => now()->toDateString(), 'jam_mulai' => '17:00', 'jam_selesai' => '19:00',
        ]);

        // --dry-run dulu: tak ada yg terhapus.
        $this->artisan('ujian:bersihkan-sesi-yatim --dry-run')->assertSuccessful();
        $this->assertSame(4, UjianSesi::count());

        // Jalankan sungguhan.
        $this->artisan('ujian:bersihkan-sesi-yatim')->assertSuccessful();

        $this->assertDatabaseMissing('ujian_sesi', ['uuid' => $sesiKosong->uuid]);
        $this->assertDatabaseHas('ujian_sesi', ['uuid' => $sesiPyBa->uuid]);
        $this->assertDatabaseHas('ujian_sesi', ['uuid' => $sesiPyHadir->uuid]);
        $this->assertDatabaseHas('ujian_sesi', ['uuid' => $sesiTerjadwal->uuid]);
        $this->assertSame(3, UjianSesi::count());
    }

    /** Laporan FL 01-12-2026: Rekap & cetaknya urut "Ruang 1, Ruang 2, … Ruang 10", bukan "1, 10, 2". */
    public function test_rekap_urut_ruangan_alami(): void
    {
        $this->ruangan->update(['nama' => 'Ruang 1 Kenari']);
        UjianRuangan::create(['id_ujian_paket' => $this->paket->uuid, 'nama' => 'Ruang 10 Elang']);
        UjianRuangan::create(['id_ujian_paket' => $this->paket->uuid, 'nama' => 'Ruang 2 Merpati']);

        $this->actingAs($this->admin)->get(route('ujian.rekap.index', ['tanggal' => now()->toDateString(), 'paket_id' => $this->paket->uuid]))
            ->assertOk()
            ->assertSeeInOrder(['Ruang 1 Kenari', 'Ruang 2 Merpati', 'Ruang 10 Elang']);
    }

    // ===== Edit / hapus BA dari Rekap (permintaan FL 30-11-2026) =====

    private function buatGuru(string $username, string $nama): \App\Models\Guru
    {
        $user = User::create(['username' => $username, 'password' => Hash::make('rahasia123'), 'access' => 'guru']);

        return \App\Models\Guru::create(['id_login' => $user->uuid, 'nama' => $nama, 'nik' => (string) random_int(1000000000, 9999999999), 'jk' => 'L', 'face_descriptor' => [0.1, 0.2]]);
    }

    /** BA terjadwal yg sudah diisi guru: sesi berisi 2 ujian (kelas 7 & 8), BA mencentang ujian kelas 7 saja, + 1 baris daftar hadir. */
    private function buatBaIsianGuru(): array
    {
        $pelajaran = \App\Models\Pelajaran::create(['nama' => 'IPA Rekap', 'kkm' => 75]);
        $buatUjian = fn (string $judul) => \App\Models\Ujian::create([
            'id_pelajaran' => $pelajaran->uuid, 'created_by' => $this->admin->uuid, 'id_ujian_paket' => $this->paket->uuid,
            'judul' => $judul, 'jenis' => 'pas', 'target_nilai' => 'pas', 'durasi_menit' => 60,
        ]);
        $ujian7 = $buatUjian('PAS001 - IPA Kelas 7');
        $ujian8 = $buatUjian('PAS002 - IPA Kelas 8');
        $sesi = UjianSesi::create(['id_ujian_paket' => $this->paket->uuid, 'tanggal' => now()->toDateString(), 'jam_mulai' => '08:00', 'jam_selesai' => '10:00', 'label' => '1']);
        foreach ([$ujian7, $ujian8] as $uj) {
            \App\Models\UjianJadwal::create([
                'id_ujian_paket' => $this->paket->uuid, 'id_ujian' => $uj->uuid, 'id_sesi' => $sesi->uuid,
                'tanggal' => now()->toDateString(), 'jam_mulai' => '08:00', 'jam_selesai' => '10:00',
            ]);
        }

        $pengawas = $this->buatGuru('guru_pengawas_rekap', 'Pengawas Awal');
        $ba = UjianBeritaAcara::create([
            'id_ruangan' => $this->ruangan->uuid, 'id_sesi' => $sesi->uuid, 'tanggal' => now()->toDateString(),
            'id_guru_pengawas' => $pengawas->uuid, 'jam_mulai_aktual' => '08:00', 'jam_selesai_aktual' => '10:00',
            'jumlah_hadir' => 18, 'jumlah_tidak_hadir' => 2, 'catatan_kejadian' => 'Isian guru.',
        ]);
        $ba->ujianList()->sync([$ujian7->uuid]);

        $kelas = Kelas::create(['tingkat' => 7, 'kelas' => 'R']);
        $siswaUser = User::create(['username' => 'siswa_rekap_ba', 'password' => Hash::make('rahasia123'), 'access' => 'siswa']);
        $siswa = Siswa::create(['id_login' => $siswaUser->uuid, 'id_kelas' => $kelas->uuid, 'nama' => 'Siswa Rekap BA', 'nis' => '7702', 'jk' => 'L', 'face_descriptor' => [0.1, 0.2]]);
        UjianDaftarHadir::create(['id_ruangan' => $this->ruangan->uuid, 'id_sesi' => $sesi->uuid, 'id_siswa' => $siswa->uuid, 'tanggal' => now()->toDateString(), 'status' => 'hadir']);

        return compact('ba', 'sesi', 'ujian7', 'ujian8', 'pengawas', 'siswa');
    }

    public function test_rekap_menampilkan_tombol_edit_dan_hapus_utk_ba_yang_terisi(): void
    {
        ['ba' => $ba] = $this->buatBaIsianGuru();

        $res = $this->actingAs($this->admin)->get(route('ujian.rekap.index', ['tanggal' => now()->toDateString(), 'paket_id' => $this->paket->uuid]));
        $res->assertOk();
        $res->assertSee(route('ujian.rekap.ba.edit', $ba), false);
        $res->assertSee(route('ujian.rekap.ba.destroy', $ba), false);
        $res->assertSee('return confirmDelete(this)', false);
    }

    public function test_admin_bisa_mengedit_ba_isian_guru(): void
    {
        ['ba' => $ba, 'ujian7' => $ujian7, 'ujian8' => $ujian8] = $this->buatBaIsianGuru();
        $pengganti = $this->buatGuru('guru_pengganti_rekap', 'Pengawas Pengganti');

        $this->actingAs($this->admin)->get(route('ujian.rekap.ba.edit', $ba))
            ->assertOk()
            ->assertSee('PAS001 - IPA Kelas 7')
            ->assertSee('PAS002 - IPA Kelas 8')
            ->assertSee('Isian guru.')
            ->assertSee('Pengawas Awal');

        $this->actingAs($this->admin)->put(route('ujian.rekap.ba.update', $ba), [
            'id_ujian' => [$ujian7->uuid, $ujian8->uuid], 'id_guru_pengawas' => $pengganti->uuid,
            'jam_mulai_aktual' => '08:15', 'jam_selesai_aktual' => '09:45',
            'jumlah_hadir' => 19, 'jumlah_tidak_hadir' => 1, 'catatan_kejadian' => 'Dikoreksi admin.',
        ])->assertRedirect(route('ujian.rekap.index', ['tanggal' => now()->toDateString(), 'paket_id' => $this->paket->uuid]))
            ->assertSessionHas('success');

        $ba->refresh();
        $this->assertSame($pengganti->uuid, $ba->id_guru_pengawas);
        $this->assertSame(19, (int) $ba->jumlah_hadir);
        $this->assertSame(1, (int) $ba->jumlah_tidak_hadir);
        $this->assertSame('Dikoreksi admin.', $ba->catatan_kejadian);
        $this->assertSame('08:15', substr((string) $ba->jam_mulai_aktual, 0, 5));
        $this->assertEqualsCanonicalizing([$ujian7->uuid, $ujian8->uuid], $ba->ujianList()->pluck('ujians.uuid')->all());
    }

    public function test_edit_ba_menolak_mapel_di_luar_sesi_dan_mapel_kosong(): void
    {
        ['ba' => $ba, 'ujian7' => $ujian7] = $this->buatBaIsianGuru();
        $ujianLuar = \App\Models\Ujian::create([
            'id_pelajaran' => \App\Models\Pelajaran::create(['nama' => 'Mapel Luar', 'kkm' => 75])->uuid,
            'created_by' => $this->admin->uuid, 'id_ujian_paket' => $this->paket->uuid,
            'judul' => 'PAS099 - Mapel Luar', 'jenis' => 'pas', 'target_nilai' => 'pas', 'durasi_menit' => 60,
        ]);

        $this->actingAs($this->admin)->put(route('ujian.rekap.ba.update', $ba), ['id_ujian' => [$ujianLuar->uuid], 'catatan_kejadian' => 'Salah.'])
            ->assertSessionHasErrors('id_ujian.0');
        $this->actingAs($this->admin)->put(route('ujian.rekap.ba.update', $ba), ['id_ujian' => [], 'catatan_kejadian' => 'Kosong.'])
            ->assertSessionHasErrors('id_ujian');

        $this->assertSame('Isian guru.', $ba->fresh()->catatan_kejadian);
        $this->assertEquals([$ujian7->uuid], $ba->ujianList()->pluck('ujians.uuid')->all());
    }

    public function test_admin_bisa_menghapus_ba_daftar_hadir_tetap_ada(): void
    {
        ['ba' => $ba, 'sesi' => $sesi, 'siswa' => $siswa] = $this->buatBaIsianGuru();

        $this->actingAs($this->admin)->delete(route('ujian.rekap.ba.destroy', $ba))
            ->assertRedirect(route('ujian.rekap.index', ['tanggal' => now()->toDateString(), 'paket_id' => $this->paket->uuid]))
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('ujian_berita_acara', ['uuid' => $ba->uuid]);
        $this->assertDatabaseMissing('ujian_berita_acara_ujian', ['id_berita_acara' => $ba->uuid]);
        $this->assertDatabaseHas('ujian_daftar_hadir', ['id_sesi' => $sesi->uuid, 'id_siswa' => $siswa->uuid, 'status' => 'hadir']);

        // Sesi terjadwal tetap tampil di Rekap sbg "BA belum diisi" — guru bisa mengisi ulang.
        $this->actingAs($this->admin)->get(route('ujian.rekap.index', ['tanggal' => now()->toDateString(), 'paket_id' => $this->paket->uuid]))
            ->assertOk()->assertSee('IPA Rekap')->assertSee('Belum ada data');
    }

    /**
     * Permintaan FL 01-12-2026: BA yg terbentuk otomatis dari scan QR pengawas belum berisi angka
     * → di halaman Edit, Jumlah Hadir/Tidak Hadir terisi otomatis dari daftar hadir ujian.
     */
    public function test_edit_ba_tanpa_angka_terisi_otomatis_dari_daftar_hadir(): void
    {
        $ujian = \App\Models\Ujian::create([
            'id_pelajaran' => \App\Models\Pelajaran::create(['nama' => 'IPS Rekap', 'kkm' => 75])->uuid,
            'created_by' => $this->admin->uuid, 'id_ujian_paket' => $this->paket->uuid,
            'judul' => 'PAS IPS Kelas 7', 'jenis' => 'pas', 'target_nilai' => 'pas', 'durasi_menit' => 60,
        ]);
        $kelas7 = Kelas::create(['tingkat' => 7, 'kelas' => 'H']);
        $kelas9 = Kelas::create(['tingkat' => 9, 'kelas' => 'H']);
        $ujianKelas = \App\Models\UjianKelas::create(['id_ujian' => $ujian->uuid, 'id_kelas' => $kelas7->uuid, 'token_masuk' => 'IPS7']);
        $sesi = UjianSesi::create(['id_ujian_paket' => $this->paket->uuid, 'tanggal' => now()->toDateString(), 'jam_mulai' => '08:00', 'jam_selesai' => '10:00']);
        \App\Models\UjianJadwal::create([
            'id_ujian_paket' => $this->paket->uuid, 'id_ujian' => $ujian->uuid, 'id_sesi' => $sesi->uuid,
            'tanggal' => now()->toDateString(), 'jam_mulai' => '08:00', 'jam_selesai' => '10:00',
        ]);

        $peserta = function (string $username, Kelas $kelas): array {
            $user = User::create(['username' => $username, 'password' => Hash::make('rahasia123'), 'access' => 'siswa']);
            $siswa = Siswa::create(['id_login' => $user->uuid, 'id_kelas' => $kelas->uuid, 'nama' => ucfirst($username), 'nis' => (string) random_int(1000, 9999), 'jk' => 'L', 'face_descriptor' => [0.1, 0.2]]);
            $this->ruangan->peserta()->create(['id_siswa' => $siswa->uuid]);

            return [$user, $siswa];
        };
        [, $siswaScan] = $peserta('ips_scan', $kelas7);       // scan QR → hadir
        [$userMulai] = $peserta('ips_mulai', $kelas7);        // tak scan, tapi sudah mulai ujian → hadir
        $peserta('ips_absen', $kelas7);                       // tak datang
        $peserta('ips_kelas_lain', $kelas9);                  // kelasnya tak ikut ujian ini → tak dihitung
        UjianDaftarHadir::create(['id_ruangan' => $this->ruangan->uuid, 'id_sesi' => $sesi->uuid, 'id_siswa' => $siswaScan->uuid, 'tanggal' => now()->toDateString(), 'status' => 'hadir']);
        \App\Models\UjianAttempt::create(['id_ujian_kelas' => $ujianKelas->uuid, 'id_siswa' => $userMulai->uuid, 'urutan_soal' => [], 'urutan_opsi' => [], 'status' => \App\Models\UjianAttempt::STATUS_IN_PROGRESS]);

        // BA dari scan QR pengawas: belum berisi angka.
        $ba = UjianBeritaAcara::create(['id_ruangan' => $this->ruangan->uuid, 'id_sesi' => $sesi->uuid, 'tanggal' => now()->toDateString()]);

        $this->actingAs($this->admin)->get(route('ujian.rekap.ba.edit', $ba))
            ->assertOk()
            ->assertSee('name="jumlah_hadir" value="2"', false)
            ->assertSee('name="jumlah_tidak_hadir" value="1"', false)
            ->assertSee('peserta seharusnya');

        // BA yg SUDAH berisi angka dari guru tetap menampilkan angka guru, bukan hitungan otomatis.
        $ba->update(['jumlah_hadir' => 3, 'jumlah_tidak_hadir' => 0]);
        $this->actingAs($this->admin)->get(route('ujian.rekap.ba.edit', $ba))
            ->assertOk()
            ->assertSee('name="jumlah_hadir" value="3"', false)
            ->assertSee('name="jumlah_tidak_hadir" value="0"', false);
    }

    /** Tangkap data yg dikirim ke partial cetak (teks PDF tak bisa di-assert langsung). */
    private function tangkapPartial(string $view): \ArrayObject
    {
        $tangkapan = new \ArrayObject();
        \Illuminate\Support\Facades\View::composer($view, function ($v) use ($tangkapan) {
            $tangkapan->append($v->getData());
        });

        return $tangkapan;
    }

    /** Permintaan FL 01-12-2026: tombol cetak satu ruang — BA + Daftar Hadir dalam satu PDF. */
    public function test_cetak_satu_ruang_berisi_berita_acara_dan_daftar_hadir(): void
    {
        ['ba' => $ba, 'sesi' => $sesi, 'siswa' => $siswa] = $this->buatBaIsianGuru();
        $this->ruangan->peserta()->create(['id_siswa' => $siswa->uuid]);
        $baTangkap = $this->tangkapPartial('ujian.ruangan._beritaAcaraBody');
        $dhTangkap = $this->tangkapPartial('ujian.ruangan._hadirBody');

        $this->actingAs($this->admin)->get(route('ujian.rekap.ba.cetak', $ba))
            ->assertOk()->assertHeader('content-type', 'application/pdf');

        $this->assertCount(1, $baTangkap);
        $this->assertCount(1, $dhTangkap);
        $this->assertSame($ba->uuid, $baTangkap[0]['beritaAcara']->uuid);
        $this->assertSame($sesi->uuid, $dhTangkap[0]['sesi']->uuid);
        $this->assertSame('hadir', $dhTangkap[0]['hadirBySiswa']->get($siswa->uuid)?->status);
        $html = view('ujian.ruangan._hadirBody', $dhTangkap[0])->render();
        $this->assertStringContainsString('Siswa Rekap BA', $html);
    }

    public function test_rekap_aksi_berupa_ikon_dengan_tombol_cetak(): void
    {
        ['ba' => $ba] = $this->buatBaIsianGuru();

        $res = $this->actingAs($this->admin)->get(route('ujian.rekap.index', ['tanggal' => now()->toDateString(), 'paket_id' => $this->paket->uuid]));
        $res->assertOk();
        $res->assertSee(route('ujian.rekap.ba.cetak', $ba), false);
        $res->assertSee('aria-label="Cetak Berita Acara dan Daftar Hadir"', false);
        $res->assertSee('aria-label="Edit Berita Acara"', false);
        $res->assertSee('aria-label="Hapus Berita Acara"', false);
        $res->assertDontSee('</i> Edit', false);
        $res->assertDontSee('</i> Hapus', false);
    }

    /** Permintaan FL 01-12-2026: cetak massal Daftar Hadir cukup sesi yg BA-nya sudah diisi. */
    public function test_cetak_massal_daftar_hadir_hanya_sesi_yang_ba_nya_diisi(): void
    {
        ['sesi' => $sesiDiisi] = $this->buatBaIsianGuru();
        // Sesi kedua terjadwal di hari yg sama, BA-nya BELUM diisi.
        $ujianLain = \App\Models\Ujian::create([
            'id_pelajaran' => \App\Models\Pelajaran::create(['nama' => 'Seni Rekap', 'kkm' => 75])->uuid,
            'created_by' => $this->admin->uuid, 'id_ujian_paket' => $this->paket->uuid,
            'judul' => 'PAS Seni', 'jenis' => 'pas', 'target_nilai' => 'pas', 'durasi_menit' => 60,
        ]);
        $sesiKosong = UjianSesi::create(['id_ujian_paket' => $this->paket->uuid, 'tanggal' => now()->toDateString(), 'jam_mulai' => '10:30', 'jam_selesai' => '12:00', 'label' => '2']);
        \App\Models\UjianJadwal::create([
            'id_ujian_paket' => $this->paket->uuid, 'id_ujian' => $ujianLain->uuid, 'id_sesi' => $sesiKosong->uuid,
            'tanggal' => now()->toDateString(), 'jam_mulai' => '10:30', 'jam_selesai' => '12:00',
        ]);
        $dhTangkap = $this->tangkapPartial('ujian.ruangan._hadirBody');

        $this->actingAs($this->admin)->get(route('ujian.rekap.cetakBulkDh', ['tanggal' => now()->toDateString(), 'paket_id' => $this->paket->uuid]))
            ->assertOk()->assertHeader('content-type', 'application/pdf');

        $this->assertCount(1, $dhTangkap);
        $this->assertSame($sesiDiisi->uuid, $dhTangkap[0]['sesi']->uuid);
    }

    public function test_cetak_massal_daftar_hadir_tanpa_ba_sama_sekali_beri_pesan(): void
    {
        $ujian = \App\Models\Ujian::create([
            'id_pelajaran' => \App\Models\Pelajaran::create(['nama' => 'Prakarya Rekap', 'kkm' => 75])->uuid,
            'created_by' => $this->admin->uuid, 'id_ujian_paket' => $this->paket->uuid,
            'judul' => 'PAS Prakarya', 'jenis' => 'pas', 'target_nilai' => 'pas', 'durasi_menit' => 60,
        ]);
        $sesi = UjianSesi::create(['id_ujian_paket' => $this->paket->uuid, 'tanggal' => now()->toDateString(), 'jam_mulai' => '08:00', 'jam_selesai' => '09:00']);
        \App\Models\UjianJadwal::create([
            'id_ujian_paket' => $this->paket->uuid, 'id_ujian' => $ujian->uuid, 'id_sesi' => $sesi->uuid,
            'tanggal' => now()->toDateString(), 'jam_mulai' => '08:00', 'jam_selesai' => '09:00',
        ]);

        $this->actingAs($this->admin)
            ->from(route('ujian.rekap.index'))
            ->get(route('ujian.rekap.cetakBulkDh', ['tanggal' => now()->toDateString(), 'paket_id' => $this->paket->uuid]))
            ->assertRedirect(route('ujian.rekap.index'))
            ->assertSessionHas('error');
    }

    /**
     * Permintaan FL 01-12-2026: Cetak Semua DH dulu mengambil daftar hadir 1 query per ruangan ×
     * sesi (20 ruang × 3 sesi = 60 query). Kini diambil sekaligus lalu dipilah per ruangan —
     * jumlah query TETAP walau ruangan bertambah, dan status siswa tetap per sesi (tak tercampur).
     */
    public function test_cetak_massal_daftar_hadir_query_tetap_walau_ruangan_banyak(): void
    {
        $hariIni = now()->toDateString();
        $ujian = \App\Models\Ujian::create([
            'id_pelajaran' => \App\Models\Pelajaran::create(['nama' => 'Bahasa Rekap', 'kkm' => 75])->uuid,
            'created_by' => $this->admin->uuid, 'id_ujian_paket' => $this->paket->uuid,
            'judul' => 'PAS Bahasa', 'jenis' => 'pas', 'target_nilai' => 'pas', 'durasi_menit' => 60,
        ]);
        $sesi1 = UjianSesi::create(['id_ujian_paket' => $this->paket->uuid, 'tanggal' => $hariIni, 'jam_mulai' => '08:00', 'jam_selesai' => '10:00', 'label' => '1']);
        $sesi2 = UjianSesi::create(['id_ujian_paket' => $this->paket->uuid, 'tanggal' => $hariIni, 'jam_mulai' => '10:30', 'jam_selesai' => '12:00', 'label' => '2']);
        foreach ([$sesi1, $sesi2] as $s) {
            \App\Models\UjianJadwal::create([
                'id_ujian_paket' => $this->paket->uuid, 'id_ujian' => $ujian->uuid, 'id_sesi' => $s->uuid,
                'tanggal' => $hariIni, 'jam_mulai' => $s->jam_mulai, 'jam_selesai' => $s->jam_selesai,
            ]);
        }

        $kelas = Kelas::create(['tingkat' => 8, 'kelas' => 'Q']);
        $buatSiswa = function (string $username, string $nis) use ($kelas) {
            $user = User::create(['username' => $username, 'password' => Hash::make('rahasia123'), 'access' => 'siswa']);
            return Siswa::create(['id_login' => $user->uuid, 'id_kelas' => $kelas->uuid, 'nama' => ucfirst($username), 'nis' => $nis, 'jk' => 'L', 'face_descriptor' => [0.1, 0.2]]);
        };

        $ruanganList = collect([$this->ruangan]);
        for ($i = 2; $i <= 5; $i++) {
            $ruanganList->push(UjianRuangan::create(['id_ujian_paket' => $this->paket->uuid, 'nama' => "Ruang Rekap $i"]));
        }
        $siswaDiRuang = [];
        foreach ($ruanganList as $i => $r) {
            $siswa = $buatSiswa("siswa_dh_massal_$i", (string) (8800 + $i));
            $r->peserta()->create(['id_siswa' => $siswa->uuid]);
            $siswaDiRuang[$r->uuid] = $siswa->uuid;
            // Siswa yg sama: HADIR di sesi 1, IZIN di sesi 2 — tak boleh tertukar di cetakan.
            foreach ([[$sesi1, 'hadir'], [$sesi2, 'izin']] as [$s, $status]) {
                UjianBeritaAcara::create(['id_ruangan' => $r->uuid, 'id_sesi' => $s->uuid, 'tanggal' => $hariIni]);
                UjianDaftarHadir::create(['id_ruangan' => $r->uuid, 'id_sesi' => $s->uuid, 'id_siswa' => $siswa->uuid, 'tanggal' => $hariIni, 'status' => $status]);
            }
        }

        // Entri manual lama (sesi tanpa jadwal) di ruang 1: daftar hadir tanpa id_sesi → dibaca per tanggal.
        $sesiLama = UjianSesi::create(['id_ujian_paket' => $this->paket->uuid, 'tanggal' => $hariIni, 'jam_mulai' => '13:00', 'jam_selesai' => '14:00', 'label' => 'Ad-hoc']);
        UjianBeritaAcara::create(['id_ruangan' => $this->ruangan->uuid, 'id_sesi' => $sesiLama->uuid, 'tanggal' => $hariIni]);
        $siswaLama = $buatSiswa('siswa_dh_lama', '8899');
        $this->ruangan->peserta()->create(['id_siswa' => $siswaLama->uuid]);
        UjianDaftarHadir::create(['id_ruangan' => $this->ruangan->uuid, 'id_sesi' => null, 'id_siswa' => $siswaLama->uuid, 'tanggal' => $hariIni, 'status' => 'sakit']);
        // BA tanpa sesi sama sekali di ruang 2 → juga dibaca per tanggal.
        $ruang2 = $ruanganList[1];
        UjianBeritaAcara::create(['id_ruangan' => $ruang2->uuid, 'id_sesi' => null, 'tanggal' => $hariIni]);

        $dhTangkap = $this->tangkapPartial('ujian.ruangan._hadirBody');
        $queryDaftarHadir = 0;
        \Illuminate\Support\Facades\DB::listen(function ($q) use (&$queryDaftarHadir) {
            if (str_contains($q->sql, 'ujian_daftar_hadir')) {
                $queryDaftarHadir++;
            }
        });

        $this->actingAs($this->admin)->get(route('ujian.rekap.cetakBulkDh', ['tanggal' => $hariIni, 'paket_id' => $this->paket->uuid]))
            ->assertOk()->assertHeader('content-type', 'application/pdf');

        // 1 utk semua sesi terjadwal + 1 utk entri per-tanggal — bukan 1 per ruangan × sesi (dulu 13 di sini).
        $this->assertLessThanOrEqual(2, $queryDaftarHadir);

        // 5 ruang × 2 sesi + 1 sesi lama (ruang 1) + 1 BA tanpa sesi (ruang 2).
        $this->assertCount(12, $dhTangkap);
        $perSesi = ['hadir' => 0, 'izin' => 0];
        foreach ($dhTangkap as $data) {
            $hadir = $data['hadirBySiswa'];
            if ($data['sesi']?->uuid === $sesi1->uuid || $data['sesi']?->uuid === $sesi2->uuid) {
                $harus = $data['sesi']->uuid === $sesi1->uuid ? 'hadir' : 'izin';
                $this->assertCount(1, $hadir, 'Daftar hadir sesi terjadwal hanya berisi siswa ruangan & sesi itu.');
                $this->assertSame($harus, $hadir->get($siswaDiRuang[$data['ruangan']->uuid])?->status);
                $perSesi[$harus]++;
            } elseif ($data['sesi']?->uuid === $sesiLama->uuid) {
                $this->assertSame($this->ruangan->uuid, $data['ruangan']->uuid);
                $this->assertSame('sakit', $hadir->get($siswaLama->uuid)?->status);
            } else {
                $this->assertTrue($data['isAdhoc']);
                $this->assertSame($ruang2->uuid, $data['ruangan']->uuid);
                $this->assertTrue($hadir->has($siswaDiRuang[$ruang2->uuid]));
                $this->assertFalse($hadir->has($siswaLama->uuid), 'Data ruangan lain tak boleh ikut.');
            }
        }
        $this->assertSame(['hadir' => 5, 'izin' => 5], $perSesi);
    }

    /** Entri manual lama: daftar hadirnya tersimpan tanpa id_sesi → dihitung per tanggal BA. */
    public function test_kehadiran_ba_entri_manual_lama_dibaca_per_tanggal(): void
    {
        $kelas = Kelas::create(['tingkat' => 7, 'kelas' => 'L']);
        $ujian = \App\Models\Ujian::create([
            'id_pelajaran' => \App\Models\Pelajaran::create(['nama' => 'Mandarin Rekap', 'kkm' => 75])->uuid,
            'created_by' => $this->admin->uuid, 'id_ujian_paket' => $this->paket->uuid,
            'judul' => 'PAS Mandarin 7', 'jenis' => 'pas', 'target_nilai' => 'pas', 'durasi_menit' => 60,
        ]);
        \App\Models\UjianKelas::create(['id_ujian' => $ujian->uuid, 'id_kelas' => $kelas->uuid, 'token_masuk' => 'MDR7']);
        $sesiLama = UjianSesi::create(['id_ujian_paket' => $this->paket->uuid, 'tanggal' => now()->toDateString(), 'jam_mulai' => '13:00', 'jam_selesai' => '14:00', 'label' => 'Ad-hoc']);
        $ba = UjianBeritaAcara::create(['id_ruangan' => $this->ruangan->uuid, 'id_sesi' => $sesiLama->uuid, 'tanggal' => now()->toDateString()]);
        $ba->ujianList()->sync([$ujian->uuid]);

        $user = User::create(['username' => 'siswa_mdr_lama', 'password' => Hash::make('rahasia123'), 'access' => 'siswa']);
        $siswa = Siswa::create(['id_login' => $user->uuid, 'id_kelas' => $kelas->uuid, 'nama' => 'Siswa Mandarin', 'nis' => '7703', 'jk' => 'L', 'face_descriptor' => [0.1, 0.2]]);
        $this->ruangan->peserta()->create(['id_siswa' => $siswa->uuid]);
        UjianDaftarHadir::create(['id_ruangan' => $this->ruangan->uuid, 'id_sesi' => null, 'id_siswa' => $siswa->uuid, 'tanggal' => now()->toDateString(), 'status' => 'hadir']);

        $hasil = app(\App\Services\KehadiranBeritaAcara::class)->hitung($ba->fresh());
        $this->assertSame(['seharusnya' => 1, 'hadir' => 1, 'tidak_hadir' => 0], $hasil);
    }

    public function test_guru_biasa_tidak_bisa_mengedit_atau_menghapus_ba(): void
    {
        ['ba' => $ba, 'ujian7' => $ujian7] = $this->buatBaIsianGuru();
        $guruUser = User::create(['username' => 'guru_biasa_rekap', 'password' => Hash::make('rahasia123'), 'access' => 'guru']);

        $this->actingAs($guruUser)->get(route('ujian.rekap.ba.edit', $ba))->assertForbidden();
        $this->actingAs($guruUser)->get(route('ujian.rekap.ba.cetak', $ba))->assertForbidden();
        $this->actingAs($guruUser)->put(route('ujian.rekap.ba.update', $ba), ['id_ujian' => [$ujian7->uuid], 'catatan_kejadian' => 'Diubah guru lain.'])->assertForbidden();
        $this->actingAs($guruUser)->delete(route('ujian.rekap.ba.destroy', $ba))->assertForbidden();

        $this->assertDatabaseHas('ujian_berita_acara', ['uuid' => $ba->uuid, 'catatan_kejadian' => 'Isian guru.']);
    }
}
