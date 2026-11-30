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

    public function test_guru_biasa_tidak_bisa_mengedit_atau_menghapus_ba(): void
    {
        ['ba' => $ba, 'ujian7' => $ujian7] = $this->buatBaIsianGuru();
        $guruUser = User::create(['username' => 'guru_biasa_rekap', 'password' => Hash::make('rahasia123'), 'access' => 'guru']);

        $this->actingAs($guruUser)->get(route('ujian.rekap.ba.edit', $ba))->assertForbidden();
        $this->actingAs($guruUser)->put(route('ujian.rekap.ba.update', $ba), ['id_ujian' => [$ujian7->uuid], 'catatan_kejadian' => 'Diubah guru lain.'])->assertForbidden();
        $this->actingAs($guruUser)->delete(route('ujian.rekap.ba.destroy', $ba))->assertForbidden();

        $this->assertDatabaseHas('ujian_berita_acara', ['uuid' => $ba->uuid, 'catatan_kejadian' => 'Isian guru.']);
    }
}
