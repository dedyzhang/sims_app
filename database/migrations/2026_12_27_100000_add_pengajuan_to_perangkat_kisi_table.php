<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Soal dan kisi-kisi diajukan dan disahkan sendiri, terpisah dari perangkat ajarnya. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('perangkat_kisi', function (Blueprint $table) {
            $table->string('status', 20)->default('draf')->index('kisi_status_idx'); // draf | diajukan | revisi | disahkan
            $table->text('catatan')->nullable();
            $table->timestamp('diajukan_pada')->nullable();
            $table->uuid('disahkan_oleh')->nullable();
            $table->timestamp('disahkan_pada')->nullable();
            $table->json('arsip')->nullable(); // tujuan, CP, kepala, dan pengesah saat disahkan
        });
    }

    public function down(): void
    {
        Schema::table('perangkat_kisi', function (Blueprint $table) {
            $table->dropIndex('kisi_status_idx');
            $table->dropColumn(['status', 'catatan', 'diajukan_pada', 'disahkan_oleh', 'disahkan_pada', 'arsip']);
        });
    }
};
