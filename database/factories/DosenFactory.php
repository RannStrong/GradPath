<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Dosen>
 */
class DosenFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory()->dosen(),
            'nidn' => fake()->unique()->numerify('##########'),
            'kuota' => 5,
            'terisi' => 0,
        ];
    }
}
