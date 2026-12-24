<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('user_preferences', function (Blueprint $table) {
            if (! Schema::hasColumn('user_preferences', 'menu_tampilan')) {
                // Cara tampil panel Menu di dashboard HP: folder / favorit / semua (kosong = favorit).
                $table->string('menu_tampilan', 10)->nullable()->after('dashboard_theme');
            }
        });
    }

    public function down(): void
    {
        Schema::table('user_preferences', function (Blueprint $table) {
            if (Schema::hasColumn('user_preferences', 'menu_tampilan')) {
                $table->dropColumn('menu_tampilan');
            }
        });
    }
};
