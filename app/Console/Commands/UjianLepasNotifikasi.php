<?php

namespace App\Console\Commands;

use App\Support\FcmTertahan;
use Illuminate\Console\Command;

/** Lepas push FCM yg ditahan selama ujian (siswa sudah selesai / penahanan melewati batas umur). */
class UjianLepasNotifikasi extends Command
{
    protected $signature = 'ujian:lepas-notifikasi';

    protected $description = 'Lepas notifikasi FCM siswa yang ditahan selama ujian';

    public function handle(): int
    {
        $this->info('Dilepas: '.FcmTertahan::sapu());

        return self::SUCCESS;
    }
}
