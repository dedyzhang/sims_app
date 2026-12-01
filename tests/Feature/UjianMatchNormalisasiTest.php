<?php

namespace Tests\Feature;

use App\Models\Kelas;
use App\Models\Pelajaran;
use App\Models\Siswa;
use App\Models\Ujian;
use App\Models\UjianAttempt;
use App\Models\UjianJawaban;
use App\Models\UjianKelas;
use App\Models\UjianSoal;
use App\Models\User;
use App\Services\UjianGrader;
use App\Support\MatchText;
use App\Support\RichText;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Bug PAS019 (laporan FL 01-12-2026): soal MENCOCOKKAN dinilai 0 & tampil "(tak dijawab)"
 * padahal jawaban tersimpan. Browser siswa menerima pasangan versi RichText::clean() (HTML
 * sederhana — spasi `<span>&nbsp;</span>` Word ikut terbuang → "olehorang"), sedangkan penilai
 * membandingkan === dgn HTML Word mentah di DB. Semua data di sini DUMMY.
 */
class UjianMatchNormalisasiTest extends TestCase
{
    use RefreshDatabase;

    /** Versi di DB (tempel dari Word). */
    private const KIRI_WORD = [
        '<p class="MsoNormal" style="margin-bottom: .0001pt; line-height: normal;"><span lang="IN" style="font-size: 12.0pt; font-family: \'Times New Roman\',serif;">Bonus demografi disebut juga<o:p></o:p></span></p>',
        '<p class="MsoNormal" style="margin-bottom: .0001pt;"><span lang="IN">Agama Islam dibawa oleh<span style="mso-spacerun: yes;">&nbsp;</span>orang Persia<o:p></o:p></span></p>',
        '<!--[if gte mso 9]><xml><w:WordDocument></w:WordDocument></xml><![endif]--><p class="MsoNormal">Pusat&nbsp;perdagangan</p>',
    ];
    private const KANAN_WORD = [
        '<p class="MsoNormal"><span style="font-size:12pt">Jendela peluang</span></p>',
        '<p class="MsoNormal"><span lang="IN">Gujarat</span></p>',
        '<p class="MsoNormal">Malaka</p>',
    ];
    /** Versi yg tersimpan di jawaban siswa (HTML sederhana, spasi "oleh orang" hilang). */
    private const KIRI_SISWA = ['<p>Bonus demografi disebut juga</p>', '<p>Agama Islam dibawa olehorang Persia</p>', '<p>Pusat perdagangan</p>'];
    private const KANAN_SISWA = ['<p>Jendela peluang</p>', '<p>Gujarat</p>', '<p>Malaka</p>'];

