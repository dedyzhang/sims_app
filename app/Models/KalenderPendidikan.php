<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Kegiatan/libur sekolah dalam satu tahun pelajaran. */
class KalenderPendidikan extends Model
{
    use HasUuids;

    public const JENIS = ['libur' => 'Libur', 'ujian' => 'Ujian', 'kegiatan' => 'Kegiatan'];

    protected $table = 'kalender_pendidikan';
    protected $primaryKey = 'uuid';
    protected $fillable = ['tahun', 'mulai', 'selesai', 'nama', 'jenis', 'efektif', 'tingkat'];

    protected function casts(): array
    {
        return [
            'mulai' => 'date:Y-m-d',
            'selesai' => 'date:Y-m-d',
            'efektif' => 'boolean',
            'tingkat' => 'array',
        ];
    }

    public function berlakuUntuk(int $tingkat): bool
    {
        return empty($this->tingkat) || in_array($tingkat, array_map('intval', $this->tingkat), true);
    }
}
