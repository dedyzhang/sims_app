<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Lingkup materi dalam perangkat ajar online. */
class PerangkatMateri extends Model
{
    use HasUuids;

    protected $table = 'perangkat_materi';
    protected $primaryKey = 'uuid';
    protected $fillable = ['uuid', 'id_perangkat', 'semester', 'nama', 'urutan'];
    protected $casts = ['semester' => 'integer', 'urutan' => 'integer'];

    public function tp(): HasMany
    {
        return $this->hasMany(PerangkatTp::class, 'id_materi', 'uuid')->orderBy('urutan');
    }
}
