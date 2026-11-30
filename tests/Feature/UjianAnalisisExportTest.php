<?php

namespace Tests\Feature;

use App\Models\Guru;
use App\Models\Kelas;
use App\Models\Ngajar;
use App\Models\Pelajaran;
use App\Models\Siswa;
use App\Models\Ujian;
use App\Models\UjianAttempt;
use App\Models\UjianJawaban;
use App\Models\UjianKelas;
use App\Models\UjianSoal;
use App\Models\UjianSoalOpsi;
use App\Models\User;
use App\Exports\Ujian\UjianAnalisisExport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

/**
 * Fase 6 modul Ujian: unduh Excel "Analisis Hasil Ujian" per kelas — dibatasi ke
 * admin/pengelola dan guru PENGAMPU kelas itu saja (mengampuiKelas), roster-driven
 * (siswa tanpa attempt tetap masuk sebagai baris '-'), dan generate-nya harus benar2
 * jalan (bukan cuma di-fake) supaya nyata2 ketahuan kalau ada bug di array-building.
 */
class UjianAnalisisExportTest extends TestCase
{
    use RefreshDatabase;

    private Pelajaran $pelajaran;
    private Kelas $kelas;
    private Ujian $ujian;
    private UjianKelas $ujianKelas;
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->pelajaran = Pelajaran::create(['nama' => 'Matematika', 'kkm' => 75]);
        $this->kelas = Kelas::create(['tingkat' => 7, 'kelas' => 'A']);
        $this->admin = User::create(['username' => 'admin_analisis', 'password' => Hash::make('rahasia123'), 'access' => 'admin']);

        $this->ujian = Ujian::create([
            'id_pelajaran' => $this->pelajaran->uuid, 'created_by' => $this->admin->uuid,
            'judul' => 'PAS Analisis', 'jenis' => 'pas', 'target_nilai' => 'pas',
            'durasi_menit' => 90, 'status' => 'published',
        ]);
        $this->ujianKelas = UjianKelas::create(['id_ujian' => $this->ujian->uuid, 'id_kelas' => $this->kelas->uuid, 'token_masuk' => 'ANALISIS1']);

