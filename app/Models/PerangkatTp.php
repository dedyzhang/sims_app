<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Tujuan pembelajaran + kriteria ketercapaiannya (KKTP). */
class PerangkatTp extends Model
{
    use HasUuids;

    protected $table = 'perangkat_tp';
    protected $primaryKey = 'uuid';
    protected $fillable = ['uuid', 'id_materi', 'elemen', 'tujuan', 'jp', 'kktp', 'urutan'];
    protected $casts = ['jp' => 'integer', 'urutan' => 'integer', 'kktp' => 'array'];

    public function materi(): BelongsTo
    {
        return $this->belongsTo(PerangkatMateri::class, 'id_materi', 'uuid');
    }

    /** Selalu 4 teks: perlu bimbingan, cukup, baik, sangat baik. @return list<string> */
    public function kriteria(): array
    {
        return array_map(fn ($i) => trim((string) ($this->kktp[$i] ?? '')), [0, 1, 2, 3]);
    }

    public function kriteriaLengkap(): bool
    {
        return ! in_array('', $this->kriteria(), true);
    }
}
