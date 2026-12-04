<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Hasil akhir bimbingan. Satu baris = satu mahasiswa dibimbing
     * oleh satu dosen untuk satu pengajuan.
     *
     * UNIQUE index pada generated column memastikan seorang mahasiswa
     * tidak mungkin punya lebih dari satu pembimbing aktif, bahkan jika
     * ada dua request persetujuan yang berjalan bersamaan.
     */
    public function up(): void
    {
        Schema::create('pembimbings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('mahasiswa_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('dosen_id')->constrained('dosens')->restrictOnDelete();
            $table->foreignId('pengajuan_id')->constrained('pengajuans')->restrictOnDelete();
            $table->boolean('aktif')->default(true);
            $table->timestamp('mulai_pada')->nullable();
            $table->timestamp('selesai_pada')->nullable();
            $table->timestamps();

            $table->unique('pengajuan_id');
        });

        DB::statement(
            'ALTER TABLE pembimbings ADD COLUMN mahasiswa_aktif_id BIGINT UNSIGNED
             GENERATED ALWAYS AS (
                 CASE WHEN aktif = 1 THEN mahasiswa_id ELSE NULL END
             ) STORED'
        );

        DB::statement(
            'ALTER TABLE pembimbings ADD UNIQUE INDEX pembimbings_mahasiswa_aktif_unique (mahasiswa_aktif_id)'
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('pembimbings');
    }
};
