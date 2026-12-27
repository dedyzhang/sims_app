<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Rekap absensi satu hari untuk seluruh sekolah (panel dashboard, Pantau Lokasi) memfilter `tanggal`
 * saja, sedangkan indeks yang ada berawalan id_siswa / id_kelas sehingga seluruh tabel dibaca.
 * Kolom `status` ikut supaya hitungan per status cukup dibaca dari indeks. Hanya menambah indeks.
 */
return new class extends Migration
{
    private const INDEKS = 'absensis_tanggal_status_index';

    public function up(): void
    {
        if (! Schema::hasIndex('absensis', self::INDEKS)) {
            Schema::table('absensis', fn (Blueprint $table) => $table->index(['tanggal', 'status'], self::INDEKS));
        }
    }

    public function down(): void
    {
        if (Schema::hasIndex('absensis', self::INDEKS)) {
            Schema::table('absensis', fn (Blueprint $table) => $table->dropIndex(self::INDEKS));
        }
    }
};
