<?php

namespace Database\Factories;

use App\Models\BbmType;
use App\Models\Unit;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BbmType>
 */
class BbmTypeFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'unit_id' => Unit::factory(),
            'code' => fake()->unique()->bothify('BBM-##'),
            'name' => fake()->word(),
            'category' => fake()->randomElement(['HSD', 'MFO', 'Biodiesel']),
            'sort_order' => fake()->numberBetween(0, 10),
            'is_active' => true,
        ];
    }

    public function forUnit(Unit $unit): static
    {
        return $this->state(fn (array $attributes): array => ['unit_id' => $unit->getKey()]);
    }
}
