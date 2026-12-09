<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Toggle per mata pelajaran: tampil di Cetak Rapor atau tidak (permintaan FL 09-12-2026).
 * Default true → semua pelajaran yg sudah ada tetap tampil seperti sebelumnya.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pelajarans', function (Blueprint $table) {
            $table->boolean('tampil_rapor')->default(true)->after('mode_skor_ujian');
        });
    }

    public function down(): void
    {
        Schema::table('pelajarans', function (Blueprint $table) {
            $table->dropColumn('tampil_rapor');
        });
    }
};
