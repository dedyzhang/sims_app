<?php

namespace Tests\Feature;

use App\Models\Kelas;
use App\Models\Pelajaran;
use App\Models\Siswa;
use App\Models\Ujian;
use App\Models\UjianAttempt;
use App\Models\UjianKelas;
use App\Models\UjianSoal;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Pencegahan bug PAS019 (FL 01-12-2026): soal ujian TIDAK boleh diubah/ditambah/dihapus/diimpor
 * selama ada siswa yg sedang/sudah mengerjakan (attempt in_progress/submitted/dinilai) — walau
 * ujiannya dikembalikan ke draf. Mengedit soal mengganti teks pasangan & uuid opsi, sehingga
 * jawaban yg sudah tersimpan tak cocok lagi. Attempt yg DIBATALKAN (reset guru) tak mengunci.
 */
class UjianSoalTerkunciPengerjaanTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private Ujian $ujian;
    private UjianKelas $ujianKelas;
    private UjianSoal $soal;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::create(['username' => 'admin_kunci_soal', 'password' => Hash::make('rahasia123'), 'access' => 'admin']);
        $kelas = Kelas::create(['tingkat' => 8, 'kelas' => 'X']);
        // Draf: kunci "terbit/ditutup" yg lama TIDAK berlaku — yg diuji di sini kunci "sudah dikerjakan".
        $this->ujian = Ujian::create([
            'id_pelajaran' => Pelajaran::create(['nama' => 'IPS Kunci', 'kkm' => 75])->uuid,
            'created_by' => $this->admin->uuid, 'judul' => 'PAS Dummy Kunci', 'jenis' => 'pas',
            'target_nilai' => 'pas', 'durasi_menit' => 60, 'status' => 'draft',
        ]);
        $this->ujianKelas = UjianKelas::create(['id_ujian' => $this->ujian->uuid, 'id_kelas' => $kelas->uuid, 'token_masuk' => 'KNC001']);
        $this->soal = UjianSoal::create([
            'id_ujian' => $this->ujian->uuid, 'tipe' => 'match', 'teks_soal' => 'Teks asli', 'poin' => 1, 'urutan' => 1,
            'meta' => ['pairs' => [['left' => 'A', 'right' => '1'], ['left' => 'B', 'right' => '2']]], 'skor_mode' => 'proporsional',
        ]);
        $siswaUser = User::create(['username' => 'siswa_kunci_soal', 'password' => Hash::make('rahasia123'), 'access' => 'siswa']);
        Siswa::create(['id_login' => $siswaUser->uuid, 'id_kelas' => $kelas->uuid, 'nama' => 'Siswa Kunci', 'nis' => '9911', 'jk' => 'L', 'face_descriptor' => [0.1, 0.2]]);
        $this->siswaUser = $siswaUser;
    }

    private User $siswaUser;

    private function buatAttempt(string $status): void
    {
        UjianAttempt::create(['id_ujian_kelas' => $this->ujianKelas->uuid, 'id_siswa' => $this->siswaUser->uuid, 'urutan_soal' => [], 'urutan_opsi' => [], 'status' => $status]);
    }

    private function dataSoal(string $teks): array
    {
        return ['tipe' => 'match', 'teks_soal' => $teks, 'poin' => 1, 'skor_mode' => 'proporsional', 'pasangan' => [['kiri' => 'A', 'kanan' => '1'], ['kiri' => 'B', 'kanan' => '2']]];
    }

    public function test_edit_soal_ditolak_selama_ada_attempt_in_progress_submitted_dinilai(): void
    {
        foreach ([UjianAttempt::STATUS_IN_PROGRESS, UjianAttempt::STATUS_SUBMITTED, UjianAttempt::STATUS_DINILAI] as $status) {
            UjianAttempt::query()->delete();
            $this->buatAttempt($status);

            $this->actingAs($this->admin)
                ->post(route('ujian.soal.update', [$this->ujian, $this->soal]), $this->dataSoal('Teks diubah'))
                ->assertRedirect()
                ->assertSessionHas('error', fn ($pesan) => str_contains($pesan, 'sudah ada siswa yang mengerjakan'));

            $this->assertSame('Teks asli', $this->soal->fresh()->teks_soal, "Status $status harus mengunci soal.");
        }
    }

    public function test_tambah_hapus_impor_salin_sisip_ditolak_saat_ada_attempt(): void
    {
        $this->buatAttempt(UjianAttempt::STATUS_IN_PROGRESS);
        $this->actingAs($this->admin);

        $this->post(route('ujian.soal.store', $this->ujian), $this->dataSoal('Soal baru'))->assertSessionHas('error');
        $this->delete(route('ujian.soal.destroy', [$this->ujian, $this->soal]))->assertSessionHas('error');
        // Ditolak SEBELUM validasi berkas — guru langsung dapat alasan yg benar, bukan "pilih berkas".
        $this->post(route('ujian.soal.import', $this->ujian), [])->assertSessionHas('error')->assertSessionDoesntHaveErrors('file');
        $this->post(route('ujian.soal.salin', $this->ujian), [])->assertSessionHas('error');
        $this->post(route('ujian.soal.sisipkanBank', $this->ujian), [])->assertSessionHas('error');

        $this->assertSame(1, UjianSoal::where('id_ujian', $this->ujian->uuid)->count());
        $this->assertSame('Teks asli', $this->soal->fresh()->teks_soal);
    }

    public function test_permintaan_json_mendapat_422_dgn_pesan(): void
    {
        $this->buatAttempt(UjianAttempt::STATUS_SUBMITTED);

        $this->actingAs($this->admin)
            ->postJson(route('ujian.soal.update', [$this->ujian, $this->soal]), $this->dataSoal('Teks diubah'))
            ->assertStatus(422)
            ->assertJsonFragment(['message' => \App\Http\Controllers\UjianSoalController::PESAN_SOAL_TERKUNCI]);
    }

    public function test_attempt_dibatalkan_tidak_mengunci_soal(): void
    {
        $this->buatAttempt(UjianAttempt::STATUS_DIBATALKAN);

        $this->actingAs($this->admin)
            ->post(route('ujian.soal.update', [$this->ujian, $this->soal]), $this->dataSoal('Teks diubah'))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame('Teks diubah', $this->soal->fresh()->teks_soal);
    }

    public function test_halaman_edit_menampilkan_peringatan_soal_terkunci(): void
    {
        $this->actingAs($this->admin)->get(route('ujian.edit', $this->ujian))->assertOk()->assertDontSee('Soal terkunci');

        $this->buatAttempt(UjianAttempt::STATUS_IN_PROGRESS);
        $this->actingAs($this->admin)->get(route('ujian.edit', $this->ujian))->assertOk()->assertSee('Soal terkunci');
    }
}
