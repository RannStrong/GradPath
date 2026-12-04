<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Profil dosen sekaligus pemegang kuota bimbingan.
     *
     * Kolom `terisi` adalah penghitung kuota yang dipakai oleh
     * conditional update atomik (UPDATE ... WHERE terisi < kuota).
     * CHECK constraint menjadi jaring pengaman terakhir di database.
     */
    public function up(): void
    {
        Schema::create('dosens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->string('nidn', 20)->unique();
            $table->unsignedTinyInteger('kuota')->default(5);
            $table->unsignedTinyInteger('terisi')->default(0);
            $table->timestamps();
        });

        DB::statement(
            'ALTER TABLE dosens ADD CONSTRAINT chk_dosens_terisi_dalam_kuota CHECK (terisi <= kuota)'
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('dosens');
    }
};
