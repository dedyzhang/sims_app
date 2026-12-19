<?php

namespace App\Sarpras\Exports;

use App\Sarpras\Models\Aset;
use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;

class AsetExport implements FromCollection, WithHeadings, WithMapping
{
    public static function filters(array $query): array
    {
        return array_filter(
            array_intersect_key($query, array_flip(['q', 'kategori_id', 'kondisi'])),
            fn ($value) => is_string($value) && $value !== '',
        );
    }

    public static function filteredQuery(array $filters): Builder
    {
        $query = Aset::query();
        if (isset($filters['q'])) {
            $pattern = '%'.$filters['q'].'%';
            $query->where(fn ($q) => $q->where('nama', 'like', $pattern)->orWhere('kode', 'like', $pattern));
        }
        if (isset($filters['kategori_id'])) {
            $query->where('kategori_id', $filters['kategori_id']);
        }
        if (isset($filters['kondisi'])) {
            $filters['kondisi'] === 'rusak'
                ? $query->whereIn('kondisi', ['rusak_ringan', 'rusak_berat'])
                : $query->where('kondisi', $filters['kondisi']);
        }

        return $query;
    }

    public function collection()
    {
        // Endpoint laporan melayani unduhan lengkap maupun unduhan dari filter inventaris.
        return self::filteredQuery(self::filters(request()->query()))
            ->with(['kategori:id,nama', 'ruangan:id,kode'])->orderBy('kode')->get();
    }

    public function headings(): array
    {
        return ['Kode', 'Nama', 'Kategori', 'Ruangan', 'Kondisi', 'Status', 'Tgl Perolehan', 'Nilai Perolehan (Rp)'];
    }

    public function map($aset): array
    {
        return [
            $aset->kode,
            $aset->nama,
            $aset->kategori?->nama,
            $aset->ruangan?->kode,
            $aset->kondisi,
            $aset->status,
            optional($aset->tgl_perolehan)->format('Y-m-d'),
            (int) $aset->nilai_perolehan,
        ];
    }
}
