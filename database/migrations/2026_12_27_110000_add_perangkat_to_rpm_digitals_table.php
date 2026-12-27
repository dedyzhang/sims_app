<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** RPM yang disusun dari satu materi Perangkat Ajar. RPM cara lama membiarkan ketiga kolom ini kosong. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rpm_digitals', function (Blueprint $table) {
            // Tanpa foreign key: RPM tetap ada walaupun materinya dihapus dari Perangkat Ajar.
            $table->uuid('id_perangkat')->nullable()->index('rpm_perangkat_idx');
            $table->uuid('id_materi')->nullable()->unique('rpm_materi_unik');
            // longText, bukan json: MySQL mengubah urutan kunci json, sedangkan versi isian dihitung dari teksnya.
            $table->longText('susunan')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('rpm_digitals', function (Blueprint $table) {
            $table->dropIndex('rpm_perangkat_idx');
            $table->dropUnique('rpm_materi_unik');
            $table->dropColumn(['id_perangkat', 'id_materi', 'susunan']);
        });
    }
};
