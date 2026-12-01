<?php

namespace Tests\Feature;

use App\Models\Guru;
use App\Models\Kelas;
use App\Models\Ngajar;
use App\Models\Pelajaran;
use App\Models\RolePermission;
use App\Models\Siswa;
use App\Models\Ujian;
use App\Models\UjianAttempt;
use App\Models\UjianKelas;
use App\Models\UjianPaket;
use App\Models\UjianSoal;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Permintaan FL 01-12-2026 (menggantikan kunci "soal terkunci bila sudah dikerjakan"):
 * - Soal kembali bisa diedit selama ujian berstatus DRAF (tutup → buka kembali → edit), walau
 *   sudah ada siswa yg mengerjakan — cukup PERINGATAN, bukan blokir.
 * - Terbitkan / tutup / buka kembali ujian PAS/PTS/UAS (atau ujian dalam paket non-harian)
 *   HANYA admin & peran yg diberi izin ujian (manage_ujian). Guru biasa hanya utk ujian HARIAN.
 */
class UjianStatusAksesTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $guruUser;
    private Pelajaran $pelajaran;
    private Kelas $kelas;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::create(['username' => 'admin_status', 'password' => Hash::make('rahasia123'), 'access' => 'admin']);
        $this->guruUser = User::create(['username' => 'guru_status', 'password' => Hash::make('rahasia123'), 'access' => 'guru']);
        $guru = Guru::create(['id_login' => $this->guruUser->uuid, 'nama' => 'Guru Status', 'nik' => '9700000001', 'jk' => 'L', 'face_descriptor' => [0.1, 0.2]]);
        $this->pelajaran = Pelajaran::create(['nama' => 'Kimia Status', 'kkm' => 75]);
        $this->kelas = Kelas::create(['tingkat' => 12, 'kelas' => 'S']);
        Ngajar::create(['id_guru' => $guru->uuid, 'id_pelajaran' => $this->pelajaran->uuid, 'id_kelas' => $this->kelas->uuid]);
    }

    /** Ujian siap terbit (punya soal & kelas). Guru = pengampu lewat Ngajar (bukan pembuat). */
    private function ujian(string $jenis, string $status = 'draft', ?UjianPaket $paket = null): Ujian
    {
        $ujian = Ujian::create([
            'id_pelajaran' => $this->pelajaran->uuid, 'created_by' => $this->admin->uuid,
            'id_ujian_paket' => $paket?->uuid, 'judul' => strtoupper($jenis) . ' Kimia', 'jenis' => $jenis,
            'target_nilai' => $jenis === 'harian' ? 'harian' : $jenis, 'durasi_menit' => 60, 'status' => $status,
        ]);
        UjianSoal::create(['id_ujian' => $ujian->uuid, 'tipe' => 'essay', 'teks_soal' => 'Teks asli', 'poin' => 1, 'urutan' => 1]);
        UjianKelas::create(['id_ujian' => $ujian->uuid, 'id_kelas' => $this->kelas->uuid, 'token_masuk' => 'T' . strtoupper(substr(md5($ujian->uuid), 0, 6))]);

        return $ujian;
    }

    /** Coba terbitkan → tutup → buka kembali; kembalikan status akhir tiap langkah. */
    private function cobaSiklusStatus(User $user, Ujian $ujian): array
    {
        $hasil = [];
        $ujian->update(['status' => 'draft']);
        $hasil['publish'] = $this->actingAs($user)->post(route('ujian.publish', $ujian))->getStatusCode();
        $ujian->update(['status' => 'published']);
        $hasil['close'] = $this->actingAs($user)->post(route('ujian.close', $ujian))->getStatusCode();
        $ujian->update(['status' => 'closed']);
        $hasil['reopen'] = $this->actingAs($user)->post(route('ujian.reopen', $ujian))->getStatusCode();

        return $hasil;
    }

    // ── Edit soal: kembali seperti dulu (draf = boleh) ─────────────────────────

    public function test_draf_yang_sudah_dikerjakan_tetap_bisa_diedit_dgn_peringatan(): void
    {
        $ujian = $this->ujian('pas');
        $soal = $ujian->soal()->first();
        $siswaUser = User::create(['username' => 'siswa_status', 'password' => Hash::make('rahasia123'), 'access' => 'siswa']);
        Siswa::create(['id_login' => $siswaUser->uuid, 'id_kelas' => $this->kelas->uuid, 'nama' => 'Siswa Status', 'nis' => '9701', 'jk' => 'L', 'face_descriptor' => [0.1, 0.2]]);
        UjianAttempt::create(['id_ujian_kelas' => $ujian->kelas()->value('uuid'), 'id_siswa' => $siswaUser->uuid, 'urutan_soal' => [], 'urutan_opsi' => [], 'status' => UjianAttempt::STATUS_DINILAI]);

        $this->actingAs($this->admin)->get(route('ujian.edit', $ujian))
            ->assertOk()
            ->assertSee('sudah ada siswa yang mengerjakan')
            ->assertSee(route('ujian.soal.update', [$ujian, $soal]), false);   // form edit TETAP ada

        $this->actingAs($this->admin)
            ->post(route('ujian.soal.update', [$ujian, $soal]), ['tipe' => 'essay', 'teks_soal' => 'Teks diperbaiki', 'poin' => 1])
            ->assertRedirect()->assertSessionHas('success');
        $this->assertSame('Teks diperbaiki', $soal->fresh()->teks_soal);
    }

    public function test_ujian_terbit_tetap_tidak_bisa_diedit(): void
    {
        $ujian = $this->ujian('harian', 'published');
        $soal = $ujian->soal()->first();

        $this->actingAs($this->admin)
            ->post(route('ujian.soal.update', [$ujian, $soal]), ['tipe' => 'essay', 'teks_soal' => 'Teks diubah', 'poin' => 1])
            ->assertStatus(422);
        $this->assertSame('Teks asli', $soal->fresh()->teks_soal);
    }

    // ── Terbitkan / tutup / buka kembali ───────────────────────────────────────

    public function test_guru_bisa_terbit_tutup_buka_kembali_ujian_harian(): void
    {
        $ujian = $this->ujian('harian');

        $this->assertSame(['publish' => 302, 'close' => 302, 'reopen' => 302], $this->cobaSiklusStatus($this->guruUser, $ujian));
        $this->assertSame('draft', $ujian->fresh()->status, 'Buka kembali → draf (soal bisa diedit lagi).');
    }

    public function test_guru_tidak_bisa_ubah_status_ujian_pts_pas_uas(): void
    {
        foreach (['pts', 'pas', 'uas'] as $jenis) {
            $ujian = $this->ujian($jenis);
            $this->assertSame(['publish' => 403, 'close' => 403, 'reopen' => 403], $this->cobaSiklusStatus($this->guruUser, $ujian), "Jenis $jenis");
            $this->assertSame('closed', $ujian->fresh()->status, "Status $jenis tak boleh diubah guru.");
        }
    }

    public function test_ujian_harian_di_dalam_paket_pas_khusus_admin(): void
    {
        $paket = UjianPaket::create(['nama' => 'PAS Ganjil', 'jenis' => 'pas', 'created_by' => $this->admin->uuid]);
        $ujian = $this->ujian('harian', 'draft', $paket);

        $this->assertSame(['publish' => 403, 'close' => 403, 'reopen' => 403], $this->cobaSiklusStatus($this->guruUser, $ujian));
    }

    public function test_admin_bisa_ubah_status_ujian_pas(): void
    {
        $paket = UjianPaket::create(['nama' => 'PAS Ganjil', 'jenis' => 'pas', 'created_by' => $this->admin->uuid]);
        $ujian = $this->ujian('pas', 'draft', $paket);

        $this->assertSame(['publish' => 302, 'close' => 302, 'reopen' => 302], $this->cobaSiklusStatus($this->admin, $ujian));
        $this->assertSame('draft', $ujian->fresh()->status);
    }

    /** Revisi FL 01-12-2026: peran yg diberi izin ujian (manage_ujian) di Pengaturan (mis. kurikulum) SETARA admin. */
    public function test_pemegang_izin_manage_ujian_bisa_ubah_status_semua_jenis(): void
    {
        RolePermission::create(['role' => 'kurikulum', 'permission' => 'manage_ujian']);
        $kurikulum = User::create(['username' => 'kurikulum_status', 'password' => Hash::make('rahasia123'), 'access' => 'kurikulum']);

        $this->assertSame(['publish' => 302, 'close' => 302, 'reopen' => 302], $this->cobaSiklusStatus($kurikulum, $this->ujian('pas')));
        $this->assertSame(['publish' => 302, 'close' => 302, 'reopen' => 302], $this->cobaSiklusStatus($kurikulum, $this->ujian('harian')));

        $paket = UjianPaket::create(['nama' => 'PTS Ganjil', 'jenis' => 'pts', 'created_by' => $this->admin->uuid]);
        $ujianPaket = $this->ujian('pts', 'draft', $paket);
        $this->actingAs($kurikulum)->post(route('ujian.paket.publishAll', $paket))->assertRedirect();
        $this->assertSame('published', $ujianPaket->fresh()->status);
    }

    /** Peran yg SAMA tanpa izin ujian tetap ditolak utk PTS/PAS/UAS. */
    public function test_peran_tanpa_izin_ujian_tetap_ditolak_utk_pas(): void
    {
        $kurikulum = User::create(['username' => 'kurikulum_tanpa_izin', 'password' => Hash::make('rahasia123'), 'access' => 'kurikulum']);
        Guru::create(['id_login' => $kurikulum->uuid, 'nama' => 'Kurikulum Tanpa Izin', 'nik' => '9700000002', 'jk' => 'P', 'face_descriptor' => [0.1, 0.2]]);

        $this->assertSame(['publish' => 403, 'close' => 403, 'reopen' => 403], $this->cobaSiklusStatus($kurikulum, $this->ujian('pas')));
    }

    public function test_terbitkan_semua_paket_pas_khusus_admin(): void
    {
        $paket = UjianPaket::create(['nama' => 'PAS Ganjil', 'jenis' => 'pas', 'created_by' => $this->guruUser->uuid]);
        $ujian = $this->ujian('pas', 'draft', $paket);

        $this->actingAs($this->guruUser)->post(route('ujian.paket.publishAll', $paket))->assertForbidden();
        $this->assertSame('draft', $ujian->fresh()->status);

        $this->actingAs($this->admin)->post(route('ujian.paket.publishAll', $paket))->assertRedirect();
        $this->assertSame('published', $ujian->fresh()->status);
    }

    public function test_tombol_status_disembunyikan_dari_guru_pada_ujian_pas(): void
    {
        $pas = $this->ujian('pas');
        $this->actingAs($this->guruUser)->get(route('ujian.show', $pas))
            ->assertOk()
            ->assertDontSee(route('ujian.publish', $pas), false)
            ->assertSee('hanya bisa diubah admin');

        $harian = $this->ujian('harian');
        $this->actingAs($this->guruUser)->get(route('ujian.show', $harian))
            ->assertOk()
            ->assertSee(route('ujian.publish', $harian), false)
            ->assertDontSee('hanya bisa diubah admin');
    }
}
