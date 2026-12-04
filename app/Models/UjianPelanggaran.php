<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class UjianPelanggaran extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'ujian_pelanggaran';
    protected $primaryKey = 'uuid';

    protected $fillable = ['id_attempt', 'id_siswa', 'tipe', 'detail'];

    public function attempt()
    {
        return $this->belongsTo(UjianAttempt::class, 'id_attempt', 'uuid');
    }

    public function siswa()
    {
        return $this->belongsTo(User::class, 'id_siswa', 'uuid');
    }

    public function tipeLabel(): string
    {
        return match ($this->tipe) {
            'keluar_fullscreen' => 'Keluar Fullscreen',
            'ganti_tab'         => 'Berpindah Tab',
            'reset_oleh_guru'   => 'Dibuka Kunci Guru',
            'direset_admin'     => 'Direset Ulang Admin',
            'dibuka_kembali_admin' => 'Dibuka Kembali Admin',
            'reset_oleh_pengawas' => 'Dibuka Kunci Pengawas Ruangan',
            'perangkat_ganda'   => 'Dibuka di Perangkat Lain',
            'layar_berubah'     => 'Layar Berubah Ukuran',
            'blur_jendela'      => 'Berpindah Jendela',
            'tanpa_layar_penuh' => 'Perangkat Tanpa Layar Penuh',
            'keluar_aplikasi'   => 'Keluar dari Aplikasi Ujian',
            'layar_terbagi'     => 'Layar Terbagi / Jendela Mengambang',
            'aplikasi_melayang' => 'Aplikasi/Notifikasi Melayang di Atas Ujian',
            'pin_dilepas'       => 'Penyematan Layar Dilepas',
            'bukti_shell_hilang' => 'Bukti Aplikasi Ujian Tidak Sah',
            default             => $this->tipe,
        };
    }
}
