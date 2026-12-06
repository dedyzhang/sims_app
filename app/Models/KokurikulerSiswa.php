<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Deskripsi kokurikuler satu siswa pada satu semester (FL 04-12-2026) — diisi wali kelas lewat
 * menu Wali Kelas → Kokurikuler, tercetak di rapor sebelum tanda tangan bila modul
 * 'kokurikuler' ON (lihat App\Support\ModulAktif).
 */
class KokurikulerSiswa extends Model
{
    use HasUuids;

    protected $table = 'kokurikuler_siswa';
    protected $primaryKey = 'uuid';
    protected $fillable = ['id_siswa', 'id_semester', 'deskripsi', 'diisi_oleh'];

    public function siswa()
    {
        return $this->belongsTo(Siswa::class, 'id_siswa', 'uuid');
    }
}
