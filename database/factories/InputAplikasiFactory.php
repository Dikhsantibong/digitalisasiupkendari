<?php

namespace Database\Factories;

use App\Models\InputAplikasi;
use App\Models\Unit;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<InputAplikasi>
 */
class InputAplikasiFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'unit_id' => Unit::factory(),
            'module' => 'operasi',
            'year' => (int) now()->year,
            'month' => (int) now()->month,
            'nama' => fake()->randomElement(['NAVITAS', 'MAXIMO', 'OMAMO', 'DATA KOMPAK']),
            'days' => [],
            'target' => null,
            'sort_order' => 0,
        ];
    }

    public function pemeliharaan(): static
    {
        return $this->state(fn (): array => ['module' => 'har']);
    }
}
