<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Pelajaran extends Model
{
    use HasFactory, HasUuids;

    protected $primaryKey = 'uuid';
    protected $fillable = ['nama', 'kode', 'urutan', 'jp', 'kkm', 'mode_skor_ujian', 'tampil_rapor'];

    /** Sama dgn default kolom DB — pelajaran baru langsung tampil di rapor tanpa refresh. */
    protected $attributes = ['tampil_rapor' => true];

    protected function casts(): array
    {
        // tampil_rapor: false = pelajaran dilewati di Cetak Rapor (tabel nilai & penjabaran).
        return ['tampil_rapor' => 'boolean'];
    }

    public function ngajars()
    {
        return $this->hasMany(Ngajar::class, 'id_pelajaran', 'uuid');
    }

    public function penjabaranKomponen()
    {
        return $this->hasMany(PenjabaranKomponen::class, 'id_pelajaran', 'uuid')->orderBy('urutan');
    }
}
