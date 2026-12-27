<?php

namespace App\Notifications;

use App\Models\PerangkatKisi;
use App\Models\PerangkatOnline;
use App\Notifications\Channels\FcmChannel;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

/** Kabar pengajuan perangkat ajar: ke pemeriksa saat diajukan, ke gurunya saat disahkan atau dikembalikan. */
class PerangkatAjarNotification extends Notification
{
    use Queueable;

    /** @param 'diajukan'|'disahkan'|'dikembalikan' $kabar */
    public function __construct(public PerangkatOnline $perangkat, public string $kabar, public ?PerangkatKisi $kisi = null) {}

    public function via(object $notifiable): array
    {
        return ['database', FcmChannel::class];
    }

    public function toFcm(object $notifiable): array
    {
        $d = $this->toArray($notifiable);

        return ['title' => $d['judul'], 'message' => $d['message'], 'url' => $d['url'], 'type' => $d['type'], 'sound' => 'notif_sims'];
    }

    public function toArray(object $notifiable): array
    {
        $p = $this->perangkat;
        $nama = ($p->pelajaran?->nama ?? 'Mapel terhapus').' kelas '.$p->romawi();
        $apa = $this->kisi ? "Kisi-kisi {$this->kisi->jenis_penilaian}" : 'Perangkat ajar';
        $jenis = $this->kisi ? 'Kisi-kisi' : 'Perangkat Ajar';
        [$judul, $pesan] = match ($this->kabar) {
            'diajukan' => ["$jenis Diajukan", ($p->guru?->nama ?? 'Seorang guru')." mengajukan ".lcfirst($apa)." $nama. Silakan diperiksa."],
            'disahkan' => ["$jenis Disahkan", "$apa $nama sudah disahkan."],
            default => ["$jenis Perlu Diperbaiki", "$apa $nama dikembalikan. Catatan: ".Str::limit((string) ($this->kisi ?? $p)->catatan, 100)],
        };

        return ['type' => 'perangkat_ajar', 'judul' => $judul, 'message' => $pesan, 'url' => '/susun-perangkat/'.$p->uuid.($this->kisi ? '/kisi?k='.$this->kisi->uuid : '')];
    }
}
