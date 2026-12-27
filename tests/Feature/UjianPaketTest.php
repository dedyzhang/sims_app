<?php

namespace Tests\Feature;

use App\Models\Guru;
use App\Models\Kelas;
use App\Models\Ngajar;
use App\Models\Pelajaran;
use App\Models\Semester;
use App\Models\Ujian;
use App\Models\UjianJadwal;
use App\Models\UjianPaket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Fase 3: UjianPaket = folder pengelompokan periode ujian formal (mis. "PAS
 * Semester 1 2026/2027") — menaungi ujian anggota (attach/detach ujian
 * standalone yg SUDAH ADA), otorisasi admin/manage_ujian/pembuat paket.
 */
class UjianPaketTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $guruA;
    private User $guruB;
    private Pelajaran $pelajaran;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::create(['username' => 'admin_paket', 'password' => Hash::make('rahasia123'), 'access' => 'admin']);

        $this->guruA = User::create(['username' => 'guru_paket_a', 'password' => Hash::make('rahasia123'), 'access' => 'guru']);
        Guru::create(['id_login' => $this->guruA->uuid, 'nama' => 'Guru Paket A', 'nik' => '1111111111', 'jk' => 'L', 'face_descriptor' => [0.1, 0.2]]);

        $this->guruB = User::create(['username' => 'guru_paket_b', 'password' => Hash::make('rahasia123'), 'access' => 'guru']);
        Guru::create(['id_login' => $this->guruB->uuid, 'nama' => 'Guru Paket B', 'nik' => '2222222222', 'jk' => 'L', 'face_descriptor' => [0.1, 0.2]]);

        $this->pelajaran = Pelajaran::create(['nama' => 'IPA', 'kkm' => 75]);
    }

    public function test_admin_membuat_paket_dan_tercatat_sebagai_pembuat(): void
    {
        $semester = Semester::create(['semester' => 1, 'tahun' => '2026/2027', 'aktif' => true]);

        $res = $this->actingAs($this->admin)->post(route('ujian.paket.store'), [
            'nama' => 'PAS Semester 1 2026/2027',
            'jenis' => 'pas',
            'id_semester' => $semester->id,
            // Relatif thd hari ini: status paket otomatis 'berjalan' bila hari ini masuk rentangnya
            // — dulu tanggal tetap 2026-12-01 → test ini mulai gagal sendiri tepat di tanggal itu.
            'tanggal_mulai' => now()->addDays(10)->toDateString(),
            'tanggal_selesai' => now()->addDays(20)->toDateString(),
        ]);
        $res->assertRedirect();

        $paket = UjianPaket::firstOrFail();
        $this->assertSame('PAS Semester 1 2026/2027', $paket->nama);
        $this->assertSame($this->admin->uuid, $paket->created_by);
        $this->assertSame('draft', $paket->status);
    }

    /** FL 27-12-2026: Paket Ujian khusus admin & peran berizin — guru ditolak, juga utk paket yg dulu dibuatnya. */
    public function test_guru_ditolak_di_semua_halaman_paket_walau_pembuatnya(): void
    {
        $paket = UjianPaket::create(['nama' => 'PAS', 'jenis' => 'pas', 'kebijakan_klien' => 'wajib_seb_ios', 'created_by' => $this->guruA->uuid]);
        $ruangan = \App\Models\UjianRuangan::create(['id_ujian_paket' => $paket->uuid, 'nama' => 'Ruang 1']);
        $dasar = ['created_by' => $this->guruA->uuid, 'id_pelajaran' => $this->pelajaran->uuid, 'jenis' => 'pas', 'target_nilai' => 'pas', 'durasi_menit' => 60];
        $anggota = Ujian::create($dasar + ['judul' => 'Anggota', 'id_ujian_paket' => $paket->uuid]);
        $lepas = Ujian::create($dasar + ['judul' => 'Lepas']);

        $this->actingAs($this->guruA);
        $this->get(route('ujian.paket.index'))->assertForbidden();
        $this->get(route('ujian.paket.create'))->assertForbidden();
        $this->get(route('ujian.paket.show', $paket))->assertForbidden();
        $this->post(route('ujian.paket.store'), ['nama' => 'Baru', 'jenis' => 'harian'])->assertForbidden();
        $this->post(route('ujian.paket.update', $paket), ['nama' => 'Ubah', 'jenis' => 'pas', 'kebijakan_klien' => 'bebas'])->assertForbidden();
        $this->post(route('ujian.paket.publishAll', $paket))->assertForbidden();
        $this->post(route('ujian.paket.tambahUjian', $paket), ['id_ujian' => $lepas->uuid])->assertForbidden();
        $this->post(route('ujian.paket.lepasUjian', [$paket, $anggota]))->assertForbidden();
        $this->delete(route('ujian.paket.destroy', $paket))->assertForbidden();
        $this->get(route('ujian.paket.ruangan.show', [$paket, $ruangan]))->assertForbidden();
        $this->post(route('ujian.paket.ruangan.store', $paket), ['nama' => 'Ruang 2'])->assertForbidden();
        $this->delete(route('ujian.paket.ruangan.destroy', [$paket, $ruangan]))->assertForbidden();
        $this->post(route('ujian.paket.jadwal.store', $paket), [
            'id_ujian' => $anggota->uuid, 'tanggal' => now()->addDay()->toDateString(), 'jam_mulai' => '08:00', 'jam_selesai' => '09:00',
        ])->assertForbidden();

        $this->assertSame(1, UjianPaket::count());
        $this->assertSame(['PAS', 'wajib_seb_ios'], [$paket->fresh()->nama, $paket->fresh()->kebijakan_klien]);
        $this->assertSame($paket->uuid, $anggota->fresh()->id_ujian_paket);
        $this->assertNull($lepas->fresh()->id_ujian_paket);
        // Kelola ujiannya sendiri tetap terbuka.
        $this->get(route('ujian.index'))->assertOk();
    }

    public function test_peran_yang_diberi_izin_ujian_bisa_mengelola_paket(): void
    {
        \App\Models\RolePermission::create(['role' => 'sarpras', 'permission' => 'manage_ujian']);
        $petugas = User::create(['username' => 'petugas_paket', 'password' => Hash::make('rahasia123'), 'access' => 'sarpras']);
        Guru::create(['id_login' => $petugas->uuid, 'nama' => 'Petugas Paket', 'nik' => '3333333333', 'jk' => 'P', 'face_descriptor' => [0.1, 0.2]]);
        $paket = UjianPaket::create(['nama' => 'PAS', 'jenis' => 'pas', 'created_by' => $this->admin->uuid]);

        $this->actingAs($petugas)->get(route('ujian.paket.index'))->assertOk()->assertSee('PAS');
        $this->actingAs($petugas)->get(route('ujian.paket.show', $paket))->assertOk();
        $this->actingAs($petugas)->post(route('ujian.paket.store'), ['nama' => 'PTS', 'jenis' => 'pts'])->assertRedirect();
        $this->actingAs($petugas)->post(route('ujian.paket.ruangan.store', $paket), ['nama' => 'Ruang 1'])->assertRedirect();
        $this->assertDatabaseHas('ujian_ruangan', ['nama' => 'Ruang 1']);
    }

    /** FL 27-12-2026: siswa sedang ujian = ujian tak boleh masuk/keluar paket; setelah selesai boleh lagi. */
    public function test_ujian_tak_bisa_masuk_atau_keluar_paket_selama_siswa_mengerjakan(): void
    {
        $kelas = Kelas::create(['tingkat' => 7, 'kelas' => 'A']);
        $paket = UjianPaket::create(['nama' => 'PAS', 'jenis' => 'pas', 'kebijakan_klien' => 'wajib_shell_android', 'created_by' => $this->admin->uuid]);
        $dasar = ['created_by' => $this->admin->uuid, 'id_pelajaran' => $this->pelajaran->uuid, 'jenis' => 'pas', 'target_nilai' => 'pas', 'durasi_menit' => 60, 'status' => 'published'];
        $anggota = Ujian::create($dasar + ['judul' => 'Anggota', 'id_ujian_paket' => $paket->uuid]);
        $luar = Ujian::create($dasar + ['judul' => 'Luar']);
        $tenang = Ujian::create($dasar + ['judul' => 'Tenang', 'id_ujian_paket' => $paket->uuid]);
        $siswa = User::create(['username' => 'siswa_pindah', 'password' => Hash::make('rahasia123'), 'access' => 'siswa']);
        foreach ([$anggota, $luar] as $u) {
            $uk = \App\Models\UjianKelas::create(['id_ujian' => $u->uuid, 'id_kelas' => $kelas->uuid, 'token_masuk' => '123456']);
            \App\Models\UjianAttempt::create([
                'id_ujian_kelas' => $uk->uuid, 'id_siswa' => $siswa->uuid, 'status' => 'in_progress', 'dikunci' => $u->is($anggota),
                'urutan_soal' => [], 'mulai_pada' => now(), 'batas_waktu_pada' => now()->addHour(),
            ]);
        }
        $form = fn (Ujian $u, ?string $idPaket) => ['judul' => $u->judul . ' baru', 'jenis' => 'pas', 'durasi_menit' => 60, 'mode_skor' => 'rata_rata', 'id_ujian_paket' => $idPaket];
        $this->actingAs($this->admin);

        $this->post(route('ujian.paket.lepasUjian', [$paket, $anggota]))->assertSessionHas('error');
        $this->post(route('ujian.paket.tambahUjian', $paket), ['id_ujian' => $luar->uuid])->assertSessionHas('error');
        $this->delete(route('ujian.paket.destroy', $paket))->assertSessionHas('error');
        $this->post(route('ujian.update', $anggota), $form($anggota, null))->assertSessionHas('error');
        $this->post(route('ujian.update', $luar), $form($luar, $paket->uuid))->assertSessionHas('error');
        $this->assertSame([$paket->uuid, null, 'Anggota'], [$anggota->fresh()->id_ujian_paket, $luar->fresh()->id_ujian_paket, $anggota->fresh()->judul]);
        $this->assertNotNull($paket->fresh());

        // Halaman menjelaskan sebabnya & tak menawarkan aksi yg pasti ditolak.
        $this->get(route('ujian.paket.show', $paket))->assertOk()
            ->assertSee('1 siswa sedang mengerjakan')
            ->assertDontSee(route('ujian.paket.lepasUjian', [$paket, $anggota]))
            ->assertSee(route('ujian.paket.lepasUjian', [$paket, $tenang]));
        $this->get(route('ujian.pengaturan.edit', $anggota))->assertOk()->assertSee('Paket tidak bisa diganti')->assertDontSee('<select name="id_ujian_paket"', false);

        // Pengaturan lain & ujian lain di paket yg sama tak ikut terkunci; Edit Paket tetap boleh.
        $this->post(route('ujian.update', $anggota), $form($anggota, $paket->uuid))->assertSessionHas('success');
        $this->post(route('ujian.paket.lepasUjian', [$paket, $tenang]))->assertSessionHas('success');
        $this->post(route('ujian.paket.update', $paket), ['nama' => 'PAS', 'jenis' => 'pas', 'kebijakan_klien' => 'bebas'])->assertSessionHas('success');

        // Semua selesai → boleh lagi.
        \App\Models\UjianAttempt::query()->update(['status' => 'submitted']);
        $this->post(route('ujian.paket.tambahUjian', $paket), ['id_ujian' => $luar->uuid])->assertSessionHas('success');
        $this->post(route('ujian.paket.lepasUjian', [$paket, $anggota]))->assertSessionHas('success');
        $this->delete(route('ujian.paket.destroy', $paket))->assertSessionHas('success');
        $this->assertNull($paket->fresh());
    }

    /** FL 27-12-2026: hanya admin/pengelola yg menaruh ujian ke paket; ujian buatan guru selalu mandiri. */
    public function test_ujian_baru_guru_tak_bisa_ditaruh_di_paket(): void
    {
        $paket = UjianPaket::create(['nama' => 'PAS Gasal', 'jenis' => 'pas', 'created_by' => $this->admin->uuid]);
        $kelas = Kelas::create(['tingkat' => 7, 'kelas' => 'A']);
        $ngajar = Ngajar::create(['id_guru' => $this->guruA->guru->uuid, 'id_pelajaran' => $this->pelajaran->uuid, 'id_kelas' => $kelas->uuid]);
        $materi = \App\Models\Materi::create(['id_ngajar' => $ngajar->uuid, 'nama' => 'Zat']);
        $tautan = route('ujian.create', ['paket' => $paket->uuid]);

        $this->actingAs($this->guruA);
        $this->get(route('ujian.index', ['paket' => $paket->uuid]))->assertOk()->assertDontSee($tautan)->assertSee('ditambahkan oleh admin');
        $this->get(route('ujian.index', ['paket' => 'none']))->assertOk()->assertSee(route('ujian.create'));
        $this->get($tautan)->assertOk()->assertDontSee('PAS Gasal')->assertDontSee('name="id_ujian_paket"', false);
        $this->post(route('ujian.store'), [
            'id_ujian_paket' => $paket->uuid, 'judul' => 'UH Zat', 'jenis' => 'harian', 'target_nilai' => 'sumatif',
            'id_materi' => $materi->uuid, 'durasi_menit' => 40, 'mode_skor' => 'rata_rata',
        ])->assertRedirect();
        $ujian = Ujian::where('judul', 'UH Zat')->firstOrFail();
        $this->assertNull($ujian->id_ujian_paket);
        // Lewat Pengaturan ujian pun tidak.
        $this->post(route('ujian.update', $ujian), ['id_ujian_paket' => $paket->uuid, 'judul' => 'UH Zat', 'jenis' => 'harian', 'durasi_menit' => 40, 'mode_skor' => 'rata_rata'])->assertSessionHas('success');
        $this->assertNull($ujian->fresh()->id_ujian_paket);

        $this->actingAs($this->admin)->get(route('ujian.index', ['paket' => $paket->uuid]))->assertOk()
            ->assertSee($tautan)->assertSee(route('ujian.paket.show', $paket));
    }

    public function test_siswa_tak_bisa_mengakses_halaman_paket(): void
    {
        $siswaUser = User::create(['username' => 'siswa_paket', 'password' => Hash::make('rahasia123'), 'access' => 'siswa']);
        $this->actingAs($siswaUser)->get(route('ujian.paket.index'))->assertForbidden();
    }

    public function test_admin_bisa_tambah_dan_lepas_ujian_standalone(): void
    {
        $paket = UjianPaket::create(['nama' => 'PAS', 'jenis' => 'pas', 'created_by' => $this->guruA->uuid]);
        $ujian = Ujian::create([
            'id_pelajaran' => $this->pelajaran->uuid, 'created_by' => $this->guruA->uuid,
            'judul' => 'PAS IPA', 'jenis' => 'pas', 'target_nilai' => 'pas', 'durasi_menit' => 60,
        ]);

        $this->actingAs($this->admin)
            ->post(route('ujian.paket.tambahUjian', $paket), ['id_ujian' => $ujian->uuid])
            ->assertRedirect();
        $this->assertSame($paket->uuid, $ujian->fresh()->id_ujian_paket);

        $this->actingAs($this->admin)
            ->post(route('ujian.paket.lepasUjian', [$paket, $ujian]))
            ->assertRedirect();
        $this->assertNull($ujian->fresh()->id_ujian_paket);
    }

    public function test_guru_lain_tak_bisa_tambah_ujian_ke_paket_orang(): void
    {
        $paket = UjianPaket::create(['nama' => 'PAS', 'jenis' => 'pas', 'created_by' => $this->guruA->uuid]);
        $ujianMilikB = Ujian::create([
            'id_pelajaran' => $this->pelajaran->uuid, 'created_by' => $this->guruB->uuid,
            'judul' => 'PAS milik B', 'jenis' => 'pas', 'target_nilai' => 'pas', 'durasi_menit' => 60,
        ]);

        $this->actingAs($this->guruB)
            ->post(route('ujian.paket.tambahUjian', $paket), ['id_ujian' => $ujianMilikB->uuid])
            ->assertForbidden();
        $this->assertNull($ujianMilikB->fresh()->id_ujian_paket);
    }

    public function test_guru_lain_tak_bisa_hapus_atau_update_paket_orang(): void
    {
        $paket = UjianPaket::create(['nama' => 'PAS', 'jenis' => 'pas', 'created_by' => $this->guruA->uuid]);

        $this->actingAs($this->guruB)
            ->post(route('ujian.paket.update', $paket), ['nama' => 'Diubah', 'jenis' => 'pas', 'status' => 'draft'])
            ->assertForbidden();
        $this->actingAs($this->guruB)->delete(route('ujian.paket.destroy', $paket))->assertForbidden();
        $this->assertSame('PAS', $paket->fresh()->nama);
    }

    public function test_hapus_paket_tidak_ikut_menghapus_ujian_anggota(): void
    {
        $paket = UjianPaket::create(['nama' => 'PAS', 'jenis' => 'pas', 'created_by' => $this->guruA->uuid]);
        $ujian = Ujian::create([
            'id_pelajaran' => $this->pelajaran->uuid, 'created_by' => $this->guruA->uuid, 'id_ujian_paket' => $paket->uuid,
            'judul' => 'PAS IPA', 'jenis' => 'pas', 'target_nilai' => 'pas', 'durasi_menit' => 60,
        ]);

        $this->actingAs($this->admin)->delete(route('ujian.paket.destroy', $paket))->assertRedirect();

        $this->assertDatabaseMissing('ujian_paket', ['uuid' => $paket->uuid]);
        $this->assertDatabaseHas('ujians', ['uuid' => $ujian->uuid, 'id_ujian_paket' => null]);
    }

    public function test_halaman_index_dan_show_render_tanpa_error(): void
    {
        $semester = Semester::create(['semester' => 1, 'tahun' => '2026/2027', 'aktif' => true]);
        $paket = UjianPaket::create(['nama' => 'PAS', 'jenis' => 'pas', 'id_semester' => $semester->id, 'created_by' => $this->guruA->uuid]);
        Ujian::create([
            'id_pelajaran' => $this->pelajaran->uuid, 'created_by' => $this->guruA->uuid, 'id_ujian_paket' => $paket->uuid,
            'judul' => 'PAS IPA', 'jenis' => 'pas', 'target_nilai' => 'pas', 'durasi_menit' => 60,
        ]);

        $this->actingAs($this->admin)->get(route('ujian.paket.index'))->assertOk()->assertSee('PAS');
        $this->actingAs($this->admin)->get(route('ujian.paket.show', $paket))->assertOk()->assertSee('PAS IPA');
        $this->actingAs($this->admin)->get(route('ujian.paket.create'))->assertOk();
    }

    public function test_admin_bisa_kelola_paket_milik_siapapun(): void
    {
        $paket = UjianPaket::create(['nama' => 'PAS', 'jenis' => 'pas', 'created_by' => $this->guruA->uuid]);

        $this->actingAs($this->admin)
            ->post(route('ujian.paket.update', $paket), ['nama' => 'PAS (diedit admin)', 'jenis' => 'pas', 'status' => 'berjalan'])
            ->assertRedirect();
        $this->assertSame('PAS (diedit admin)', $paket->fresh()->nama);
    }

    public function test_status_paket_otomatis_menyesuaikan_tanggal(): void
    {
        // 1. Tanggal mulai belum tiba -> draft
        $paketMasaDepan = UjianPaket::create([
            'nama'            => 'PAS Masa Depan',
            'jenis'           => 'pas',
            'created_by'      => $this->guruA->uuid,
            'tanggal_mulai'   => now()->addDays(5)->toDateString(),
            'tanggal_selesai' => now()->addDays(10)->toDateString(),
        ]);
        $this->assertSame('draft', $paketMasaDepan->status);
        $this->assertSame('Draf', $paketMasaDepan->statusLabel());

        // 2. Hari ini dalam rentang tanggal -> berjalan
        $paketBerjalan = UjianPaket::create([
            'nama'            => 'PAS Sedang Berjalan',
            'jenis'           => 'pas',
            'created_by'      => $this->guruA->uuid,
            'tanggal_mulai'   => now()->subDays(2)->toDateString(),
            'tanggal_selesai' => now()->addDays(3)->toDateString(),
        ]);
        $this->assertSame('berjalan', $paketBerjalan->status);
        $this->assertSame('Berjalan', $paketBerjalan->statusLabel());

        // 3. Tanggal selesai sudah lewat -> selesai
        $paketLampau = UjianPaket::create([
            'nama'            => 'PAS Masa Lalu',
            'jenis'           => 'pas',
            'created_by'      => $this->guruA->uuid,
            'tanggal_mulai'   => now()->subDays(10)->toDateString(),
            'tanggal_selesai' => now()->subDays(2)->toDateString(),
        ]);
        $this->assertSame('selesai', $paketLampau->status);
        $this->assertSame('Selesai', $paketLampau->statusLabel());
    }

    public function test_tombol_tambah_ujian_dan_form_create_membawa_parameter_paket(): void
    {
        $paket = UjianPaket::create([
            'nama'       => 'PAS Ganjil 2026',
            'jenis'      => 'pas',
            'created_by' => $this->admin->uuid,
        ]);

        // Cek link di ujian.index saat paket aktif
        $resIndex = $this->actingAs($this->admin)->get(route('ujian.index', ['paket' => $paket->uuid]));
        $resIndex->assertOk();
        $resIndex->assertSee(route('ujian.create', ['paket' => $paket->uuid]));

        // Cek halaman create ujian dengan parameter paket
        $resCreate = $this->actingAs($this->admin)->get(route('ujian.create', ['paket' => $paket->uuid]));
        $resCreate->assertOk();
        $resCreate->assertSee('PAS Ganjil 2026');
        $resCreate->assertSee('Paket Ujian Aktif');
        $resCreate->assertSee($paket->uuid);
    }

    public function test_store_ujian_dengan_id_ujian_paket_langsung_terhubung_ke_paket(): void
    {
        $paket = UjianPaket::create([
            'nama'       => 'PTS Ganjil 2026',
            'jenis'      => 'pts',
            'created_by' => $this->admin->uuid,
        ]);

        $kelas = Kelas::create(['tingkat' => 7, 'kelas' => 'A']);
        $guru = Guru::where('id_login', $this->guruA->uuid)->first();
        Ngajar::create([
            'id_guru'      => $guru->uuid,
            'id_pelajaran' => $this->pelajaran->uuid,
            'id_kelas'     => $kelas->uuid,
        ]);

        $resStore = $this->actingAs($this->admin)->post(route('ujian.store'), [
            'id_ujian_paket'       => $paket->uuid,
            'judul'                => 'PTS IPA Kelas 7',
            'jenis'                => 'pts',
            'target_nilai'         => 'pts',
            'id_pelajaran'         => $this->pelajaran->uuid,
            'id_kelas'             => [$kelas->uuid],
            'durasi_menit'         => 90,
            'mode_skor'            => 'rata_rata',
            'acak_soal'            => 1,
            'acak_opsi'            => 1,
            'tampilkan_pembahasan' => 0,
        ]);

        $resStore->assertRedirect();

        $ujian = Ujian::where('judul', 'PTS IPA Kelas 7')->first();
        $this->assertNotNull($ujian);
        $this->assertSame($paket->uuid, $ujian->id_ujian_paket);
        $this->assertSame('PTS Ganjil 2026', $ujian->paket->nama);
    }

    public function test_hapus_ujian_otomatis_menghapus_jadwal_terkait_di_paket(): void
    {
        $paket = UjianPaket::create(['nama' => 'PAS', 'jenis' => 'pas', 'created_by' => $this->admin->uuid]);
        $ujian = Ujian::create([
            'id_pelajaran' => $this->pelajaran->uuid,
            'id_ujian_paket' => $paket->uuid,
            'created_by' => $this->admin->uuid,
            'judul' => 'PAS IPA',
            'jenis' => 'pas',
            'target_nilai' => 'pas',
            'durasi_menit' => 60,
            'status' => 'draft',
        ]);

        $jadwal = UjianJadwal::create([
            'id_ujian_paket' => $paket->uuid,
            'id_ujian' => $ujian->uuid,
            'tanggal' => '2026-11-20',
            'jam_mulai' => '08:00',
            'jam_selesai' => '09:30',
        ]);

        $this->assertDatabaseHas('ujian_jadwal', ['uuid' => $jadwal->uuid]);

        // Hapus ujian
        $ujian->delete();

        // Jadwal harus ikut terhapus dari tabel ujian_jadwal
        $this->assertDatabaseMissing('ujian_jadwal', ['uuid' => $jadwal->uuid]);
    }

    public function test_lepas_ujian_otomatis_menghapus_jadwal_terkait_di_paket(): void
    {
        $paket = UjianPaket::create(['nama' => 'PAS', 'jenis' => 'pas', 'created_by' => $this->admin->uuid]);
        $ujian = Ujian::create([
            'id_pelajaran' => $this->pelajaran->uuid,
            'id_ujian_paket' => $paket->uuid,
            'created_by' => $this->admin->uuid,
            'judul' => 'PAS IPA',
            'jenis' => 'pas',
            'target_nilai' => 'pas',
            'durasi_menit' => 60,
        ]);

        $jadwal = UjianJadwal::create([
            'id_ujian_paket' => $paket->uuid,
            'id_ujian' => $ujian->uuid,
            'tanggal' => '2026-11-20',
            'jam_mulai' => '08:00',
            'jam_selesai' => '09:30',
        ]);

        $this->actingAs($this->admin)
            ->post(route('ujian.paket.lepasUjian', [$paket, $ujian]))
            ->assertRedirect();

        $this->assertNull($ujian->fresh()->id_ujian_paket);
        $this->assertDatabaseMissing('ujian_jadwal', ['uuid' => $jadwal->uuid]);
    }

    public function test_jadwal_dengan_ujian_terhapus_tetap_bisa_dihapus_tanpa_error(): void
    {
        $paket = UjianPaket::create(['nama' => 'PAS', 'jenis' => 'pas', 'created_by' => $this->admin->uuid]);
        $ujian = Ujian::create([
            'id_pelajaran' => $this->pelajaran->uuid,
            'id_ujian_paket' => $paket->uuid,
            'created_by' => $this->admin->uuid,
            'judul' => 'PAS IPA',
            'jenis' => 'pas',
            'target_nilai' => 'pas',
            'durasi_menit' => 60,
        ]);

        // Buat jadwal secara manual dengan query builder agar simulasi data lama yang tidak ke-trigger deleting hook
        $jadwalUuid = (string) \Illuminate\Support\Str::uuid();
        \Illuminate\Support\Facades\DB::table('ujian_jadwal')->insert([
            'uuid' => $jadwalUuid,
            'id_ujian_paket' => $paket->uuid,
            'id_ujian' => $ujian->uuid,
            'tanggal' => '2026-11-20',
            'jam_mulai' => '08:00',
            'jam_selesai' => '09:30',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Simulasikan ujian sudah di-soft-delete sebelumnya secara langsung di database
        \Illuminate\Support\Facades\DB::table('ujians')
            ->where('uuid', $ujian->uuid)
            ->update(['deleted_at' => now()]);

        $jadwal = UjianJadwal::findOrFail($jadwalUuid);

        // Hapus jadwal via controller destroy
        $res = $this->actingAs($this->admin)
            ->delete(route('ujian.paket.jadwal.destroy', [$paket, $jadwal]));

        $res->assertRedirect();
        $this->assertDatabaseMissing('ujian_jadwal', ['uuid' => $jadwalUuid]);
    }

    public function test_halaman_show_paket_otomatis_membersihkan_jadwal_yatim(): void
    {
        $paket = UjianPaket::create(['nama' => 'PAS', 'jenis' => 'pas', 'created_by' => $this->admin->uuid]);
        $ujian = Ujian::create([
            'id_pelajaran' => $this->pelajaran->uuid,
            'id_ujian_paket' => $paket->uuid,
            'created_by' => $this->admin->uuid,
            'judul' => 'PAS IPA',
            'jenis' => 'pas',
            'target_nilai' => 'pas',
            'durasi_menit' => 60,
        ]);

        $jadwalUuid = (string) \Illuminate\Support\Str::uuid();
        \Illuminate\Support\Facades\DB::table('ujian_jadwal')->insert([
            'uuid' => $jadwalUuid,
            'id_ujian_paket' => $paket->uuid,
            'id_ujian' => $ujian->uuid,
            'tanggal' => '2026-11-20',
            'jam_mulai' => '08:00',
            'jam_selesai' => '09:30',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Ujian di-soft-delete langsung
        \Illuminate\Support\Facades\DB::table('ujians')
            ->where('uuid', $ujian->uuid)
            ->update(['deleted_at' => now()]);

        // Buka halaman show paket
        $res = $this->actingAs($this->admin)->get(route('ujian.paket.show', $paket));
        $res->assertOk();

        // Jadwal yatim otomatis dibersihkan
        $this->assertDatabaseMissing('ujian_jadwal', ['uuid' => $jadwalUuid]);
    }
}
