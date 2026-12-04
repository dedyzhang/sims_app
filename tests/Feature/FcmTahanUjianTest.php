<?php

namespace Tests\Feature;

use App\Jobs\SendFcmNotificationJob;
use App\Models\Kelas;
use App\Models\Pelajaran;
use App\Models\Ujian;
use App\Models\UjianAttempt;
use App\Models\UjianKelas;
use App\Models\UjianPaket;
use App\Models\User;
use App\Models\UserFcmToken;
use App\Services\FcmService;
use App\Support\FcmTertahan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Nol notifikasi selama ujian (sisi server): push FCM ke siswa yang sedang mengerjakan ujian
 * ditahan dan dilepas tepat sekali setelah selesai; token Android dikirim data-only. Data dummy.
 */
class FcmTahanUjianTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $siswa;
    private string $ujianKelas;
    /** @var list<array{token:string,payload:array,dataOnly:bool}> */
    private array $terkirim = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::create(['username' => 'admin_fcm_ujian', 'password' => Hash::make('rahasia123'), 'access' => 'admin']);
        $this->siswa = User::create(['username' => 'siswa_fcm_ujian', 'password' => Hash::make('rahasia123'), 'access' => 'siswa']);
        UserFcmToken::create(['user_uuid' => $this->siswa->uuid, 'token' => 'dummy-android-siswa', 'device_type' => 'android']);

        $paket = UjianPaket::create(['nama' => 'PAS FCM', 'jenis' => 'pas', 'created_by' => $this->admin->uuid]);
        $ujian = Ujian::create([
            'id_pelajaran' => Pelajaran::create(['nama' => 'IPA FCM', 'kkm' => 75])->uuid,
            'created_by' => $this->admin->uuid, 'id_ujian_paket' => $paket->uuid,
            'judul' => 'PAS IPA', 'jenis' => 'pas', 'target_nilai' => 'pas', 'durasi_menit' => 60, 'status' => 'published',
        ]);
        $this->ujianKelas = UjianKelas::create([
            'id_ujian' => $ujian->uuid, 'id_kelas' => Kelas::create(['tingkat' => 8, 'kelas' => 'F'])->uuid,
            'token_masuk' => 'TKFCM', 'dibuka_mulai' => now()->subHour(), 'dibuka_sampai' => now()->addHours(6),
        ])->uuid;

        $this->mock(FcmService::class, function ($mock) {
            $mock->shouldReceive('enabled')->andReturn(true);
            $mock->shouldReceive('send')->andReturnUsing(function (string $token, array $payload, bool $dataOnly = false) {
                $this->terkirim[] = compact('token', 'payload', 'dataOnly');
            });
        });
    }

    private function attempt(array $extra = []): UjianAttempt
    {
        return UjianAttempt::create(array_merge([
            'id_ujian_kelas' => $this->ujianKelas, 'id_siswa' => $this->siswa->uuid, 'urutan_soal' => [],
            'status' => UjianAttempt::STATUS_IN_PROGRESS, 'mulai_pada' => now(), 'batas_waktu_pada' => now()->addMinutes(60),
        ], $extra));
    }

    private function kirim(User $user, string $judul = 'Pengumuman uji'): void
    {
        (new SendFcmNotificationJob($user->uuid, ['title' => $judul, 'message' => 'Isi fiktif', 'url' => '/x']))
            ->handle(app(FcmService::class));
    }

    public function test_siswa_sedang_ujian_tidak_dikirim_dan_tertahan(): void
    {
        $this->attempt();
        $this->kirim($this->siswa);
        $this->kirim($this->siswa, 'Kedua');

        $this->assertSame([], $this->terkirim);
        $this->assertSame(2, FcmTertahan::tertahan($this->siswa->uuid)['jumlah']);
    }

    public function test_attempt_selesai_melepas_ringkasan_tepat_sekali(): void
    {
        $att = $this->attempt();
        $this->kirim($this->siswa);
        $this->kirim($this->siswa, 'Kedua');

        $att->update(['status' => UjianAttempt::STATUS_SUBMITTED, 'selesai_pada' => now()]);
        FcmTertahan::sapu();          // sweep berikutnya tidak melepas ulang
        FcmTertahan::lepas($this->siswa->uuid);

        $this->assertCount(1, $this->terkirim);
        $this->assertNull(FcmTertahan::tertahan($this->siswa->uuid));
        // Android selalu payload generik (tanpa isi notifikasi apa pun); default bukan data-only.
        $this->assertSame('Notifikasi SIMS', $this->terkirim[0]['payload']['title']);
        $this->assertFalse($this->terkirim[0]['dataOnly']);
    }

    public function test_ringkasan_web_tidak_membocorkan_isi_dan_satu_tertahan_dikirim_apa_adanya(): void
    {
        UserFcmToken::where('user_uuid', $this->siswa->uuid)->update(['device_type' => 'web']);
        $att = $this->attempt();
        $this->kirim($this->siswa, 'Chat rahasia');
        $this->kirim($this->siswa, 'Chat rahasia 2');
        $att->update(['status' => UjianAttempt::STATUS_SUBMITTED]);

        $this->assertCount(1, $this->terkirim);
        $this->assertSame('Ada 2 notifikasi baru selama ujian. Buka SIMS untuk melihatnya.', $this->terkirim[0]['payload']['message']);
        $this->assertStringNotContainsString('rahasia', json_encode($this->terkirim[0]['payload']));
        $this->assertFalse($this->terkirim[0]['dataOnly']);

        $this->terkirim = [];
        $att2 = $this->attempt();
        $this->kirim($this->siswa, 'Satu saja');
        $att2->update(['status' => UjianAttempt::STATUS_SUBMITTED]);
        $this->assertSame('Satu saja', $this->terkirim[0]['payload']['title']);
    }

    public function test_waktu_habis_tanpa_ubah_status_dilepas_oleh_sapu(): void
    {
        $att = $this->attempt();
        $this->kirim($this->siswa);
        // Waktu habis lewat query builder (tanpa event model) → hanya sweep yang melepas.
        UjianAttempt::whereKey($att->uuid)->update(['batas_waktu_pada' => now()->subMinute()]);

        $this->assertSame(1, FcmTertahan::sapu());
        $this->assertCount(1, $this->terkirim);
        $this->assertSame(0, FcmTertahan::sapu());
    }

    public function test_non_siswa_tidak_pernah_ditahan(): void
    {
        $guru = User::create(['username' => 'guru_fcm_ujian', 'password' => Hash::make('rahasia123'), 'access' => 'guru']);
        UserFcmToken::create(['user_uuid' => $guru->uuid, 'token' => 'dummy-guru', 'device_type' => 'android']);
        // Data rusak: attempt atas nama guru tetap tidak menahan.
        $this->attempt(['id_siswa' => $guru->uuid]);

        $this->kirim($guru);

        $this->assertCount(1, $this->terkirim);
        $this->assertSame('dummy-guru', $this->terkirim[0]['token']);
    }

    public function test_batas_umur_penahanan(): void
    {
        config(['services.firebase.tahan_ujian_maks_menit' => 30]);
        $this->attempt(['batas_waktu_pada' => now()->addHours(5)]);
        $this->kirim($this->siswa);
        $this->assertSame([], $this->terkirim);

        $this->travel(31)->minutes();
        $this->assertSame(1, FcmTertahan::sapu());      // dilepas walau attempt masih in_progress
        $this->kirim($this->siswa, 'Baru');             // masih ujian → penahanan baru dimulai, tidak terkirim
        $this->assertCount(1, $this->terkirim);
    }

    public function test_dua_attempt_aktif_dilepas_setelah_keduanya_selesai(): void
    {
        $a = $this->attempt();
        $b = $this->attempt();
        $this->kirim($this->siswa);

        $a->update(['status' => UjianAttempt::STATUS_SUBMITTED]);
        $this->assertSame([], $this->terkirim);
        $b->update(['status' => UjianAttempt::STATUS_SUBMITTED]);
        $this->assertCount(1, $this->terkirim);
    }

    public function test_siswa_tidak_ujian_terkirim_normal_dan_android_data_only(): void
    {
        UserFcmToken::create(['user_uuid' => $this->siswa->uuid, 'token' => 'dummy-web-siswa', 'device_type' => 'web']);
        $this->kirim($this->siswa);

        // Default (flag tidak diisi) = false: APK lama tetap menerima notification-message.
        $byToken = collect($this->terkirim)->keyBy('token');
        $this->assertFalse($byToken['dummy-android-siswa']['dataOnly']);
        $this->assertFalse($byToken['dummy-web-siswa']['dataOnly']);

        config(['services.firebase.android_data_only' => true]);
        $this->terkirim = [];
        $this->kirim($this->siswa);
        $byToken = collect($this->terkirim)->keyBy('token');
        $this->assertTrue($byToken['dummy-android-siswa']['dataOnly']);
        $this->assertFalse($byToken['dummy-web-siswa']['dataOnly']);
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('modeDataOnly')]
    public function test_penahanan_siswa_ujian_berlaku_di_kedua_mode(bool $dataOnly): void
    {
        config(['services.firebase.android_data_only' => $dataOnly]);
        $att = $this->attempt();
        $this->kirim($this->siswa);
        $this->assertSame([], $this->terkirim);

        $att->update(['status' => UjianAttempt::STATUS_SUBMITTED]);
        $this->assertCount(1, $this->terkirim);
        $this->assertSame($dataOnly, $this->terkirim[0]['dataOnly']);
    }

    public static function modeDataOnly(): array
    {
        return ['flag false (default)' => [false], 'flag true' => [true]];
    }

    public function test_pesan_android_data_only_tanpa_blok_notification(): void
    {
        $fcm = new FcmService();
        $dataOnly = $fcm->message('dummy', ['title' => 'Notifikasi SIMS', 'message' => 'Buka SIMS', 'url' => '/dashboard'], true)->jsonSerialize();
        $biasa = $fcm->message('dummy', ['title' => 'Notifikasi SIMS', 'message' => 'Buka SIMS'])->jsonSerialize();

        $this->assertArrayNotHasKey('notification', $dataOnly);
        $this->assertArrayNotHasKey('notification', $dataOnly['android'] ?? []);
        $this->assertSame('Notifikasi SIMS', $dataOnly['data']['title']);
        $this->assertSame('Buka SIMS', $dataOnly['data']['body']);
        $this->assertSame('high', $dataOnly['android']['priority']);
        $this->assertArrayHasKey('notification', $biasa);
    }
}
