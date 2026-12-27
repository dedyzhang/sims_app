<?php

namespace Tests\Feature;

use App\Models\Guru;
use App\Models\Kelas;
use App\Models\Ngajar;
use App\Models\Pelajaran;
use App\Models\PerangkatKisi;
use App\Models\PerangkatKisiSoal;
use App\Models\PerangkatMateri;
use App\Models\PerangkatOnline;
use App\Models\PerangkatTp;
use App\Models\Semester;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\PerangkatAjarNotification;
use App\Support\PerangkatCetak;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Js;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Soal dan kisi-kisi diajukan dan disahkan terpisah dari perangkat ajarnya. */
class PerangkatKisiPengesahanTest extends TestCase
{
    use RefreshDatabase;

    private User $guru;

    private User $kurikulum;

    private User $kepala;

    private PerangkatOnline $p;

    private PerangkatTp $tp;

    private PerangkatKisi $kisi;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        Storage::fake('public');
        Semester::create(['semester' => 1, 'tahun' => '2026/2027', 'aktif' => true]);
        $this->guru = $this->orang('guru', 'Guru Satu');
        $this->kurikulum = $this->orang('kurikulum', 'Kurikulum Satu');
        $this->kepala = $this->orang('kepala', 'Kepala Lama');
        $this->p = $this->perangkat($this->guru);
        $this->tp = PerangkatTp::where('tujuan', 'Tujuan awal 1')->firstOrFail();
        $this->kisi = $this->kisi('Asesmen Sumatif', 'Soal pertama');
    }

    private function orang(string $peran, string $nama): User
    {
        $u = User::create(['username' => 'kp_'.Str::random(8), 'password' => Hash::make('password'), 'access' => $peran]);
        Guru::create(['id_login' => $u->uuid, 'nama' => $nama, 'nik' => Str::random(8), 'jk' => 'P', 'face_descriptor' => [0.1]]);

        return $u;
    }

    private function perangkat(User $u): PerangkatOnline
    {
        $mapel = Pelajaran::firstOrCreate(['kode' => 'ING'], ['nama' => 'Bahasa Inggris', 'urutan' => 1, 'jp' => 3, 'kkm' => 75]);
        $kelas = Kelas::firstOrCreate(['tingkat' => 7, 'kelas' => 'A']);
        Ngajar::create(['id_guru' => $u->guru->uuid, 'id_pelajaran' => $mapel->uuid, 'id_kelas' => $kelas->uuid]);
        $p = PerangkatOnline::create(['id_guru' => $u->guru->uuid, 'id_pelajaran' => $mapel->uuid, 'tingkat' => 7, 'tahun' => '2026/2027', 'jp_per_minggu' => 3, 'cp' => [['nama' => 'Menyimak', 'teks' => 'Teks CP awal']]]);
        foreach ([1, 2] as $s) {
            $m = PerangkatMateri::create(['id_perangkat' => $p->uuid, 'semester' => $s, 'nama' => "Materi awal $s", 'urutan' => 1]);
            PerangkatTp::create(['id_materi' => $m->uuid, 'elemen' => 'Menyimak', 'tujuan' => "Tujuan awal $s", 'jp' => 6, 'urutan' => 1]);
        }

        return $p;
    }

    private function kisi(string $jenis, string $soal, ?PerangkatOnline $p = null): PerangkatKisi
    {
        $k = PerangkatKisi::create(['id_perangkat' => ($p ?? $this->p)->uuid, 'semester' => 1, 'jenis_penilaian' => $jenis, 'alokasi_waktu' => '60 menit', 'urutan' => 1]);
        PerangkatKisiSoal::create(['id_kisi' => $k->uuid, 'id_tp' => $this->tp->uuid, 'sumber' => 'manual', 'tipe' => 'essay', 'soal' => ['teks' => "<p>$soal</p>", 'asli' => $soal], 'kunci' => 'Kunci', 'indikator' => 'Disajikan teks', 'level' => 1, 'urutan' => 1]);

        return $k;
    }

    private function sahkanPerangkat(?PerangkatOnline $p = null): void
    {
        ($p ?? $this->p)->forceFill(['status' => 'disahkan', 'diajukan_pada' => now(), 'disahkan_pada' => now()])->save();
    }

    private function aksi(User $u, string $aksi, array $data = [], ?PerangkatKisi $k = null)
    {
        $k = ($k ?? $this->kisi)->refresh();

        return $this->actingAs($u)->post(route("susun.kisi.$aksi", [$k->id_perangkat, $k]), $data + ['versi' => $k->versiAjuan()]);
    }

    private function halaman(User $u, array $q = [], string $bagian = 'kisi')
    {
        return $this->actingAs($u)->get(route('susun.edit', ['perangkat' => $this->p, 'bagian' => $bagian] + $q));
    }

    public function test_diajukan_setelah_perangkat_disahkan_dan_lengkap(): void
    {
        $this->aksi($this->guru, 'ajukan')->assertSessionHas('error', 'Belum bisa diajukan. Perangkat ajarnya harus disahkan dulu.');
        $this->halaman($this->guru, ['k' => $this->kisi->uuid])->assertOk()->assertSee('Ajukan kisi-kisi')->assertSee('Belum disahkan');

        // Perangkat diajukan tanpa menunggu kisi-kisi, dan soalnya tetap tertutup bagi pemeriksa.
        $this->actingAs($this->guru)->post(route('susun.ajukan', $this->p))->assertSessionHas('success');
        $this->halaman($this->kurikulum)->assertOk()->assertSee('yang diajukan di semester ganjil')->assertDontSee($this->kisi->uuid)->assertDontSee('soal dan kisi-kisi.');
        $this->halaman($this->kurikulum, ['k' => $this->kisi->uuid])->assertRedirect(route('pengesahan.index', ['jenis' => 'kisi']));
        $this->get(route('susun.cetak', [$this->p, 'pdf', 'k' => $this->kisi->uuid]))->assertForbidden();
        $this->get(route('susun.cetak', [$this->p, 'pdf', 'dok' => ['kisi', 'soal']]))->assertRedirect()->assertSessionHas('error');
        $this->get(route('pengesahan.index', ['jenis' => 'kisi']))->assertOk()->assertDontSee('Asesmen Sumatif')->assertDontSee($this->kisi->uuid);

        // Selagi perangkatnya terkunci, kisi-kisi tetap bisa disusun.
        $this->sahkanPerangkat();
        $soal = $this->kisi->soal()->first();
        $this->actingAs($this->guru)->putJson(route('susun.kisi.soal', [$this->p, $this->kisi, $soal]), ['nomor' => 1, 'tp' => $this->tp->uuid, 'indikator' => '', 'level' => 1, 'tipe' => 'essay', 'teks' => 'Soal pertama'])
            ->assertOk()->assertJsonPath('kurang.satu', '1 dari 1 soal belum lengkap');
        $this->aksi($this->guru, 'ajukan')->assertSessionHas('error', 'Belum bisa diajukan. 1 dari 1 soal belum lengkap.');
        $soal->refresh()->update(['indikator' => 'Disajikan teks', 'saran_ai' => true]);
        $this->aksi($this->guru, 'ajukan')->assertSessionHas('error', 'Belum bisa diajukan. 1 saran AI belum Anda periksa.');
        $soal->update(['saran_ai' => false]);
        $this->halaman($this->guru)->assertOk()->assertSee('Ajukan Asesmen Sumatif', false);
        $this->aksi($this->guru, 'ajukan')->assertSessionHas('success');
        $this->assertSame('diajukan', $this->kisi->fresh()->status);
        Notification::assertSentTo($this->kurikulum, PerangkatAjarNotification::class, fn ($n) => $n->kisi && str_contains($n->toArray($this->kurikulum)['url'], '/kisi?k='.$this->kisi->uuid));

        $kosong = PerangkatKisi::create(['id_perangkat' => $this->p->uuid, 'semester' => 1, 'jenis_penilaian' => 'Asesmen Formatif', 'urutan' => 2]);
        $this->aksi($this->guru, 'ajukan', [], $kosong)->assertSessionHas('error', 'Belum bisa diajukan. Belum ada soal.');
    }

    public function test_yang_diajukan_terkunci_dan_hanya_itu_yang_terlihat_pemeriksa(): void
    {
        $this->sahkanPerangkat();
        $draf = $this->kisi('Asesmen Formatif', 'Soal rahasia');
        $this->aksi($this->guru, 'ajukan')->assertSessionHas('success');

        $soal = $this->kisi->soal()->first();
        $r = [$this->p, $this->kisi];
        $this->putJson(route('susun.kisi.update', $r), ['jenis_penilaian' => 'Asesmen Sumatif'])->assertStatus(423);
        $this->postJson(route('susun.kisi.tulis', $r), ['tipe' => 'essay', 'teks' => 'x'])->assertStatus(423);
        $this->postJson(route('susun.kisi.periksa', $r))->assertStatus(423);
        $this->putJson(route('susun.kisi.soal', [...$r, $soal]), ['nomor' => 1])->assertStatus(423);
        $this->deleteJson(route('susun.kisi.soal.hapus', [...$r, $soal]))->assertStatus(423);
        $this->deleteJson(route('susun.kisi.destroy', $r))->assertStatus(423);
        $this->postJson(route('susun.ai.kisi', $r), ['soal' => [$soal->uuid]])->assertStatus(423);
        // Kisi-kisi lain dan yang baru tidak ikut terkunci.
        $this->postJson(route('susun.kisi.tulis', [$this->p, $draf]), ['tipe' => 'essay', 'teks' => 'Soal rahasia dua'])->assertOk();
        $this->postJson(route('susun.kisi.store', $this->p), ['semester' => 2, 'jenis_penilaian' => 'Asesmen Sumatif'])->assertOk();

        foreach ([[$this->kurikulum, true], [$this->kepala, false]] as [$u, $boleh]) {
            $h = $this->halaman($u, ['k' => $this->kisi->uuid])->assertOk()->assertSee('Soal pertama')->assertDontSee('Tujuan awal 2')->assertDontSee('Ajukan kisi-kisi');
            $boleh ? $h->assertSee('Sahkan</button>', false) : $h->assertDontSee('Sahkan</button>', false);
            foreach (['kisi', 'soal'] as $t) {
                $this->halaman($u, ['k' => $this->kisi->uuid, 'tampil' => $t])->assertOk()->assertSee('Guru Satu');
            }
            $this->halaman($u)->assertOk()->assertSee('Asesmen Sumatif')->assertDontSee('Asesmen Formatif');
            $this->halaman($u, ['k' => $draf->uuid])->assertRedirect();
            $this->get(route('susun.cetak', [$this->p, 'pdf', 'k' => $draf->uuid]))->assertForbidden();
            $this->get(route('susun.cetak', [$this->p, 'docx', 'k' => $this->kisi->uuid]))->assertOk();
            foreach (['kisi', 'soal'] as $d) {
                $alamat = route('susun.cetak', ['perangkat' => $this->p, 'format' => 'pdf', 'dok' => [$d], 'k' => $this->kisi->uuid, 'lihat' => 1]);
                $this->halaman($u, ['k' => $this->kisi->uuid])->assertSee(Js::from($alamat)->toHtml(), false)->assertDontSee($draf->uuid);
                $this->assertStringStartsWith('inline', $this->get($alamat)->assertOk()->headers->get('Content-Disposition'));
            }
            $this->get(route('pengesahan.index', ['jenis' => 'kisi']))->assertOk()->assertSee('Asesmen Sumatif, semester ganjil, 1 soal')->assertDontSee('Asesmen Formatif')->assertSee('(1 menunggu)');
        }
        $lain = $this->orang('guru', 'Guru Lain');
        $this->halaman($lain, ['k' => $this->kisi->uuid])->assertForbidden();
        foreach (['ajukan', 'tarik', 'sahkan'] as $a) {
            $this->aksi($lain, $a)->assertForbidden();
        }
        $this->aksi($this->kepala, 'sahkan')->assertForbidden();
        $this->aksi($this->kepala, 'kembalikan', ['catatan' => 'x'])->assertForbidden();
        $this->aksi($this->kurikulum, 'ajukan')->assertForbidden();
        $this->assertSame('diajukan', $this->kisi->fresh()->status);
    }

    public function test_kisi_dari_perangkat_lain_tidak_ditemukan(): void
    {
        $lain = $this->orang('kurikulum', 'Kurikulum Dua');
        $q = $this->perangkat($lain);
        $this->sahkanPerangkat();
        $this->aksi($this->guru, 'ajukan')->assertSessionHas('success');
        $versi = $this->kisi->fresh()->versiAjuan();
        // Lewat perangkat milik orang lain, aturan "bukan milik sendiri" tidak boleh terlewati.
        $this->actingAs($this->kurikulum)->post(route('susun.kisi.sahkan', [$q, $this->kisi]), ['versi' => $versi])->assertNotFound();
        $this->post(route('susun.kisi.kembalikan', [$q, $this->kisi]), ['versi' => $versi, 'catatan' => 'x'])->assertNotFound();
        $this->actingAs($lain)->post(route('susun.kisi.tarik', [$q, $this->kisi]))->assertNotFound();
        $this->get(route('susun.edit', ['perangkat' => $q, 'bagian' => 'kisi', 'k' => $this->kisi->uuid]))->assertNotFound();
        $this->assertSame('diajukan', $this->kisi->fresh()->status);
    }

    public function test_dikembalikan_ditarik_dan_ajuan_lama_ditolak(): void
    {
        $this->sahkanPerangkat();
        $this->aksi($this->guru, 'ajukan');
        $this->aksi($this->kurikulum, 'kembalikan', ['catatan' => ''])->assertSessionHasErrors('catatan');
        $this->aksi($this->kurikulum, 'kembalikan', ['catatan' => 'Perbaiki <b>indikator</b>'])->assertRedirect(route('pengesahan.index', ['jenis' => 'kisi']));
        $this->assertSame(['revisi', 'disahkan'], [$this->kisi->fresh()->status, $this->p->fresh()->status]);
        Notification::assertSentTo($this->guru, PerangkatAjarNotification::class, fn ($n) => $n->kabar === 'dikembalikan' && str_contains($n->toArray($this->guru)['message'], 'indikator'));
        $this->halaman($this->guru, ['k' => $this->kisi->uuid])->assertOk()->assertSee('Perbaiki &lt;b&gt;indikator&lt;/b&gt;', false);
        $this->get(route('susun.index'))->assertOk()->assertSee('Kisi-kisi: 1 perlu diperbaiki');
        $this->halaman($this->kurikulum, ['k' => $this->kisi->uuid])->assertRedirect();

        $this->aksi($this->guru, 'ajukan')->assertSessionHas('success');
        $lama = $this->kisi->fresh()->versiAjuan();
        $this->aksi($this->guru, 'tarik')->assertSessionHas('success');
        $this->assertSame('revisi', $this->kisi->fresh()->status);
        $this->travel(5)->seconds();
        $this->aksi($this->guru, 'ajukan');
        $this->aksi($this->kurikulum, 'sahkan', ['versi' => $lama])->assertSessionHas('error');

        // Perangkatnya dibuka kembali selagi kisi-kisinya menunggu.
        $this->p->refresh()->forceFill(['status' => 'revisi'])->save();
        $this->aksi($this->kurikulum, 'sahkan')->assertSessionHas('error', 'Belum bisa disahkan. Perangkat ajarnya harus disahkan dulu.');
        $this->sahkanPerangkat($this->p->fresh());
        $this->aksi($this->kurikulum, 'sahkan')->assertSessionHas('success');
        $this->aksi($this->guru, 'tarik')->assertSessionHas('error');
        $this->assertSame('disahkan', $this->kisi->fresh()->status);
    }

    public function test_yang_disahkan_tetap_walau_perangkat_dibuka_dan_diubah(): void
    {
        $im = imagecreatetruecolor(60, 30);
        ob_start();
        imagepng($im);
        Storage::disk('public')->put('ttd/k.png', (string) ob_get_clean());
        Setting::set('ttd_kepala_sekolah', 'ttd/k.png');
        $this->sahkanPerangkat();
        $this->aksi($this->guru, 'ajukan');
        $lembar = fn (string $d = 'kisi') => (new PerangkatCetak($this->p->fresh()))->lembar([$d], $this->kisi->fresh())[0];
        $ttd = fn (string $d = 'kisi') => collect($lembar($d)['blok'])->firstWhere('jenis', 'ttd');
        // Perangkat sudah sah, kisi-kisinya belum: hanya lembar perangkat yang bertanda tangan kepala.
        $this->assertNull($ttd()['kepala']['gambar']);
        $this->assertNull($ttd('soal')['kepala']['gambar']);
        $semua = collect((new PerangkatCetak($this->p->fresh()))->lembar(['tahunan', 'kisi']))->map(fn ($l) => collect($l['blok'])->firstWhere('jenis', 'ttd')['kepala']['gambar'] !== null);
        $this->assertSame([true, false], $semua->all());

        $this->aksi($this->kurikulum, 'sahkan')->assertSessionHas('success');
        $this->assertSame('Kurikulum Satu', $this->kisi->fresh()->arsip['pengesah']);
        $this->assertNotNull($ttd()['kepala']['gambar']);
        $awal = $lembar();

        // Perangkat dibuka kembali; CP, materi, dan tujuannya berubah, kepala sekolah berganti.
        $this->p->refresh()->forceFill(['status' => 'revisi', 'arsip' => null, 'disahkan_pada' => null, 'cp' => [['nama' => 'Menyimak', 'teks' => 'Teks CP baru']]])->save();
        $this->tp->materi->update(['nama' => 'Materi baru']);
        $this->tp->delete();
        $this->kepala->guru->update(['nama' => 'Kepala Baru']);
        Setting::set('kepala_sekolah', 'Kepala Baru');
        Setting::set('ttd_kepala_sekolah', '');
        $this->assertNull($this->kisi->soal()->first()->id_tp);
        $this->assertEquals($awal, $lembar());
        $this->assertStringContainsString('Teks CP awal', (string) json_encode($lembar()['blok'][2]));

        $this->halaman($this->guru, ['k' => $this->kisi->uuid])->assertOk()->assertSee('Tujuan awal 1')->assertSee('Disahkan Kurikulum Satu');
        $this->halaman($this->guru, ['k' => $this->kisi->uuid, 'tampil' => 'kisi'])->assertSee('Teks CP awal')->assertSee('Materi awal 1')->assertDontSee('Teks CP baru');
        // Pemeriksa tetap bisa membuka kisi-kisi itu, tetapi bukan perangkat yang sedang diperbaiki.
        $this->halaman($this->kurikulum, ['k' => $this->kisi->uuid])->assertOk()->assertSee('Tujuan awal 1')->assertDontSee('Tujuan awal 2')->assertDontSee('Teks CP baru')->assertDontSee('Materi baru')->assertDontSee('Lihat program semester');
        $this->halaman($this->kurikulum)->assertRedirect(route('pengesahan.index'));
        $this->halaman($this->kurikulum, [], 'tujuan')->assertRedirect(route('pengesahan.index'));
        $this->get(route('susun.cetak', [$this->p, 'pdf', 'k' => $this->kisi->uuid]))->assertOk();
        $this->get(route('susun.cetak', [$this->p, 'pdf']))->assertForbidden();

        // Pengesahannya dibatalkan: kembali memakai isi yang sekarang.
        $this->aksi($this->kurikulum, 'kembalikan', ['catatan' => 'Sesuaikan'])->assertSessionHas('success');
        $k = $this->kisi->fresh();
        $this->assertSame(['revisi', null, null], [$k->status, $k->arsip, $k->disahkan_pada]);
        $this->assertSame('1 dari 1 soal belum lengkap', $k->kurang());
    }

    public function test_kisi_milik_kurikulum_disahkan_orang_lain(): void
    {
        $p = $this->perangkat($this->kurikulum);
        $this->sahkanPerangkat($p);
        $k = $this->kisi('Asesmen Sumatif', 'Soal kurikulum', $p);
        $this->aksi($this->kurikulum, 'ajukan', [], $k)->assertSessionHas('success');
        Notification::assertSentTo($this->kepala, PerangkatAjarNotification::class);
        $this->aksi($this->kurikulum, 'sahkan', [], $k)->assertForbidden();
        $this->aksi($this->kepala, 'sahkan', [], $k)->assertSessionHas('success');
        $this->assertSame('Kepala Lama', $k->fresh()->arsip['pengesah']);
    }
}
