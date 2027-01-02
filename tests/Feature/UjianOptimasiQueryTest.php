<?php

namespace Tests\Feature;

use App\Models\Guru;
use App\Models\Kelas;
use App\Models\Ngajar;
use App\Models\Pelajaran;
use App\Models\Siswa;
use App\Models\Ujian;
use App\Models\UjianAttempt;
use App\Models\UjianKelas;
use App\Models\UjianPelanggaran;
use App\Models\UjianSoal;
use App\Models\UjianSoalOpsi;
use App\Models\User;
use App\Services\UjianHeartbeat;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Optimasi query jalur ujian (investigasi 05-12-2026): query seminimal mungkin tanpa mengubah
 * perilaku — heartbeat satu kali baca cache & tulis "terlihat" dibatasi, baca ganda
 * attempt/ujian_kelas dihapus, query layout yg tak dipakai dilewati di halaman ujian siswa,
 * monitor pengawas hanya memuat kolom yg ditampilkan, dan indeks yg dipakai jalur ujian.
 */
class UjianOptimasiQueryTest extends TestCase
{
    use RefreshDatabase;

    private User $guruUser;
    private Kelas $kelas;
    private Ujian $ujian;
    private UjianSoal $soal;
    private string $opsiBenar;

    protected function setUp(): void
    {
        parent::setUp();
        $pelajaran = Pelajaran::create(['nama' => 'Matematika', 'kkm' => 75]);
        $this->kelas = Kelas::create(['tingkat' => 7, 'kelas' => 'A']);
        $this->guruUser = User::create(['username' => 'guru_optimasi', 'password' => Hash::make('rahasia123'), 'access' => 'guru']);
        $guru = Guru::create(['id_login' => $this->guruUser->uuid, 'nama' => 'Guru Optimasi', 'nik' => (string) random_int(1000000000, 9999999999), 'jk' => 'L', 'face_descriptor' => [0.1, 0.2]]);
        Ngajar::create(['id_guru' => $guru->uuid, 'id_pelajaran' => $pelajaran->uuid, 'id_kelas' => $this->kelas->uuid]);

        $this->ujian = Ujian::create([
            'id_pelajaran' => $pelajaran->uuid, 'created_by' => $this->guruUser->uuid,
            'judul' => 'PTS Optimasi', 'jenis' => 'pts', 'target_nilai' => 'pts',
            'durasi_menit' => 60, 'status' => 'published',
        ]);
        $this->soal = UjianSoal::create(['id_ujian' => $this->ujian->uuid, 'tipe' => 'mcq', 'teks_soal' => '2+2=?', 'poin' => 10, 'urutan' => 1]);
        $this->opsiBenar = UjianSoalOpsi::create(['id_soal' => $this->soal->uuid, 'teks_opsi' => '4', 'is_benar' => true, 'urutan' => 1])->uuid;
        UjianSoalOpsi::create(['id_soal' => $this->soal->uuid, 'teks_opsi' => '5', 'is_benar' => false, 'urutan' => 2]);
        UjianKelas::create(['id_ujian' => $this->ujian->uuid, 'id_kelas' => $this->kelas->uuid, 'token_masuk' => '1111']);
    }

    private function buatSiswa(string $username): User
    {
        $user = User::create(['username' => $username, 'password' => Hash::make('rahasia123'), 'access' => 'siswa']);
        Siswa::create(['id_login' => $user->uuid, 'id_kelas' => $this->kelas->uuid, 'nama' => ucfirst($username), 'nis' => (string) random_int(1000, 9999), 'jk' => 'L', 'face_descriptor' => [0.1, 0.2]]);

        return $user;
    }

    /** @return array{0: User, 1: UjianAttempt, 2: array<string, string>} siswa, attempt, header perangkat */
    private function mulai(string $username): array
    {
        $siswa = $this->buatSiswa($username);
        $this->actingAs($siswa)->post(route('ujian.siswa.start', $this->ujian), ['token' => '1111']);
        $attempt = UjianAttempt::where('id_siswa', $siswa->uuid)->firstOrFail();
        $token = UjianHeartbeat::daftarkanPerangkat($attempt, 'browser-uji')['token'];

        return [$siswa, $attempt, ['X-Perangkat-Token' => $token]];
    }

    /** @return list<array{sql: string, bindings: array}> query yg dijalankan $kirim */
    private function rekamQuery(callable $kirim): array
    {
        $daftar = [];
        DB::listen(function ($q) use (&$daftar) {
            $daftar[] = ['sql' => $q->sql, 'bindings' => $q->bindings];
        });
        $kirim();

        return $daftar;
    }

