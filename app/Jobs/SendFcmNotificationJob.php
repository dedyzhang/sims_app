<?php

namespace App\Jobs;

use App\Models\UserFcmToken;
use App\Services\FcmService;
use App\Support\FcmTertahan;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Kreait\Firebase\Exception\Messaging\InvalidArgument;
use Kreait\Firebase\Exception\Messaging\NotFound;

/*
| Kirim push FCM ke semua token milik satu user via queue, supaya request user
| tidak menunggu HTTP call ke Firebase. Loop token satu-satu; token invalid /
| expired otomatis dihapus dan TIDAK menghentikan pengiriman ke token lain.
*/
class SendFcmNotificationJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    // Detail tersedia setelah pengguna membuka SIMS dan masuk dengan akun mereka.
    private const ANDROID_PAYLOAD = [
        'title' => 'Notifikasi SIMS',
        'message' => 'Buka SIMS untuk melihat notifikasi baru.',
        'url' => '/dashboard',
    ];

    /** @param bool $pelepasan true = pelepasan notifikasi yg ditahan selama ujian (tidak ditahan lagi). */
    public function __construct(public string $userUuid, public array $payload, public bool $pelepasan = false)
    {
    }

    public function handle(FcmService $fcm): void
    {
        if (! $fcm->enabled()) {
            return; // kredensial Firebase belum dipasang — lewati diam-diam
        }

        if (! $this->pelepasan) {
            // Nol notifikasi selama ujian: siswa yg sedang mengerjakan → tahan, dilepas setelah selesai.
            if (FcmTertahan::tahanBilaUjian($this->userUuid, $this->payload)) {
                return;
            }
            // Sudah tidak ujian tapi masih ada yg tertahan → lepas dulu (tepat sekali).
            FcmTertahan::lepas($this->userUuid);
        }

        $tokens = UserFcmToken::where('user_uuid', $this->userUuid)->get();
        $androidDataOnly = (bool) config('services.firebase.android_data_only', false);

        foreach ($tokens as $row) {
            try {
                $deviceType = strtolower(trim($row->device_type ?? ''));
                // Token lama dapat tersimpan tanpa jenis perangkat.
                $payload = in_array($deviceType, ['android', ''], true) ? self::ANDROID_PAYLOAD : $this->payload;
                $isAndroid = in_array($deviceType, ['android', ''], true);
                $fcm->send($row->token, $payload, $isAndroid && $androidDataOnly);
            } catch (NotFound|InvalidArgument $e) {
                // Token tidak terdaftar / kadaluarsa / format salah → hapus baris ini.
                $row->delete();
                Log::info('FCM token invalid dihapus', [
                    'user'  => $this->userUuid,
                    'token' => substr($row->token, 0, 12).'…',
                ]);
            } catch (\Throwable $e) {
                // Kegagalan lain (jaringan/kuota) → catat saja, jangan lempar.
                Log::warning('FCM gagal kirim: '.$e->getMessage(), ['user' => $this->userUuid]);
            }
        }
    }
}
