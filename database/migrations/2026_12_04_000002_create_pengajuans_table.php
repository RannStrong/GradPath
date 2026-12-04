<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Pengajuan judul/proposal dari mahasiswa ke dosen.
     *
     * Aturan "satu mahasiswa hanya boleh punya satu pengajuan aktif"
     * ditegakkan lewat generated column + UNIQUE index. Status aktif
     * adalah `menunggu` dan `disetujui`; status lain menghasilkan NULL
     * sehingga tidak ikut terindeks (MySQL mengizinkan banyak NULL pada
     * UNIQUE index).
     */
    public function up(): void
    {
        Schema::create('pengajuans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('mahasiswa_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('dosen_id')->constrained('dosens')->restrictOnDelete();
            $table->string('judul');
            $table->text('deskripsi');
            $table->string('dokumen_path')->nullable();
            $table->enum('status', ['menunggu', 'disetujui', 'ditolak', 'dibatalkan'])
                ->default('menunggu');
            $table->text('alasan_penolakan')->nullable();
            $table->foreignId('diputuskan_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('diputuskan_pada')->nullable();
            $table->timestamps();

            $table->index(['mahasiswa_id', 'status']);
            $table->index(['dosen_id', 'status']);
            $table->index('status');
        });

        DB::statement(
            "ALTER TABLE pengajuans ADD COLUMN mahasiswa_aktif_id BIGINT UNSIGNED
             GENERATED ALWAYS AS (
                 CASE WHEN status IN ('menunggu', 'disetujui') THEN mahasiswa_id ELSE NULL END
             ) STORED"
        );

        DB::statement(
            'ALTER TABLE pengajuans ADD UNIQUE INDEX pengajuans_mahasiswa_aktif_unique (mahasiswa_aktif_id)'
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('pengajuans');
    }
};
