<?php

namespace App\Services;

use Kreait\Firebase\Factory;
use Kreait\Firebase\Messaging;
use Kreait\Firebase\Messaging\AndroidConfig;
use Kreait\Firebase\Messaging\CloudMessage;
use Kreait\Firebase\Messaging\Notification;

/*
| Pengirim push Firebase Cloud Messaging.
|
| Dua bentuk pesan:
| - Notification + data (web/iOS, dan Android bila data-only dimatikan): saat app Android di
|   background, sistem/SDK yg menampilkan — app tidak bisa menahannya.
| - DATA-ONLY ($dataOnly, default utk token Android): selalu lewat
|   SimsMessagingService.onMessageReceived, sehingga gerbang "nol notifikasi selama ujian" di
|   aplikasi berlaku. Batas Android: pesan data tidak dikirim ke app yang DIHENTIKAN PAKSA
|   (force stop) sampai app dibuka lagi; priority high + TTL agar tetap terkirim saat Doze.
*/
class FcmService
{
    private ?Messaging $messaging = null;

    private ?string $credentialsPath;

    /** Channel ID harus sama dengan strings.xml fcm_channel_id di semua APK sekolah. */
    private const ANDROID_CHANNEL_ID = 'maitreyawira_default';

    /** Masa simpan pesan data-only di server FCM bila perangkat offline. */
    private const ANDROID_DATA_TTL = '3600s';

    public function __construct()
    {
        $this->credentialsPath = $this->resolvePath(config('services.firebase.credentials'));
    }

    /** FCM aktif hanya bila file service account tersedia. */
    public function enabled(): bool
    {
        return $this->credentialsPath !== null && is_file($this->credentialsPath);
    }

    /**
     * Kirim satu pesan ke satu token. Melempar exception Kreait bila
     * token invalid/expired — biarkan pemanggil (job) yang menangani penghapusan.
     */
    public function send(string $token, array $payload, bool $dataOnly = false): void
    {
        $this->messaging()->send($this->message($token, $payload, $dataOnly));
    }

    /** Pesan FCM yang akan dikirim (dipisah agar bentuk payload bisa diuji tanpa Firebase). */
    public function message(string $token, array $payload, bool $dataOnly = false): CloudMessage
    {
        // FCM data map wajib string => string.
        $data = [];
        foreach ($payload as $key => $value) {
            if ($value !== null) {
                $data[$key] = (string) $value;
            }
        }

        $title = $data['title'] ?? 'Notifikasi';
        $body = $data['message'] ?? $data['body'] ?? '';
        // Alias agar klien Android yang baca "body" tetap dapat isi.
        if ($body !== '' && ! isset($data['body'])) {
            $data['body'] = $body;
        }
        if (! isset($data['message']) && $body !== '') {
            $data['message'] = $body;
        }

        if ($dataOnly) {
            $data['channel_id'] = self::ANDROID_CHANNEL_ID;
            $data['title'] = $title;
            return CloudMessage::withTarget('token', $token)
                ->withData($data)
                ->withAndroidConfig(AndroidConfig::fromArray([
                    'priority' => 'high',
                    'ttl' => self::ANDROID_DATA_TTL,
                ]));
        }

        return CloudMessage::withTarget('token', $token)
            ->withNotification(Notification::create($title, $body !== '' ? $body : ' '))
            ->withData($data)
            ->withAndroidConfig(AndroidConfig::fromArray([
                'priority' => 'high',
                'notification' => [
                    'channel_id' => self::ANDROID_CHANNEL_ID,
                    'sound' => 'default',
                    'default_vibrate_timings' => true,
                ],
            ]));
    }

    private function messaging(): Messaging
    {
        if ($this->messaging === null) {
            $this->messaging = (new Factory)
                ->withServiceAccount($this->credentialsPath)
                ->createMessaging();
        }

        return $this->messaging;
    }

    /** Path relatif (dari .env) diselesaikan terhadap root project. */
    private function resolvePath(?string $path): ?string
    {
        if (empty($path)) {
            return null;
        }

        $isAbsolute = preg_match('/^([A-Za-z]:[\\\\\/]|\/)/', $path) === 1;

        return $isAbsolute ? $path : base_path($path);
    }
}
