<?php

namespace App\Sarpras\Exports;

use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

trait LoadsPeminjamanUsers
{
    private function loadPeminjamanUsers(Collection $rows): Collection
    {
        $ids = $rows->pluck('peminjam_id')->merge($rows->pluck('disetujui_oleh'))->filter()->unique()->values();
        if ($ids->isEmpty()) {
            return $rows;
        }

        $users = User::with('guru:uuid,id_login,nama')->whereKey($ids->all())->get(['uuid', 'username'])->keyBy('uuid');
        // Arsip lama bisa berisi peminjam siswa: muat namanya sekali untuk akun tanpa profil guru.
        $users->filter(fn ($user) => ! $user->guru)->values()->pipe(fn ($tanpaGuru) => (new Collection($tanpaGuru->all()))
            ->loadMissing('siswa:uuid,id_login,nama'));
        foreach ($rows as $row) {
            $row->setRelation('peminjam', $users->get($row->peminjam_id));
            $row->setRelation('penyetuju', $users->get($row->disetujui_oleh));
        }

        return $rows;
    }
}