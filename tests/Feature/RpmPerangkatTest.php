<?php

namespace Tests\Feature;

use App\Models\Guru;
use App\Models\Pelajaran;
use App\Models\PerangkatMateri;
use App\Models\PerangkatOnline;
use App\Models\PerangkatTp;
use App\Models\RpmDigital;
use App\Models\Semester;
use App\Models\Setting;
use App\Models\User;
use App\Services\GeminiService;
use App\Support\RpmCetak;
use App\Support\RpmSusun;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Smalot\PdfParser\Parser;
use Tests\TestCase;
use ZipArchive;

class RpmPerangkatTest extends TestCase
{
    use RefreshDatabase;

    private Guru $guru;

    private PerangkatOnline $p;

    private PerangkatMateri $m;

    /** @var list<PerangkatTp> */
    private array $tp;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        Storage::fake('local');
        Http::preventStrayRequests();
        Semester::create(['semester' => 1, 'tahun' => '2026/2027', 'aktif' => true]);
        $this->guru = $this->buatGuru('guru', 'Guru Contoh');
        $mapel = Pelajaran::create(['nama' => 'Bahasa Inggris', 'kode' => 'ING', 'urutan' => 1, 'jp' => 3, 'kkm' => 75]);
        $this->p = PerangkatOnline::create(['id_guru' => $this->guru->uuid, 'id_pelajaran' => $mapel->uuid, 'tingkat' => 8, 'tahun' => '2026/2027', 'jp_per_minggu' => 3, 'cp' => [['nama' => 'Menyimak', 'teks' => 'CP menyimak resmi'], ['nama' => 'Menulis', 'teks' => 'CP menulis resmi']]]);
        $this->m = PerangkatMateri::create(['id_perangkat' => $this->p->uuid, 'semester' => 1, 'nama' => 'Perkenalan diri', 'urutan' => 1]);
        foreach ([['Menyimak', 'Memperkenalkan diri', 6], ['Menulis', 'Menemukan <b>informasi</b> & rincian', 5], ['Menulis', 'Menulis profil diri', 5]] as $i => [$e, $t, $jp]) {
            $this->tp[] = PerangkatTp::create(['id_materi' => $this->m->uuid, 'elemen' => $e, 'tujuan' => $t, 'jp' => $jp, 'urutan' => $i + 1, 'kktp' => ['K1', 'K2', 'K3', 'K4']]);
        }
        $this->actingAs($this->guru->user);
    }

    private function buatGuru(string $akses, string $nama): Guru
    {
        $u = User::create(['username' => 'rp_'.Str::random(6), 'password' => Hash::make('password'), 'access' => $akses]);

        return Guru::create(['id_login' => $u->uuid, 'nama' => $nama, 'nik' => Str::random(8), 'jk' => 'L', 'face_descriptor' => [0.1]]);
    }

    private function ids(int ...$i): array
    {
        return array_map(fn ($x) => $this->tp[$x]->uuid, $i ?: [0, 1, 2]);
    }

    private function buat(array $lain = []): RpmDigital
    {
        $this->postJson(route('rpm.materi.store'), $lain + ['materi' => $this->m->uuid, 'tp' => $this->ids(), 'per' => 3])->assertOk();

        return RpmDigital::where('id_materi', $this->m->uuid)->firstOrFail();
    }

    private function isi(RpmDigital $rpm, int $ke, string $teks, ?string $versi = null)
    {
        return $this->putJson(route('rpm.materi.isi', $rpm), ['versi' => $versi ?? RpmSusun::versi($rpm->fresh()->susunan), 'bagian' => 'pertemuan', 'ke' => $ke, 'isi' => array_fill_keys(array_keys(RpmSusun::LANGKAH), $teks)]);
    }

    private function gemini(array ...$jawab): void
    {
        $this->guru->user->setGeminiApiKey('kunci-uji-lokal');
        $this->mock(GeminiService::class, function ($m) use ($jawab) {
            foreach ($jawab as $j) {
                $m->shouldReceive('generate')->once()->ordered()->andReturnUsing(function ($prompt) use ($j) {
                    $this->prompt[] = $prompt;

                    return ['text' => json_encode($j), 'model' => 'uji', 'prompt_tokens' => 1, 'completion_tokens' => 1];
                });
            }
        });
    }

    /** @var list<string> */
    private array $prompt = [];

    private function kegiatan(int $no, string $x = 'AI'): array
    {
        return ['no' => $no, 'awal' => ["1. $x awal", "$x awal dua"], 'memahami' => ["$x <i>paham</i>"], 'mengaplikasi' => ["$x latihan $no"], 'merefleksi' => ["$x refleksi"], 'penutup' => ["$x tutup"]];
    }

    public function test_jp_tujuan_dibagi_ke_pertemuan_berurutan(): void
    {
        $t = [['id' => 'a', 'jp' => 6], ['id' => 'b', 'jp' => 5], ['id' => 'c', 'jp' => 5]];
        $h = RpmSusun::bagi($t, 3);
        $this->assertSame([3, 3, 3, 3, 3, 1], array_column($h, 'jp'));
        $this->assertSame([['a'], ['a'], ['b'], ['b', 'c'], ['c'], ['c']], array_column($h, 'tp'));
        $this->assertSame([], RpmSusun::bagi([], 3));
        $this->assertSame([[1, ['a']]], array_map(fn ($x) => [$x['jp'], $x['tp']], RpmSusun::bagi([['id' => 'a', 'jp' => 1]], 8)));
    }

    public function test_rpm_menyalin_data_perangkat_apa_adanya(): void
    {
        $rpm = $this->buat(['tp' => $this->ids(1, 0)]);
        $s = $rpm->susunan;
        $this->assertSame(['Memperkenalkan diri', 'Menemukan <b>informasi</b> & rincian'], array_column($s['sumber']['tp'], 'tujuan'));
        $this->assertSame(['ME.8.1', 'MN.8.1'], array_column($s['sumber']['tp'], 'kode'));
        $this->assertSame(['CP menyimak resmi', 'CP menulis resmi'], array_column($s['sumber']['cp'], 'teks'));
        $this->assertSame([$this->tp[2]->uuid], $s['lewat']);
        $this->assertCount(4, $s['pertemuan']);
        $this->assertSame(['perangkat', 'VIII', '1 (Ganjil)', '11 JP (4 pertemuan)', 'RPM Bahasa Inggris kelas VIII: Perkenalan diri'], [$rpm->source_type, $rpm->kelas, $rpm->semester, $rpm->alokasi_waktu, $rpm->title]);
        $this->assertStringContainsString('Penilaian sumatif materi Perkenalan diri (2 JP)', $s['asesmen']['akhir']);
    }

    public function test_satu_materi_hanya_satu_rpm(): void
    {
        $a = $this->buat();
        $this->isi($a, 0, 'Tulisan guru')->assertOk();
        $b = $this->buat(['per' => 2]);
        $this->assertTrue($a->is($b));
        $this->assertSame('Tulisan guru', $b->susunan['pertemuan'][0]['awal']);
        $this->assertSame(1, RpmDigital::count());
    }

    public function test_pilihan_yang_tidak_sah_ditolak(): void
    {
        $kirim = fn (array $x) => $this->postJson(route('rpm.materi.store'), $x + ['materi' => $this->m->uuid, 'tp' => $this->ids(), 'per' => 3]);
        $kirim(['tp' => []])->assertUnprocessable();
        $kirim(['tp' => [(string) Str::uuid()]])->assertUnprocessable();
        $kirim(['per' => 0])->assertUnprocessable();
        $kirim(['materi' => (string) Str::uuid()])->assertNotFound();
        $this->tp[0]->update(['jp' => 0]);
        $kirim(['tp' => $this->ids(0)])->assertUnprocessable();
        $this->m->update(['nama' => ' ']);
        $kirim([])->assertUnprocessable();
        $this->assertSame(0, RpmDigital::count());
    }

    public function test_guru_lain_ditolak_dan_kurikulum_hanya_melihat(): void
    {
        $rpm = $this->buat();
        $lain = $this->buatGuru('guru', 'Guru Lain');
        $this->actingAs($lain->user);
        $this->get(route('rpm.show', $rpm))->assertForbidden();
        $this->get(route('rpm.export-pdf', $rpm))->assertForbidden();
        $this->isi($rpm, 0, 'X')->assertForbidden();
        $this->putJson(route('rpm.materi.atur', $rpm), ['tp' => $this->ids(), 'per' => 3, 'versi' => str_repeat('a', 32)])->assertForbidden();
        $this->postJson(route('rpm.materi.ai', $rpm))->assertForbidden();
        $this->postJson(route('rpm.materi.store'), ['materi' => $this->m->uuid, 'tp' => $this->ids(), 'per' => 3])->assertForbidden();

        $this->actingAs($this->buatGuru('kurikulum', 'Kurikulum Contoh')->user);
        $this->get(route('rpm.show', $rpm))->assertOk()->assertSee('Guru Contoh')->assertDontSee('Ubah persiapan mengajar')->assertDontSee('Hapus RPM ini');
        // Daftarnya hanya berisi RPM milik sendiri, termasuk untuk Kurikulum dan lewat alamat lama.
        foreach ([[], ['scope' => 'all'], ['search' => 'a']] as $q) {
            $this->get(route('rpm.index', $q))->assertOk()->assertDontSee('semua guru')->assertDontSee($rpm->title);
        }
        $this->isi($rpm, 0, 'X')->assertForbidden();

        $this->actingAs(User::create(['username' => 'rp_siswa', 'password' => Hash::make('password'), 'access' => 'siswa']));
        $this->get(route('rpm.show', $rpm))->assertForbidden();
    }

    public function test_isian_tersimpan_dan_halaman_basi_tidak_menimpa(): void
    {
        $rpm = $this->buat();
        $lama = RpmSusun::versi($rpm->susunan);
        $r = $this->isi($rpm, 1, "Satu\nDua")->assertOk()->assertJsonPath('kurang.pertemuan', 5);
        $this->assertSame($r->json('versi'), RpmSusun::versi($rpm->fresh()->susunan));
        $this->isi($rpm, 1, "Satu\nDua", $lama)->assertOk(); // kiriman ulang
        $this->isi($rpm, 1, 'Beda', $lama)->assertConflict();
        $this->isi($rpm, 9, 'Beda')->assertUnprocessable();
        $this->assertSame("Satu\nDua", $rpm->fresh()->susunan['pertemuan'][1]['awal']);
        $this->assertSame([$this->tp[0]->uuid], $rpm->fresh()->susunan['pertemuan'][1]['tp']);

        $kirim = fn (array $isi) => $this->putJson(route('rpm.materi.isi', $rpm), ['versi' => RpmSusun::versi($rpm->fresh()->susunan), 'bagian' => 'persiapan', 'isi' => $isi]);
        $kirim(['profil' => [8, 3], 'metode' => 'Diskusi', 'media' => null])->assertOk()->assertJsonPath('susunan.persiapan.profil', [3, 8])->assertJsonPath('kurang.persiapan', true);
        $kirim(['profil' => [9]])->assertUnprocessable();
        $this->putJson(route('rpm.materi.isi', $rpm), ['versi' => $lama, 'bagian' => 'sumber', 'isi' => ['materi' => 'X']])->assertUnprocessable();
    }

    public function test_atur_ulang_memindahkan_kegiatan_dan_minta_yakin_bila_ada_yang_terhapus(): void
    {
        $rpm = $this->buat();
        for ($i = 0; $i < 6; $i++) {
            $this->isi($rpm, $i, "Kegiatan $i")->assertOk();
        }
        $atur = fn (array $x) => $this->putJson(route('rpm.materi.atur', $rpm), $x + ['tp' => $this->ids(), 'per' => 3, 'versi' => RpmSusun::versi($rpm->fresh()->susunan)]);
        $atur(['versi' => str_repeat('a', 32)])->assertConflict();
        $atur(['tp' => $this->ids(1, 2)])->assertUnprocessable()->assertJsonPath('hilang', 2);
        $this->assertCount(6, $rpm->fresh()->susunan['pertemuan']);
        $atur(['tp' => $this->ids(1, 2), 'yakin' => true])->assertOk();
        // Kegiatan mengikuti tujuannya, bukan nomor pertemuannya.
        $this->assertSame(['Kegiatan 2', 'Kegiatan 3', 'Kegiatan 4', 'Kegiatan 5'], array_column($rpm->fresh()->susunan['pertemuan'], 'awal'));
        $atur(['per' => 2])->assertOk();
        $this->assertCount(8, $rpm->fresh()->susunan['pertemuan']);
        $this->assertSame([], $rpm->fresh()->susunan['lewat']);
    }

    public function test_perubahan_perangkat_diberitahukan_dan_rpm_tidak_ikut_berubah_sendiri(): void
    {
        $rpm = $this->buat(['tp' => $this->ids(0, 1)]);
        $this->get(route('rpm.show', $rpm))->assertOk()->assertDontSee('Perangkat Ajar sudah berubah');
        $this->tp[0]->update(['tujuan' => 'Tujuan baru', 'jp' => 3]);
        $this->get(route('rpm.show', $rpm))->assertSee('Perangkat Ajar sudah berubah')->assertSee('tujuan, jam pelajaran');
        $this->assertSame('Memperkenalkan diri', $rpm->fresh()->susunan['sumber']['tp'][0]['tujuan']);
        $this->putJson(route('rpm.materi.atur', $rpm), ['tp' => $this->ids(0, 1), 'per' => 3, 'versi' => RpmSusun::versi($rpm->susunan)])->assertOk()->assertJsonPath('susunan.sumber.tp.0.tujuan', 'Tujuan baru');
        $this->get(route('rpm.show', $rpm))->assertDontSee('Perangkat Ajar sudah berubah');

        PerangkatTp::create(['id_materi' => $this->m->uuid, 'elemen' => 'Menulis', 'tujuan' => 'Tambahan', 'jp' => 2, 'urutan' => 4]);
        $this->get(route('rpm.show', $rpm))->assertSee('Perangkat Ajar sudah berubah');
    }

    public function test_rpm_tetap_ada_setelah_materinya_dihapus(): void
    {
        $rpm = $this->buat();
        $this->m->tp()->delete();
        $this->m->delete();
        $this->get(route('rpm.show', $rpm))->assertOk()->assertSee('sudah tidak ada di Perangkat Ajar')->assertDontSee('aturUlang()">Atur pertemuan', false);
        $this->get(route('rpm.index'))->assertOk()->assertSee('RPM lain milik saya')->assertSee($rpm->title);
        $this->isi($rpm, 0, 'Masih bisa')->assertOk();
        $this->putJson(route('rpm.materi.atur', $rpm), ['tp' => $this->ids(), 'per' => 3, 'versi' => RpmSusun::versi($rpm->fresh()->susunan)])->assertUnprocessable();
        $this->get(route('rpm.export-pdf', $rpm))->assertOk();
    }

    public function test_ai_mengisi_yang_kosong_bertahap_tanpa_mengubah_data_guru(): void
    {
        $rpm = $this->buat(['catatan' => 'banyak kerja kelompok']);
        $this->isi($rpm, 0, 'Tulisan guru')->assertOk();
        $this->gemini(
            ['persiapan' => ['profil' => [8, 3, 99], 'metode' => 'Diskusi', 'media' => 'Kartu', 'murid' => 'Dasar'], 'asesmen' => ['awal' => 'Tanya jawab', 'proses' => 'Observasi', 'akhir' => 'JANGAN DIPAKAI'], 'tujuan' => ['ubah'], 'pertemuan' => [$this->kegiatan(1), $this->kegiatan(2), $this->kegiatan(3), $this->kegiatan(4)]],
            ['pertemuan' => [$this->kegiatan(5), $this->kegiatan(6)]],
        );
        $r = $this->postJson(route('rpm.materi.ai', $rpm))->assertOk()->assertJsonPath('kurang.pertemuan', 2);
        $s = $r->json('susunan');
        $this->assertSame('Tulisan guru', $s['pertemuan'][0]['awal']);
        $this->assertSame("AI awal\nAI awal dua", $s['pertemuan'][1]['awal']);
        $this->assertSame('AI paham', $s['pertemuan'][1]['memahami']);
        $this->assertSame([3, 8], $s['persiapan']['profil']);
        $this->assertStringContainsString('Penilaian sumatif', $s['asesmen']['akhir']);
        $this->assertSame($rpm->susunan['sumber'], $s['sumber']);
        $this->assertStringContainsString('banyak kerja kelompok', $this->prompt[0]);
        $this->assertStringNotContainsString('Guru Contoh', $this->prompt[0]);

        $this->postJson(route('rpm.materi.ai', $rpm))->assertOk()->assertJsonPath('kurang.ada', false);
        $this->assertStringContainsString('nomor 5, 6 saja', $this->prompt[1]);
        $this->assertStringNotContainsString('"persiapan"', $this->prompt[1]);
        $this->postJson(route('rpm.materi.ai', $rpm))->assertOk(); // sudah lengkap: tidak memanggil AI lagi
    }

    public function test_usulan_satu_pertemuan_tidak_langsung_disimpan(): void
    {
        $rpm = $this->buat();
        $this->isi($rpm, 1, 'Tulisan guru')->assertOk();
        $this->gemini(['pertemuan' => [$this->kegiatan(2, 'Usul')]], ['pertemuan' => []]);
        $this->postJson(route('rpm.materi.ai', $rpm), ['ke' => 1])->assertOk()->assertJsonPath('usulan.penutup', 'Usul tutup');
        $this->assertSame('Tulisan guru', $rpm->fresh()->susunan['pertemuan'][1]['penutup']);
        $this->postJson(route('rpm.materi.ai', $rpm), ['ke' => 1])->assertStatus(502);
        $this->postJson(route('rpm.materi.ai', $rpm), ['ke' => 9])->assertUnprocessable();
    }

    public function test_tanpa_api_key_ai_menolak_dengan_petunjuk(): void
    {
        $rpm = $this->buat();
        $this->postJson(route('rpm.materi.ai', $rpm))->assertUnprocessable()->assertJsonPath('butuh_kunci', true);
        $this->get(route('rpm.index'))->assertOk()->assertDontSee('Susun kegiatan dengan AI');
    }

    public function test_daftar_menunjukkan_keadaan_tiap_materi(): void
    {
        PerangkatMateri::create(['id_perangkat' => $this->p->uuid, 'semester' => 2, 'nama' => 'Liburan', 'urutan' => 1]);
        $this->get(route('rpm.index'))->assertOk()->assertSee('0 dari 2 materi sudah punya RPM')->assertSee('Lengkapi tujuan')->assertDontSee('RPM lain milik saya');
        $rpm = $this->buat();
        $this->get(route('rpm.index'))->assertSee('1 dari 2 materi sudah punya RPM')->assertSee('6 dari 6 pertemuan belum diisi')->assertDontSee('RPM lain milik saya');
        RpmDigital::create(['user_uuid' => $this->guru->user->uuid, 'title' => 'RPM cara lama', 'source_type' => 'manual', 'content' => 'Isi lama']);
        $this->get(route('rpm.index'))->assertSee('RPM lain milik saya')->assertSee('RPM cara lama')->assertDontSee($rpm->title);
        $this->get(route('rpm.index', ['search' => 'tidak ada']))->assertSee('Tidak ada RPM yang cocok');
        $this->get(route('rpm.edit', $rpm))->assertRedirect(route('rpm.show', $rpm));
        $this->put(route('rpm.update', $rpm), ['title' => 'X', 'content' => str_repeat('x', 40)])->assertNotFound();
    }

    public function test_cetak_pdf_dan_word_per_pertemuan(): void
    {
        $rpm = $this->buat();
        for ($i = 0; $i < 6; $i++) {
            $this->isi($rpm, $i, "Langkah satu ke-$i\nLangkah dua <b>tebal</b>")->assertOk();
        }
        $pdf = $this->get(route('rpm.export-pdf', $rpm))->assertOk()->getContent();
        $this->assertStringStartsWith('%PDF-', $pdf);
        $teks = (new Parser)->parseContent($pdf)->getText();
        foreach (['PERENCANAAN PEMBELAJARAN MENDALAM', '16 x 40 menit (6 pertemuan)', 'IDENTIFIKASI', 'DESAIN', 'PENGALAMAN', 'ASESMEN', 'PERTEMUAN 4 (3 JP), TUJUAN 2 DAN 3', 'PERTEMUAN 6 (1 JP), TUJUAN 3', 'Langkah satu ke-5', 'CP menulis resmi', 'LAMPIRAN 1: ASESMEN PADA PROSES PEMBELAJARAN', 'Guru Contoh'] as $x) {
            $this->assertStringContainsString($x, $teks);
        }

        $f = tempnam(sys_get_temp_dir(), 'rp');
        file_put_contents($f, $this->get(route('rpm.export-word', $rpm))->assertOk()->getContent());
        $z = new ZipArchive;
        $this->assertTrue($z->open($f));
        $xml = $z->getFromName('word/document.xml');
        $z->close();
        unlink($f);
        $this->assertNotFalse(simplexml_load_string($xml));
        $this->assertStringContainsString('Menemukan &lt;b&gt;informasi&lt;/b&gt; &amp; rincian', $xml);

        $this->isi($rpm, 0, '自我介绍')->assertOk();
        $this->get(route('rpm.export-pdf', $rpm))->assertRedirect(route('rpm.show', $rpm))->assertSessionHas('error');
        $this->get(route('rpm.export-word', $rpm))->assertOk();
    }

    public function test_tanda_tangan_kepala_dan_cap_tercetak_otomatis(): void
    {
        $rpm = $this->buat();
        $ttd = fn () => collect(RpmCetak::lembar($rpm->fresh())[0]['blok'])->firstWhere('jenis', 'ttd');
        $this->assertNull($ttd()['kepala']['gambar']);
        $this->assertNull($ttd()['guru']['gambar']);

        foreach (['kepala.png', 'cap.png', 'guru.png'] as $f) {
            Storage::disk('public')->put($f, UploadedFile::fake()->image($f, 200, 100)->getContent());
        }
        Setting::set('ttd_kepala_sekolah', 'kepala.png');
        $this->guru->update(['tanda_tangan' => 'guru.png']);
        $this->assertNotNull($ttd()['guru']['gambar']);
        $this->assertNotNull($ttd()['kepala']['gambar']);
        $this->assertFalse($ttd()['kepala']['cap']);
        Setting::set('cap_sekolah', 'cap.png');
        $this->assertTrue($ttd()['kepala']['cap']);
        $this->get(route('rpm.export-pdf', $rpm))->assertOk();
    }

    public function test_cetakan_memuat_centang_topik_dan_pertanyaan(): void
    {
        $rpm = $this->buat();
        $s = $rpm->susunan;
        unset($s['persiapan']['topik']); // RPM yang dibuat sebelum ada isian topik
        $rpm->update(['susunan' => $s]);
        $this->get(route('rpm.show', $rpm))->assertOk();
        $this->get(route('rpm.export-word', $rpm))->assertOk();

        $this->isi($rpm, 0, "Membuka kelas\n\"Apa kabar?\"\nPertanyaan pemantik: \"Siapa namamu?\"")->assertOk();
        $this->putJson(route('rpm.materi.isi', $rpm), ['versi' => RpmSusun::versi($rpm->fresh()->susunan), 'bagian' => 'persiapan', 'isi' => ['profil' => [3], 'topik' => "Salam\nPerkenalan"]])->assertOk();
        $baris = collect(RpmCetak::lembar($rpm->fresh())[0]['blok'])->firstWhere('jenis', 'tabel')['baris'];
        $soal = collect($baris)->flatten(1)->filter(fn ($x) => isset($x['soal']))->pluck('soal')->flatten(1);
        $this->assertSame(['DPL 3 Penalaran kritis'], $soal->where('tanda', '☑')->pluck('run.0.0')->values()->all());
        $this->assertCount(7, $soal->where('tanda', '☐'));
        $tanya = $soal->first(fn ($x) => $x['run'][0][0] === '"Apa kabar?"');
        $this->assertSame('i', $tanya['run'][0][1]);
        $this->assertArrayNotHasKey('tanda', $tanya);
        $this->assertContains([['Pertanyaan pemantik: ', ''], ['"Siapa namamu?"', 'i']], $soal->pluck('run')->all());
        $this->assertContains("1. Salam\n2. Perkenalan", collect($baris)->flatten(1)->pluck('t')->all());
    }

    private function simpanLampiran(RpmDigital $rpm, array $isi, ?string $versi = null)
    {
        return $this->putJson(route('rpm.materi.isi', $rpm), ['versi' => $versi ?? RpmSusun::versi($rpm->fresh()->susunan), 'bagian' => 'lampiran', 'isi' => $isi]);
    }

    public function test_lampiran_soal_disimpan_dan_dicetak_berurutan(): void
    {
        $rpm = $this->buat();
        $s = $rpm->susunan;
        unset($s['lampiran']); // RPM yang dibuat sebelum ada lampiran soal
        $rpm->update(['susunan' => $s]);
        $this->get(route('rpm.show', $rpm))->assertOk()->assertSee('Lampiran soal');
        $this->assertCount(2, RpmCetak::lembar($rpm->fresh()));

        $soal = "Bacalah teks berikut.\n1. Nilai x<5 & y>2 adalah …\nA. satu\nB. dua\n\n2) Jelaskan!\n\nKunci jawaban\n1. B";
        $lama = RpmSusun::versi($rpm->fresh()->susunan);
        $this->simpanLampiran($rpm, ['awal' => $soal, 'akhir' => '1. Soal akhir'])->assertOk()->assertJsonPath('susunan.lampiran.awal', $soal);
        $this->simpanLampiran($rpm, ['awal' => 'Menimpa'], $lama)->assertConflict();
        $this->simpanLampiran($rpm, ['awal' => str_repeat('x', 15001)])->assertUnprocessable();

        $l = RpmCetak::lembar($rpm->fresh());
        $judul = fn (array $x) => $x['blok'][0]['baris'][0];
        $this->assertSame(['LAMPIRAN 1: ASESMEN AWAL PEMBELAJARAN', 'LAMPIRAN 2: ASESMEN PADA PROSES PEMBELAJARAN', 'LAMPIRAN 3: ASESMEN PADA AKHIR PEMBELAJARAN'], array_map($judul, array_slice($l, 1)));
        $this->assertSame([true, false, false, true], array_map(fn ($x) => in_array('ttd', array_column($x['blok'], 'jenis'), true), $l));
        $this->assertSame([['', 0], ['1.', 1], ['A.', 2], ['B.', 2], ['2)', 1], ['', 0], ['1.', 1]], array_map(fn ($x) => [$x['tanda'], $x['tingkat']], $l[1]['blok'][2]['baris']));

        $teks = (new Parser)->parseContent($this->get(route('rpm.export-pdf', $rpm))->assertOk()->getContent())->getText();
        foreach (['LAMPIRAN 3: ASESMEN PADA AKHIR PEMBELAJARAN', 'Nilai x<5 & y>2 adalah', 'Kunci jawaban', 'Soal akhir'] as $x) {
            $this->assertStringContainsString($x, $teks);
        }
        $f = tempnam(sys_get_temp_dir(), 'rp');
        file_put_contents($f, $this->get(route('rpm.export-word', $rpm))->assertOk()->getContent());
        $z = new ZipArchive;
        $z->open($f);
        $xml = $z->getFromName('word/document.xml');
        $z->close();
        unlink($f);
        $this->assertNotFalse(simplexml_load_string($xml));
        $this->assertStringContainsString('Nilai x&lt;5 &amp; y&gt;2 adalah', $xml);

        // Mengatur ulang pertemuan tidak menghapus soal.
        $this->putJson(route('rpm.materi.atur', $rpm), ['tp' => $this->ids(), 'per' => 2, 'versi' => RpmSusun::versi($rpm->fresh()->susunan)])->assertOk()->assertJsonPath('susunan.lampiran.akhir', '1. Soal akhir');
    }

    private function pdf(string $teks = 'LKPD milik guru', int $halaman = 1): string
    {
        return Pdf::loadHTML(implode('<div style="page-break-after:always"></div>', array_fill(0, $halaman, "<p>$teks</p>")))->output();
    }

    private function unggah(RpmDigital $rpm, UploadedFile $f, string $nama = 'LKPD')
    {
        return $this->postJson(route('rpm.lampiran.store', $rpm), ['berkas' => $f, 'nama' => $nama]);
    }

    public function test_lampiran_berkas_diunggah_digabung_dan_dihapus(): void
    {
        $rpm = $this->buat();
        $this->simpanLampiran($rpm, ['awal' => '1. Soal awal'])->assertOk();
        $this->unggah($rpm, UploadedFile::fake()->createWithContent('lkpd.pdf', $this->pdf(halaman: 2)), 'LKPD <b>satu</b>')->assertOk()
            ->assertJsonPath('susunan.berkas.0.halaman', 2)->assertJsonPath('susunan.lampiran.awal', '1. Soal awal');
        $this->unggah($rpm, UploadedFile::fake()->image('media.png', 1800, 900), 'Media gambar')->assertOk()
            ->assertJsonPath('susunan.berkas.1.jenis', 'gambar')->assertJsonPath('susunan.berkas.1.w', 1600);
        $berkas = $rpm->fresh()->susunan['berkas'];
        $this->assertCount(2, Storage::disk('local')->allFiles(RpmSusun::folderBerkas($rpm->uuid)));

        $isi = $this->get(route('rpm.export-pdf', $rpm))->assertOk()->getContent();
        $pdf = (new Parser)->parseContent($isi);
        $this->assertSame(2, substr_count($pdf->getText(), 'LKPD milik guru'));
        foreach (['Daftar lampiran', 'LKPD <b>satu</b>', 'LAMPIRAN 4: MEDIA GAMBAR'] as $x) {
            $this->assertStringContainsString($x, $pdf->getText());
        }
        $f = tempnam(sys_get_temp_dir(), 'rp');
        file_put_contents($f, $this->get(route('rpm.export-word', $rpm))->assertOk()->getContent());
        $z = new ZipArchive;
        $z->open($f);
        $xml = $z->getFromName('word/document.xml');
        $z->close();
        unlink($f);
        $this->assertNotFalse(simplexml_load_string($xml));
        $this->assertStringContainsString('LAMPIRAN 3: LKPD &lt;B&gt;SATU&lt;/B&gt;', $xml);
        $this->assertStringContainsString('berkas PDF 2 halaman', $xml);

        $this->get(route('rpm.lampiran.show', [$rpm, $berkas[0]['id']]))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        // Mengatur ulang pertemuan tidak menghapus berkas.
        $this->putJson(route('rpm.materi.atur', $rpm), ['tp' => $this->ids(), 'per' => 2, 'versi' => RpmSusun::versi($rpm->fresh()->susunan)])->assertOk()->assertJsonCount(2, 'susunan.berkas');
        $this->deleteJson(route('rpm.lampiran.destroy', [$rpm, $berkas[0]['id']]))->assertOk()->assertJsonCount(1, 'susunan.berkas');
        $this->get(route('rpm.lampiran.show', [$rpm, $berkas[0]['id']]))->assertNotFound();
        $this->assertCount(1, Storage::disk('local')->allFiles(RpmSusun::folderBerkas($rpm->uuid)));

        // Berkas yang hilang di server tidak membuat unduhan rusak.
        Storage::disk('local')->delete(RpmSusun::pathBerkas($rpm->uuid, $berkas[1]));
        $this->get(route('rpm.export-pdf', $rpm))->assertRedirect(route('rpm.show', $rpm))->assertSessionHas('error');
        $this->delete(route('rpm.destroy', $rpm));
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_lampiran_berkas_ditolak_bila_tidak_sah(): void
    {
        $rpm = $this->buat();
        $buat = fn (string $n, string $isi) => UploadedFile::fake()->createWithContent($n, $isi);
        $this->unggah($rpm, $buat('a.pdf', '<?php echo 1;'))->assertUnprocessable();
        $this->unggah($rpm, $buat('a.pdf', "%PDF-1.4\nrusak"))->assertUnprocessable()->assertJsonValidationErrors('berkas');
        $this->unggah($rpm, $buat('a.pdf', str_replace('trailer', "trailer\n<< /Encrypt 9 0 R >>", $this->pdf())))->assertUnprocessable();
        $this->unggah($rpm, $buat('a.pdf', $this->pdf(halaman: RpmSusun::BERKAS_HALAMAN + 1)))->assertUnprocessable();
        $this->unggah($rpm, UploadedFile::fake()->create('a.pdf', RpmSusun::BERKAS_MB * 1024 + 1, 'application/pdf'))->assertUnprocessable();
        $this->unggah($rpm, UploadedFile::fake()->create('a.docx', 5))->assertUnprocessable();
        $this->unggah($rpm, $buat('a.pdf', $this->pdf()), '')->assertUnprocessable();
        for ($i = 0; $i < RpmSusun::BERKAS_MAKS; $i++) {
            $this->unggah($rpm, $buat('a.pdf', $this->pdf()))->assertOk();
        }
        $this->unggah($rpm, $buat('a.pdf', $this->pdf()))->assertUnprocessable();
        $this->assertCount(RpmSusun::BERKAS_MAKS, Storage::disk('local')->allFiles());
        $id = $rpm->fresh()->susunan['berkas'][0]['id'];

        $this->actingAs($this->buatGuru('kepala', 'Kepala')->user);
        $this->get(route('rpm.lampiran.show', [$rpm, $id]))->assertOk();
        $this->unggah($rpm, $buat('a.pdf', $this->pdf()))->assertForbidden();
        $this->actingAs($this->buatGuru('guru', 'Guru Lain')->user);
        $this->get(route('rpm.lampiran.show', [$rpm, $id]))->assertForbidden();
        $this->unggah($rpm, $buat('a.pdf', $this->pdf()))->assertForbidden();
        $this->deleteJson(route('rpm.lampiran.destroy', [$rpm, $id]))->assertForbidden();
        $this->assertCount(RpmSusun::BERKAS_MAKS, $rpm->fresh()->susunan['berkas']);
    }

    public function test_ai_membuat_usulan_soal_tanpa_menyimpan(): void
    {
        $rpm = $this->buat();
        $pg = fn (string $t, array $p, $b) => ['tanya' => $t, 'pilihan' => $p, 'benar' => $b];
        $this->gemini(
            ['soal' => [$pg('1. Berapa <b>x</b> bila x<5?', ['A. empat', 'B. lima', 'enam', 'tujuh'], 1), $pg('Kunci di luar pilihan', ['a', 'b', 'c'], 9), $pg('Kembar', ['a', 'a', 'b'], 1), 'rusak', $pg('Kedua', ['p', 'q', 'r'], 'C'), $pg('Lebih', ['p', 'q', 'r'], 1)]],
            ['soal' => [['tanya' => 'Jelaskan!', 'jawaban' => 'Karena begitu.'], ['tanya' => 'Tanpa jawaban']]],
            ['soal' => []],
        );
        $minta = fn (array $x) => $this->postJson(route('rpm.materi.soal', $rpm), $x + ['untuk' => 'awal', 'bentuk' => 'pg', 'jumlah' => 2]);
        $teks = $minta([])->assertOk()->assertJsonPath('jadi', 2)->json('usulan');
        $this->assertStringStartsWith('1. Berapa x bila x<5?', str_replace('  ', ' ', $teks));
        $this->assertStringNotContainsString('Lebih', $teks);
        $this->assertStringNotContainsString('Kembar', $teks);
        // Kunci mengikuti pilihan yang sudah diacak.
        preg_match('/Kunci jawaban\n1\. ([A-D])\n2\. ([A-C])$/', $teks, $k);
        $this->assertStringContainsString("\n{$k[1]}. empat", $teks);
        $this->assertStringContainsString("\n{$k[2]}. r", $teks);
        $this->assertStringContainsString('tepat 2 soal', $this->prompt[0]);
        $this->assertStringNotContainsString('Guru Contoh', $this->prompt[0]);

        $this->assertSame("1. Jelaskan!\n\nKunci jawaban\n1. Karena begitu.", $minta(['untuk' => 'akhir', 'bentuk' => 'uraian'])->assertOk()->json('usulan'));
        $minta([])->assertStatus(502);
        $minta(['jumlah' => 50])->assertUnprocessable();
        $minta(['untuk' => 'proses'])->assertUnprocessable();
        $this->assertSame(['awal' => '', 'akhir' => ''], $rpm->fresh()->susunan['lampiran']);

        $this->actingAs($this->buatGuru('guru', 'Guru Lain')->user);
        $minta([])->assertForbidden();
    }
}
