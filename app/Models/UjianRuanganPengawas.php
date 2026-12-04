<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Penugasan pengawas OPSIONAL per ruangan (temuan uji 06). Bila sebuah ruangan punya minimal
 * satu baris di sini, HANYA guru yg ditugaskan (utk semua sesi = id_sesi null, atau sesi hari
 * ini) DAN sudah memindai QR ruangan yg boleh mengawasi — lihat UjianRuanganPolicy::awasi().
 * Ruangan tanpa penugasan tetap memakai perilaku lama (guru mana pun yg memindai QR).
 */
class UjianRuanganPengawas extends Model
{
    use HasUuids;

    protected $table = 'ujian_ruangan_pengawas';
    protected $primaryKey = 'uuid';

    protected $fillable = ['id_ruangan', 'id_sesi', 'id_guru', 'ditugaskan_oleh'];

    public function ruangan()
    {
        return $this->belongsTo(UjianRuangan::class, 'id_ruangan', 'uuid');
    }

    public function sesi()
    {
        return $this->belongsTo(UjianSesi::class, 'id_sesi', 'uuid');
    }

    public function guru()
    {
        return $this->belongsTo(Guru::class, 'id_guru', 'uuid');
    }
}
