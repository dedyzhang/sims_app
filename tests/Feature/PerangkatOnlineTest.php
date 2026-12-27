<?php

namespace Tests\Feature;

use App\Models\Guru;
use App\Models\KalenderPendidikan;
use App\Models\Kelas;
use App\Models\Materi;
use App\Models\Ngajar;
use App\Models\Pelajaran;
use App\Models\PerangkatMateri;
use App\Models\PerangkatOnline;
use App\Models\PerangkatTp;
use App\Models\RaporKonfirmasi;
use App\Models\Semester;
use App\Models\TujuanPembelajaran;
use App\Models\User;
use App\Services\GeminiService;
use App\Support\PerangkatHitung;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class PerangkatOnlineTest extends TestCase
{
    use RefreshDatabase;

    private const TAHUN = '2026/2027';
    private const DENGAR = 'Menyimak - Berbicara (Listening - Speaking)';
    private const BACA = 'Membaca - Memirsa (Reading - Viewing)';

    private User $user;

    private Guru $guru;

    private Pelajaran $mapel;

    private Semester $semester;

    /** @var array<string, Ngajar> */
    private array $ngajar = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->semester = Semester::create(['semester' => 1, 'tahun' => self::TAHUN, 'aktif' => true]);
        [$this->user, $this->guru] = $this->buatGuru();
        $this->mapel = Pelajaran::create(['nama' => 'Bahasa Inggris', 'kode' => 'ING', 'urutan' => 1, 'jp' => 3, 'kkm' => 75]);
        foreach (['A', 'B'] as $k) {
            $kelas = Kelas::create(['tingkat' => 7, 'kelas' => $k]);
            $this->ngajar[$k] = Ngajar::create(['id_guru' => $this->guru->uuid, 'id_pelajaran' => $this->mapel->uuid, 'id_kelas' => $kelas->uuid]);
        }
    }

    /** @return array{User, Guru} */
    private function buatGuru(): array
    {
        $u = User::create(['username' => 'po_'.Str::random(6), 'password' => Hash::make('password'), 'access' => 'guru']);

        return [$u, Guru::create(['id_login' => $u->uuid, 'nama' => 'Guru Contoh', 'nik' => Str::random(8), 'jk' => 'L', 'face_descriptor' => [0.1]])];
    }

    private function mulai(string $cara = 'kosong'): PerangkatOnline
    {
        $this->actingAs($this->user)->post(route('susun.store'), ['id_pelajaran' => $this->mapel->uuid, 'tingkat' => 7, 'cara' => $cara])->assertRedirect();

        return PerangkatOnline::where('id_guru', $this->guru->uuid)->where('tahun', self::TAHUN)->firstOrFail();
    }

    private function tp(int $jp = 6, string $tujuan = 'Memperkenalkan diri', ?string $elemen = self::DENGAR, ?string $id = null): array
    {
        return ['id' => $id ?? (string) Str::uuid(), 'elemen' => $elemen, 'tujuan' => $tujuan, 'jp' => $jp];
    }

    private function materi(string $nama, array $tp, int $sumatif = 2): array
    {
        return ['id' => (string) Str::uuid(), 'nama' => $nama, 'sumatif' => $sumatif, 'tp' => $tp];
    }

    private function versi(PerangkatOnline $p, int $s = 1): string
    {
        return \App\Http\Controllers\PerangkatOnlineController::dataEditor($p->fresh('materi.tp'), $s)['versi'];
    }

    private function simpan(PerangkatOnline $p, array $materi, int $s = 1, array $lain = [])
    {
        return $this->actingAs($this->user)->putJson(route('susun.tujuan', $p), $lain + ['semester' => $s, 'versi' => $this->versi($p, $s), 'materi' => $materi]);
    }

    public function test_daftar_muncul_dari_mapel_yang_diajar_dan_mulai_mengisi_cp(): void
    {
        $this->actingAs($this->user)->get(route('susun.index'))->assertOk()->assertSee('Bahasa Inggris, kelas VII')->assertSee('7A, 7B')->assertSee('Belum mulai');
        $this->get(route('susun.mulai', [$this->mapel->uuid, 7]))->assertOk()->assertSee('Isi sendiri')->assertDontSee('Ambil dari Buku Guru');

        $p = $this->mulai();
        $this->assertSame(3, $p->jp_per_minggu);
        $this->assertSame(2, $p->sumatifAwal());
        $this->assertContains(self::DENGAR, $p->namaElemen());
        $this->mulai(); // tombol tertekan dua kali tidak membuat dua perangkat
        $this->assertSame(1, PerangkatOnline::count());
        $this->get(route('susun.mulai', [$this->mapel->uuid, 7]))->assertRedirect(route('susun.edit', $p));
    }

    public function test_semua_bagian_bisa_dibuka_kosong_maupun_terisi(): void
    {
        $p = $this->mulai();
        $buka = function () use ($p) {
            foreach (['tujuan', 'kriteria', 'identitas', 'minggu', 'alur', 'tahunan', 'semester'] as $b) {
                foreach ([1, 2] as $s) {
                    $this->actingAs($this->user)->get(route('susun.edit', ['perangkat' => $p, 'bagian' => $b, 'semester' => $s]))->assertOk();
                }
            }
        };
        $buka();
        $this->simpan($p, [$this->materi("Diri & 'teman' <b>", [$this->tp(6, 'Menulis "profil" </script>')])])->assertOk();
        $buka();
        $this->get(route('susun.edit', [$p, 'tidak-ada']))->assertNotFound();
    }

    public function test_simpan_otomatis_menambah_mengubah_mengurutkan_dan_menghapus(): void
    {
        $p = $this->mulai();
        $a = $this->materi('Perkenalan', [$this->tp(6), $this->tp(5, 'Membaca profil', self::BACA)]);
        $b = $this->materi('Kegiatan', [$this->tp(4, 'Menceritakan rutinitas')]);
        $r = $this->simpan($p, [$a, $b])->assertOk()->json();
        $this->assertSame('MB.7.1', $r['kode'][$a['tp'][0]['id']]);
        $this->assertSame('MM.7.1', $r['kode'][$a['tp'][1]['id']]);
        $this->assertSame('MB.7.2', $r['kode'][$b['tp'][0]['id']]);
        $this->assertSame('Semester genap belum diisi', $r['kurang']['tujuan']);

        PerangkatTp::whereKey($a['tp'][0]['id'])->update(['kktp' => json_encode(['a', 'b', 'c', 'd'])]);
        // B naik, TP pertama pindah ke B, TP kedua dihapus. Kriteria tetap ikut TP-nya.
        $b['tp'][] = $a['tp'][0];
        $a['tp'] = [];
        $r = $this->simpan($p, [$b, $a])->assertOk()->json();
        $this->assertSame('MB.7.2', $r['kode'][$b['tp'][1]['id']]);
        $this->assertSame(2, PerangkatTp::count());
        $this->assertSame(['a', 'b', 'c', 'd'], PerangkatTp::find($b['tp'][1]['id'])->kriteria());
        $this->assertSame(['Kegiatan', 'Perkenalan'], $p->fresh()->materi->pluck('nama')->all());
    }

    public function test_halaman_ganda_ditolak_tetapi_kiriman_ulang_yang_sama_diterima(): void
    {
        $p = $this->mulai();
        $lama = $this->versi($p);
        $isi = [$this->materi('Perkenalan', [$this->tp()])];
        $this->simpan($p, $isi)->assertOk();
        $this->simpan($p, $isi, 1, ['versi' => $lama])->assertOk();
        $this->simpan($p, [], 1, ['versi' => $lama])->assertStatus(409);
        $this->assertSame(1, PerangkatTp::count());
    }

    public function test_guru_lain_tidak_bisa_membuka_mengubah_atau_membajak_baris(): void
    {
        $p = $this->mulai();
        $isi = [$this->materi('Perkenalan', [$this->tp()])];
        $this->simpan($p, $isi)->assertOk();

        [$lain, $guruLain] = $this->buatGuru();
        $this->actingAs($lain)->get(route('susun.edit', $p))->assertForbidden();
        $this->actingAs($lain)->putJson(route('susun.tujuan', $p), ['semester' => 1, 'versi' => $this->versi($p), 'materi' => []])->assertForbidden();
        $this->actingAs($lain)->putJson(route('susun.kriteria', [$p, $isi[0]['tp'][0]['id']]), ['kktp' => ['x', 'x', 'x', 'x']])->assertForbidden();
        $this->actingAs($lain)->post(route('susun.buku-guru', $p), ['ngajar' => [$this->ngajar['A']->uuid]])->assertForbidden();
        $this->actingAs($lain)->postJson(route('susun.ai.kriteria', $p))->assertForbidden();
        $this->actingAs($lain)->get(route('susun.mulai', [$this->mapel->uuid, 7]))->assertForbidden();

        // Id baris milik perangkat lain dikirim lewat perangkat sendiri.
        Ngajar::create(['id_guru' => $guruLain->uuid, 'id_pelajaran' => $this->mapel->uuid, 'id_kelas' => $this->ngajar['A']->id_kelas]);
        $this->actingAs($lain)->post(route('susun.store'), ['id_pelajaran' => $this->mapel->uuid, 'tingkat' => 7, 'cara' => 'kosong']);
        $q = PerangkatOnline::where('id_guru', $guruLain->uuid)->firstOrFail();
        $this->putJson(route('susun.tujuan', $q), ['semester' => 1, 'versi' => $this->versi($q), 'materi' => $isi])->assertStatus(422);
        $this->putJson(route('susun.kriteria', [$q, $isi[0]['tp'][0]['id']]), ['kktp' => ['x', 'x', 'x', 'x']])->assertNotFound();
        $this->assertSame($p->uuid, PerangkatMateri::sole()->id_perangkat);
    }

    public function test_perangkat_yang_diajukan_terkunci(): void
    {
        $p = $this->mulai();
        $this->simpan($p, [$this->materi('Perkenalan', [$this->tp()])])->assertOk();
        $p->forceFill(['status' => 'diajukan'])->save();
        $this->simpan($p, [])->assertStatus(423);
        $this->putJson(route('susun.kriteria', [$p, PerangkatTp::first()]), ['kktp' => ['x', 'x', 'x', 'x']])->assertStatus(423);
        $this->putJson(route('susun.sel', $p), [])->assertStatus(423);
        $this->get(route('susun.edit', $p))->assertOk()->assertSee('Menunggu Kurikulum')->assertDontSee('+ Materi baru');
    }

    public function test_prosem_membagi_jp_pas_dan_perubahan_manual_ditandai(): void
    {
        // Sisakan 4 minggu efektif di semester ganjil = 12 JP.
        KalenderPendidikan::create(['tahun' => self::TAHUN, 'mulai' => '2026-07-27', 'selesai' => '2026-12-31', 'nama' => 'Libur', 'jenis' => 'libur', 'efektif' => false]);
        $p = $this->mulai();
        $tp = $this->tp(4);
        $this->simpan($p, [$a = $this->materi('Satu', [$tp], 1), $b = $this->materi('Dua', [$this->tp(2)]), $this->materi('Kosong', [])])->assertOk();

        $r = (new PerangkatHitung($p->fresh()))->semester(1);
        $this->assertSame([4, 12, 9, 3], [$r['efektif'], $r['kapasitas'], $r['terpakai'], $r['cadangan']]);
        $this->assertSame([3, 1, 0, 0], array_slice($r['baris'][0]['minggu'], 0, 4));
        $this->assertSame([3, 3, 3, 3], array_slice($r['total'], 0, 4));
        // Sumatif tepat setelah tujuan materinya, tanpa formatif; materi tanpa tujuan tidak ikut.
        $this->assertSame(['t'.$tp['id'], 's'.$a['id'], 't'.$b['tp'][0]['id'], 's'.$b['id'], 'c1'], array_column($r['baris'], 'kunci'));
        $this->assertSame([0, 1, 0, 0], array_slice($r['baris'][1]['minggu'], 0, 4));
        $this->get(route('susun.edit', [$p, 'semester']))->assertOk()->assertSeeInOrder(['Materi 1: Satu', 'Penilaian sumatif', 'Materi 2: Dua', 'Penilaian sumatif', 'Cadangan'])->assertDontSee('formatif')->assertDontSee('Kosong');
        $this->get(route('susun.edit', [$p, 'tahunan']))->assertOk()->assertSeeInOrder(['Materi 1: Satu', 'Penilaian sumatif', 'Materi 2: Dua', 'Penilaian sumatif'])->assertDontSee('formatif');
        $this->assertTrue($r['cocok']);

        $senin = $r['minggu'][0]['senin']->toDateString();
        $sel = ['semester' => 1, 'kunci' => 't'.$tp['id'], 'senin' => $senin];
        $j = $this->putJson(route('susun.sel', $p), $sel + ['nilai' => 5])->assertOk()->json();
        $this->assertFalse($j['cocok']);
        $this->assertTrue($j['lebih'][0]);
        $this->assertSame('Ada yang belum pas', $j['kurang']['semester']);
        $this->putJson(route('susun.sel', $p), ['senin' => '2026-08-31', 'nilai' => 1] + $sel)->assertStatus(422);

        $this->delete(route('susun.semester.reset', $p), ['semester' => 1])->assertRedirect();
        $this->assertNull($p->fresh()->prosem);
    }

    public function test_jam_sumatif_tersimpan_per_materi(): void
    {
        $p = $this->mulai();
        $a = $this->materi('Satu', [$this->tp()], 4);
        $b = $this->materi('Dua', [$this->tp()], 0);
        $this->simpan($p, [$a, $b])->assertOk();
        $this->simpan($p, [$c = $this->materi('Tiga', [$this->tp()], 3)], 2)->assertOk();
        $r = (new PerangkatHitung($p->fresh()))->semester(1);
        $this->assertSame([4, 16], [$r['sumatif'], $r['terpakai']]);
        $this->assertNotContains('s'.$b['id'], array_column($r['baris'], 'kunci'));

        // Hapus materi: jam sumatif dan angka Prosem yang diubah ikut bersih, semester lain tetap.
        $this->putJson(route('susun.sel', $p), ['semester' => 1, 'kunci' => 's'.$a['id'], 'senin' => collect($r['minggu'])->firstWhere('efektif', true)['senin']->toDateString(), 'nilai' => 1])->assertOk();
        $this->simpan($p, [$b])->assertOk();
        $this->assertEquals([$b['id'] => 0, $c['id'] => 3], $p->fresh()->jp_penilaian);
        $this->assertNull($p->fresh()->prosem);
        $this->simpan($p, [['sumatif' => 99] + $b])->assertStatus(422);

        $p->fresh()->update(['tahun' => '2025/2026']);
        $this->mulai('lalu');
        $baru = PerangkatOnline::where('tahun', self::TAHUN)->sole();
        $this->assertSame([0, 3], $baru->materi->map(fn ($m) => $baru->sumatif($m->uuid))->all());
    }

    public function test_jp_berlebih_dilaporkan(): void
    {
        $p = $this->mulai();
        $r = $this->simpan($p, [$this->materi('Satu', [$this->tp(200)])])->assertOk()->json();
        $this->assertSame('JP semester ganjil berlebih', $r['kurang']['tujuan']);
    }

    public function test_rentang_kktp_dan_singkatan_elemen(): void
    {
        $this->assertSame(['0–74', '75–82', '83–90', '91–100'], PerangkatHitung::rentang(75));
        $a = PerangkatHitung::awalanElemen(['Bilangan', 'Aljabar', 'Pengukuran dan Geometri', 'Biologi', '写作', 'Bilangan']);
        $this->assertSame(['BI', 'AL', 'PG', 'BO'], array_slice(array_values($a), 0, 4));
        $this->assertCount(5, array_unique($a));
    }

    public function test_kelengkapan_seratus_persen(): void
    {
        $p = $this->mulai();
        foreach ([1, 2] as $s) {
            $this->simpan($p, [$this->materi("Materi $s", [$tp = $this->tp()])], $s)->assertOk();
            $k = $this->putJson(route('susun.kriteria', [$p, $tp['id']]), ['kktp' => ['a', 'b', 'c', 'd']])->assertOk()->json('kurang');
        }
        $this->assertSame(['tujuan' => '', 'kriteria' => '', 'kisi' => 'Belum dibuat', 'semester' => ''], $k);
        // Kisi-kisi diajukan terpisah, jadi tidak ikut dihitung.
        $this->assertSame(100, (new PerangkatHitung($p->fresh()))->persen());
        $kisi = \App\Models\PerangkatKisi::create(['id_perangkat' => $p->uuid, 'semester' => 1, 'jenis_penilaian' => 'Asesmen Sumatif']);
        $kisi->soal()->create(['tipe' => 'essay', 'soal' => ['teks' => 'Soal'], 'id_tp' => $tp['id'], 'indikator' => 'I', 'level' => 1]);
        $this->assertSame('', (new PerangkatHitung($p->fresh()))->kurang()['kisi']);
    }

    public function test_ganti_nama_elemen_ikut_ke_tujuan_dan_elemen_terpakai_tidak_bisa_dihapus(): void
    {
        $p = $this->mulai();
        $this->simpan($p, [$this->materi('Satu', [$this->tp()])])->assertOk();
        $kirim = fn (array $cp) => $this->put(route('susun.identitas', $p), ['jp_per_minggu' => 4, 'tempat_tanggal' => 'Tanjungpinang', 'cp' => $cp]);
        $kirim([['lama' => self::BACA, 'nama' => self::BACA, 'teks' => '']])->assertSessionHasErrors('cp');
        $this->assertSame(3, $p->fresh()->jp_per_minggu);
        $kirim([['lama' => self::DENGAR, 'nama' => 'Menyimak', 'teks' => 'CP']])->assertSessionHasNoErrors();
        $this->assertSame('Menyimak', PerangkatTp::sole()->elemen);
        $this->assertSame([['nama' => 'Menyimak', 'teks' => 'CP']], $p->fresh()->cp);
        $this->assertSame(4, $p->fresh()->jp_per_minggu);
    }

    public function test_singkatan_kode_bisa_diganti_guru(): void
    {
        $p = $this->mulai();
        $this->simpan($p, [$this->materi('Satu', [$this->tp()])])->assertOk();
        $otomatis = array_values((new PerangkatHitung($p->fresh()))->kode())[0];
        $kirim = fn (?string $a, ?string $b = null) => $this->put(route('susun.identitas', $p), ['jp_per_minggu' => 3, 'cp' => [
            ['lama' => self::DENGAR, 'nama' => self::DENGAR, 'teks' => 'CP', 'kode' => $a], ['lama' => self::BACA, 'nama' => self::BACA, 'teks' => 'CP', 'kode' => $b],
        ]]);
        $kode = fn () => array_values((new PerangkatHitung($p->fresh()))->kode())[0];

        $kirim(' ls ')->assertSessionHasNoErrors();
        $this->assertSame('LS.7.1', $kode());
        $this->assertSame([self::DENGAR => 'LS'], $p->fresh()->kodeElemen());
        $this->get(route('susun.edit', [$p, 'identitas']))->assertOk()->assertSee('Singkatan kode');

        foreach ([['L.S', null], ['KEPANJANGAN', null], ['LS', 'ls']] as [$a, $b]) {
            $kirim($a, $b)->assertSessionHasErrors();
        }
        $this->assertSame('LS.7.1', $kode());

        // Kosong = kembali otomatis; singkatan otomatis menghindari pilihan guru.
        $kirim(null)->assertSessionHasNoErrors();
        $this->assertSame($otomatis, $kode());
        $kirim(null, strtok($otomatis, '.'))->assertSessionHasNoErrors();
        $this->assertStringEndsWith('.7.1', $kode());
        $this->assertNotSame($otomatis, $kode());
    }

    public function test_pindah_materi_ke_semester_lain(): void
    {
        $p = $this->mulai();
        $this->simpan($p, [$m = $this->materi('Satu', [$this->tp()])])->assertOk();
        $this->post(route('susun.materi.pindah', [$p, $m['id']]))->assertRedirect();
        $this->assertSame(2, PerangkatMateri::sole()->semester);
        $this->assertSame(1, PerangkatTp::count());
    }

    public function test_salin_tahun_lalu_dan_ambil_dari_buku_guru(): void
    {
        $m = Materi::create(['id_ngajar' => $this->ngajar['A']->uuid, 'nama' => 'Perkenalan', 'id_semester' => $this->semester->id, 'urutan' => 1, 'aktif' => true]);
        $n = Materi::create(['id_ngajar' => $this->ngajar['B']->uuid, 'nama' => 'perkenalan', 'id_semester' => $this->semester->id, 'urutan' => 1, 'aktif' => true]);
        TujuanPembelajaran::create(['id_materi' => $m->uuid, 'tupe' => 'Menyapa', 'urutan' => 1, 'aktif' => true]);
        TujuanPembelajaran::create(['id_materi' => $n->uuid, 'tupe' => 'Menyapa', 'urutan' => 1, 'aktif' => true]);
        TujuanPembelajaran::create(['id_materi' => $n->uuid, 'tupe' => 'Berpamitan', 'urutan' => 2, 'aktif' => true]);
        $this->actingAs($this->user)->get(route('susun.mulai', [$this->mapel->uuid, 7]))->assertSee('Ambil dari Buku Guru')->assertSee('2 tujuan dari 1 materi');
        $p = $this->mulai('buku');
        $this->assertSame(['Menyapa', 'Berpamitan'], $p->materi->sole()->tp->pluck('tujuan')->all());

        PerangkatTp::where('tujuan', 'Menyapa')->first()->update(['kktp' => ['a', 'b', 'c', 'd'], 'jp' => 3]);
        $p->update(['tahun' => '2025/2026']);
        $this->mulai('lalu');
        $baru = PerangkatOnline::where('tahun', self::TAHUN)->sole();
        $this->assertSame(['a', 'b', 'c', 'd'], $baru->materi->sole()->tp[0]->kriteria());
        $this->assertSame(4, PerangkatTp::count());
    }

    public function test_kirim_ke_buku_guru_hanya_menambah(): void
    {
        $p = $this->mulai();
        $this->simpan($p, [$this->materi('Perkenalan', [$this->tp(3, 'Menyapa'), $this->tp(3, 'Berpamitan')])])->assertOk();
        $lama = Materi::create(['id_ngajar' => $this->ngajar['A']->uuid, 'nama' => 'Perkenalan', 'id_semester' => $this->semester->id, 'urutan' => 1, 'aktif' => true]);
        $tpLama = TujuanPembelajaran::create(['id_materi' => $lama->uuid, 'tupe' => 'menyapa', 'urutan' => 1, 'aktif' => true]);
        RaporKonfirmasi::create(['id_ngajar' => $this->ngajar['B']->uuid, 'id_semester' => $this->semester->id]);

        $kirim = fn () => $this->post(route('susun.buku-guru', $p), ['ngajar' => [$this->ngajar['A']->uuid, $this->ngajar['B']->uuid]]);
        $kirim()->assertSessionHas('success');
        $this->assertSame(['menyapa', 'Berpamitan'], TujuanPembelajaran::where('id_materi', $lama->uuid)->orderBy('urutan')->pluck('tupe')->all());
        $this->assertTrue($tpLama->fresh()->exists);
        $this->assertSame(1, Materi::count()); // kelas B terkunci
        $kirim()->assertSessionHas('error');
        $this->assertSame(2, TujuanPembelajaran::count());
    }

    public function test_ai_menambah_usulan_tanpa_menimpa_isian(): void
    {
        $jawab = [];
        $prompt = [];
        $this->mock(GeminiService::class, function ($m) use (&$jawab, &$prompt) {
            $m->shouldReceive('generate')->andReturnUsing(function ($t) use (&$jawab, &$prompt) {
                $prompt[] = $t;

                return ['text' => array_shift($jawab), 'model' => 'uji', 'prompt_tokens' => 1, 'completion_tokens' => 1];
            });
        });

        $p = $this->mulai();
        $this->simpan($p, [$this->materi('Perkenalan', [$this->tp(3, 'Menyapa')])])->assertOk();
        $this->postJson(route('susun.ai.tujuan', $p), ['semester' => 1, 'materi' => ['Liburan']])->assertStatus(422)->assertJson(['butuh_kunci' => true]);

        $this->user->setGeminiApiKey('kunci-uji-lokal');
        $this->user->save();
        $k = ['a', 'b', 'c', 'd'];
        $jawab = [
            "```json\n".json_encode(['materi' => [['nama' => 'Perkenalan', 'tujuan' => [['elemen' => self::BACA, 'tujuan' => 'murid dapat membaca profil', 'jp' => 900, 'kriteria' => $k]]], ['nama' => 'Liburan', 'tujuan' => [['elemen' => 'Ngawur', 'tujuan' => 'Bercerita', 'jp' => 2, 'kriteria' => ['a']]]]]])."\n```",
            json_encode(['kriteria' => [['no' => 1, 'tingkat' => $k], ['no' => 2, 'tingkat' => $k], ['no' => 9, 'tingkat' => $k]]]),
            'maaf, tidak bisa',
        ];
        $this->postJson(route('susun.ai.tujuan', $p), ['semester' => 1, 'materi' => ['Perkenalan', 'Liburan']])->assertOk()->assertJson(['jumlah' => 2]);
        $tp = (new PerangkatHitung($p->fresh()))->tp(1);
        $this->assertSame(['Menyapa', 'Membaca profil', 'Bercerita'], $tp->pluck('tujuan')->all());
        $this->assertSame([self::DENGAR, self::BACA, null], $tp->pluck('elemen')->all());
        $this->assertGreaterThanOrEqual(0, (new PerangkatHitung($p->fresh()))->semester(1)['cadangan']);
        $this->assertLessThanOrEqual((new PerangkatHitung($p->fresh()))->semester(1)['kapasitas'], (new PerangkatHitung($p->fresh()))->semester(1)['terpakai']);
        $this->assertStringNotContainsString('Guru Contoh', $prompt[0]);

        $tp[0]->update(['kktp' => ['punya guru', '', '', '']]);
        $this->postJson(route('susun.ai.kriteria', $p))->assertOk()->assertJson(['terisi' => 2, 'sisa' => 0]);
        $this->assertSame(['punya guru', 'b', 'c', 'd'], $tp[0]->fresh()->kriteria());

        $tp[2]->fresh()->update(['kktp' => null]);
        $this->postJson(route('susun.ai.kriteria', $p))->assertStatus(502);
    }

    /** Jendela Tambah tujuan: AI hanya memberi pilihan, tidak menyimpan. */
    public function test_ai_memberi_pilihan_satu_tujuan_tanpa_menyimpan(): void
    {
        $jawab = $prompt = [];
        $this->mock(GeminiService::class)->shouldReceive('generate')->andReturnUsing(function ($t) use (&$jawab, &$prompt) {
            $prompt[] = $t;

            return ['text' => array_shift($jawab), 'model' => 'uji', 'prompt_tokens' => 1, 'completion_tokens' => 1];
        });
        $p = $this->mulai();
        $this->simpan($p, [$this->materi('Perkenalan', [$this->tp(3, 'Menyapa')])])->assertOk();
        $minta = fn (array $x = []) => $this->postJson(route('susun.ai.usul', $p), $x + ['materi' => 'Perkenalan', 'sisa' => 3, 'ada' => ['Menyapa']]);
        $minta()->assertStatus(422)->assertJson(['butuh_kunci' => true]);
        $this->user->setGeminiApiKey('kunci-uji-lokal');
        $this->user->save();

        $pilihan = fn (...$x) => json_encode(['pilihan' => array_map(fn ($a) => ['tujuan' => $a[0], 'elemen' => $a[1], 'jp' => $a[2]], $x)]);
        $jawab = [
            $pilihan(['menyapa', self::BACA, 2], ['murid dapat membaca profil', self::BACA, 9], ['Bercerita', 'Ngawur', 0], ['Bercerita', self::BACA, 1], ['Bertanya', self::DENGAR, 2], ['Menjawab', self::DENGAR, 2]),
            $pilihan(['Membaca nyaring', self::DENGAR, 2]),
            '{"pilihan":"kosong"}',
        ];
        $minta()->assertOk()->assertExactJson(['ok' => true, 'usul' => [
            ['tujuan' => 'Membaca profil', 'elemen' => self::BACA, 'jp' => 3],
            ['tujuan' => 'Bercerita', 'elemen' => null, 'jp' => 1],
            ['tujuan' => 'Bertanya', 'elemen' => self::DENGAR, 'jp' => 2],
        ]]);
        $this->assertStringNotContainsString('draf', $prompt[0]);
        $this->assertStringNotContainsString('Guru Contoh', $prompt[0]);

        $minta(['elemen' => self::BACA, 'tulisan' => 'baca keras'])->assertOk()->assertJsonPath('usul.0.elemen', self::BACA);
        $this->assertStringContainsString('"baca keras"', $prompt[1]);
        $minta()->assertStatus(502);

        $minta(['materi' => ''])->assertStatus(422)->assertJsonValidationErrors('materi');
        $minta(['elemen' => 'Ngawur'])->assertStatus(422)->assertJsonValidationErrors('elemen');
        $this->assertCount(3, $prompt);
        $this->assertSame(['Menyapa'], PerangkatTp::pluck('tujuan')->all());

        [$lain] = $this->buatGuru();
        $this->actingAs($lain)->postJson(route('susun.ai.usul', $p), ['materi' => 'Perkenalan', 'sisa' => 3])->assertForbidden();
    }

    public function test_menu_hanya_untuk_yang_punya_data_guru(): void
    {
        $this->actingAs($this->user)->get(route('susun.index'))->assertSee('Susun Perangkat');
        $admin = User::create(['username' => 'po_admin', 'password' => Hash::make('password'), 'access' => 'admin']);
        $this->actingAs($admin)->get(route('susun.index'))->assertForbidden();
        $siswa = User::create(['username' => 'po_siswa', 'password' => Hash::make('password'), 'access' => 'siswa']);
        $this->assertNotSame(200, $this->actingAs($siswa)->get(route('susun.index'))->status());
    }

    public function test_mapel_di_luar_daftar_resmi_mulai_tanpa_elemen_lalu_diisi_guru(): void
    {
        $this->mapel->update(['nama' => 'Muatan Lokal Bahasa Mandarin', 'kode' => 'MDR']);
        $this->actingAs($this->user)->get(route('susun.mulai', [$this->mapel->uuid, 7]))->assertOk()->assertSee('tidak ada di daftar capaian pembelajaran resmi');
        $p = $this->mulai();
        $this->assertSame([], $p->cp);

        $kurang = $this->simpan($p, [$this->materi('Salam', [$t = $this->tp(4, 'Menyapa', null)])])->assertOk()->json('kurang');
        $this->assertSame('Elemen belum diisi', $kurang['tujuan']);
        $this->assertSame(['TP.7.1'], array_values((new PerangkatHitung($p->fresh()))->kode()));
        foreach (['tujuan', 'kriteria', 'identitas', 'alur', 'tahunan', 'semester'] as $b) {
            $this->get(route('susun.edit', [$p, $b]))->assertOk();
        }

        // Jam pelajaran tetap bisa disimpan walau elemennya masih kosong.
        $kirim = fn (array $cp) => $this->put(route('susun.identitas', $p), ['jp_per_minggu' => 3, 'cp' => $cp]);
        $kirim([['lama' => '', 'nama' => '', 'teks' => '']])->assertSessionHasNoErrors();
        $this->assertSame([], $p->fresh()->cp);
        $kirim([['lama' => '', 'nama' => '', 'teks' => 'Teks tanpa nama']])->assertSessionHasErrors('cp.0.nama');
        $kirim([['lama' => '', 'nama' => 'Menyimak', 'teks' => '']])->assertSessionHasNoErrors();
        $this->assertSame('Menyimak', PerangkatTp::find($t['id'])->elemen);
    }

    public function test_seni_dan_agama_harus_memilih_lalu_cp_terisi_dan_bisa_diganti(): void
    {
        $this->mapel->update(['nama' => 'Seni Budaya', 'kode' => 'SB']);
        $data = ['id_pelajaran' => $this->mapel->uuid, 'tingkat' => 7, 'cara' => 'kosong'];
        $this->actingAs($this->user)->get(route('susun.mulai', [$this->mapel->uuid, 7]))->assertOk()->assertSee('Pilih cabang seni')->assertSee('Teater');
        $this->post(route('susun.store'), $data)->assertSessionHasErrors('pilihan');
        $this->post(route('susun.store'), $data + ['pilihan' => 'islam'])->assertSessionHasErrors('pilihan');
        $this->assertSame(0, PerangkatOnline::count());
        $this->post(route('susun.store'), $data + ['pilihan' => 'tari'])->assertSessionHasNoErrors();
        $p = PerangkatOnline::sole();
        $this->assertCount(5, $p->cp);
        $this->assertStringContainsString('tari', $p->cp[0]['teks']);
        $this->simpan($p, [$this->materi('Gerak', [$a = $this->tp(4, 'A', 'Mengalami (Experiencing)'), $b = $this->tp(4, 'B', 'Menciptakan (Creating)')])])->assertOk();

        // Pindah ke Rupa: elemen yang namanya sama tetap, yang hilang dikosongkan untuk dipilih ulang.
        $rupa = \App\Support\StandardCurriculumCp::find('Seni Budaya', 'rupa')['elemen_list'];
        $cp = array_map(fn ($e) => ['lama' => $e['nama'] === 'Menciptakan (Making/Creating)' ? '' : $e['nama'], 'nama' => $e['nama'], 'teks' => $e['cp']], $rupa);
        $this->put(route('susun.identitas', $p), ['jp_per_minggu' => 3, 'cp' => $cp])->assertSessionHasErrors('cp');
        $this->put(route('susun.identitas', $p), ['jp_per_minggu' => 3, 'cp' => $cp, 'cp_resmi' => 1])->assertSessionHasNoErrors();
        $this->assertSame('Mengalami (Experiencing)', PerangkatTp::find($a['id'])->elemen);
        $this->assertNull(PerangkatTp::find($b['id'])->elemen);

        // Nama mapel yang sudah menyebut agamanya tidak ditanya lagi.
        $this->mapel->update(['nama' => 'Pendidikan Agama Buddha', 'kode' => 'PAB']);
        PerangkatOnline::query()->delete();
        $this->get(route('susun.mulai', [$this->mapel->uuid, 7]))->assertOk()->assertDontSee('yang Anda ajarkan');
        $this->post(route('susun.store'), $data)->assertSessionHasNoErrors();
        $this->assertSame(['Sejarah', 'Ritual', 'Etika'], PerangkatOnline::sole()->namaElemen());
    }

    public function test_cp_resmi_terisi_otomatis_sesuai_fase_kelas(): void
    {
        $this->mapel->update(['nama' => 'Matematika', 'kode' => 'MTK']);
        $kelas = Kelas::findOrFail($this->ngajar['A']->id_kelas);
        $elemen = [];
        foreach ([1 => 'A', 4 => 'B', 6 => 'C', 9 => 'D', 10 => 'E', 12 => 'F'] as $tingkat => $fase) {
            $kelas->update(['tingkat' => $tingkat]);
            $this->actingAs($this->user)->get(route('susun.mulai', [$this->mapel->uuid, $tingkat]))->assertOk()->assertDontSee('tidak ada di daftar');
            $this->post(route('susun.store'), ['id_pelajaran' => $this->mapel->uuid, 'tingkat' => $tingkat, 'cara' => 'kosong'])->assertSessionHasNoErrors();
            $p = PerangkatOnline::where('tingkat', $tingkat)->sole();
            $this->assertSame(array_column(\App\Support\StandardCurriculumCp::find('Matematika', null, $fase)['elemen_list'], 'cp'), array_column($p->cp, 'teks'));
            $this->get(route('susun.edit', [$p, 'identitas']))->assertOk()->assertSee("Terisi otomatis dari teks resmi Fase $fase", false)->assertDontSee('Pakai teks resmi');
            $elemen[] = count($p->cp);
        }
        $this->assertSame([5, 5, 5, 5, 4, 4], $elemen);
    }

    public function test_baris_baru_dari_form_tidak_mengubah_teks_resmi(): void
    {
        $this->mapel->update(['nama' => 'Ilmu Pengetahuan Alam', 'kode' => 'IPA']);
        $p = $this->mulai();
        $cp = array_map(fn ($e) => ['lama' => $e['nama'], 'nama' => $e['nama'], 'teks' => str_replace("\n", "\r\n", $e['teks'])], $p->cp);
        $this->put(route('susun.identitas', $p), ['jp_per_minggu' => 3, 'cp' => $cp])->assertSessionHasNoErrors();
        $this->assertSame($p->cp, $p->fresh()->cp);
    }
}
