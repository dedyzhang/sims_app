<?php

namespace App\Models\Concerns;

/** Status draf → diajukan → disahkan (atau revisi), dipakai perangkat ajar dan kisi-kisinya. */
trait BisaDiajukan
{
    /** Diajukan/disahkan = terkunci. */
    public function bisaDiubah(): bool
    {
        return in_array($this->status, ['draf', 'revisi'], true);
    }

    /** Draf dan yang sedang diperbaiki hanya untuk gurunya. */
    public function sudahDiajukan(): bool
    {
        return in_array($this->status, ['diajukan', 'disahkan'], true);
    }

    /** Penanda pengajuan yang sedang dibaca pemeriksa; berubah bila guru menarik lalu mengajukan lagi. */
    public function versiAjuan(): string
    {
        return (string) $this->diajukan_pada?->timestamp;
    }
}
