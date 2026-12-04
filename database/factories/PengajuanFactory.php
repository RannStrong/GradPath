<?php

namespace Database\Factories;

use App\Enums\StatusPengajuan;
use App\Models\Dosen;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Pengajuan>
 */
class PengajuanFactory extends Factory
{
    public function definition(): array
    {
        return [
            'mahasiswa_id' => User::factory()->mahasiswa(),
            'dosen_id' => Dosen::factory(),
            'judul' => fake()->sentence(6),
            'deskripsi' => fake()->paragraph(),
            'dokumen_path' => null,
            'status' => StatusPengajuan::Menunggu,
        ];
    }
}
