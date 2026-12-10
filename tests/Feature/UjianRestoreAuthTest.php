<?php

namespace Tests\Feature;

use App\Models\Guru;
use App\Models\Kelas;
use App\Models\Pelajaran;
use App\Models\Siswa;
use App\Models\Ujian;
use App\Models\UjianAttempt;
use App\Models\UjianKelas;
use App\Models\User;
use App\Support\ModeUjian;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Regression guard celah CRITICAL: POST /ujian/restore dulu tanpa cek izin, sehingga siswa
 * bisa me-restore JSON buatannya sendiri dan menimpa total_skor/status attempt miliknya.
 * Kini restore hanya untuk admin / pemegang manage_ujian; test ini menjaga celah tetap tertutup
 * dan memastikan restore sah oleh admin tetap berfungsi.
 *
 * Semua data dummy, DB sqlite testing + RefreshDatabase.
 */
class UjianRestoreAuthTest extends TestCase
{
    use RefreshDatabase;

    private User $siswaUser;
    private User $guruUser;
    private User $adminUser;
    private Ujian $ujian;
    private UjianKelas $ujianKelas;
    private UjianAttempt $attempt;

    protected function setUp(): void
    {
        parent::setUp();

        $pelajaran = Pelajaran::create(['nama' => 'Matematika Dummy', 'kkm' => 75]);
        $kelas = Kelas::create(['tingkat' => 9, 'kelas' => 'Z']);

        $this->adminUser = User::create([
            'username' => 'admin_restore_dummy',
            'password' => Hash::make('password'),
            'access'   => 'admin',
        ]);

        $guruUser = $this->guruUser = User::create([
            'username' => 'guru_restore_dummy',
            'password' => Hash::make('password'),
            'access'   => 'guru',
        ]);
        Guru::create([
            'id_login'        => $guruUser->uuid,
            'nama'            => 'Guru Dummy',
            'nik'             => '0000000001',
            'jk'              => 'L',
            'face_descriptor' => [0.1, 0.2],
        ]);

        $this->siswaUser = User::create([
            'username' => 'siswa_restore_dummy',
            'password' => Hash::make('password'),
            'access'   => 'siswa',
        ]);
        Siswa::create([
            'id_login'        => $this->siswaUser->uuid,
            'id_kelas'        => $kelas->uuid,
            'nama'            => 'Siswa Dummy',
            'nis'             => '000001',
            'jk'              => 'L',
            'face_descriptor' => [0.1, 0.2],
        ]);

        $this->ujian = Ujian::create([
            'id_pelajaran' => $pelajaran->uuid,
            'created_by'   => $guruUser->uuid,
            'judul'        => 'Ujian Dummy Restore',
            'jenis'        => 'pts',
            'target_nilai' => 'pts',
            'durasi_menit' => 60,
            'status'       => 'published',
        ]);

        $this->ujianKelas = UjianKelas::create([
            'id_ujian'    => $this->ujian->uuid,
            'id_kelas'    => $kelas->uuid,
            'token_masuk' => 'TOKENDUMMY',
        ]);

        $this->attempt = UjianAttempt::create([
            'id_ujian_kelas' => $this->ujianKelas->uuid,
            'id_siswa'       => $this->siswaUser->uuid,
            'urutan_soal'    => [],
            'urutan_opsi'    => [],
            'status'         => 'in_progress',
            'total_skor'     => 0,
        ]);
    }

    protected function tearDown(): void
    {
        ModeUjian::nonaktifkan();
        Cache::flush();
        parent::tearDown();
    }

    /** JSON backup palsu: ujian & attempt yang sama, nilai dinaikkan jadi 100/dinilai. */
    private function payloadPalsu(int $skor = 100): UploadedFile
    {
        $json = json_encode([
            'uuid'  => $this->ujian->uuid,
            'kelas' => [[
                'uuid'     => $this->ujianKelas->uuid,
                'id_ujian' => $this->ujian->uuid,
                'id_kelas' => $this->ujianKelas->id_kelas,
                'attempts' => [[
                    'uuid'           => $this->attempt->uuid,
                    'id_ujian_kelas' => $this->ujianKelas->uuid,
                    'id_siswa'       => $this->siswaUser->uuid,
                    'total_skor'     => $skor,
                    'status'         => 'dinilai',
                ]],
            ]],
        ]);

        return UploadedFile::fake()->createWithContent('backup.json', $json);
    }

    private function cetak(string $label, $response): void
    {
        $fresh = $this->attempt->fresh();
        fwrite(STDERR, sprintf(
            "\n[%s] HTTP %d | Location: %s | attempt sesudah: total_skor=%s, status=%s\n",
            $label,
            $response->getStatusCode(),
            $response->headers->get('Location') ?? '-',
            $fresh->total_skor,
            $fresh->status,
        ));
    }

