<?php

namespace Tests\Feature;

use App\Models\Kelas;
use App\Models\Pelajaran;
use App\Models\Siswa;
use App\Models\Ujian;
use App\Models\UjianAttempt;
use App\Models\UjianJadwal;
use App\Models\UjianKelas;
use App\Models\UjianPaket;
use App\Models\UjianSesi;
use App\Models\UjianSusulan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Permintaan FL 01-12-2026: daftar ujian siswa hanya menampilkan ujian HARI INI — dulu ujian
 * hari-hari sebelumnya ikut tampil. Besok muncul ujian besok; susulan muncul di tanggal yg
 * sudah diset; ujian yg masih dikerjakan (mis. dibuka kembali guru) tetap tampil.
 */
class UjianDaftarSiswaHariIniTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private Kelas $kelas;
    private UjianPaket $paket;
    private User $siswaUser;
    private Siswa $siswa;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::create(['username' => 'admin_daftar_harian', 'password' => Hash::make('rahasia123'), 'access' => 'admin']);
        $this->kelas = Kelas::create(['tingkat' => 7, 'kelas' => 'A']);
        $this->paket = UjianPaket::create(['nama' => 'PAS Ganjil', 'jenis' => 'pas', 'created_by' => $this->admin->uuid]);
        $this->siswaUser = User::create(['username' => 'siswa_daftar_harian', 'password' => Hash::make('rahasia123'), 'access' => 'siswa']);
        $this->siswa = Siswa::create(['id_login' => $this->siswaUser->uuid, 'id_kelas' => $this->kelas->uuid, 'nama' => 'Siswa Harian', 'nis' => '7111', 'jk' => 'L', 'face_descriptor' => [0.1, 0.2]]);
    }

    private function buatUjian(string $judul, ?string $tanggalJadwal, bool $dalamPaket = true, array $jendela = []): UjianKelas
    {
        $ujian = Ujian::create([
            'id_pelajaran' => Pelajaran::create(['nama' => $judul . ' Mapel', 'kkm' => 75])->uuid,
            'created_by' => $this->admin->uuid, 'id_ujian_paket' => $dalamPaket ? $this->paket->uuid : null,
            'judul' => $judul, 'jenis' => $dalamPaket ? 'pas' : 'harian', 'target_nilai' => $dalamPaket ? 'pas' : 'sumatif',
            'durasi_menit' => 60, 'status' => 'published',
        ]);
        $uk = UjianKelas::create(['id_ujian' => $ujian->uuid, 'id_kelas' => $this->kelas->uuid, 'token_masuk' => strtoupper(substr(md5($judul), 0, 6))] + $jendela);

        if ($tanggalJadwal) {
            $sesi = UjianSesi::create(['id_ujian_paket' => $this->paket->uuid, 'tanggal' => $tanggalJadwal, 'jam_mulai' => '07:45', 'jam_selesai' => '13:00']);
            UjianJadwal::create([
                'id_ujian_paket' => $this->paket->uuid, 'id_ujian' => $ujian->uuid, 'id_sesi' => $sesi->uuid,
                'tanggal' => $tanggalJadwal, 'jam_mulai' => '07:45', 'jam_selesai' => '13:00',
            ]);
        }

        return $uk;
    }

    public function test_hanya_ujian_hari_ini_yang_tampil_kecuali_susulan_dan_yang_sedang_dikerjakan(): void
    {
        $hariIni = now()->toDateString();
        $kemarin = now()->subDay()->toDateString();
        $besok = now()->addDay()->toDateString();

        $this->buatUjian('Ujian Jadwal Hari Ini', $hariIni);
        $this->buatUjian('Ujian Jadwal Kemarin', $kemarin);
        $this->buatUjian('Ujian Jadwal Besok', $besok);
        $this->buatUjian('Ujian Harian Lewat', null, false, ['dibuka_mulai' => now()->subDays(3), 'dibuka_sampai' => now()->subDay()]);
        $this->buatUjian('Ujian Harian Terbuka', null, false);

        // Susulan: jadwal aslinya kemarin, tapi susulan siswa ini diset hari ini.
        $ukSusulan = $this->buatUjian('Ujian Susulan Siswa', $kemarin);
        UjianSusulan::create(['id_ujian' => $ukSusulan->id_ujian, 'id_siswa' => $this->siswa->uuid, 'tanggal' => $hariIni]);
        // Susulan yg diset BESOK → belum tampil hari ini.
        $ukSusulanBesok = $this->buatUjian('Ujian Susulan Besok', $kemarin);
        UjianSusulan::create(['id_ujian' => $ukSusulanBesok->id_ujian, 'id_siswa' => $this->siswa->uuid, 'tanggal' => $besok]);

        // Dibuka kembali guru (attempt kembali in_progress) walau jadwalnya kemarin → tetap tampil.
        $ukDibukaKembali = $this->buatUjian('Ujian Dibuka Kembali', $kemarin);
        UjianAttempt::create(['id_ujian_kelas' => $ukDibukaKembali->uuid, 'id_siswa' => $this->siswaUser->uuid, 'urutan_soal' => [], 'urutan_opsi' => [], 'status' => UjianAttempt::STATUS_IN_PROGRESS]);

        $res = $this->actingAs($this->siswaUser)->get(route('ujian.siswa.index'));
        $res->assertOk();
        $res->assertSee('Ujian Jadwal Hari Ini');
        $res->assertSee('Ujian Harian Terbuka');
        $res->assertSee('Ujian Susulan Siswa');
        $res->assertSee('Ujian Dibuka Kembali');

        $res->assertDontSee('Ujian Jadwal Kemarin');
        $res->assertDontSee('Ujian Jadwal Besok');
        $res->assertDontSee('Ujian Harian Lewat');
        $res->assertDontSee('Ujian Susulan Besok');
    }

    public function test_besok_ujian_besok_yang_muncul(): void
    {
        $this->buatUjian('Ujian Senin', now()->toDateString());
        $this->buatUjian('Ujian Selasa', now()->addDay()->toDateString());

        $this->travel(1)->days();

        $this->actingAs($this->siswaUser)->get(route('ujian.siswa.index'))
            ->assertOk()
            ->assertSee('Ujian Selasa')
            ->assertDontSee('Ujian Senin');
    }

    public function test_judul_panjang_tetap_utuh_dengan_aksi_mulai_lanjutkan_dan_lihat_hasil(): void
    {
        $titles = [str_repeat('JudulMulai', 12), str_repeat('JudulLanjut', 12), str_repeat('JudulHasil', 12)];
        [$ready, $ongoing, $finished] = array_map(fn ($title) => $this->buatUjian($title, null, false), $titles);
        $attempt = function (UjianKelas $exam, string $status): UjianAttempt {
            return UjianAttempt::create([
                'id_ujian_kelas' => $exam->uuid, 'id_siswa' => $this->siswaUser->uuid,
                'urutan_soal' => [], 'urutan_opsi' => [], 'status' => $status,
            ]);
        };
        $attempt($ongoing, UjianAttempt::STATUS_IN_PROGRESS);
        $submitted = $attempt($finished, UjianAttempt::STATUS_SUBMITTED);

        $this->actingAs($this->siswaUser)->get(route('ujian.siswa.index'))
            ->assertOk()
            ->assertSeeText($titles)
            ->assertSeeText(['Mulai', 'Lanjutkan', 'Lihat Hasil'])
            ->assertSee('href="' . e(route('ujian.siswa.gate', $ready->ujian)) . '"', false)
            ->assertSee('href="' . e(route('ujian.siswa.gate', $ongoing->ujian)) . '"', false)
            ->assertSee('href="' . e(route('ujian.siswa.hasil', [$finished->ujian, $submitted])) . '"', false)
            ->assertDontSee('href="' . e(route('ujian.siswa.gate', $finished->ujian)) . '"', false);
    }

    public function test_tak_ada_ujian_hari_ini_tampilkan_pesan(): void
    {
        $this->buatUjian('Ujian Minggu Lalu', now()->subWeek()->toDateString());

        $this->actingAs($this->siswaUser)->get(route('ujian.siswa.index'))
            ->assertOk()
            ->assertDontSee('Ujian Minggu Lalu')
            ->assertSee('Tidak ada ujian untuk kelas Anda hari ini.');
    }
}
