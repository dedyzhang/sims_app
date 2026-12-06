<?php

namespace Tests\Feature;

use App\Models\Guru;
use App\Models\Kelas;
use App\Models\Ngajar;
use App\Models\Pelajaran;
use App\Models\Setting;
use App\Models\Siswa;
use App\Models\Ujian;
use App\Models\UjianAttempt;
use App\Models\UjianJawaban;
use App\Models\UjianKelas;
use App\Models\UjianSoal;
use App\Models\UjianSoalOpsi;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Laporan FL 05-12-2026: setelah menekan "Selesai", siswa menekan tombol Back browser, halaman
 * soal muncul lagi & soal bisa diklik. Test ini mengunci:
 *  - server TIDAK menerima jawaban apa pun setelah ujian dikumpulkan (jawaban lama utuh);
 *  - membuka ulang halaman soal (yg benar2 bertanya ke server) dialihkan ke hasil;
 *  - halaman soal tak boleh disimpan browser (no-store) → Back wajib bertanya ke server;
 *  - penolakan "sudah dikumpulkan" membawa alamat hasil supaya halaman lama bisa pindah sendiri.
 * Data dummy.
 */
class UjianKembaliSetelahKumpulTest extends TestCase
{
    use RefreshDatabase;

    private Ujian $ujian;

    private User $siswaUser;

    private UjianAttempt $attempt;

    private UjianSoal $soal;

    private UjianSoalOpsi $opsiA;

    private UjianSoalOpsi $opsiB;

    protected function setUp(): void
    {
        parent::setUp();
        Setting::set('wajib_daftar_wajah', '0');

        $pelajaran = Pelajaran::create(['nama' => 'IPA Dummy Back', 'kkm' => 75]);
        $kelas = Kelas::create(['tingkat' => 8, 'kelas' => 'BK']);
        $guruUser = User::create(['username' => 'guru_back', 'password' => Hash::make('rahasia123'), 'access' => 'guru']);
        $guru = Guru::create(['id_login' => $guruUser->uuid, 'nama' => 'Guru Back', 'face_descriptor' => [0.1, 0.2]]);
        Ngajar::create(['id_guru' => $guru->uuid, 'id_pelajaran' => $pelajaran->uuid, 'id_kelas' => $kelas->uuid]);

        $this->siswaUser = User::create(['username' => 'siswa_back', 'password' => Hash::make('rahasia123'), 'access' => 'siswa']);
        Siswa::create(['id_login' => $this->siswaUser->uuid, 'nama' => 'Siswa Back', 'id_kelas' => $kelas->uuid, 'nis' => '98401', 'jk' => 'L']);

        $this->ujian = Ujian::create([
            'id_pelajaran' => $pelajaran->uuid, 'created_by' => $guruUser->uuid, 'judul' => 'Ulangan Dummy Back',
            'jenis' => 'harian', 'target_nilai' => 'sumatif', 'mode_skor' => 'rata_rata', 'durasi_menit' => 60,
            'status' => 'published', 'tampilkan_pembahasan' => false,
        ]);
        $ujianKelas = UjianKelas::create(['id_ujian' => $this->ujian->uuid, 'id_kelas' => $kelas->uuid, 'token_masuk' => 'TOKBACK1']);

        $this->soal = UjianSoal::create(['id_ujian' => $this->ujian->uuid, 'tipe' => 'mcq', 'teks_soal' => 'Ibu kota Indonesia?', 'poin' => 10, 'urutan' => 1]);
        $this->opsiA = UjianSoalOpsi::create(['id_soal' => $this->soal->uuid, 'teks_opsi' => 'Jakarta', 'is_benar' => true, 'urutan' => 1]);
        $this->opsiB = UjianSoalOpsi::create(['id_soal' => $this->soal->uuid, 'teks_opsi' => 'Bandung', 'is_benar' => false, 'urutan' => 2]);

        $this->attempt = UjianAttempt::create([
            'id_ujian_kelas' => $ujianKelas->uuid, 'id_siswa' => $this->siswaUser->uuid,
            'urutan_soal' => [$this->soal->uuid], 'status' => UjianAttempt::STATUS_IN_PROGRESS,
            'mulai_pada' => now(), 'batas_waktu_pada' => now()->addMinutes(60),
        ]);
    }

    private function sinkron(UjianSoalOpsi $opsi)
    {
        return $this->actingAs($this->siswaUser)->postJson(
            route('ujian.siswa.sinkronBatch', [$this->ujian, $this->attempt]),
            ['jawaban' => [['id_soal' => $this->soal->uuid, 'id_opsi_dipilih' => $opsi->uuid]]],
        );
    }

    private function kumpulkan(): void
    {
        $this->actingAs($this->siswaUser)
            ->postJson(route('ujian.siswa.submit', [$this->ujian, $this->attempt]), ['otomatis' => false])
            ->assertOk()
            ->assertJson(['redirect' => route('ujian.siswa.hasil', [$this->ujian, $this->attempt])]);
        // Tanpa Mode Ujian langsung dinilai (dinilai); dgn Mode Ujian = submitted. Yg penting: bukan in_progress lagi.
        $this->assertNotSame(UjianAttempt::STATUS_IN_PROGRESS, $this->attempt->fresh()->status);
    }

    private function jawabanTersimpan(): ?string
    {
        return UjianJawaban::where('id_attempt', $this->attempt->uuid)->where('id_soal', $this->soal->uuid)->value('id_opsi_dipilih');
    }

