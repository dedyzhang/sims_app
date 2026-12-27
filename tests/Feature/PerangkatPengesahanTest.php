<?php

namespace Tests\Feature;

use App\Models\Guru;
use App\Models\KalenderPendidikan;
use App\Models\Kelas;
use App\Models\Ngajar;
use App\Models\Pelajaran;
use App\Models\PerangkatMateri;
use App\Models\PerangkatOnline;
use App\Models\PerangkatTp;
use App\Models\Semester;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\PerangkatAjarNotification;
use App\Support\PerangkatCetak;
use App\Support\PerangkatHitung;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Js;
use Illuminate\Support\Str;
use Tests\TestCase;

class PerangkatPengesahanTest extends TestCase
{
    use RefreshDatabase;

    private const TAHUN = '2026/2027';

    private User $guru;

    private User $kurikulum;

    private User $kepala;

    private Pelajaran $mapel;

    private Kelas $kelas;

    private PerangkatOnline $p;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        Storage::fake('public');
        Semester::create(['semester' => 1, 'tahun' => self::TAHUN, 'aktif' => true]);
        $this->mapel = Pelajaran::create(['nama' => 'Bahasa Inggris', 'kode' => 'ING', 'urutan' => 1, 'jp' => 3, 'kkm' => 75]);
        $this->kelas = Kelas::create(['tingkat' => 7, 'kelas' => 'A']);
        $this->guru = $this->orang('guru', 'Guru Satu');
        $this->kurikulum = $this->orang('kurikulum', 'Kurikulum Satu');
        $this->kepala = $this->orang('kepala', 'Kepala Lama');
        $this->p = $this->perangkat($this->guru);
    }

    private function orang(string $peran, string $nama): User
    {
        $u = User::create(['username' => 'ps_'.Str::random(8), 'password' => Hash::make('password'), 'access' => $peran]);
        Guru::create(['id_login' => $u->uuid, 'nama' => $nama, 'nik' => Str::random(8), 'jk' => 'P', 'face_descriptor' => [0.1]]);

        return $u;
    }

    private function perangkat(User $u): PerangkatOnline
    {
        Ngajar::create(['id_guru' => $u->guru->uuid, 'id_pelajaran' => $this->mapel->uuid, 'id_kelas' => $this->kelas->uuid]);
        $p = PerangkatOnline::create(['id_guru' => $u->guru->uuid, 'id_pelajaran' => $this->mapel->uuid, 'tingkat' => 7, 'tahun' => self::TAHUN, 'jp_per_minggu' => 3, 'cp' => [['nama' => 'Menyimak', 'teks' => 'CP']]]);
        foreach ([1, 2] as $s) {
            $m = PerangkatMateri::create(['id_perangkat' => $p->uuid, 'semester' => $s, 'nama' => "Materi $s", 'urutan' => 1]);
            PerangkatTp::create(['id_materi' => $m->uuid, 'elemen' => 'Menyimak', 'tujuan' => "Tujuan rahasia $s", 'jp' => 6, 'urutan' => 1]);
        }

        return $p;
    }

    private function ajukan(?PerangkatOnline $p = null, ?User $u = null): PerangkatOnline
    {
        $this->actingAs($u ?? $this->guru)->post(route('susun.ajukan', $p ?? $this->p))->assertRedirect()->assertSessionHasNoErrors()->assertSessionMissing('error');

        return ($p ?? $this->p)->refresh();
    }

    private function putuskan(User $u, string $aksi, array $data = [], ?PerangkatOnline $p = null)
    {
        $p ??= $this->p;

        return $this->actingAs($u)->post(route("susun.$aksi", $p), $data + ['versi' => $p->versiAjuan()]);
    }

    public function test_draf_hanya_terlihat_gurunya(): void
    {
        foreach ([$this->kurikulum, $this->kepala] as $u) {
            $this->actingAs($u)->get(route('susun.edit', $this->p))->assertRedirect(route('pengesahan.index'));
            $this->get(route('susun.cetak', [$this->p, 'pdf']))->assertForbidden();
            $this->get(route('pengesahan.index', ['status' => 'belum']))->assertOk()->assertSee('Guru Satu')->assertDontSee('Tujuan rahasia')->assertDontSee($this->p->uuid);
        }
        $lain = $this->orang('guru', 'Guru Lain');
        $this->ajukan();
        $this->actingAs($lain)->get(route('susun.edit', $this->p))->assertForbidden();
        $this->get(route('susun.cetak', [$this->p, 'pdf']))->assertForbidden();
        $this->get(route('pengesahan.index'))->assertForbidden();
        $this->post(route('susun.ajukan', $this->p))->assertForbidden();
        $this->post(route('susun.tarik', $this->p))->assertForbidden();
        $this->putuskan($lain, 'sahkan')->assertForbidden();
        $this->assertSame('diajukan', $this->p->fresh()->status);
    }

    public function test_pemeriksa_membuka_pdf_tiap_dokumen_sendiri(): void
    {
        $this->ajukan();
        $lihat = fn (string $dok) => route('susun.cetak', ['perangkat' => $this->p, 'format' => 'pdf', 'dok' => [$dok], 'lihat' => 1]);
        $semua = route('susun.cetak', ['perangkat' => $this->p, 'format' => 'pdf', 'lihat' => 1]);
        $dokumen = array_diff(array_keys(PerangkatCetak::DOKUMEN), ['kisi', 'soal']);
        foreach ([$this->kurikulum, $this->kepala, $this->orang('admin', 'Admin Satu')] as $u) {
            $h = $this->actingAs($u)->get(route('susun.edit', $this->p))->assertOk()->assertSee('Lihat semua</button>', false)->assertSee(Js::from($semua)->toHtml(), false);
            foreach ($dokumen as $d) {
                $h->assertSee(Js::from($lihat($d))->toHtml(), false);
            }
        }
        foreach ($dokumen as $d) {
            $r = $this->get($lihat($d))->assertOk()->assertHeader('Content-Type', 'application/pdf');
            $this->assertStringStartsWith('inline; filename="'.PerangkatCetak::DOKUMEN[$d], $r->headers->get('Content-Disposition'));
            $this->assertStringStartsWith('%PDF', $r->getContent());
        }
        $this->assertStringStartsWith('inline; filename="Perangkat Ajar', $this->get($semua)->assertOk()->headers->get('Content-Disposition'));
        // Tanpa ?lihat tetap diunduh, begitu juga Word.
        $this->assertStringStartsWith('attachment', $this->get(route('susun.cetak', [$this->p, 'pdf']))->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('attachment', $this->get(route('susun.cetak', [$this->p, 'docx', 'lihat' => 1]))->headers->get('Content-Disposition'));

        $this->actingAs($this->guru)->get(route('susun.edit', $this->p))->assertOk()->assertDontSee('Lihat semua</button>', false);
        $this->actingAs($this->orang('guru', 'Guru Lain'))->get($lihat('alur'))->assertForbidden();
    }

    public function test_diajukan_terkunci_dan_bisa_diperiksa(): void
    {
        $this->ajukan();
        Notification::assertSentTo($this->kurikulum, PerangkatAjarNotification::class, fn ($n) => $n->kabar === 'diajukan' && str_contains($n->toArray($this->kurikulum)['message'], 'Guru Satu'));
        Notification::assertNotSentTo([$this->kepala, $this->guru], PerangkatAjarNotification::class);

        $this->actingAs($this->guru)->put(route('susun.identitas', $this->p), ['jp_per_minggu' => 5, 'cp' => []])->assertStatus(423);
        $this->get(route('susun.edit', $this->p))->assertOk()->assertSee('Tarik pengajuan')->assertDontSee('Sahkan</button>', false);

        foreach (['tujuan', 'kriteria', 'kisi', 'identitas', 'minggu', 'alur', 'tahunan', 'semester'] as $b) {
            $this->actingAs($this->kurikulum)->get(route('susun.edit', [$this->p, $b]))->assertOk()->assertSee('Guru Satu')->assertSee('Sahkan</button>', false)->assertDontSee('Kirim TP ke Buku Guru');
            // Kepala sekolah hanya melihat.
            $this->actingAs($this->kepala)->get(route('susun.edit', [$this->p, $b]))->assertOk()->assertDontSee('Sahkan</button>', false);
        }
        $this->get(route('susun.cetak', [$this->p, 'pdf']))->assertOk();
        $this->actingAs($this->kurikulum)->put(route('susun.identitas', $this->p), ['jp_per_minggu' => 5, 'cp' => []])->assertForbidden();
        $this->post(route('susun.kisi.store', $this->p), [])->assertForbidden();
        $this->get(route('susun.kisi.sumber', $this->p))->assertForbidden();
        $this->get(route('pengesahan.index'))->assertOk()->assertSee('Periksa Bahasa Inggris', false);
        $this->putuskan($this->kepala, 'sahkan')->assertForbidden();
        $this->putuskan($this->kepala, 'kembalikan', ['catatan' => 'x'])->assertForbidden();
    }

    public function test_materi_belum_lengkap_tidak_bisa_diajukan(): void
    {
        PerangkatTp::query()->first()->update(['jp' => 0]);
        $this->actingAs($this->guru)->post(route('susun.ajukan', $this->p))->assertSessionHas('error');
        $this->assertSame('draf', $this->p->fresh()->status);
        Notification::assertNothingSent();
    }

    public function test_dikembalikan_dengan_catatan_lalu_diajukan_lagi(): void
    {
        $this->ajukan();
        $this->putuskan($this->kurikulum, 'kembalikan', ['catatan' => ''])->assertSessionHasErrors('catatan');
        $this->putuskan($this->kurikulum, 'kembalikan', ['catatan' => 'Lengkapi <b>kriteria</b>'])->assertRedirect(route('pengesahan.index'));
        $this->assertSame('revisi', $this->p->fresh()->status);
        Notification::assertSentTo($this->guru, PerangkatAjarNotification::class, fn ($n) => $n->kabar === 'dikembalikan');
        $this->actingAs($this->guru)->get(route('susun.edit', $this->p))->assertOk()->assertSee('Lengkapi &lt;b&gt;kriteria&lt;/b&gt;', false);
        $this->get(route('susun.index'))->assertOk()->assertSee('Catatan: Lengkapi');
        $this->actingAs($this->kurikulum)->get(route('susun.edit', $this->p))->assertRedirect(route('pengesahan.index'));

        $this->ajukan();
        $this->actingAs($this->kurikulum)->get(route('susun.edit', $this->p))->assertOk()->assertSee('Catatan sebelumnya');
        // Ditarik saat masih punya catatan: kembali ke keadaan perlu diperbaiki.
        $this->actingAs($this->guru)->post(route('susun.tarik', $this->p))->assertSessionHas('success');
        $this->assertSame('revisi', $this->p->fresh()->status);
    }

    public function test_keputusan_untuk_ajuan_lama_ditolak(): void
    {
        $lama = $this->ajukan()->versiAjuan();
        $this->actingAs($this->guru)->post(route('susun.tarik', $this->p))->assertSessionHas('success');
        $this->putuskan($this->kurikulum, 'sahkan', ['versi' => $lama])->assertSessionHas('error');
        $this->travel(5)->seconds();
        $this->ajukan();
        $this->putuskan($this->kurikulum, 'sahkan', ['versi' => $lama])->assertSessionHas('error');
        $this->assertSame('diajukan', $this->p->fresh()->status);
        $this->putuskan($this->kurikulum, 'sahkan')->assertSessionHas('success');
        $this->actingAs($this->guru)->post(route('susun.tarik', $this->p))->assertSessionHas('error');
        $this->assertSame('disahkan', $this->p->fresh()->status);
    }

    public function test_perangkat_kurikulum_disahkan_kurikulum_lain_atau_kepala(): void
    {
        $lain = $this->orang('kurikulum', 'Kurikulum Dua');
        $p = $this->perangkat($this->kurikulum);
        $this->ajukan($p, $this->kurikulum);
        Notification::assertSentTo([$lain, $this->kepala], PerangkatAjarNotification::class);
        Notification::assertNotSentTo($this->kurikulum, PerangkatAjarNotification::class);
        $this->putuskan($this->kurikulum, 'sahkan', [], $p)->assertForbidden();
        $this->putuskan($this->kepala, 'sahkan', [], $p)->assertSessionHas('success');
        $this->assertSame('Kepala Lama', $p->fresh()->arsip['pengesah']);

        $this->putuskan($lain, 'kembalikan', ['catatan' => 'Ada yang kurang'], $p->fresh())->assertSessionHas('success');
        $p->refresh();
        $this->assertSame(['revisi', null, null, null], [$p->status, $p->arsip, $p->disahkan_oleh, $p->disahkan_pada]);
    }

    public function test_yang_disahkan_tidak_ikut_berubah(): void
    {
        $im = imagecreatetruecolor(60, 30);
        ob_start();
        imagepng($im);
        Storage::disk('public')->put('ttd/k.png', (string) ob_get_clean());
        Setting::set('ttd_kepala_sekolah', 'ttd/k.png');
        $this->ajukan();
        $kepala = fn () => collect((new PerangkatCetak($this->p->fresh()))->lembar(['tahunan'])[0]['blok'])->firstWhere('jenis', 'ttd')['kepala'];
        $this->assertNull($kepala()['gambar']);
        $this->putuskan($this->kurikulum, 'sahkan')->assertSessionHas('success');
        Notification::assertSentTo($this->guru, PerangkatAjarNotification::class, fn ($n) => $n->kabar === 'disahkan');
        $awal = (new PerangkatHitung($this->p->fresh()))->semester(1);
        $this->assertSame('Kepala Lama', $kepala()['nama']);
        $this->assertNotNull($kepala()['gambar']);

        // Kalender, KKTP, dan kepala sekolah berubah belakangan.
        KalenderPendidikan::create(['tahun' => self::TAHUN, 'nama' => 'Libur baru', 'jenis' => 'libur', 'mulai' => '2026-08-03', 'selesai' => '2026-08-28', 'efektif' => false]);
        $this->mapel->update(['kkm' => 60]);
        $this->kepala->guru->update(['nama' => 'Kepala Baru']);
        Setting::set('kepala_sekolah', 'Kepala Baru');
        Setting::set('ttd_kepala_sekolah', '');
        $this->assertEquals($awal, (new PerangkatHitung($this->p->fresh()))->semester(1));
        $this->assertSame(75, PerangkatHitung::kkm($this->p->fresh()));
        $this->assertSame('Kepala Lama', $kepala()['nama']);
        $this->assertNotNull($kepala()['gambar']);
        foreach (['pdf', 'docx', 'xlsx'] as $f) {
            $this->actingAs($this->guru)->get(route('susun.cetak', [$this->p, $f]))->assertOk();
        }
        $this->get(route('susun.edit', $this->p))->assertOk()->assertSee('Disahkan Kurikulum Satu');

        // Dibuka kembali: ikut kalender yang baru lagi.
        $this->putuskan($this->kurikulum, 'kembalikan', ['catatan' => 'Sesuaikan kalender'], $this->p->fresh())->assertSessionHas('success');
        $this->assertLessThan($awal['efektif'], (new PerangkatHitung($this->p->fresh()))->semester(1)['efektif']);
    }

    public function test_menu_pengesahan_hanya_untuk_pemeriksa(): void
    {
        foreach ([[$this->kurikulum, true], [$this->kepala, true], [$this->guru, false]] as [$u, $ada]) {
            $r = $this->actingAs($u)->get(route('kalpen.index'))->assertOk();
            $ada ? $r->assertSee('Pengesahan Perangkat') : $r->assertDontSee('Pengesahan Perangkat');
        }
    }
}
