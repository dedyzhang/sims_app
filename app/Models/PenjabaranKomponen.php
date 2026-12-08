<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PenjabaranKomponen extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'penjabaran_komponen';
    protected $primaryKey = 'uuid';
    protected $fillable = ['id_pelajaran', 'nama', 'urutan', 'dihitung'];

    /** Sama dgn default kolom DB — model yg baru dibuat langsung bernilai true tanpa refresh. */
    protected $attributes = ['dihitung' => true];

    protected function casts(): array
    {
        // dihitung: ikut Jumlah & Rata-rata di halaman input nilai guru (BUKAN di rapor —
        // rapor selalu menjumlah & merata-rata semua komponen).
        return ['dihitung' => 'boolean'];
    }
}
