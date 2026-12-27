<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Satu perangkat per guru + mapel + tingkat + tahun pelajaran.
        Schema::create('perangkat_ajar', function (Blueprint $table) {
            $table->uuid('uuid')->primary();
            $table->uuid('id_guru');
            $table->uuid('id_pelajaran');
            $table->unsignedTinyInteger('tingkat');
            $table->string('tahun', 9);
            $table->unsignedTinyInteger('jp_per_minggu')->default(0);
            $table->json('jp_penilaian')->nullable();    // {"uuid materi": JP sumatif}
            $table->json('cp')->nullable();              // elemen => teks capaian pembelajaran
            $table->json('prosem')->nullable();          // hanya sel minggu yang diubah guru
            $table->string('tempat_tanggal', 100)->nullable();
            $table->string('status', 10)->default('draf'); // draf | diajukan | revisi | disahkan
            $table->text('catatan')->nullable();
            $table->timestamp('diajukan_pada')->nullable();
            $table->uuid('disahkan_oleh')->nullable();
            $table->timestamp('disahkan_pada')->nullable();
            $table->json('arsip')->nullable();           // nama, NIK, TTD & kalender saat disahkan
            $table->timestamps();

            $table->unique(['id_guru', 'id_pelajaran', 'tingkat', 'tahun'], 'perangkat_ajar_unik');
            $table->index(['tahun', 'status'], 'perangkat_ajar_status_idx');
        });

        Schema::create('perangkat_materi', function (Blueprint $table) {
            $table->uuid('uuid')->primary();
            $table->foreignUuid('id_perangkat')->constrained('perangkat_ajar', 'uuid')->cascadeOnDelete();
            $table->unsignedTinyInteger('semester');
            $table->string('nama');
            $table->unsignedSmallInteger('urutan')->default(0);
            $table->timestamps();
        });

        Schema::create('perangkat_tp', function (Blueprint $table) {
            $table->uuid('uuid')->primary();
            $table->foreignUuid('id_materi')->constrained('perangkat_materi', 'uuid')->cascadeOnDelete();
            $table->string('elemen', 150)->nullable();
            $table->text('tujuan')->nullable();
            $table->unsignedSmallInteger('jp')->default(0);
            $table->json('kktp')->nullable();            // 4 deskripsi: perlu bimbingan .. sangat baik
            $table->unsignedSmallInteger('urutan')->default(0);
            $table->timestamps();
        });

        Schema::create('perangkat_kisi', function (Blueprint $table) {
            $table->uuid('uuid')->primary();
            $table->foreignUuid('id_perangkat')->constrained('perangkat_ajar', 'uuid')->cascadeOnDelete();
            $table->unsignedTinyInteger('semester');
            $table->string('jenis_penilaian', 100);
            $table->string('alokasi_waktu', 50)->nullable();
            $table->unsignedSmallInteger('urutan')->default(0);
            $table->timestamps();
        });

        // Soal disalin (bukan ditautkan) supaya dokumen tidak berubah saat ujian/bank soal diedit.
        Schema::create('perangkat_kisi_soal', function (Blueprint $table) {
            $table->uuid('uuid')->primary();
            $table->foreignUuid('id_kisi')->constrained('perangkat_kisi', 'uuid')->cascadeOnDelete();
            $table->foreignUuid('id_tp')->nullable()->constrained('perangkat_tp', 'uuid')->nullOnDelete();
            $table->string('sumber', 10)->default('manual'); // ujian | bank | manual
            $table->uuid('id_sumber')->nullable();
            $table->string('tipe', 20);
            $table->longText('soal');
            $table->longText('kunci')->nullable();
            $table->text('indikator')->nullable();
            $table->unsignedTinyInteger('level')->nullable();
            $table->boolean('saran_ai')->default(false);
            $table->unsignedSmallInteger('urutan')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('perangkat_kisi_soal');
        Schema::dropIfExists('perangkat_kisi');
        Schema::dropIfExists('perangkat_tp');
        Schema::dropIfExists('perangkat_materi');
        Schema::dropIfExists('perangkat_ajar');
    }
};