        $this->buatSoalCampuran();
    }

    private function buatSoalCampuran(): void
    {
        $mcq = UjianSoal::create(['id_ujian' => $this->ujian->uuid, 'tipe' => 'mcq', 'teks_soal' => 'Soal MCQ', 'poin' => 10, 'urutan' => 1]);
        UjianSoalOpsi::create(['id_soal' => $mcq->uuid, 'teks_opsi' => 'Salah', 'is_benar' => false, 'urutan' => 1]);
        UjianSoalOpsi::create(['id_soal' => $mcq->uuid, 'teks_opsi' => 'Benar', 'is_benar' => true, 'urutan' => 2]);
        $this->mcqSoal = $mcq;
        $this->mcqOpsiBenar = $mcq->opsi()->where('is_benar', true)->first();

        $tf = UjianSoal::create(['id_ujian' => $this->ujian->uuid, 'tipe' => 'true_false', 'teks_soal' => 'Soal Benar/Salah', 'poin' => 10, 'urutan' => 2]);
        UjianSoalOpsi::create(['id_soal' => $tf->uuid, 'teks_opsi' => 'Benar', 'is_benar' => true, 'urutan' => 1]);
        UjianSoalOpsi::create(['id_soal' => $tf->uuid, 'teks_opsi' => 'Salah', 'is_benar' => false, 'urutan' => 2]);

        $complex = UjianSoal::create(['id_ujian' => $this->ujian->uuid, 'tipe' => 'mcq_complex', 'teks_soal' => 'Soal Kompleks', 'poin' => 10, 'urutan' => 3, 'skor_mode' => 'all_or_nothing']);
        UjianSoalOpsi::create(['id_soal' => $complex->uuid, 'teks_opsi' => 'A', 'is_benar' => true, 'urutan' => 1]);
        UjianSoalOpsi::create(['id_soal' => $complex->uuid, 'teks_opsi' => 'B', 'is_benar' => true, 'urutan' => 2]);
        UjianSoalOpsi::create(['id_soal' => $complex->uuid, 'teks_opsi' => 'C', 'is_benar' => false, 'urutan' => 3]);

        UjianSoal::create(['id_ujian' => $this->ujian->uuid, 'tipe' => 'match', 'teks_soal' => 'Soal Mencocokkan', 'poin' => 10, 'urutan' => 4, 'skor_mode' => 'proporsional', 'meta' => ['pairs' => [['left' => 'a', 'right' => 'b']]]]);

        UjianSoal::create(['id_ujian' => $this->ujian->uuid, 'tipe' => 'essay', 'teks_soal' => 'Soal Esai', 'poin' => 10, 'urutan' => 5]);
    }

    private $mcqSoal;
    private $mcqOpsiBenar;

    private function buatSiswa(string $username): User
    {
        $user = User::create(['username' => $username, 'password' => Hash::make('rahasia123'), 'access' => 'siswa']);
        Siswa::create(['id_login' => $user->uuid, 'id_kelas' => $this->kelas->uuid, 'nama' => ucfirst($username), 'nis' => (string) random_int(1000, 9999), 'jk' => 'L', 'face_descriptor' => [0.1, 0.2]]);
        return $user;
    }

    private function buatGuru(string $username): array
    {
        $user = User::create(['username' => $username, 'password' => Hash::make('rahasia123'), 'access' => 'guru']);
        $guru = Guru::create(['id_login' => $user->uuid, 'nama' => ucfirst($username), 'nik' => (string) random_int(1000000000, 9999999999), 'jk' => 'L', 'face_descriptor' => [0.1, 0.2]]);
        return [$user, $guru];
    }

    public function test_admin_bisa_unduh_excel_dengan_data_campuran_dan_siswa_belum_mulai(): void
    {
        $siswaJawab = $this->buatSiswa('siswa_jawab');
        $this->buatSiswa('siswa_belum_mulai');

        $attempt = UjianAttempt::create([
            'id_ujian_kelas' => $this->ujianKelas->uuid, 'id_siswa' => $siswaJawab->uuid,
            'urutan_soal' => [], 'urutan_opsi' => [], 'status' => UjianAttempt::STATUS_DINILAI,
            'total_skor' => 20, 'skor_objektif' => 20,
        ]);
        UjianJawaban::create([
            'id_attempt' => $attempt->uuid, 'id_soal' => $this->mcqSoal->uuid,
            'id_opsi_dipilih' => $this->mcqOpsiBenar->uuid, 'is_benar' => true, 'skor_diperoleh' => 10,
        ]);

        $res = $this->actingAs($this->admin)->get(route('ujian.analisis.unduh', [$this->ujian, $this->ujianKelas]));
        $res->assertOk();
        $res->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    }

    public function test_guru_pengampu_bisa_unduh_guru_lain_ditolak(): void
    {
        [$guruAmpuUser, $guruAmpu] = $this->buatGuru('guru_ampu');
        Ngajar::create(['id_guru' => $guruAmpu->uuid, 'id_pelajaran' => $this->pelajaran->uuid, 'id_kelas' => $this->kelas->uuid]);
        $this->ujianKelas->update(['id_guru_pengampu' => $guruAmpu->uuid]);

        [$guruLainUser, $guruLain] = $this->buatGuru('guru_lain_analisis');

        $this->actingAs($guruAmpuUser)
            ->get(route('ujian.analisis.unduh', [$this->ujian, $this->ujianKelas]))
            ->assertOk();

        $this->actingAs($guruLainUser)
            ->get(route('ujian.analisis.unduh', [$this->ujian, $this->ujianKelas]))
            ->assertForbidden();
    }

    public function test_index_hanya_menampilkan_kelas_yang_bisa_diunduh_guru(): void
    {
        [$guruAmpuUser, $guruAmpu] = $this->buatGuru('guru_ampu_index');
        Ngajar::create(['id_guru' => $guruAmpu->uuid, 'id_pelajaran' => $this->pelajaran->uuid, 'id_kelas' => $this->kelas->uuid]);
        $this->ujianKelas->update(['id_guru_pengampu' => $guruAmpu->uuid]);

        $res = $this->actingAs($guruAmpuUser)->get(route('ujian.analisis.index', $this->ujian));
        $res->assertOk();
        $res->assertSee('Unduh Excel');
    }

    /**
     * Regresi utk 2 bug nyata yg pernah ditemukan di sini: (1) Maatwebsite/PhpSpreadsheet
     * MEMBUANG baris array kosong `[]`, menggeser semua baris setelahnya naik 1 kalau
     * spacer ditulis salah; (2) tanpa WithStrictNullComparison, nilai literal 0 (mis. TL,
     * jawaban salah) ikut dianggap "kosong" (0 == null di PHP) dan gagal ditulis. Test ini
     * baca ULANG file xlsx yg BENERAN di-generate (bukan Excel::fake) dan cek isi selnya
     * persis, supaya kedua bug itu tak bisa lolos diam-diam lagi.
     *
     * Layout kolom Bagian A utk buatSoalCampuran() (urutan soal 1-5, SEMUA 1 kolom per soal
     * — mcq_complex & match TAK dipecah per-item di Bagian A, lihat class docblock):
     * No,Nama(A,B) + mcq(C) + true_false(D) + mcq_complex(E) + match(F) + esai(G) +
     * Jumlah(H, skor mentah dijumlah ulang) + Rata-rata(I, attempt->total_skor) + L(J) + TL(K).
     */
    public function test_isi_sel_sesuai_posisi_dan_angka_nol_tidak_hilang(): void
    {
        $siswaTidakTuntas = $this->buatSiswa('siswa_nilai_rendah');
        UjianAttempt::create([
            'id_ujian_kelas' => $this->ujianKelas->uuid, 'id_siswa' => $siswaTidakTuntas->uuid,
            'urutan_soal' => [], 'urutan_opsi' => [], 'status' => UjianAttempt::STATUS_DINILAI,
            'total_skor' => 0, 'skor_objektif' => 0,
        ]);

        $export = new UjianAnalisisExport($this->ujian, $this->ujianKelas);
        $raw = Excel::raw($export, \Maatwebsite\Excel\Excel::XLSX);

        $tmp = tempnam(sys_get_temp_dir(), 'analisis') . '.xlsx';
        file_put_contents($tmp, $raw);
        $sheet = IOFactory::load($tmp)->getActiveSheet();
        unlink($tmp);

        // Baris 3 sengaja kosong (spacer) — baris 4 harus tetap "Mata Pelajaran", BUKAN tergeser jadi "Kelas".
        $this->assertNull($sheet->getCell('A3')->getValue());
        $this->assertStringStartsWith('Mata Pelajaran', (string) $sheet->getCell('A4')->getValue());
        $this->assertStringStartsWith('Kelas :', (string) $sheet->getCell('A5')->getValue());
        $this->assertSame('A. Analisis Nilai', $sheet->getCell('A8')->getValue());
        $this->assertSame('No', $sheet->getCell('A9')->getValue());
        $this->assertSame('Jumlah', $sheet->getCell('H9')->getValue());
        $this->assertSame('Rata-rata', $sheet->getCell('I9')->getValue());

        // Siswa ini tak jawab apa-apa & skor 0 (< KKM) → Jumlah mentah 0, TL harus benar-benar
        // 0/1 tertulis, bukan sel kosong.
        $dataRow = 10;
        $this->assertSame('siswa_nilai_rendah', strtolower($sheet->getCell("B{$dataRow}")->getValue()));
        $this->assertEquals(0, $sheet->getCell("H{$dataRow}")->getValue());
        $this->assertEquals(0, $sheet->getCell("I{$dataRow}")->getValue());
        $this->assertNotNull($sheet->getCell("I{$dataRow}")->getValue());
        $this->assertEquals(1, $sheet->getCell("K{$dataRow}")->getValue());

        // KKM/Tuntas/Tidak Tuntas SEJAJAR dgn Jumlah/Rata-rata/L/TL Bagian A (bukan didorong
        // jauh ke kanan oleh lebar Bagian B) — kolomTerakhirA=11(K), info box mulai K-1=J(label)/K(nilai).
        $this->assertSame('KKM', $sheet->getCell('J4')->getValue());
        $this->assertEquals(75, $sheet->getCell('K4')->getValue());
    }

    /**
     * Permintaan FL 30-11-2026: KKM di Excel Analisis selalu 75 (KKM mapel) — harus mengikuti
     * KKTP yg diinput guru utk mapel & kelas itu (Nilai → KKTP), termasuk penentuan L/TL.
     */
    public function test_kkm_mengikuti_kktp_guru_untuk_kelas_itu(): void
    {
        $siswa = $this->buatSiswa('siswa_kktp');
        UjianAttempt::create([
            'id_ujian_kelas' => $this->ujianKelas->uuid, 'id_siswa' => $siswa->uuid,
            'urutan_soal' => [], 'urutan_opsi' => [], 'status' => UjianAttempt::STATUS_DINILAI,
            'total_skor' => 78, 'skor_objektif' => 78,
        ]);
        [, $guru] = $this->buatGuru('guru_kktp_80');
        Ngajar::create(['id_guru' => $guru->uuid, 'id_pelajaran' => $this->pelajaran->uuid, 'id_kelas' => $this->kelas->uuid, 'kkm' => 80]);

        $sheet = $this->muatSheet(new UjianAnalisisExport($this->ujian, $this->ujianKelas));
        $this->assertSame('KKM', $sheet->getCell('J4')->getValue());
        $this->assertEquals(80, $sheet->getCell('K4')->getValue(), 'KKTP guru, bukan KKM mapel 75');
        // 78 < KKTP 80 → Tidak Tuntas (dgn KKM mapel 75 dulu akan Tuntas).
        $this->assertEquals(0, $sheet->getCell('J10')->getValue(), 'L');
        $this->assertEquals(1, $sheet->getCell('K10')->getValue(), 'TL');
        $this->assertEquals(0, $sheet->getCell('K5')->getValue(), 'jumlah Tuntas');
        $this->assertEquals(1, $sheet->getCell('K6')->getValue(), 'jumlah Tidak Tuntas');
    }

    /** Permintaan FL 30-11-2026: KKTP belum diisi guru → diberi label, di Excel & halaman unduh. */
    public function test_label_kktp_belum_diisi_di_excel_dan_halaman_unduh(): void
    {
        // setUp tak membuat Ngajar sama sekali → KKTP belum diisi.
        $export = new UjianAnalisisExport($this->ujian, $this->ujianKelas);
        $sheet = $this->muatSheet($export);
        $this->assertStringStartsWith('KKTP belum diisi', (string) $sheet->getCell('A7')->getValue());
        $this->assertSame('A. Analisis Nilai', $sheet->getCell('A8')->getValue(), 'baris lain tak boleh bergeser');
        $this->assertEquals(75, $sheet->getCell('K4')->getValue(), 'cadangan KKM mapel');

        $this->actingAs($this->admin)->get(route('ujian.analisis.index', $this->ujian))
            ->assertOk()->assertSee('KKTP belum diisi');

        // Setelah guru mengisi KKTP → label hilang, nilai KKTP tampil.
        [, $guru] = $this->buatGuru('guru_isi_kktp');
        Ngajar::create(['id_guru' => $guru->uuid, 'id_pelajaran' => $this->pelajaran->uuid, 'id_kelas' => $this->kelas->uuid, 'kkm' => 82]);

        $sheet2 = $this->muatSheet(new UjianAnalisisExport($this->ujian, $this->ujianKelas));
        $this->assertNull($sheet2->getCell('A7')->getValue());
        $this->assertEquals(82, $sheet2->getCell('K4')->getValue());
        $this->actingAs($this->admin)->get(route('ujian.analisis.index', $this->ujian))
            ->assertOk()->assertDontSee('KKTP belum diisi')->assertSee('KKTP:');
    }

    public function test_kktp_kelas_lain_tidak_terpakai_dan_pengampu_didahulukan(): void
    {
        $kelasLain = Kelas::create(['tingkat' => 7, 'kelas' => 'B']);
        [, $guruA] = $this->buatGuru('guru_kktp_kelas_lain');
        Ngajar::create(['id_guru' => $guruA->uuid, 'id_pelajaran' => $this->pelajaran->uuid, 'id_kelas' => $kelasLain->uuid, 'kkm' => 90]);

        // Belum ada KKTP utk kelas ini → cadangan KKM mapel (75), bukan KKTP kelas lain.
        $this->assertSame(75, $this->ujianKelas->fresh()->kktp());

        // Dua guru di kelas ini: pengampu (85) didahulukan dari guru lain (70).
        [, $guruPengampu] = $this->buatGuru('guru_kktp_pengampu');
        [, $guruLain] = $this->buatGuru('guru_kktp_lain');
        Ngajar::create(['id_guru' => $guruLain->uuid, 'id_pelajaran' => $this->pelajaran->uuid, 'id_kelas' => $this->kelas->uuid, 'kkm' => 70]);
        Ngajar::create(['id_guru' => $guruPengampu->uuid, 'id_pelajaran' => $this->pelajaran->uuid, 'id_kelas' => $this->kelas->uuid, 'kkm' => 85]);
        $this->ujianKelas->update(['id_guru_pengampu' => $guruPengampu->uuid]);
        $this->assertSame(85, $this->ujianKelas->fresh()->kktp());

        // Pengampu belum mengisi KKTP → pakai KKTP guru lain yg sudah mengisi (70), bukan 75.
        Ngajar::where('id_guru', $guruPengampu->uuid)->update(['kkm' => null]);
        $this->assertSame(70, $this->ujianKelas->fresh()->kktp());
    }

    /**
     * Esai tampil skor mentah (bukan 1/0) di Bagian A, dikecualikan dari baris footer
     * salah/persentase; mcq_complex & match di Bagian A tetap 1 kolom (TAK dipecah), TAPI
     * kolomnya menampilkan SKOR yg didapat (bukan 1/0) — sedangkan baris footer salah/
     * persentase tetap hitung berdasarkan is_benar (semua-atau-tidak), terpisah dari nilai
     * yg tertulis. Di Bagian B, mcq_complex/match dipecah jadi sub-kolom per-opsi/pasangan
     * benar — breakdown per-item SENGAJA hanya muncul di Bagian B. Kolom "Jumlah" (skor
     * mentah dijumlah ulang, TAK terikat mode_skor_ujian) muncul SEBELUM "Rata-rata"
     * (attempt->total_skor apa adanya).
     */
    public function test_esai_skor_mentah_dan_subkolom_kompleks_match_bagian_a_dan_b(): void
    {
        $siswa = $this->buatSiswa('siswa_lengkap');
        $attempt = UjianAttempt::create([
            'id_ujian_kelas' => $this->ujianKelas->uuid, 'id_siswa' => $siswa->uuid,
            'urutan_soal' => [], 'urutan_opsi' => [], 'status' => UjianAttempt::STATUS_DINILAI,
            'total_skor' => 87, 'skor_objektif' => 79.5,
        ]);

        UjianJawaban::create([
            'id_attempt' => $attempt->uuid, 'id_soal' => $this->mcqSoal->uuid,
            'id_opsi_dipilih' => $this->mcqOpsiBenar->uuid, 'is_benar' => true, 'skor_diperoleh' => 10,
        ]);

        // mcq_complex: cuma pilih opsi benar PERTAMA (A), opsi benar KEDUA (B) tidak dipilih.
        $complexSoal = $this->ujian->soal()->where('tipe', 'mcq_complex')->first();
        $opsiComplex = $complexSoal->opsi()->orderBy('urutan')->get();
        UjianJawaban::create([
            'id_attempt' => $attempt->uuid, 'id_soal' => $complexSoal->uuid,
            'opsi_dipilih_multi' => [$opsiComplex[0]->uuid], 'is_benar' => false, 'skor_diperoleh' => 10,
        ]);

        $matchSoal = $this->ujian->soal()->where('tipe', 'match')->first();
        UjianJawaban::create([
            'id_attempt' => $attempt->uuid, 'id_soal' => $matchSoal->uuid,
            'jawaban_pasangan' => ['a' => 'b'], 'is_benar' => true, 'skor_diperoleh' => 10,
        ]);

        $essaySoal = $this->ujian->soal()->where('tipe', 'essay')->first();
        UjianJawaban::create([
            'id_attempt' => $attempt->uuid, 'id_soal' => $essaySoal->uuid,
            'jawaban_esai' => 'Jawaban esai', 'skor_diperoleh' => 7.5,
        ]);

        $export = new UjianAnalisisExport($this->ujian, $this->ujianKelas);
        $raw = Excel::raw($export, \Maatwebsite\Excel\Excel::XLSX);
        $tmp = tempnam(sys_get_temp_dir(), 'analisis') . '.xlsx';
        file_put_contents($tmp, $raw);
        $sheet = IOFactory::load($tmp)->getActiveSheet();
        unlink($tmp);

        // ----- Bagian A (baris data = 10) — mcq_complex & match TETAP 1 kolom (TAK dipecah),
        // TAPI kolomnya menampilkan SKOR yg didapat (bukan 1/0): mcq_complex skor_diperoleh=10
        // (meski is_benar=false, parsial); match skor_diperoleh=10 (is_benar=true). -----
        $dataRowA = 10;
        $this->assertEquals(1, $sheet->getCell("C{$dataRowA}")->getValue()); // mcq benar
        $this->assertEquals(0, $sheet->getCell("D{$dataRowA}")->getValue()); // true_false tak dijawab
        $this->assertEquals(10, (float) $sheet->getCell("E{$dataRowA}")->getValue()); // mcq_complex: skor MENTAH (parsial), bukan 1/0
        $this->assertEquals(10, (float) $sheet->getCell("F{$dataRowA}")->getValue()); // match: skor MENTAH, bukan 1/0
        $this->assertEquals(7.5, (float) $sheet->getCell("G{$dataRowA}")->getValue()); // esai: skor MENTAH, bukan 1/0
        // Jumlah (H) = penjumlahan mentah skor_diperoleh semua soal: mcq(10)+true_false(0,tak
        // dijawab)+mcq_complex(10)+match(10)+esai(7.5) = 37.5. Rata-rata (I) = attempt->total_skor apa adanya.
        $this->assertEquals(37.5, (float) $sheet->getCell("H{$dataRowA}")->getValue());
        $this->assertEquals(87, $sheet->getCell("I{$dataRowA}")->getValue());

        // Footer salah/persentase (baris 11/12): tetap berdasarkan is_benar (bukan nilai skor
        // yg ditampilkan) — kolom esai (G) HARUS kosong (dikecualikan).
        $this->assertEquals(1, $sheet->getCell('D11')->getValue()); // true_false salah
        $this->assertEquals(1, $sheet->getCell('E11')->getValue()); // mcq_complex salah (is_benar=false, walau skor tertulis 10)
        $this->assertEquals(0, $sheet->getCell('F11')->getValue()); // match benar (0 salah)
        $this->assertNull($sheet->getCell('G11')->getValue());
        $this->assertNull($sheet->getCell('G12')->getValue());

        // ----- Bagian B (header=15, kunci=16, data=17) — esai TIDAK muncul (cuma sampai kolom G) -----
        $this->assertSame('B. Objektif (Jawaban)', $sheet->getCell('A14')->getValue());
        $this->assertSame('Kunci', $sheet->getCell('B16')->getValue());
        $this->assertSame('B', $sheet->getCell('C16')->getValue()); // kunci mcq (opsi "Benar" = urutan ke-2)
        $this->assertSame('A', $sheet->getCell('D16')->getValue()); // kunci true_false (opsi "Benar" = urutan ke-1)
        $this->assertSame('A', $sheet->getCell('E16')->getValue()); // kunci complex sub-A
        $this->assertSame('B', $sheet->getCell('F16')->getValue()); // kunci complex sub-B
        $this->assertSame('A', $sheet->getCell('G16')->getValue()); // kunci match sub-A

        $dataRowB = 17;
        $this->assertSame('B', $sheet->getCell("C{$dataRowB}")->getValue()); // mcq: jawab benar
        $this->assertSame('-', $sheet->getCell("D{$dataRowB}")->getValue()); // true_false: tak dijawab
        $this->assertSame('A', $sheet->getCell("E{$dataRowB}")->getValue()); // complex sub-A: didapat
        $this->assertSame('-', $sheet->getCell("F{$dataRowB}")->getValue()); // complex sub-B: tak didapat
        $this->assertSame('A', $sheet->getCell("G{$dataRowB}")->getValue()); // match sub-A: didapat
    }

    private function muatSheet(UjianAnalisisExport $export): \PhpOffice\PhpSpreadsheet\Worksheet\Worksheet
    {
        $raw = Excel::raw($export, \Maatwebsite\Excel\Excel::XLSX);
        $tmp = tempnam(sys_get_temp_dir(), 'analisis') . '.xlsx';
        file_put_contents($tmp, $raw);
        $sheet = IOFactory::load($tmp)->getActiveSheet();
        unlink($tmp);

        return $sheet;
    }

    /**
     * Permintaan FL 30-11-2026: 58 soal dicetak di F4 pun terlalu kecil (kolom soal dulu tetap
     * 4,5). Sekarang lebar kolom soal menyesuaikan jumlah soal: sedikit → lebar, banyak → sempit.
     */
    public function test_lebar_kolom_soal_menyesuaikan_jumlah_soal(): void
    {
        // setUp: 5 soal → C mcq, D benar/salah, E kompleks, F mencocokkan, G esai.
        $sedikit = $this->muatSheet(new UjianAnalisisExport($this->ujian, $this->ujianKelas));
        $this->assertEqualsWithDelta(7.0, $sedikit->getColumnDimension('C')->getWidth(), 0.01, 'soal sedikit → kolom lebar');

        $tambahSoalMcq = function (int $dari, int $sampai): void {
            for ($i = $dari; $i <= $sampai; $i++) {
                $soal = UjianSoal::create(['id_ujian' => $this->ujian->uuid, 'tipe' => 'mcq', 'teks_soal' => "Soal {$i}", 'poin' => 1, 'urutan' => $i]);
                UjianSoalOpsi::create(['id_soal' => $soal->uuid, 'teks_opsi' => 'A', 'is_benar' => true, 'urutan' => 1]);
                UjianSoalOpsi::create(['id_soal' => $soal->uuid, 'teks_opsi' => 'B', 'is_benar' => false, 'urutan' => 2]);
            }
        };
        $kertas = fn () => $this->muatSheet(new UjianAnalisisExport($this->ujian, $this->ujianKelas))->getPageSetup()->getPaperSize();

        // Kertas menyesuaikan (permintaan FL 30-11-2026): soal sedikit → A4, banyak → F4.
        $this->assertSame(\PhpOffice\PhpSpreadsheet\Worksheet\PageSetup::PAPERSIZE_A4, $kertas(), '5 soal → A4');
        $tambahSoalMcq(6, 40);
        $this->assertSame(\PhpOffice\PhpSpreadsheet\Worksheet\PageSetup::PAPERSIZE_A4, $kertas(), '40 soal masih muat A4');
        $tambahSoalMcq(41, 58);
        $this->assertSame(\PhpOffice\PhpSpreadsheet\Worksheet\PageSetup::PAPERSIZE_FOLIO, $kertas(), '58 soal → F4');

        // Satu siswa: skor kompleks PECAHAN (0.67), mencocokkan BULAT (3), esai pecahan (7.5).
        $siswa = $this->buatSiswa('siswa_lebar_kolom');
        $attempt = UjianAttempt::create([
            'id_ujian_kelas' => $this->ujianKelas->uuid, 'id_siswa' => $siswa->uuid,
            'urutan_soal' => [], 'urutan_opsi' => [], 'status' => UjianAttempt::STATUS_DINILAI,
            'total_skor' => 50, 'skor_objektif' => 50,
        ]);
        $soalPerTipe = UjianSoal::where('id_ujian', $this->ujian->uuid)->whereIn('tipe', ['mcq_complex', 'match', 'essay'])->get()->keyBy('tipe');
        UjianJawaban::create(['id_attempt' => $attempt->uuid, 'id_soal' => $soalPerTipe['mcq_complex']->uuid, 'is_benar' => false, 'skor_diperoleh' => 0.67]);
        UjianJawaban::create(['id_attempt' => $attempt->uuid, 'id_soal' => $soalPerTipe['match']->uuid, 'is_benar' => true, 'skor_diperoleh' => 3]);
        UjianJawaban::create(['id_attempt' => $attempt->uuid, 'id_soal' => $soalPerTipe['essay']->uuid, 'skor_diperoleh' => 7.5]);

        $exportBanyak = new UjianAnalisisExport($this->ujian, $this->ujianKelas);
        $banyak = $this->muatSheet($exportBanyak);
        $rowFooterPersen = (fn () => $this->rowFooterPersen)->call($exportBanyak);
        $lebarSoal = $banyak->getColumnDimension('C')->getWidth();
        $this->assertEqualsWithDelta(2.4, $lebarSoal, 0.01, '58 soal → kolom sempit');
        // Nomor soal bersusun (bukan dikecilkan): ukurannya sama dgn nomor 1–9 (laporan FL 30-11-2026).
        $rowHeaderA = (fn () => $this->rowHeaderA)->call($exportBanyak);
        $this->assertSame(58, (int) $banyak->getCell('BH' . $rowHeaderA)->getValue());
        $this->assertSame(\PhpOffice\PhpSpreadsheet\Style\Alignment::TEXTROTATION_STACK_PHPSPREADSHEET, $banyak->getStyle('BH' . $rowHeaderA)->getAlignment()->getTextRotation());
        $this->assertFalse($banyak->getStyle('BH' . $rowHeaderA)->getAlignment()->getShrinkToFit());
        $this->assertGreaterThanOrEqual(7.0, $banyak->getColumnDimension('BI')->getWidth(), '"Jumlah" tak terpotong');
        $this->assertLessThanOrEqual(22, $banyak->getColumnDimension('B')->getWidth(), 'kolom Nama maks 22');
        // Kolom berisi pecahan (kompleks 0.67, esai 7.5) dilebarkan; skor bulat (3) tetap sempit.
        $this->assertGreaterThanOrEqual(4.0, $banyak->getColumnDimension('E')->getWidth(), 'kompleks 0.67');
        $this->assertGreaterThanOrEqual(4.0, $banyak->getColumnDimension('G')->getWidth(), 'esai 7.5');
        $this->assertEqualsWithDelta($lebarSoal, $banyak->getColumnDimension('F')->getWidth(), 0.01, 'mencocokkan skor bulat 3');

        // Total lebar Bagian A jauh lebih kecil dari versi lama (4,5 per kolom) → cetakan lebih besar.
        $total = 0.0;
        for ($c = 1; $c <= 2 + 58 + 4; $c++) {
            $total += $banyak->getColumnDimension(\PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($c))->getWidth();
        }
        $this->assertLessThan(5 + 26 + 62 * 4.5, $total);
        $this->assertLessThan(200, $total);

        // Angka yg tak muat di kolom sempit dikecilkan otomatis, bukan jadi ####.
        $this->assertTrue($banyak->getStyle("C{$rowFooterPersen}")->getAlignment()->getShrinkToFit());
    }

    /** Poin #6: halaman landscape (5 soal → A4) + page break persis sebelum "B. Objektif (Jawaban)". */
    public function test_halaman_landscape_dan_page_break_sebelum_bagian_b(): void
    {
        $export = new UjianAnalisisExport($this->ujian, $this->ujianKelas);
        $export->array();
        $ref = new \ReflectionClass($export);
        $prop = $ref->getProperty('rowSeksiB');
        $prop->setAccessible(true);
        $rowSeksiB = $prop->getValue($export);

        $raw = Excel::raw($export, \Maatwebsite\Excel\Excel::XLSX);
        $tmp = tempnam(sys_get_temp_dir(), 'analisis') . '.xlsx';
        file_put_contents($tmp, $raw);
        $sheet = IOFactory::load($tmp)->getActiveSheet();
        unlink($tmp);

        $this->assertSame(\PhpOffice\PhpSpreadsheet\Worksheet\PageSetup::ORIENTATION_LANDSCAPE, $sheet->getPageSetup()->getOrientation());
        $this->assertSame(\PhpOffice\PhpSpreadsheet\Worksheet\PageSetup::PAPERSIZE_A4, $sheet->getPageSetup()->getPaperSize(), 'soal sedikit → A4');
        $this->assertSame(1, $sheet->getPageSetup()->getFitToWidth());
        $this->assertSame(1, $sheet->getPageSetup()->getFitToHeight(), 'Analisis Nilai pas 1 halaman');
        $this->assertEqualsWithDelta(0.25, $sheet->getPageMargins()->getLeft(), 0.001);

        $breaks = $sheet->getBreaks();
        $this->assertArrayHasKey("A{$rowSeksiB}", $breaks);
        $this->assertSame(\PhpOffice\PhpSpreadsheet\Worksheet\Worksheet::BREAK_ROW, $breaks["A{$rowSeksiB}"]);
    }

    public function test_index_kosong_utk_guru_yang_bukan_pengampu_kelas_manapun(): void
    {
        [$guruAmpuUser, $guruAmpu] = $this->buatGuru('guru_ampu_lain_index');
        Ngajar::create(['id_guru' => $guruAmpu->uuid, 'id_pelajaran' => $this->pelajaran->uuid, 'id_kelas' => $this->kelas->uuid]);
        $this->ujianKelas->update(['id_guru_pengampu' => $guruAmpu->uuid]);

        [$guruLainUser, $guruLain] = $this->buatGuru('guru_bukan_pengampu_index');
        Ngajar::create(['id_guru' => $guruLain->uuid, 'id_pelajaran' => $this->pelajaran->uuid, 'id_kelas' => $this->kelas->uuid]);

        $res = $this->actingAs($guruLainUser)->get(route('ujian.analisis.index', $this->ujian));
        $res->assertOk();
        $res->assertDontSee('Unduh Excel');
        $res->assertSee('Tidak ada kelas yang bisa diunduh');
    }
}
