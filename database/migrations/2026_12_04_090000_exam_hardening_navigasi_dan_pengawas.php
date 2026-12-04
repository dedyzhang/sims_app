<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Exam hardening (temuan uji 01 & 06):
 *  - ujians.navigasi: 'bebas' (perilaku lama, default) | 'satu_arah' (soal yg sudah dilewati
 *    dikunci; ditegakkan di SERVER lewat ujian_attempts.posisi_soal).
 *  - ujian_attempts.posisi_soal: indeks (0-based) soal aktif di urutan_soal utk mode satu_arah.
 *  - ujian_ruangan_pengawas: penugasan pengawas OPSIONAL per ruangan (+ sesi opsional). Ruangan
 *    tanpa baris penugasan tetap memakai perilaku lama (guru mana pun yg scan QR ruangan).
 * Semua kolom baru punya default → aman utk data produksi yg sudah ada (tanpa backfill).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ujians', function (Blueprint $table) {
            $table->string('navigasi', 16)->default('bebas')->after('acak_opsi');
        });

        Schema::table('ujian_attempts', function (Blueprint $table) {
            $table->unsignedSmallInteger('posisi_soal')->default(0)->after('urutan_opsi');
        });

        Schema::create('ujian_ruangan_pengawas', function (Blueprint $table) {
            $table->uuid('uuid')->primary();
            $table->uuid('id_ruangan');
            $table->uuid('id_sesi')->nullable(); // null = semua sesi paket ini
            $table->uuid('id_guru');             // gurus.uuid
            $table->uuid('ditugaskan_oleh')->nullable(); // users.uuid
            $table->timestamps();

            $table->foreign('id_ruangan')->references('uuid')->on('ujian_ruangan')->cascadeOnDelete();
            $table->foreign('id_sesi')->references('uuid')->on('ujian_sesi')->cascadeOnDelete();
            $table->foreign('id_guru')->references('uuid')->on('gurus')->cascadeOnDelete();
            $table->unique(['id_ruangan', 'id_sesi', 'id_guru']);
            $table->index('id_guru');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ujian_ruangan_pengawas');

        Schema::table('ujian_attempts', function (Blueprint $table) {
            $table->dropColumn('posisi_soal');
        });

        Schema::table('ujians', function (Blueprint $table) {
            $table->dropColumn('navigasi');
        });
    }
};
