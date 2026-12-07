<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Login aplikasi Android (FL 07-12-2026) — dua "tiket" yang disimpan HANYA sbg hash sha256:
|
| 1) mobile_login_codes: kode sekali pakai (TTL pendek) hasil POST /api/mobile/auth/login,
|    ditukar jadi sesi web di /mobile/auth/continue. Sekali pakai dijamin used_at + UPDATE atomik.
| 2) mobile_biometric_tokens: token login sidik jari/wajah per HP, bisa dicabut (revoked_at),
|    punya masa berlaku (expires_at).
|
| SIMS ini satu sekolah per database — batas sekolah = database itu sendiri, jadi cukup
| diikat ke user_uuid (tak ada kolom school_id di tabel users). Nama index sengaja pendek
| (batas 64 karakter MySQL).
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mobile_login_codes', function (Blueprint $table) {
            $table->uuid('uuid')->primary();
            $table->uuid('user_uuid');
            $table->char('code_hash', 64)->unique('mlc_code_hash_unique');
            $table->boolean('remember')->default(false);
            $table->timestamp('expires_at')->index('mlc_expires_idx');
            $table->timestamp('used_at')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->foreign('user_uuid', 'mlc_user_fk')
                ->references('uuid')->on('users')
                ->cascadeOnDelete();
        });

        Schema::create('mobile_biometric_tokens', function (Blueprint $table) {
            $table->uuid('uuid')->primary();
            $table->uuid('user_uuid');
            $table->char('token_hash', 64)->unique('mbt_token_hash_unique');
            $table->boolean('remember')->default(false);
            $table->timestamp('expires_at')->index('mbt_expires_idx');
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['user_uuid', 'revoked_at'], 'mbt_user_revoked_idx');
            $table->foreign('user_uuid', 'mbt_user_fk')
                ->references('uuid')->on('users')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mobile_biometric_tokens');
        Schema::dropIfExists('mobile_login_codes');
    }
};
