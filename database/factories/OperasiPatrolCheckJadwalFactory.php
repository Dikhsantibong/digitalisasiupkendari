<?php

namespace Database\Factories;

use App\Models\OperasiPatrolCheckJadwal;
use App\Models\Unit;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<OperasiPatrolCheckJadwal>
 */
class OperasiPatrolCheckJadwalFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'unit_id' => Unit::factory(),
            'year' => (int) now()->year,
            'month' => (int) now()->month,
            'regu' => fake()->randomElement(['A', 'B', 'C', 'D']),
            'rencana' => [],
            'realisasi' => [],
            'sort_order' => 0,
        ];
    }
}