    private function assertNilaiTidakBerubah(): void
    {
        $fresh = $this->attempt->fresh();
        $this->assertEquals(0, (float) $fresh->total_skor);
        $this->assertSame('in_progress', $fresh->status);
    }

    /** Test A — siswa ditolak 403, nilai tetap 0/in_progress (menjaga celah tertutup). */
    public function test_a_siswa_ditolak_restore(): void
    {
        $response = $this->actingAs($this->siswaUser)->post(route('ujian.restore'), [
            'password'    => 'password',
            'backup_file' => $this->payloadPalsu(),
        ]);

        $this->cetak('A siswa', $response);

        $response->assertForbidden();
        $this->assertNilaiTidakBerubah();
    }

    /** Test B — siswa + Mode Ujian aktif tetap ditolak, nilai tetap 0/in_progress. */
    public function test_b_siswa_ditolak_restore_saat_mode_ujian_aktif(): void
    {
        ModeUjian::aktifkan();
        $this->assertTrue(ModeUjian::aktif());

        $response = $this->actingAs($this->siswaUser)->post(route('ujian.restore'), [
            'password'    => 'password',
            'backup_file' => $this->payloadPalsu(),
        ]);

        $this->cetak('B siswa + Mode Ujian', $response);

        $response->assertForbidden();
        $this->assertNilaiTidakBerubah();
    }

    /** Test C — kontrol: backup() punya authorize('manage'), siswa harus 403. */
    public function test_c_kontrol_siswa_ditolak_di_backup(): void
    {
        $response = $this->actingAs($this->siswaUser)->post(route('ujian.backup', $this->ujian), [
            'password' => 'password',
        ]);

        $this->cetak('C backup (kontrol)', $response);

        $response->assertForbidden();
    }

    /** Test D — guru biasa (pembuat ujian, tanpa manage_ujian) ditolak 403. */
    public function test_d_guru_pembuat_ujian_ditolak_restore(): void
    {
        $this->assertSame($this->guruUser->uuid, $this->ujian->created_by);
        $this->assertFalse($this->guruUser->canAccess('manage_ujian'));

        $response = $this->actingAs($this->guruUser)->post(route('ujian.restore'), [
            'password'    => 'password',
            'backup_file' => $this->payloadPalsu(),
        ]);

        $this->cetak('D guru pembuat', $response);

        $response->assertForbidden();
        $this->assertNilaiTidakBerubah();
    }

    /** Test E — admin dengan password benar + JSON valid tetap bisa restore. */
    public function test_e_admin_bisa_restore(): void
    {
        $response = $this->actingAs($this->adminUser)->post(route('ujian.restore'), [
            'password'    => 'password',
            'backup_file' => $this->payloadPalsu(85),
        ]);

        $this->cetak('E admin', $response);

        $response->assertRedirect(route('ujian.index'));
        $response->assertSessionHas('success');
        $fresh = $this->attempt->fresh();
        $this->assertEquals(85, (float) $fresh->total_skor);
        $this->assertSame('dinilai', $fresh->status);
    }

    /**
     * Test E2 — round-trip nyata: admin backup() lalu attempt dihapus, restore memulihkan
     * attempt dengan uuid & nilai yang sama.
     */
    public function test_e2_admin_round_trip_backup_lalu_restore_memulihkan_attempt_terhapus(): void
    {
        $this->attempt->update(['total_skor' => 77, 'status' => 'dinilai']);

        $backup = $this->actingAs($this->adminUser)->post(route('ujian.backup', $this->ujian), [
            'password' => 'password',
        ]);
        $backup->assertOk();
        $json = $backup->streamedContent();
        $this->assertStringContainsString($this->attempt->uuid, $json);

        $uuid = $this->attempt->uuid;
        UjianAttempt::whereKey($uuid)->delete();
        $this->assertNull(UjianAttempt::find($uuid));

        $response = $this->actingAs($this->adminUser)->post(route('ujian.restore'), [
            'password'    => 'password',
            'backup_file' => UploadedFile::fake()->createWithContent('backup.json', $json),
        ]);

        $this->cetak('E2 admin round-trip', $response);

        $response->assertRedirect(route('ujian.index'));
        $response->assertSessionHas('success');
        $pulih = UjianAttempt::find($uuid);
        $this->assertNotNull($pulih, 'Attempt dengan uuid asli harus pulih.');
        $this->assertEquals(77, (float) $pulih->total_skor);
        $this->assertSame('dinilai', $pulih->status);
    }
}
