<?php

namespace Tests\Feature;

use App\Models\Guru;
use App\Models\Pelajaran;
use App\Models\PerangkatKisi;
use App\Models\PerangkatKisiSoal;
use App\Models\PerangkatMateri;
use App\Models\PerangkatOnline;
use App\Models\PerangkatTp;
use App\Models\Semester;
use App\Models\Setting;
use App\Models\User;
use App\Support\IsiHtml;
use App\Support\PerangkatCetak;
use App\Support\PerangkatHitung;
use App\Support\PerangkatPdf;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use Tests\TestCase;
use ZipArchive;

class PerangkatCetakTest extends TestCase
{
    use RefreshDatabase;

    private Guru $guru;

    private PerangkatOnline $p;

    private PerangkatKisi $kisi;

    private PerangkatTp $tp;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        Http::preventStrayRequests();
        Semester::create(['semester' => 1, 'tahun' => '2026/2027', 'aktif' => true]);
        $this->guru = $this->buatGuru('guru', 'Guru Contoh');
        $mapel = Pelajaran::create(['nama' => 'Bahasa Inggris', 'kode' => 'ING', 'urutan' => 1, 'jp' => 3, 'kkm' => 75]);
        $this->p = PerangkatOnline::create(['id_guru' => $this->guru->uuid, 'id_pelajaran' => $mapel->uuid, 'tingkat' => 7, 'tahun' => '2026/2027', 'jp_per_minggu' => 3, 'cp' => [['nama' => 'Menyimak', 'teks' => str_repeat('Teks CP menyimak yang panjang. ', 60)]]]);
        $m = PerangkatMateri::create(['id_perangkat' => $this->p->uuid, 'semester' => 1, 'nama' => 'Perkenalan diri']);
        $this->tp = PerangkatTp::create(['id_materi' => $m->uuid, 'elemen' => 'Menyimak', 'tujuan' => 'Memperkenalkan <b>diri</b> & teman', 'jp' => 3]);
        $this->kisi = PerangkatKisi::create(['id_perangkat' => $this->p->uuid, 'semester' => 1, 'jenis_penilaian' => PerangkatKisi::JENIS[0], 'urutan' => 1]);
        $this->soal('<p>Berapa <b>hasil</b> 2 + 2?</p>', 1);
        $this->actingAs($this->guru->user);
    }

    private function buatGuru(string $akses, string $nama): Guru
    {
        $u = User::create(['username' => 'ct_'.Str::random(6), 'password' => Hash::make('password'), 'access' => $akses]);

        return Guru::create(['id_login' => $u->uuid, 'nama' => $nama, 'nik' => Str::random(8), 'jk' => 'L', 'face_descriptor' => [0.1]]);
    }

    private function soal(string $tanya, int $urutan): PerangkatKisiSoal
    {
        return PerangkatKisiSoal::create(['id_kisi' => $this->kisi->uuid, 'id_tp' => $this->tp->uuid, 'urutan' => $urutan, 'tipe' => 'mcq', 'kunci' => 'A', 'indikator' => '=1+1', 'soal' => ['teks' => $tanya, 'opsi' => ['Empat', 'Lima']]]);
    }

    private function unduh(string $format, array $q = [])
    {
        return $this->get(route('susun.cetak', ['perangkat' => $this->p, 'format' => $format] + $q));
    }

    private function excel(string $isi): Spreadsheet
    {
        $f = tempnam(sys_get_temp_dir(), 'ct');
        file_put_contents($f, $isi);
        $b = IOFactory::createReader('Xlsx')->load($f);
        unlink($f);

        return $b;
    }

    private function word(string $isi): array
    {
        $f = tempnam(sys_get_temp_dir(), 'ct');
        file_put_contents($f, $isi);
        $z = new ZipArchive;
        $this->assertTrue($z->open($f));
        $xml = $z->getFromName('word/document.xml');
        $media = count(array_filter(range(0, $z->numFiles - 1), fn ($i) => str_starts_with($z->getNameIndex($i), 'word/media/')));
        $z->close();
        unlink($f);

        return [$xml, $media];
    }

    private function png(): string
    {
        $im = imagecreatetruecolor(40, 20);
        ob_start();
        imagepng($im);

        return ob_get_clean();
    }

    public function test_guru_lain_dan_kisi_dari_perangkat_lain_ditolak(): void
    {
        $lain = PerangkatOnline::create(['tingkat' => 8] + $this->p->only(['id_guru', 'id_pelajaran', 'tahun', 'jp_per_minggu', 'cp']));
        $this->get(route('susun.cetak', ['perangkat' => $lain, 'format' => 'pdf', 'k' => $this->kisi->uuid]))->assertNotFound();
        $this->get(route('susun.edit', $this->p).'/cetak/exe')->assertNotFound();

        $this->actingAs($this->buatGuru('guru', 'Guru Lain')->user);
        foreach (['pdf', 'docx', 'xlsx'] as $f) {
            $this->unduh($f)->assertForbidden();
        }
        auth()->logout();
        $this->unduh('pdf')->assertRedirect();
    }

    public function test_pdf_berisi_semua_lembar(): void
    {
        $r = $this->unduh('pdf')->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF-', $r->getContent());
        $this->assertGreaterThanOrEqual(11, preg_match_all('~/Type\s*/Page\b~', $r->getContent()));
        $this->assertStringContainsString('Perangkat Ajar - Bahasa Inggris - Kelas VII - 2026-2027.pdf', $r->headers->get('Content-Disposition'));
    }

    public function test_word_sah_dan_teks_guru_tidak_menjadi_xml(): void
    {
        [$xml] = $this->word($this->unduh('docx')->assertOk()->getContent());
        $this->assertNotFalse(simplexml_load_string($xml));
        $this->assertStringContainsString('Memperkenalkan &lt;b&gt;diri&lt;/b&gt; &amp; teman', $xml);
        $this->assertStringContainsString('LEMBAR SOAL', $xml);
    }

    public function test_warna_tabel_sama_di_word_dan_excel_dan_hurufnya_terbaca(): void
    {
        [$xml] = $this->word($this->unduh('docx')->assertOk()->getContent());
        $excel = $this->excel($this->unduh('xlsx')->assertOk()->getContent());
        $tahunan = $excel->getSheetByName('Program tahunan');
        $kode = collect($tahunan->getCoordinates())->first(fn ($c) => $tahunan->getCell($c)->getValue() === (new PerangkatHitung($this->p->fresh()))->kode()[$this->tp->uuid]);
        $latar = $tahunan->getStyle($kode)->getFill()->getStartColor()->getRGB();
        $this->assertSame('D3E3FC', $latar);
        $this->assertStringContainsString('w:fill="'.$latar.'"', $xml);
        $this->assertStringContainsString('<w:color w:val="FFFFFF"/>', $xml);

        // Tulisan di atas latar berwarna minimal berkontras 4,5 banding 1.
        $terang = function (string $rgb): float {
            [$r, $g, $b] = array_map(fn ($h) => ($v = hexdec($h) / 255) <= 0.03928 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4, str_split($rgb, 2));

            return 0.2126 * $r + 0.7152 * $g + 0.0722 * $b;
        };
        $diperiksa = 0;
        foreach ($excel->getAllSheets() as $sheet) {
            foreach ($sheet->getCoordinates() as $c) {
                $gaya = $sheet->getStyle($c);
                if ((string) $sheet->getCell($c)->getValue() === '' || $gaya->getFill()->getFillType() !== 'solid') {
                    continue;
                }
                $l = [$terang($gaya->getFill()->getStartColor()->getRGB()), $terang($gaya->getFont()->getColor()->getRGB())];
                $this->assertGreaterThanOrEqual(4.5, (max($l) + 0.05) / (min($l) + 0.05), $sheet->getTitle().' '.$c);
                $diperiksa++;
            }
        }
        $this->assertGreaterThan(50, $diperiksa);
    }

    public function test_excel_satu_sheet_per_lembar_nol_tetap_tampil_dan_isian_bukan_rumus(): void
    {
        $b = $this->excel($this->unduh('xlsx')->assertOk()->getContent());
        $this->assertCount(count(PerangkatCetak::DOKUMEN), $b->getSheetNames());
        $kisi = collect($b->getSheetByName('Kisi-kisi')->toArray(null, false, false))->flatten();
        $this->assertTrue($kisi->contains('=1+1'));
        foreach ($b->getSheetByName('Kisi-kisi')->getCoordinates() as $c) {
            $this->assertNotSame('f', $b->getSheetByName('Kisi-kisi')->getCell($c)->getDataType());
        }
        $minggu = collect($b->getSheetByName('Minggu efektif')->toArray(null, true, false))->flatten();
        $this->assertTrue($minggu->contains(fn ($v) => $v === 0 || $v === 0.0));
        $this->assertFalse($minggu->contains(fn ($v) => is_string($v) && str_starts_with($v, '#')));
    }

    public function test_pilihan_lembar_dan_satu_kisi_dihormati(): void
    {
        $this->assertSame(['Program tahunan'], $this->excel($this->unduh('xlsx', ['dok' => ['tahunan', 'ngawur', ['x']]])->getContent())->getSheetNames());
        $this->assertSame(['Kisi-kisi', 'Lembar soal'], $this->excel($this->unduh('xlsx', ['k' => $this->kisi->uuid])->getContent())->getSheetNames());
        $this->unduh('pdf', ['dok' => ['ngawur']])->assertRedirect()->assertSessionHas('error');
    }

    public function test_tanda_tangan_kepala_hanya_setelah_disahkan(): void
    {
        $ttd = fn () => collect((new PerangkatCetak($this->p->fresh()))->lembar(['tahunan'])[0]['blok'])->firstWhere('jenis', 'ttd');
        $this->assertNull($ttd()['guru']['gambar']);

        Storage::disk('public')->put('ttd/guru.png', $this->png());
        Storage::disk('public')->put('ttd/kepala.png', $this->png());
        $this->guru->update(['tanda_tangan' => 'ttd/guru.png']);
        Setting::set('ttd_kepala_sekolah', 'ttd/kepala.png');
        $this->assertNotNull($ttd()['guru']['gambar']);
        $this->assertNull($ttd()['kepala']['gambar']);

        $this->p->forceFill(['status' => 'disahkan', 'disahkan_pada' => now()])->save();
        $this->assertNotNull($ttd()['kepala']['gambar']);
        $this->assertGreaterThan(0, $this->word($this->unduh('docx', ['dok' => ['tahunan']])->getContent())[1]);
    }

    public function test_cap_sekolah_hanya_setelah_disahkan(): void
    {
        Storage::disk('public')->put('ttd/cap.png', $this->png());
        Setting::set('cap_sekolah', 'ttd/cap.png');
        $kepala = fn () => collect((new PerangkatCetak($this->p->fresh()))->lembar(['tahunan'])[0]['blok'])->firstWhere('jenis', 'ttd')['kepala'];
        $this->assertNull($kepala()['gambar']);
        $this->assertFalse($kepala()['cap']);

        $this->p->forceFill(['status' => 'disahkan', 'disahkan_pada' => now()])->save();
        $this->assertTrue($kepala()['cap']);
        $this->assertSame(240, $kepala()['gambar']['w']);
        Storage::disk('public')->put('ttd/kepala.png', $this->png());
        Setting::set('ttd_kepala_sekolah', 'ttd/kepala.png');
        $this->assertSame(400, $kepala()['gambar']['w']);
        foreach (['pdf', 'docx', 'xlsx'] as $f) {
            $this->unduh($f, ['dok' => ['pengesahan', 'semester1', 'tahunan']])->assertOk();
        }
    }

    public function test_logo_sampul_bisa_diganti_admin_tanpa_mengubah_kop(): void
    {
        $logo = fn () => collect((new PerangkatCetak($this->p))->lembar(['sampul'])[0]['blok'])->firstWhere('jenis', 'gambar')['gambar'];
        $bawaan = $logo();
        $this->post(route('setting.kopRapor.save'), ['logo_sampul_perangkat' => UploadedFile::fake()->image('a.png', 90, 30)])->assertForbidden();

        $admin = User::create(['username' => 'ct_admin', 'password' => Hash::make('password'), 'access' => 'admin']);
        $this->actingAs($admin)->get(route('setting.kopRapor'))->assertOk()->assertSee('Logo Sampul Perangkat Ajar');
        $this->post(route('setting.kopRapor.save'), ['logo_sampul_perangkat' => UploadedFile::fake()->image('a.png', 90, 30)])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame([90, 30], [$logo()['w'], $logo()['h']]);
        $this->assertEmpty(Setting::get('kop_logo_kanan'));
        $this->post(route('setting.kopRapor.save'), ['hapus_logo_sampul_perangkat' => 1])->assertRedirect();
        $this->assertSame($bawaan, $logo());
    }

    public function test_html_berbahaya_dan_gambar_luar_tidak_ikut(): void
    {
        Storage::disk('public')->put('soal/a.png', $this->png());
        $this->soal('<p onclick="x()">Aman<script>alert(1)</script></p><img src="https://contoh.test/a.png"><img src="/storage/../../.env"><img src="file:///etc/passwd"><img src="/storage/soal/a.png">', 2);
        foreach (['pdf', 'docx', 'xlsx'] as $f) {
            $this->unduh($f, ['dok' => ['soal']])->assertOk();
        }
        Http::assertNothingSent();
        [$xml, $media] = $this->word($this->unduh('docx', ['dok' => ['soal']])->getContent());
        $this->assertStringNotContainsString('alert(1)', $xml);
        $this->assertSame(1, substr_count($xml, 'descr="Gambar soal"'));
        $this->assertNull(IsiHtml::gambar('/storage/../../.env'));
    }

    public function test_huruf_mandarin_diarahkan_ke_word(): void
    {
        $this->soal('<p>你好 artinya?</p>', 2);
        $this->unduh('pdf')->assertRedirect()->assertSessionHas('error');
        $this->unduh('pdf', ['dok' => ['tahunan']])->assertOk();
        $this->assertStringContainsString('你好', $this->word($this->unduh('docx')->getContent())[0]);
        $this->assertFalse(PerangkatPdf::adaHurufKhusus([['data' => '你好', 't' => 'biasa']]));
    }

    public function test_halaman_menampilkan_tombol_cetak_dan_keterangan_tanda_tangan(): void
    {
        $this->get(route('susun.edit', $this->p))->assertOk()->assertSee('bukaCetak()', false)->assertSee('Unggah di profil')->assertSee('baru tercetak setelah perangkat disahkan');
        $this->get(route('susun.edit', ['perangkat' => $this->p, 'bagian' => 'kisi']))->assertOk()->assertSee('aria-label="Cetak '.$this->kisi->jenis_penilaian, false);
        $this->get(route('susun.edit', ['perangkat' => $this->p, 'bagian' => 'kisi', 'k' => $this->kisi->uuid]))->assertOk()->assertSee('Cetak kisi-kisi');
    }

    public function test_perangkat_kosong_tetap_bisa_dicetak(): void
    {
        $this->kisi->soal()->delete();
        $this->kisi->delete();
        $this->p->materi()->delete();
        $this->p->update(['cp' => null]);
        foreach (['pdf', 'docx', 'xlsx'] as $f) {
            $this->unduh($f)->assertOk();
        }
    }
}
