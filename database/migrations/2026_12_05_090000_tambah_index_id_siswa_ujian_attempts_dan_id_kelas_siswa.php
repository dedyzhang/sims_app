<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Indeks yg dipakai jalur ujian/monitor (investigasi query 05-12-2026):
 *  - ujian_attempts(id_siswa, status): FcmTertahan::sedangUjian (dicek tiap kirim notifikasi ke
 *    siswa) & poll ruangan pengawas memfilter id_siswa. MySQL/InnoDB SUDAH otomatis punya indeks
 *    id_siswa dari foreign key → indeks ini HANYA dibuat bila belum ada indeks berawalan id_siswa
 *    (mis. sqlite). Tak dipaksa di MySQL: indeks komposit bisa menggantikan diam-diam indeks FK
 *    sehingga down() gagal (indeks dibutuhkan constraint).
 *  - siswa(id_kelas): roster monitor & ringkasan per kelas memfilter siswa per kelas; tanpa FK,
 *    jadi belum ada indeks di MySQL.
 */
return new class extends Migration
{
    private const INDEKS_ATTEMPT = 'ujian_attempts_id_siswa_status_index';

    private const INDEKS_SISWA = 'siswa_id_kelas_index';

    public function up(): void
    {
        if (! $this->adaIndeksBerawalan('ujian_attempts', 'id_siswa')) {
            Schema::table('ujian_attempts', function (Blueprint $table) {
                $table->index(['id_siswa', 'status'], self::INDEKS_ATTEMPT);
            });
        }
        if (! $this->adaIndeksBerawalan('siswa', 'id_kelas')) {
            Schema::table('siswa', function (Blueprint $table) {
                $table->index('id_kelas', self::INDEKS_SISWA);
            });
        }
    }

    public function down(): void
    {
        // Hanya indeks yg dibuat migration ini (nama tetap); indeks FK bawaan MySQL tak disentuh.
        if (Schema::hasIndex('ujian_attempts', self::INDEKS_ATTEMPT)) {
            Schema::table('ujian_attempts', function (Blueprint $table) {
                $table->dropIndex(self::INDEKS_ATTEMPT);
            });
        }
        if (Schema::hasIndex('siswa', self::INDEKS_SISWA)) {
            Schema::table('siswa', function (Blueprint $table) {
                $table->dropIndex(self::INDEKS_SISWA);
            });
        }
    }

    private function adaIndeksBerawalan(string $tabel, string $kolom): bool
    {
        foreach (Schema::getIndexes($tabel) as $indeks) {
            if (($indeks['columns'][0] ?? null) === $kolom) {
                return true;
            }
        }

        return false;
    }
};
