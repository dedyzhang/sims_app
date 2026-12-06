<?php

namespace Tests\Feature;

use App\Models\Guru;
use App\Models\Kelas;
use App\Models\Materi;
use App\Models\Ngajar;
use App\Models\Pelajaran;
use App\Models\Semester;
use App\Models\Siswa;
use App\Models\TujuanPembelajaran;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Bug 05-12-2026: modal "Deskripsi Capaian" → tab "Pilih TP" di halaman Rapor per-mapel
 * menampilkan dropdown TP KOSONG bila ada TP berteks sama di 2 materi (kasus Mandarin 3A).
 * Akar: `x-for="tp in tupeList" :key="tp"` → key kembar → Alpine gagal render seluruh list.
 * Perbaikan: key pakai index + daftar dropdown di-dedupe (whitespace dirapikan utk tampilan saja).
 * Data dummy.
 */
class NilaiRaporTpDropdownTest extends TestCase
{
    use RefreshDatabase;

    private User $guruUser;

    private Semester $semester;

    private Ngajar $ngajar;

    protected function setUp(): void
    {
        parent::setUp();
        $this->semester = Semester::create(['tahun' => '2026/2027', 'semester' => 1, 'aktif' => true]);
        $kelas = Kelas::create(['tingkat' => 7, 'kelas' => 'T']);
        $mapel = Pelajaran::create(['nama' => 'Mandarin Dummy', 'kkm' => 75]);

        $this->guruUser = User::create(['username' => 'guru_tp_kembar', 'password' => Hash::make('rahasia123'), 'access' => 'guru']);
        $guru = Guru::create(['id_login' => $this->guruUser->uuid, 'nama' => 'Guru TP Kembar', 'nik' => '9830000001', 'jk' => 'P', 'face_descriptor' => [0.1, 0.2]]);
        $this->ngajar = Ngajar::create(['id_guru' => $guru->uuid, 'id_pelajaran' => $mapel->uuid, 'id_kelas' => $kelas->uuid, 'kkm' => 75]);

        Siswa::create(['id_kelas' => $kelas->uuid, 'nis' => '98301', 'nama' => 'Siswa Dummy TP', 'jk' => 'L']);
    }

    /** Buat materi aktif + TP-nya (urut sesuai array). */
    private function materi(string $nama, int $urutan, array $tps, bool $aktif = true): Materi
    {
        $m = Materi::create(['id_ngajar' => $this->ngajar->uuid, 'nama' => $nama, 'id_semester' => $this->semester->id, 'urutan' => $urutan, 'aktif' => $aktif]);
        foreach (array_values($tps) as $i => $tp) {
            TujuanPembelajaran::create(['id_materi' => $m->uuid, 'tupe' => $tp, 'urutan' => $i + 1, 'aktif' => true]);
        }

        return $m;
    }

    private function tupeList(): array
    {
        return $this->actingAs($this->guruUser)
            ->get(route('nilai.rapor', $this->ngajar->uuid))
            ->assertOk()
            ->viewData('tupeList')
            ->all();
    }

    public function test_tp_kembar_di_dua_materi_jadi_unik_7_opsi_urutan_dipertahankan(): void
    {
        // Pola kasus Mandarin 3A: 8 baris TP, 1 teks muncul di 2 materi → 7 opsi unik.
        $this->materi('Bab 1 Salam', 1, [
            'Menyebutkan salam sehari-hari',
            'Memperkenalkan diri dengan kalimat sederhana',
            'Menulis angka 1-10',
            'Membaca pinyin dengan nada yang benar',
        ]);
        $this->materi('Bab 2 Keluarga', 2, [
            'Menyebutkan anggota keluarga',
            'Membaca pinyin dengan nada yang benar',   // kembar dgn Bab 1
            'Menulis karakter keluarga',
            'Bercerita singkat tentang keluarga',
        ]);

        $this->assertSame([
            'Menyebutkan salam sehari-hari',
            'Memperkenalkan diri dengan kalimat sederhana',
            'Menulis angka 1-10',
            'Membaca pinyin dengan nada yang benar',
            'Menyebutkan anggota keluarga',
            'Menulis karakter keluarga',
            'Bercerita singkat tentang keluarga',
        ], $this->tupeList());
    }

    public function test_tp_beda_hanya_spasi_dianggap_sama_tapi_teks_tersimpan_tidak_diubah(): void
    {
        $this->materi('Bab 1', 1, ['Membaca  teks   pendek', "  Membaca teks\npendek  ", '   ']);

        $this->assertSame(['Membaca teks pendek'], $this->tupeList(), 'Spasi/enter dirapikan, TP kosong dibuang.');

        $tersimpan = TujuanPembelajaran::orderBy('urutan')->pluck('tupe')->all();
        $this->assertSame(['Membaca  teks   pendek', "  Membaca teks\npendek  ", '   '], $tersimpan, 'Data TP di DB tak boleh berubah.');
    }

    public function test_mapel_tanpa_tp_kembar_tetap_sama_seperti_sebelumnya(): void
    {
        $this->materi('Bab 1', 1, ['TP satu', 'TP dua']);
        $this->materi('Bab 2', 2, ['TP tiga']);
        $this->materi('Bab Nonaktif', 3, ['TP materi nonaktif'], aktif: false);

        $this->assertSame(['TP satu', 'TP dua', 'TP tiga'], $this->tupeList());
    }

    public function test_dropdown_memakai_key_index_bukan_teks_tp(): void
    {
        $this->materi('Bab 1', 1, ['TP satu']);

        $this->actingAs($this->guruUser)->get(route('nilai.rapor', $this->ngajar->uuid))
            ->assertOk()
            ->assertSee('x-for="(tp, i) in tupeList" :key="i"', false)
            ->assertDontSee(':key="tp"', false);
    }
}
