<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Kebijakan klien ujian (exam hardening, fase 3-4): 'bebas' (default = perilaku lama) |
 * 'wajib_shell_android' (aplikasi ujian SIMS) | 'wajib_kiosk_android' (perangkat kiosk sekolah).
 * 'wajib_seb_ios' ditambahkan di fase 6 bersama validasi Browser Exam Key.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ujians', function (Blueprint $table) {
            $table->string('kebijakan_klien', 24)->default('bebas')->after('navigasi');
        });
    }

    public function down(): void
    {
        Schema::table('ujians', function (Blueprint $table) {
            $table->dropColumn('kebijakan_klien');
        });
    }
};