    public function test_jawaban_setelah_dikumpulkan_ditolak_server_dan_jawaban_lama_utuh(): void
    {
        $this->sinkron($this->opsiA)->assertOk();
        $this->kumpulkan();

        // Siswa kembali (Back) lalu mengganti jawaban → dikirim lewat sinkron batch & simpan-satuan.
        $this->sinkron($this->opsiB)->assertStatus(422);
        $this->actingAs($this->siswaUser)->postJson(
            route('ujian.siswa.jawab', [$this->ujian, $this->attempt]),
            ['id_soal' => $this->soal->uuid, 'id_opsi_dipilih' => $this->opsiB->uuid],
        )->assertStatus(422);

        $this->assertSame($this->opsiA->uuid, $this->jawabanTersimpan(), 'Jawaban sebelum kumpul tak boleh berubah.');
        $this->assertNotSame(UjianAttempt::STATUS_IN_PROGRESS, $this->attempt->fresh()->status);
    }

    public function test_tolak_sudah_dikumpulkan_membawa_alamat_hasil(): void
    {
        $this->kumpulkan();

        $hasil = route('ujian.siswa.hasil', [$this->ujian, $this->attempt]);
        $this->sinkron($this->opsiB)->assertStatus(422)
            ->assertJson(['sudah_dikumpulkan' => true, 'redirect' => $hasil]);
        $this->actingAs($this->siswaUser)->postJson(
            route('ujian.siswa.jawab', [$this->ujian, $this->attempt]),
            ['id_soal' => $this->soal->uuid, 'id_opsi_dipilih' => $this->opsiB->uuid],
        )->assertStatus(422)->assertJson(['sudah_dikumpulkan' => true, 'redirect' => $hasil]);
    }

    public function test_waktu_habis_tetap_422_tanpa_alamat_hasil(): void
    {
        // Penolakan "waktu habis" (attempt masih in_progress) TIDAK ikut dialihkan — alurnya tetap
        // kumpul otomatis dari hitung mundur spt sebelumnya.
        $this->attempt->update(['batas_waktu_pada' => now()->subMinute()]);

        $res = $this->sinkron($this->opsiB)->assertStatus(422);
        $this->assertArrayNotHasKey('redirect', $res->json());
        $this->assertArrayNotHasKey('sudah_dikumpulkan', $res->json());
    }

    public function test_buka_halaman_soal_setelah_dikumpulkan_dialihkan_ke_hasil(): void
    {
        $this->kumpulkan();

        $this->actingAs($this->siswaUser)->get(route('ujian.siswa.kerjakan', [$this->ujian, $this->attempt]))
            ->assertRedirect(route('ujian.siswa.hasil', [$this->ujian, $this->attempt]));
    }

    public function test_masukkan_token_lagi_setelah_dikumpulkan_tidak_membuat_ujian_baru(): void
    {
        $this->sinkron($this->opsiA)->assertOk();
        $this->kumpulkan();

        // Back sampai halaman token lalu memasukkan token lagi.
        $this->actingAs($this->siswaUser)->post(route('ujian.siswa.start', $this->ujian), ['token' => 'TOKBACK1']);

        $this->assertSame(1, UjianAttempt::where('id_siswa', $this->siswaUser->uuid)->count(), 'Tak boleh ada attempt baru.');
        $this->assertNotSame(UjianAttempt::STATUS_IN_PROGRESS, $this->attempt->fresh()->status);
        $this->assertSame($this->opsiA->uuid, $this->jawabanTersimpan());
        $this->actingAs($this->siswaUser)->get(route('ujian.siswa.gate', $this->ujian))
            ->assertRedirect(route('ujian.siswa.hasil', [$this->ujian, $this->attempt]));
    }

    public function test_halaman_soal_tidak_boleh_disimpan_browser(): void
    {
        $res = $this->actingAs($this->siswaUser)->get(route('ujian.siswa.kerjakan', [$this->ujian, $this->attempt]))
            ->assertOk();

        $this->assertStringContainsString('no-store', (string) $res->headers->get('Cache-Control'));
    }

    public function test_halaman_soal_punya_pengaman_tombol_back(): void
    {
        $html = $this->actingAs($this->siswaUser)->get(route('ujian.siswa.kerjakan', [$this->ujian, $this->attempt]))
            ->assertOk()->getContent();

        // Pindah ke hasil memakai replace → halaman soal hilang dari riwayat Back.
        $this->assertStringContainsString('window.location.replace(data.redirect)', $html);
        $this->assertStringNotContainsString('window.location.href = data.redirect', $html);
        // Dipulihkan dari cache Back/Forward (bfcache) → muat ulang supaya server yg memutuskan.
        $this->assertStringContainsString("addEventListener('pageshow'", $html);
    }

    public function test_persiapan_halaman_soal_hanya_dijalankan_sekali(): void
    {
        // Alpine memanggil init() otomatis; x-init="init()" tambahan membuat init() jalan 2x →
        // hitung mundur & listener kirim-jawaban (pindah tab/tutup halaman) terpasang dobel.
        $html = $this->actingAs($this->siswaUser)->get(route('ujian.siswa.kerjakan', [$this->ujian, $this->attempt]))
            ->assertOk()->getContent();

        $this->assertStringContainsString('id="ujian-root"', $html);
        $this->assertStringContainsString('x-data="ujianKerjakan(', $html);
        $this->assertStringNotContainsString('x-init="init()"', $html);
    }
}
