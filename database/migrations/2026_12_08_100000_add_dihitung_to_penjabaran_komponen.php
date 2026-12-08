<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Penjabaran nilai (FL 08-12-2026): admin memilih komponen mana yg ikut dijumlah &
     * dirata-rata di HALAMAN INPUT NILAI GURU. Rapor TIDAK memakai kolom ini — Jumlah &
     * Rata-rata di rapor tetap dari semua komponen. Bawaan true → komponen lama tetap dihitung
     * semua (sama dgn rapor) sampai admin mengubahnya.
     */
    public function up(): void
    {
        Schema::table('penjabaran_komponen', function (Blueprint $table) {
            $table->boolean('dihitung')->default(true)->after('urutan');
        });
    }

    public function down(): void
    {
        Schema::table('penjabaran_komponen', function (Blueprint $table) {
            $table->dropColumn('dihitung');
        });
    }
};
