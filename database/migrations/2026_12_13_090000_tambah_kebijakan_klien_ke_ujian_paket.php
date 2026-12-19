<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * "Perangkat yang Diizinkan" pindah dari per ujian ke per PAKET ujian (keputusan FL 13-12-2026).
 * Semua ujian di paket mengikuti nilai ini (Ujian::kebijakanKlien()); ujian di luar paket selalu
 * 'bebas'. Default 'bebas' → setelah migrasi semua ujian bebas sampai panitia mengaturnya di paket.
 * Kolom lama ujians.kebijakan_klien tidak disentuh (tak dibaca lagi). Tanpa index → aman panjang
 * nama identifier MySQL.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ujian_paket', function (Blueprint $table) {
            $table->string('kebijakan_klien', 24)->default('bebas')->after('wajib_scan_qr');
        });
    }

    public function down(): void
    {
        Schema::table('ujian_paket', function (Blueprint $table) {
            $table->dropColumn('kebijakan_klien');
        });
    }
};