    private function hitung(array $daftar, string $pola): int
    {
        return count($this->cocok($daftar, $pola));
    }

    /** @return list<string> SQL yg cocok pola (utk pesan gagal yg jelas). */
    private function cocok(array $daftar, string $pola): array
    {
        return array_values(array_map(fn ($q) => $q['sql'], array_filter($daftar, fn ($q) => preg_match($pola, $q['sql']))));
    }

    public function test_heartbeat_membaca_cache_sekali_dan_tidak_menulis_ulang_terlihat_dalam_interval(): void
    {
        config(['cache.default' => 'database']);
        [$siswa, $attempt, $h] = $this->mulai('siswa_hb');
        $url = route('ujian.siswa.status', [$this->ujian, $attempt]);
        $kunciTerlihat = 'ujian_hb:' . $attempt->uuid . ':terlihat';

        $this->travel(UjianHeartbeat::INTERVAL_TERLIHAT_DETIK + 1)->seconds();
        $this->actingAs($siswa)->withHeaders($h)->getJson($url)->assertOk()->assertJson(['perangkat_aktif' => true]);
        $terlihatAwal = Cache::get($kunciTerlihat);
        $this->assertSame(now()->getTimestamp(), $terlihatAwal, 'Poll setelah interval wajib memperbarui "terlihat".');

        // Poll berikutnya dalam interval: satu baca cache heartbeat, TANPA tulis ulang "terlihat".
        $this->travel(UjianHeartbeat::INTERVAL_TERLIHAT_DETIK - 5)->seconds();
        $daftar = $this->rekamQuery(fn () => $this->actingAs($siswa)->withHeaders($h)->getJson($url)->assertOk());
        $hb = array_filter($daftar, fn ($q) => str_contains(json_encode($q['bindings']), 'ujian_hb:' . $attempt->uuid));
        $this->assertCount(1, $hb, 'Status, perangkat, versi & terlihat dibaca dlm SATU query cache.');
        $this->assertSame($terlihatAwal, Cache::get($kunciTerlihat), '"terlihat" tak boleh ditulis ulang dlm interval.');

        // Lewat interval lagi → ditulis.
        $this->travel(6)->seconds();
        $this->actingAs($siswa)->withHeaders($h)->getJson($url)->assertOk();
        $this->assertSame(now()->getTimestamp(), Cache::get($kunciTerlihat));
    }

    public function test_interval_terlihat_tetap_di_bawah_ambang_perangkat_hidup(): void
    {
        // Heartbeat klien tiap 8–11 dtk: umur "terlihat" maks = interval + 11 dtk harus < ambang
        // deteksi dua perangkat bersamaan (semantik perangkat_ganda/409 tidak berubah).
        $this->assertLessThan(UjianHeartbeat::AMBANG_HIDUP_DETIK, UjianHeartbeat::INTERVAL_TERLIHAT_DETIK + 11);
    }

    public function test_heartbeat_perangkat_lama_tetap_ditolak_dan_versi_ikut(): void
    {
        [$siswa, $attempt, $h] = $this->mulai('siswa_hb_lama');
        UjianHeartbeat::naikkanVersi($attempt->uuid);
        $url = route('ujian.siswa.status', [$this->ujian, $attempt]);

        $this->actingAs($siswa)->withHeaders($h)->getJson($url)->assertOk()->assertJson(['perangkat_aktif' => true, 'versi' => 1]);
        $this->actingAs($siswa)->withHeaders(['X-Perangkat-Token' => 'palsu.token'])->getJson($url)
            ->assertOk()->assertJson(['perangkat_aktif' => false, 'dikunci' => true]);
        $this->actingAs($this->buatSiswa('siswa_lain_hb'))->withHeaders($h)->getJson($url)->assertForbidden();
    }

