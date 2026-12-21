<?php

namespace Database\Factories;

use App\Models\BroadcastTarget;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BroadcastTarget>
 */
class BroadcastTargetFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => 'WAG '.fake()->unique()->numberBetween(1, 9999),
            'type' => 'group',
            'destination' => fake()->unique()->numerify('1203############').'@g.us',
            'unit_id' => null,
            'is_active' => true,
        ];
    }
}
