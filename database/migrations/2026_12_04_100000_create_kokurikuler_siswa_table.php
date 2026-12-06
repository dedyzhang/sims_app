<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Kokurikuler (FL 04-12-2026): satu deskripsi per siswa per semester, diisi wali kelas & tercetak
 * di rapor sebelum tanda tangan. Bentuk mengikuti ekskul_siswa (id_semester = semesters.id).
 * Nama index sengaja pendek — batas 64 karakter MySQL.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('kokurikuler_siswa', function (Blueprint $table) {
            $table->uuid('uuid')->primary();
            $table->uuid('id_siswa');
            $table->unsignedBigInteger('id_semester');
            $table->text('deskripsi')->nullable();
            $table->uuid('diisi_oleh')->nullable(); // users.uuid wali kelas yg terakhir menyimpan
            $table->timestamps();
            $table->unique(['id_siswa', 'id_semester'], 'kokurikuler_siswa_unik');
            $table->index('id_semester', 'kokurikuler_siswa_sem');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('kokurikuler_siswa');
    }
};