    public function test_jawab_dan_sinkron_membaca_ujian_kelas_sekali(): void
    {
        [$siswa, $attempt, $h] = $this->mulai('siswa_jawab');

        $jawab = $this->rekamQuery(fn () => $this->actingAs($siswa)->withHeaders($h)
            ->postJson(route('ujian.siswa.jawab', [$this->ujian, $attempt]), ['id_soal' => $this->soal->uuid, 'id_opsi_dipilih' => $this->opsiBenar])
            ->assertOk());
        $this->assertSame(1, $this->hitung($jawab, '/from "ujian_kelas"/'));
        $this->assertSame(1, $this->hitung($jawab, '/from "ujian_attempts".*for update|from "ujian_attempts" where "ujian_attempts"."uuid"/'), 'Baca di bawah row lock tetap ada.');

        $sinkron = $this->rekamQuery(fn () => $this->actingAs($siswa)->withHeaders($h)
            ->postJson(route('ujian.siswa.sinkronBatch', [$this->ujian, $attempt]), ['jawaban' => [['id_soal' => $this->soal->uuid, 'id_opsi_dipilih' => $this->opsiBenar]]])
            ->assertOk()->assertJson(['ok' => true]));
        $this->assertSame(1, $this->hitung($sinkron, '/from "ujian_kelas"/'));
    }

    public function test_jawab_attempt_ujian_lain_tetap_404(): void
    {
        [$siswa, $attempt, $h] = $this->mulai('siswa_lintas');
        $ujianLain = Ujian::create([
            'id_pelajaran' => $this->ujian->id_pelajaran, 'created_by' => $this->guruUser->uuid,
            'judul' => 'Ujian Lain', 'jenis' => 'pts', 'target_nilai' => 'pts', 'durasi_menit' => 60, 'status' => 'published',
        ]);

        $this->actingAs($siswa)->withHeaders($h)
            ->postJson(route('ujian.siswa.jawab', [$ujianLain, $attempt]), ['id_soal' => $this->soal->uuid, 'id_opsi_dipilih' => $this->opsiBenar])
            ->assertNotFound();
    }

    public function test_submit_tidak_membaca_ulang_attempt_ujian_kelas_dan_ujian(): void
    {
        [$siswa, $attempt, $h] = $this->mulai('siswa_submit');
        $this->actingAs($siswa)->withHeaders($h)
            ->postJson(route('ujian.siswa.jawab', [$this->ujian, $attempt]), ['id_soal' => $this->soal->uuid, 'id_opsi_dipilih' => $this->opsiBenar]);

        $daftar = $this->rekamQuery(fn () => $this->actingAs($siswa)->withHeaders($h)
            ->postJson(route('ujian.siswa.submit', [$this->ujian, $attempt]))->assertOk());

        // Attempt dibaca 2x: route binding + row lock (wajib). Jawaban & ujian_kelas cukup sekali.
        $this->assertLessThanOrEqual(10, count($daftar));
        $this->assertSame(2, $this->hitung($daftar, '/from "ujian_attempts"/'));
        $this->assertSame(1, $this->hitung($daftar, '/from "ujian_jawaban"/'));
        $this->assertSame(1, $this->hitung($daftar, '/from "ujian_kelas"/'));
        $segar = $attempt->fresh();
        $this->assertSame(UjianAttempt::STATUS_DINILAI, $segar->status);
        $this->assertEquals(100, (float) $segar->total_skor);
    }

    /** Kumpul (data di memori) & nilai ulang (baca ulang DB) wajib memberi nilai yg sama, termasuk skor berdesimal. */
    public function test_nilai_kumpul_dan_kumpul_otomatis_sama_dengan_nilai_ulang(): void
    {
        $this->soal->update(['poin' => 3, 'meta' => ['poin_salah' => -0.335]]);
        $soal2 = UjianSoal::create(['id_ujian' => $this->ujian->uuid, 'tipe' => 'match', 'teks_soal' => 'pasangkan', 'poin' => 2, 'urutan' => 2, 'skor_mode' => 'proporsional',
            'meta' => ['pairs' => [['left' => 'a', 'right' => '1'], ['left' => 'b', 'right' => '2']], 'poin_salah' => -0.125]]);
        $salah = UjianSoalOpsi::where('id_soal', $this->soal->uuid)->where('is_benar', false)->value('uuid');

        foreach (['manual', 'otomatis'] as $cara) {
            [$siswa, $attempt, $h] = $this->mulai('siswa_' . $cara);
            \App\Models\UjianJawaban::create(['id_attempt' => $attempt->uuid, 'id_soal' => $this->soal->uuid, 'id_opsi_dipilih' => $salah]);
            \App\Models\UjianJawaban::create(['id_attempt' => $attempt->uuid, 'id_soal' => $soal2->uuid, 'jawaban_pasangan' => ['a' => '1', 'b' => 'x']]);

            if ($cara === 'manual') {
                $this->actingAs($siswa)->withHeaders($h)->postJson(route('ujian.siswa.submit', [$this->ujian, $attempt]))->assertOk();
            } else {
                $daftar = $this->rekamQuery(fn () => app(\App\Services\UjianGrader::class)->autoSubmitKarenaWaktuHabis($attempt));
                $this->assertSame(1, $this->hitung($daftar, '/from "ujian_attempts"/'));
                $this->assertSame(1, $this->hitung($daftar, '/from "ujian_jawaban"/'));
            }

            $kumpul = $attempt->fresh();
            $this->assertSame(UjianAttempt::STATUS_DINILAI, $kumpul->status);
            $this->assertSame($cara === 'otomatis', $kumpul->auto_submit);
            // (-0,34 + 1,88) dari 7 poin.
            $this->assertSame('22.00', $kumpul->total_skor);

            app(\App\Services\UjianGrader::class)->finalisasiObjektif($attempt->fresh());
            $ulang = $attempt->fresh();
            $this->assertSame([$kumpul->skor_objektif, $kumpul->total_skor, $kumpul->status], [$ulang->skor_objektif, $ulang->total_skor, $ulang->status]);
        }
    }

