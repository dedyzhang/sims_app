<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Kegiatan & libur per tahun pelajaran; dasar hitungan minggu efektif perangkat ajar.
        // Terpisah dari `hari_efektif`, yang mengatur izin absen/agenda per tanggal.
        Schema::create('kalender_pendidikan', function (Blueprint $table) {
            $table->uuid('uuid')->primary();
            $table->string('tahun', 9);              // 2026/2027
            $table->date('mulai');
            $table->date('selesai');
            $table->string('nama', 150);
            $table->string('jenis', 10);             // libur | ujian | kegiatan
            $table->boolean('efektif')->default(false); // hari itu tetap dihitung hari belajar
            $table->json('tingkat')->nullable();     // null = semua tingkat
            $table->timestamps();

            $table->index(['tahun', 'mulai'], 'kalpen_tahun_mulai_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('kalender_pendidikan');
    }
};
