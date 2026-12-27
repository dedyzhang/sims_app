<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Salinan satu soal di dalam kisi-kisi. Disalin, bukan ditautkan, supaya dokumen tidak berubah
 * diam-diam saat ujian atau bank soalnya disunting.
 */
class PerangkatKisiSoal extends Model
{
    use HasUuids;

    /** tipe soal => sebutan di kisi-kisi sekolah */
    public const BENTUK = ['mcq' => 'Pilihan Ganda', 'mcq_complex' => 'Pilihan Ganda Kompleks', 'true_false' => 'Benar / Salah', 'match' => 'Menjodohkan', 'essay' => 'Essay'];

    public const LEVEL = [1 => 'Mengingat dan memahami', 2 => 'Menerapkan', 3 => 'Menalar'];

    protected $table = 'perangkat_kisi_soal';
    protected $primaryKey = 'uuid';
    protected $fillable = ['id_kisi', 'id_tp', 'sumber', 'id_sumber', 'tipe', 'soal', 'kunci', 'indikator', 'level', 'saran_ai', 'urutan'];
    // soal: {teks, opsi?: [html], kiri?: [html], kanan?: [html], asli?: teks polos tulisan guru}
    protected $casts = ['soal' => 'array', 'level' => 'integer', 'saran_ai' => 'boolean', 'urutan' => 'integer'];

    public function tp(): BelongsTo
    {
        return $this->belongsTo(PerangkatTp::class, 'id_tp', 'uuid');
    }

    public function scopeBelumLengkap(Builder $q): void
    {
        $q->where(fn ($w) => $w->whereNull('id_tp')->orWhereNull('level')->orWhereNull('indikator')->orWhere('indikator', ''));
    }

    public function lengkap(): bool
    {
        return $this->id_tp && $this->level && trim((string) $this->indikator) !== '';
    }

    public function bentuk(): string
    {
        return self::BENTUK[$this->tipe] ?? $this->tipe;
    }
}