    private Ujian $ujian;
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::create(['username' => 'admin_match', 'password' => Hash::make('rahasia123'), 'access' => 'admin']);
        $this->ujian = Ujian::create([
            'id_pelajaran' => Pelajaran::create(['nama' => 'IPS Dummy', 'kkm' => 75])->uuid,
            'created_by' => $this->admin->uuid, 'judul' => 'PAS Dummy IPS', 'jenis' => 'pas',
            'target_nilai' => 'pas', 'durasi_menit' => 60, 'status' => 'draft',
        ]);
    }

    private function soalMatch(string $skorMode, int $poin): UjianSoal
    {
        $pairs = [];
        foreach (self::KIRI_WORD as $i => $kiri) {
            $pairs[] = ['left' => $kiri, 'right' => self::KANAN_WORD[$i]];
        }

        return UjianSoal::create([
            'id_ujian' => $this->ujian->uuid, 'tipe' => 'match', 'teks_soal' => 'Pasangkan!',
            'poin' => $poin, 'urutan' => 1, 'meta' => ['pairs' => $pairs], 'skor_mode' => $skorMode,
        ]);
    }

    /** @param array<int,string> $gantiKanan indeks pasangan => jawaban kanan pengganti */
    private function jawabanSiswa(array $gantiKanan = []): array
    {
        $jawaban = [];
        foreach (self::KIRI_SISWA as $i => $kiri) {
            $jawaban[$kiri] = $gantiKanan[$i] ?? self::KANAN_SISWA[$i];
        }

        return $jawaban;
    }

    // ── 1. Normalisasi ─────────────────────────────────────────────────────────

    public function test_normalisasi_menyamakan_html_word_dgn_html_sederhana(): void
    {
        $this->assertSame(MatchText::normalize(self::KIRI_WORD[0]), MatchText::normalize(self::KIRI_SISWA[0]));
        $this->assertSame(MatchText::normalize(self::KIRI_WORD[1]), MatchText::normalize(self::KIRI_SISWA[1]), '"oleh orang" vs "olehorang" harus cocok.');
        $this->assertSame(MatchText::normalize(self::KIRI_WORD[2]), MatchText::normalize(self::KIRI_SISWA[2]), 'NBSP vs spasi biasa harus cocok.');
        $this->assertSame(MatchText::normalize('<p>JENDELA Peluang</p>'), MatchText::normalize('jendela peluang'));
        $this->assertNotSame(MatchText::normalize('<p>Gujarat</p>'), MatchText::normalize('<p>Malaka</p>'));
    }

    /** strip_tags polos membuat pasangan yg isinya cuma gambar/rumus jadi '' semua (saling "cocok") — tak boleh. */
    public function test_normalisasi_pasangan_gambar_tidak_kosong_dan_tidak_saling_cocok(): void
    {
        $gambarA = '<p><img src="data:image/svg+xml;base64,AAAA" alt="rumus"></p>';
        $gambarB = '<p class="MsoNormal"><img src="data:image/svg+xml;base64,BBBB"></p>';
        $this->assertNotSame('', MatchText::normalize($gambarA));
        $this->assertNotSame(MatchText::normalize($gambarA), MatchText::normalize($gambarB));
        $this->assertSame(MatchText::normalize($gambarA), MatchText::normalize('<p class="MsoNormal"><span><img alt="x" src="data:image/svg+xml;base64,AAAA"></span></p>'));
    }

    // ── 2. Penilaian (UjianGrader::scoreMatch) ─────────────────────────────────

    public function test_proporsional_jawaban_berkunci_html_sederhana_dinilai_benar(): void
    {
        $soal = $this->soalMatch('proporsional', 2);
        $hasil = (new UjianGrader())->scoreObjective($soal, new UjianJawaban(['jawaban_pasangan' => $this->jawabanSiswa()]));

        $this->assertSame(['is_benar' => true, 'skor' => 6.0], $hasil);
    }

    public function test_proporsional_pasangan_yang_memang_salah_tetap_salah(): void
    {
        $soal = $this->soalMatch('proporsional', 2);
        // Gujarat & Malaka tertukar → hanya pasangan pertama benar.
        $jawaban = $this->jawabanSiswa([1 => '<p>Malaka</p>', 2 => '<p>Gujarat</p>']);
        $hasil = (new UjianGrader())->scoreObjective($soal, new UjianJawaban(['jawaban_pasangan' => $jawaban]));

        $this->assertSame(['is_benar' => false, 'skor' => 2.0], $hasil);
    }

    public function test_all_or_nothing_benar_semua_penuh_salah_satu_nol(): void
    {
        $soal = $this->soalMatch('all_or_nothing', 10);
        $grader = new UjianGrader();

        $this->assertSame(['is_benar' => true, 'skor' => 10], $grader->scoreObjective($soal, new UjianJawaban(['jawaban_pasangan' => $this->jawabanSiswa()])));
        $this->assertSame(['is_benar' => false, 'skor' => 0], $grader->scoreObjective($soal, new UjianJawaban(['jawaban_pasangan' => $this->jawabanSiswa([0 => '<p>Gujarat</p>'])])));
    }

    /** Alur NYATA: kunci jawaban = persis yg dikirim browser (RichText::clean dari HTML Word). */
    public function test_kunci_hasil_richtext_clean_dari_html_word_dinilai_benar(): void
    {
        $soal = $this->soalMatch('proporsional', 1);
        $jawaban = [];
        foreach (self::KIRI_WORD as $i => $kiri) {
            $jawaban[RichText::clean($kiri)] = RichText::clean(self::KANAN_WORD[$i]);
        }

        $this->assertSame(['is_benar' => true, 'skor' => 3.0], (new UjianGrader())->scoreObjective($soal, new UjianJawaban(['jawaban_pasangan' => $jawaban])));
    }

    // ── 3. Halaman detail hasil & export analisis ──────────────────────────────

    public function test_halaman_detail_hasil_menampilkan_jawaban_bukan_tak_dijawab(): void
    {
        $soal = $this->soalMatch('proporsional', 2);
        $kelas = Kelas::create(['tingkat' => 8, 'kelas' => 'Z']);
        $uk = UjianKelas::create(['id_ujian' => $this->ujian->uuid, 'id_kelas' => $kelas->uuid, 'token_masuk' => 'DUMMY1']);
        $siswaUser = User::create(['username' => 'siswa_match_dummy', 'password' => Hash::make('rahasia123'), 'access' => 'siswa']);
        Siswa::create(['id_login' => $siswaUser->uuid, 'id_kelas' => $kelas->uuid, 'nama' => 'Siswa Dummy', 'nis' => '9901', 'jk' => 'L', 'face_descriptor' => [0.1, 0.2]]);
        $attempt = UjianAttempt::create(['id_ujian_kelas' => $uk->uuid, 'id_siswa' => $siswaUser->uuid, 'urutan_soal' => [$soal->uuid], 'urutan_opsi' => [], 'status' => UjianAttempt::STATUS_DINILAI, 'total_skor' => 100]);
        UjianJawaban::create(['id_attempt' => $attempt->uuid, 'id_soal' => $soal->uuid, 'jawaban_pasangan' => $this->jawabanSiswa([2 => '<p>Gujarat</p>']), 'skor_diperoleh' => 2, 'is_benar' => false]);

        $res = $this->actingAs($this->admin)->get(route('ujian.hasil.detail', [$this->ujian, $siswaUser]));
        $res->assertOk();
        $res->assertDontSee('(tak dijawab)');
        $res->assertSee('Jendela peluang');
        // Pasangan ke-3 memang salah (Gujarat, kunci Malaka) → kunci tetap ditampilkan HANYA utk yg salah.
        $this->assertSame(1, substr_count($res->getContent(), '(kunci: '));
    }

    public function test_export_analisis_item_pasangan_dihitung_benar(): void
    {
        $soal = $this->soalMatch('proporsional', 1);
        $jawaban = new UjianJawaban(['jawaban_pasangan' => $this->jawabanSiswa([2 => '<p>Gujarat</p>'])]);
        $hasil = $soal->itemBenarList()->map(fn ($item) => $soal->itemDipilihBenar($jawaban, $item))->all();

        $this->assertSame([true, true, false], $hasil);
    }

    // ── 4. Pencegahan: pasangan dibersihkan saat disimpan ──────────────────────

    public function test_bersihkan_html_word_tanpa_mengubah_teks(): void
    {
        foreach (self::KIRI_WORD as $kiri) {
            $bersih = MatchText::bersihkanHtml($kiri);
            foreach (['class=', 'style=', 'lang=', '<span', '<o:p', '<!--', '<xml', 'mso-'] as $sisa) {
                $this->assertStringNotContainsStringIgnoringCase($sisa, $bersih);
            }
            $this->assertSame(MatchText::normalize($kiri), MatchText::normalize($bersih), 'Teks tak boleh berubah.');
            $this->assertSame($bersih, RichText::clean($bersih), 'Yg dikirim ke siswa (clean) harus PERSIS sama dgn yg tersimpan.');
        }
        // Spasi pemisah kata dari <span>&nbsp;</span> Word TETAP ada (bukan "olehorang").
        $this->assertStringNotContainsString('olehorang', strip_tags(MatchText::bersihkanHtml(self::KIRI_WORD[1])));
    }

    public function test_simpan_soal_match_dari_form_membersihkan_html_word(): void
    {
        $this->actingAs($this->admin)->post(route('ujian.soal.store', $this->ujian), [
            'tipe' => 'match', 'teks_soal' => 'Pasangkan!', 'poin' => 1, 'skor_mode' => 'proporsional',
            'pasangan' => [
                ['kiri' => self::KIRI_WORD[1], 'kanan' => self::KANAN_WORD[1]],
                ['kiri' => self::KIRI_WORD[0], 'kanan' => self::KANAN_WORD[0]],
            ],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $pairs = UjianSoal::where('id_ujian', $this->ujian->uuid)->firstOrFail()->meta['pairs'];
        $this->assertCount(2, $pairs);
        $this->assertStringNotContainsString('olehorang', strip_tags($pairs[0]['left']));
        foreach ($pairs as $p) {
            $this->assertStringNotContainsString('<span', $p['left'] . $p['right']);
            $this->assertStringNotContainsString('MsoNormal', $p['left'] . $p['right']);
        }
    }

    public function test_impor_json_membersihkan_pasangan_match(): void
    {
        $json = json_encode(['soal' => [[
            'tipe' => 'match', 'teks_soal' => 'Pasangkan impor', 'poin' => 1,
            'meta' => ['pairs' => [
                ['left' => self::KIRI_WORD[0], 'right' => self::KANAN_WORD[0]],
                ['left' => self::KIRI_WORD[1], 'right' => self::KANAN_WORD[1]],
            ]],
        ]]]);

        $this->actingAs($this->admin)->post(route('ujian.soal.import', $this->ujian), [
            'file' => UploadedFile::fake()->createWithContent('soal.json', $json), 'mode' => 'append',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $pairs = UjianSoal::where('id_ujian', $this->ujian->uuid)->firstOrFail()->meta['pairs'];
        $this->assertCount(2, $pairs);
        foreach ($pairs as $i => $p) {
            $this->assertStringNotContainsString('MsoNormal', $p['left'] . $p['right']);
            $this->assertSame(MatchText::normalize(self::KIRI_WORD[$i]), MatchText::normalize($p['left']));
        }
    }
}
