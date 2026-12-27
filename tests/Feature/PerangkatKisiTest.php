<?php

namespace Tests\Feature;

use App\Models\BankSoal;
use App\Models\Guru;
use App\Models\Kelas;
use App\Models\Ngajar;
use App\Models\Pelajaran;
use App\Models\PerangkatKisi;
use App\Models\PerangkatKisiSoal;
use App\Models\PerangkatMateri;
use App\Models\PerangkatOnline;
use App\Models\PerangkatTp;
use App\Models\RolePermission;
use App\Models\Semester;
use App\Models\Ujian;
use App\Models\UjianKelas;
use App\Models\UjianSoal;
use App\Models\User;
use App\Services\GeminiService;
use App\Support\KisiSoal;
use App\Support\PerangkatHitung;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class PerangkatKisiTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Guru $guru;

    private Pelajaran $mapel;

    private Kelas $kelas;

    private PerangkatOnline $p;

    private PerangkatTp $tp;

    protected function setUp(): void
    {
        parent::setUp();
        Semester::create(['semester' => 1, 'tahun' => '2026/2027', 'aktif' => true]);
        [$this->user, $this->guru] = $this->buatGuru();
        $this->mapel = Pelajaran::create(['nama' => 'Bahasa Inggris', 'kode' => 'ING', 'urutan' => 1, 'jp' => 3, 'kkm' => 75]);
        $this->kelas = Kelas::create(['tingkat' => 7, 'kelas' => 'A']);
        Ngajar::create(['id_guru' => $this->guru->uuid, 'id_pelajaran' => $this->mapel->uuid, 'id_kelas' => $this->kelas->uuid]);
        $this->p = PerangkatOnline::create(['id_guru' => $this->guru->uuid, 'id_pelajaran' => $this->mapel->uuid, 'tingkat' => 7, 'tahun' => '2026/2027', 'jp_per_minggu' => 3, 'cp' => [['nama' => 'Menyimak', 'teks' => 'Teks CP menyimak']]]);
        $m = PerangkatMateri::create(['id_perangkat' => $this->p->uuid, 'semester' => 1, 'nama' => 'Perkenalan diri']);
        $this->tp = PerangkatTp::create(['id_materi' => $m->uuid, 'elemen' => 'Menyimak', 'tujuan' => 'Memperkenalkan diri', 'jp' => 3]);
        $this->actingAs($this->user);
    }

    /** @return array{User, Guru} */
    private function buatGuru(): array
    {
        $u = User::create(['username' => 'pk_'.Str::random(6), 'password' => Hash::make('password'), 'access' => 'guru']);

        return [$u, Guru::create(['id_login' => $u->uuid, 'nama' => 'Guru Contoh', 'nik' => Str::random(8), 'jk' => 'L', 'face_descriptor' => [0.1]])];
    }

    private function ujian(?Pelajaran $mapel = null, ?Kelas $kelas = null, int $soal = 1, ?User $oleh = null): Ujian
    {
        $u = Ujian::create(['id_pelajaran' => ($mapel ?? $this->mapel)->uuid, 'created_by' => ($oleh ?? $this->user)->uuid, 'judul' => 'Sumatif '.Str::random(4), 'jenis' => 'harian', 'durasi_menit' => 60, 'status' => 'draft']);
        UjianKelas::create(['id_ujian' => $u->uuid, 'id_kelas' => ($kelas ?? $this->kelas)->uuid, 'token_masuk' => '123456', 'status' => 'open']);
        for ($i = 1; $i <= $soal; $i++) {
            $this->pg($u, "Soal nomor $i", $i);
        }

        return $u;
    }

    private function pg(Ujian $u, string $teks, int $urutan, string $tipe = 'mcq', array $opsi = [['Satu', false], ['Dua', true]]): UjianSoal
    {
        $s = UjianSoal::create(['id_ujian' => $u->uuid, 'tipe' => $tipe, 'teks_soal' => "<p>$teks</p>", 'poin' => 1, 'urutan' => $urutan]);
        foreach ($opsi as $i => [$t, $b]) {
            $s->opsi()->create(['teks_opsi' => $t, 'is_benar' => $b, 'urutan' => $i]);
        }

        return $s;
    }

    private function kisi(int $semester = 1): PerangkatKisi
    {
        $url = $this->postJson(route('susun.kisi.store', $this->p), ['semester' => $semester, 'jenis_penilaian' => 'Asesmen Sumatif', 'menit' => 60])->assertOk()->json('url');
        parse_str((string) parse_url($url, PHP_URL_QUERY), $q);

        return PerangkatKisi::findOrFail($q['k']);
    }

    private function ambil(PerangkatKisi $k, Ujian $u, ?array $soal = null)
    {
        return $this->postJson(route('susun.kisi.ambil', [$this->p, $k]), ['sumber' => 'ujian', 'id' => $u->uuid, 'soal' => $soal ?? $u->soal()->pluck('uuid')->all()]);
    }

    public function test_buat_ambil_isi_lalu_lengkap(): void
    {
        $hal = fn (array $q = []) => $this->get(route('susun.edit', ['perangkat' => $this->p, 'bagian' => 'kisi'] + $q));
        $hal()->assertOk()->assertSee('Belum ada kisi-kisi di semester ganjil');
        $kisi = $this->kisi();
        $this->assertSame('60 menit', $kisi->alokasi_waktu);
        $hal(['k' => $kisi->uuid])->assertOk()->assertSee('Lihat lembar soal');
        $hal()->assertOk()->assertSee('Belum ada soal');

        $u = $this->ujian(soal: 2);
        $s = $this->getJson(route('susun.kisi.sumber', $this->p))->assertOk()->json('sumber');
        $this->assertSame([$u->uuid, 'Ujian harian, kelas 7A, 2 soal'], [$s[0]['id'], $s[0]['ket']]);
        $this->assertCount(2, $this->getJson(route('susun.kisi.sumber', $this->p)."?sumber=ujian&id={$u->uuid}")->assertOk()->json('soal'));

        $r = $this->ambil($kisi, $u)->assertOk()->assertJson(['baru' => 2, 'lama' => 0])->json();
        $this->assertSame('2 dari 2 soal belum lengkap', $r['kurang']['kisi']);
        $this->assertSame(['Soal nomor 1', 'Pilihan Ganda', 'B'], [$r['soal'][0]['ringkas'], $r['soal'][0]['bentuk'], $r['soal'][0]['kunci']]);

        [$a, $b] = array_column($r['soal'], 'id');
        $isi = ['tp' => $this->tp->uuid, 'indikator' => 'Disajikan teks, murid dapat menjawab', 'level' => 2, 'nomor' => 2];
        $r = $this->putJson(route('susun.kisi.soal', [$this->p, $kisi, $a]), $isi)->assertOk()->json();
        $this->assertSame([$b, $a], array_column($r['soal'], 'id')); // nomor dipindah ke 2
        $r = $this->putJson(route('susun.kisi.soal', [$this->p, $kisi, $b]), ['nomor' => 1] + $isi)->assertOk()->json();
        $this->assertSame('', $r['kurang']['kisi']);

        $hal()->assertOk()->assertSee('Materi: Perkenalan diri')->assertSee('Lengkap');
        $hal(['k' => $kisi->uuid, 'tampil' => 'kisi'])->assertOk()->assertSee('Teks CP menyimak')->assertSee('Level 2')->assertSee('Asesmen Sumatif');
        $hal(['k' => $kisi->uuid, 'tampil' => 'soal'])->assertOk()->assertSee('Soal nomor 1')->assertSee('Kunci jawaban');

        $this->deleteJson(route('susun.kisi.soal.hapus', [$this->p, $kisi, $a]))->assertOk()->assertJsonCount(1, 'soal');
        $this->deleteJson(route('susun.kisi.destroy', [$this->p, $kisi]))->assertOk();
        $this->assertSame([0, 0, 2], [PerangkatKisi::count(), PerangkatKisiSoal::count(), UjianSoal::count()]);
    }

    public function test_ambil_ulang_memperbarui_soal_tanpa_menghapus_isian(): void
    {
        $kisi = $this->kisi();
        $u = $this->ujian(soal: 2);
        $id = $this->ambil($kisi, $u)->json('soal.0.id');
        $this->putJson(route('susun.kisi.soal', [$this->p, $kisi, $id]), ['tp' => $this->tp->uuid, 'indikator' => 'Isian guru', 'level' => 1, 'nomor' => 1])->assertOk();
        $u->soal()->first()->update(['teks_soal' => '<p>Soal yang dibetulkan</p>']);
        $this->pg($u, 'Soal susulan', 3);

        $this->assertSame('Soal nomor 1', KisiSoal::data($kisi)['soal'][0]['ringkas']); // salinan tidak ikut berubah sendiri
        $r = $this->ambil($kisi, $u)->assertOk()->assertJson(['baru' => 1, 'lama' => 2])->json('soal');
        $this->assertCount(3, $r);
        $this->assertSame(['Soal yang dibetulkan', 'Isian guru', 1], [$r[0]['ringkas'], $r[0]['indikator'], $r[0]['level']]);
    }

    public function test_kunci_tiap_bentuk_soal(): void
    {
        $u = $this->ujian(soal: 0);
        $s = [
            $this->pg($u, 'Kompleks', 1, 'mcq_complex', [['a', true], ['b', false], ['c', true]]),
            $this->pg($u, 'Pernyataan', 2, 'true_false', [['Benar', false], ['Salah', true]]),
            UjianSoal::create(['id_ujian' => $u->uuid, 'tipe' => 'essay', 'teks_soal' => 'Jelaskan', 'poin' => 1, 'urutan' => 3, 'meta' => ['kunci_jawaban' => "Baris 1\nBaris 2"]]),
            UjianSoal::create(['id_ujian' => $u->uuid, 'tipe' => 'match', 'teks_soal' => 'Pasangkan', 'poin' => 1, 'urutan' => 4, 'meta' => ['pairs' => [['left' => 'Satu', 'right' => 'One'], ['left' => 'Dua', 'right' => 'Two'], ['left' => 'Tiga', 'right' => 'Three']]]]),
        ];
        $hasil = array_map(fn ($x) => KisiSoal::salin($x->load('opsi')), $s);
        $this->assertSame(['A, C', 'Salah', "Baris 1\nBaris 2"], array_column(array_slice($hasil, 0, 3), 'kunci'));

        // Kunci menjodohkan harus menunjuk pasangan yang benar walau kolom kanannya diacak.
        $m = $hasil[3];
        $this->assertNotSame(['One', 'Two', 'Three'], $m['soal']['kanan']);
        $benar = ['Satu' => 'One', 'Dua' => 'Two', 'Tiga' => 'Three'];
        foreach (explode(', ', $m['kunci']) as $x) {
            [$no, $h] = explode('-', $x);
            $this->assertSame($benar[$m['soal']['kiri'][$no - 1]], $m['soal']['kanan'][ord($h) - 97]);
        }
    }

    public function test_bank_soal_dan_soal_tulisan_sendiri(): void
    {
        $kisi = $this->kisi();
        $b = BankSoal::create(['id_pelajaran' => $this->mapel->uuid, 'created_by' => $this->user->uuid, 'tipe' => 'essay', 'teks_soal' => 'Soal bank', 'poin' => 1, 'urutan' => 1]);
        $this->assertSame('bank', $this->getJson(route('susun.kisi.sumber', $this->p))->json('sumber.0.sumber'));
        $this->postJson(route('susun.kisi.ambil', [$this->p, $kisi]), ['sumber' => 'bank', 'soal' => [$b->uuid]])->assertOk()->assertJson(['baru' => 1]);

        $this->postJson(route('susun.kisi.tulis', [$this->p, $kisi]), ['tipe' => 'mcq', 'teks' => ''])->assertStatus(422);
        $r = $this->postJson(route('susun.kisi.tulis', [$this->p, $kisi]), ['tipe' => 'mcq', 'teks' => "<script>alert(1)</script>Apa?\nA. Ya", 'kunci' => 'A'])->assertOk()->json();
        $this->assertStringNotContainsString('<script', $r['soal'][1]['isi']['teks']);
        $this->assertStringContainsString('<br>', $r['soal'][1]['isi']['teks']);
        $url = route('susun.kisi.soal', [$this->p, $kisi, $r['id']]);
        $this->putJson($url, ['nomor' => 2])->assertStatus(422); // soal tulisan tidak boleh jadi kosong
        $this->putJson($url, ['nomor' => 2, 'tipe' => 'essay', 'teks' => 'Mengapa?', 'kunci' => ''])->assertOk()->assertJsonPath('soal.1.ringkas', 'Mengapa?');
        // Isi soal yang diambil dari bank tidak bisa diganti lewat isian kisi-kisi.
        $this->putJson(route('susun.kisi.soal', [$this->p, $kisi, $r['soal'][0]['id']]), ['nomor' => 1, 'teks' => 'Diganti', 'tipe' => 'mcq'])->assertOk()->assertJsonPath('soal.0.ringkas', 'Soal bank');
    }

    public function test_hanya_pemilik_dan_soal_yang_berhak(): void
    {
        $kisi = $this->kisi();
        [$lain, $guruLain] = $this->buatGuru();
        $mapelLain = Pelajaran::create(['nama' => 'Matematika', 'kode' => 'MTK', 'urutan' => 2, 'jp' => 3, 'kkm' => 75]);
        $kelas8 = Kelas::create(['tingkat' => 8, 'kelas' => 'A']);
        $kelasB = Kelas::create(['tingkat' => 7, 'kelas' => 'B']);
        // Mapel lain, tingkat lain, dan kelas yang tidak diajar: tidak muncul dan tidak bisa diambil.
        $asing = [$this->ujian($mapelLain, null, 1, $lain), $this->ujian(null, $kelas8, 1, $lain), $this->ujian(null, $kelasB, 1, $lain)];
        $this->assertSame([], $this->getJson(route('susun.kisi.sumber', $this->p))->json('sumber'));
        foreach ($asing as $u) {
            $this->ambil($kisi, $u)->assertForbidden();
            $this->getJson(route('susun.kisi.sumber', $this->p)."?sumber=ujian&id={$u->uuid}")->assertForbidden();
        }

        $u = $this->ujian();
        $id = $this->ambil($kisi, $u)->json('soal.0.id');
        // Tujuan milik perangkat lain ditolak.
        $p2 = PerangkatOnline::create(['id_guru' => $guruLain->uuid, 'id_pelajaran' => $this->mapel->uuid, 'tingkat' => 7, 'tahun' => '2026/2027', 'jp_per_minggu' => 3, 'cp' => []]);
        $tp2 = PerangkatTp::create(['id_materi' => PerangkatMateri::create(['id_perangkat' => $p2->uuid, 'semester' => 1, 'nama' => 'X'])->uuid, 'tujuan' => 'Y', 'jp' => 1]);
        $this->putJson(route('susun.kisi.soal', [$this->p, $kisi, $id]), ['tp' => $tp2->uuid, 'nomor' => 1])->assertStatus(422);

        $this->actingAs($lain);
        $this->getJson(route('susun.kisi.sumber', $this->p))->assertForbidden();
        $this->putJson(route('susun.kisi.soal', [$this->p, $kisi, $id]), ['nomor' => 1])->assertForbidden();
        $this->deleteJson(route('susun.kisi.destroy', [$this->p, $kisi]))->assertForbidden();
        // Lewat perangkatnya sendiri pun, kisi-kisi guru lain tidak terjangkau.
        $this->putJson(route('susun.kisi.soal', [$p2, $kisi, $id]), ['nomor' => 1])->assertNotFound();
        $this->deleteJson(route('susun.kisi.destroy', [$p2, $kisi]))->assertNotFound();
        $this->get(route('susun.edit', ['perangkat' => $p2, 'bagian' => 'kisi', 'k' => $kisi->uuid]))->assertNotFound();

        $this->actingAs($this->user);
        // Perangkat yang terkunci tidak ikut mengunci kisi-kisinya; kisi-kisi punya pengajuan sendiri.
        $this->p->forceFill(['status' => 'diajukan'])->save();
        $this->putJson(route('susun.kisi.soal', [$this->p, $kisi, $id]), ['nomor' => 1])->assertOk();
        $this->postJson(route('susun.kisi.store', $this->p), ['semester' => 1, 'jenis_penilaian' => 'Asesmen Sumatif'])->assertOk();
        $kisi->forceFill(['status' => 'diajukan'])->save();
        $this->putJson(route('susun.kisi.soal', [$this->p, $kisi, $id]), ['nomor' => 1])->assertStatus(423);
        $this->get(route('susun.edit', ['perangkat' => $this->p, 'bagian' => 'kisi', 'k' => $kisi->uuid]))->assertOk()->assertDontSee('Ambil soal dari ujian');
    }

    public function test_hanya_ujian_sendiri_dari_semua_mapel(): void
    {
        [$lain, $guruLain] = $this->buatGuru();
        $mtk = Pelajaran::create(['nama' => 'Matematika', 'kode' => 'MTK', 'urutan' => 2, 'jp' => 3, 'kkm' => 75]);
        $kelas8 = Kelas::create(['tingkat' => 8, 'kelas' => 'A']);
        $ampu = fn (Ujian $u, Guru $g) => tap($u, fn () => UjianKelas::where('id_ujian', $u->uuid)->update(['id_guru_pengampu' => $g->uuid]));

        $tingkatLain = $this->ujian(null, $kelas8);
        $mapelLain = $this->ujian($mtk);
        $dibuatkan = $ampu($this->ujian(oleh: $lain), $this->guru); // dibuat admin/Kurikulum, saya pengampunya
        $lama = $this->ujian(oleh: $lain); // belum ada pengampu tersimpan, kelas dan mapel saya
        $rekan = $ampu($this->ujian(oleh: $lain), $guruLain); // kelas dan mapel sama, tetapi soal rekan
        $kosong = $this->ujian(soal: 0);

        $lihat = fn () => $this->getJson(route('susun.kisi.sumber', $this->p))->assertOk()->json('sumber');
        $s = $lihat();
        $this->assertEqualsCanonicalizing([$tingkatLain->uuid, $mapelLain->uuid, $dibuatkan->uuid, $lama->uuid], array_column($s, 'id'));
        $this->assertSame(['Bahasa Inggris', 'Bahasa Inggris', 'Bahasa Inggris', 'Matematika'], array_column($s, 'mapel'));
        $this->assertSame($tingkatLain->uuid, $s[2]['id']); // setingkat dulu

        $kisi = $this->kisi();
        $this->ambil($kisi, $mapelLain)->assertOk()->assertJson(['baru' => 1]);
        $this->ambil($kisi, $rekan)->assertForbidden();

        // Pengelola ujian (Kurikulum/admin) pun hanya melihat miliknya, bukan yang ia buatkan untuk guru lain.
        RolePermission::create(['role' => 'kurikulum', 'permission' => 'manage_ujian']);
        foreach (['kurikulum', 'admin'] as $peran) {
            $this->user->update(['access' => $peran]);
            $this->actingAs($this->user->fresh());
            $buatanSaya = $ampu($this->ujian(), $guruLain);
            $this->assertNotContains($buatanSaya->uuid, array_column($lihat(), 'id'));
            $this->assertNotContains($rekan->uuid, array_column($lihat(), 'id'));
            $this->assertContains($dibuatkan->uuid, array_column($lihat(), 'id'));
            $this->ambil($kisi, $rekan)->assertForbidden();
            $this->getJson(route('susun.kisi.sumber', $this->p)."?sumber=ujian&id={$rekan->uuid}")->assertForbidden();
        }
    }

    public function test_tujuan_dihapus_membuat_soal_belum_lengkap(): void
    {
        $kisi = $this->kisi();
        $id = $this->ambil($kisi, $this->ujian())->json('soal.0.id');
        $this->putJson(route('susun.kisi.soal', [$this->p, $kisi, $id]), ['tp' => $this->tp->uuid, 'indikator' => 'I', 'level' => 3, 'nomor' => 1])->assertOk()->assertJsonPath('kurang.kisi', '');
        $this->tp->delete();
        $this->assertSame('1 dari 1 soal belum lengkap', (new PerangkatHitung($this->p->fresh()))->kurang()['kisi']);
        $this->get(route('susun.edit', ['perangkat' => $this->p, 'bagian' => 'kisi', 'k' => $kisi->uuid, 'tampil' => 'kisi']))->assertOk();
    }

    public function test_ai_hanya_mengisi_yang_kosong(): void
    {
        $jawab = [];
        $prompt = [];
        $this->mock(GeminiService::class, function ($m) use (&$jawab, &$prompt) {
            $m->shouldReceive('generate')->andReturnUsing(function ($t) use (&$jawab, &$prompt) {
                $prompt[] = $t;

                return ['text' => array_shift($jawab), 'model' => 'uji', 'prompt_tokens' => 1, 'completion_tokens' => 1];
            });
        });
        $kisi = $this->kisi();
        $id = array_column($this->ambil($kisi, $this->ujian(soal: 3))->json('soal'), 'id');
        $url = route('susun.ai.kisi', [$this->p, $kisi]);
        $this->postJson($url, ['soal' => $id])->assertStatus(422)->assertJson(['butuh_kunci' => true]);
        $this->user->setGeminiApiKey('kunci-uji-lokal');
        $this->user->save();

        $this->putJson(route('susun.kisi.soal', [$this->p, $kisi, $id[0]]), ['indikator' => 'Isian guru', 'nomor' => 1])->assertOk();
        $jawab = ['```json {"soal":[{"no":1,"tp":1,"indikator":"Dari AI","level":2},{"no":2,"tp":9,"indikator":"<b>Disajikan</b> teks","level":7},{"no":3,"tp":null,"indikator":5,"level":null}]}```', 'rusak'];
        $r = $this->postJson($url, ['soal' => $id])->assertOk()->assertJson(['terisi' => 2])->json('soal');
        $this->assertSame([$this->tp->uuid, 'Isian guru', 2, true], [$r[0]['tp'], $r[0]['indikator'], $r[0]['level'], $r[0]['ai']]);
        $this->assertSame([null, 'Disajikan teks', null, true], [$r[1]['tp'], $r[1]['indikator'], $r[1]['level'], $r[1]['ai']]); // nomor tujuan dan level ngawur dibuang
        $this->assertSame([null, '', null, false], [$r[2]['tp'], $r[2]['indikator'], $r[2]['level'], $r[2]['ai']]);
        $this->assertStringContainsString('Soal nomor 1', $prompt[0]);
        $this->assertStringNotContainsString('Guru Contoh', $prompt[0]);

        $this->postJson($url, ['soal' => $id])->assertStatus(502);
        // Menyimpan soal atau menyatakan sudah diperiksa menghilangkan tanda AI.
        $this->putJson(route('susun.kisi.soal', [$this->p, $kisi, $id[0]]), ['tp' => $this->tp->uuid, 'indikator' => 'Isian guru', 'level' => 2, 'nomor' => 1])->assertOk()->assertJsonPath('soal.0.ai', false);
        $this->postJson(route('susun.kisi.periksa', [$this->p, $kisi]))->assertOk()->assertJsonPath('soal.1.ai', false);
    }

    public function test_halaman_tidak_punya_query_ganda_dan_tidak_ikut_jumlah_data(): void
    {
        $isi = function (int $n): PerangkatKisi {
            for ($i = 0; $i < $n; $i++) {
                $m = PerangkatMateri::create(['id_perangkat' => $this->p->uuid, 'semester' => 1, 'nama' => 'Materi '.Str::random(5), 'urutan' => $i + 1]);
                $kisi = PerangkatKisi::create(['id_perangkat' => $this->p->uuid, 'semester' => 1, 'jenis_penilaian' => 'Asesmen Sumatif', 'urutan' => $i]);
                for ($j = 0; $j < 3; $j++) {
                    $t = PerangkatTp::create(['id_materi' => $m->uuid, 'elemen' => 'Menyimak', 'tujuan' => "Tujuan $j", 'jp' => 2, 'urutan' => $j]);
                    PerangkatKisiSoal::create(['id_kisi' => $kisi->uuid, 'sumber' => 'manual', 'tipe' => 'essay', 'soal' => ['teks' => 'Soal'], 'kunci' => 'x', 'id_tp' => $t->uuid, 'indikator' => 'x', 'level' => 1, 'urutan' => $j]);
                }
            }

            return $kisi;
        };
        $kisi = $isi(1);
        $alamat = ['susun.index' => route('susun.index'), 'rpm.index' => route('rpm.index'), 'satu kisi' => route('susun.edit', ['perangkat' => $this->p, 'bagian' => 'kisi', 'k' => $kisi->uuid])];
        foreach (['identitas', 'tujuan', 'kriteria', 'kisi', 'minggu', 'alur', 'tahunan', 'semester'] as $b) {
            $alamat[$b] = route('susun.edit', ['perangkat' => $this->p, 'bagian' => $b]);
        }
        $alamat['cetak'] = route('susun.cetak', ['perangkat' => $this->p, 'format' => 'docx', 'dok' => ['kisi', 'soal']]);
        $hitung = function () use ($alamat): array {
            foreach ($alamat as $nama => $url) {
                DB::flushQueryLog();
                DB::enableQueryLog();
                $this->get($url)->assertOk();
                $q = array_map(fn ($x) => $x['query'].json_encode($x['bindings']), DB::getQueryLog());
                $this->assertSame([], array_keys(array_filter(array_count_values($q), fn ($n) => $n > 1)), "Query ganda di $nama.");
                $out[$nama] = count($q);
            }

            return $out;
        };
        $hitung(); // pengaturan masuk cache dulu
        $sedikit = $hitung();
        $isi(6);
        $this->assertSame($sedikit, $hitung());
    }
}
