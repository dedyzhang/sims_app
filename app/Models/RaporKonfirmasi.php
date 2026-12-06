<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class RaporKonfirmasi extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'rapor_konfirmasi';
    protected $primaryKey = 'uuid';
    protected $fillable = ['id_ngajar', 'id_semester', 'dikonfirmasi_oleh'];

    /**
     * Penugasan (ngajar) yg nilai rapornya SUDAH dikonfirmasi guru mapel pada semester ini.
     * Dipakai Rekap Nilai & Cetak Rapor: nilai yg belum dikonfirmasi tampil "-" (FL 06-12-2026).
     *
     * @param  iterable<string>  $idNgajar
     * @return array<string, true> [uuid ngajar => true]
     */
    public static function terkonfirmasi(iterable $idNgajar, ?int $idSemester): array
    {
        $ids = collect($idNgajar)->filter()->unique()->values()->all();
        if ($ids === []) {
            return [];
        }

        return self::whereIn('id_ngajar', $ids)
            ->where('id_semester', $idSemester)
            ->pluck('id_ngajar')
            ->mapWithKeys(fn ($id) => [$id => true])
            ->all();
    }
}
