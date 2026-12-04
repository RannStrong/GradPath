<?php

namespace Database\Factories;

use App\Models\Dosen;
use App\Models\Pengajuan;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Pembimbing>
 */
class PembimbingFactory extends Factory
{
    public function definition(): array
    {
        return [
            'mahasiswa_id' => User::factory()->mahasiswa(),
            'dosen_id' => Dosen::factory(),
            'pengajuan_id' => Pengajuan::factory(),
            'aktif' => true,
            'mulai_pada' => now(),
            'selesai_pada' => null,
        ];
    }
}