    public function test_halaman_ujian_siswa_melewati_query_layout_yang_tak_dipakai(): void
    {
        [$siswa, $attempt, $h] = $this->mulai('siswa_layout');
        // role_permissions TIDAK termasuk: dipakai menu sidebar (canAccess, 1 query ter-memo per
        // request) — menghapusnya berarti menyembunyikan sidebar atau meng-cache izin (area hak akses).
        $polaLayout = '/from "(app_updates|grup_chat_members)"/';

        $belumMulai = $this->buatSiswa('siswa_gate');
        $gate = $this->rekamQuery(fn () => $this->actingAs($belumMulai)->get(route('ujian.siswa.gate', $this->ujian))->assertOk());
        $this->assertSame([], $this->cocok($gate, $polaLayout));

        $kerjakan = $this->rekamQuery(fn () => $this->actingAs($siswa)->withHeaders($h)->get(route('ujian.siswa.kerjakan', [$this->ujian, $attempt]))->assertOk());
        $this->assertSame([], $this->cocok($kerjakan, $polaLayout));

        // Kontrol: halaman siswa lain tetap memuat popup "Apa yang Baru" seperti biasa.
        $index = $this->rekamQuery(fn () => $this->actingAs($siswa)->get(route('ujian.siswa.index'))->assertOk());
        $this->assertGreaterThan(0, $this->hitung($index, '/from "app_updates"/'));
    }

    public function test_monitor_poll_hanya_memuat_kolom_yang_ditampilkan(): void
    {
        [, $attempt] = $this->mulai('siswa_monitor');
        UjianPelanggaran::create(['id_attempt' => $attempt->uuid, 'id_siswa' => $attempt->id_siswa, 'tipe' => 'ganti_tab', 'detail' => 'event:x']);

        $res = null;
        $daftar = $this->rekamQuery(function () use (&$res) {
            $res = $this->actingAs($this->guruUser)->getJson(route('ujian.monitor.poll', $this->ujian))->assertOk();
        });
        $res->assertJsonPath('attempts.0.nama', 'Siswa_monitor')
            ->assertJsonPath('attempts.0.attempt_uuid', $attempt->uuid)
            ->assertJsonPath('attempts.0.status', UjianAttempt::STATUS_IN_PROGRESS)
            ->assertJsonPath('attempts.0.pelanggaran', 1);

        $this->assertSame([], $this->cocok($daftar, '/select \* from "siswa" where "id_kelas"/'), 'Data wajah/kontak orang tua tak ikut dimuat.');
        $this->assertSame([], $this->cocok($daftar, '/select \* from "ujian_attempts"/'), 'urutan soal/opsi (JSON besar) tak ikut dimuat.');
        $this->assertSame([], $this->cocok($daftar, '/select \* from "ujian_pelanggaran"/'));
    }

    public function test_indeks_jalur_ujian_tersedia(): void
    {
        $diawali = fn (string $tabel, string $kolom) => collect(Schema::getIndexes($tabel))
            ->contains(fn ($i) => ($i['columns'][0] ?? null) === $kolom);

        $this->assertTrue($diawali('ujian_attempts', 'id_siswa'), 'FcmTertahan::sedangUjian & poll ruangan memfilter id_siswa.');
        $this->assertTrue($diawali('siswa', 'id_kelas'), 'Roster monitor memfilter siswa per id_kelas.');
    }
}
