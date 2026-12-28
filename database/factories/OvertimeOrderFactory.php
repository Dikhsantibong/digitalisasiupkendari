<?php

namespace Database\Factories;

use App\Enums\OvertimeDayType;
use App\Enums\OvertimeOrderStatus;
use App\Models\OvertimeOrder;
use App\Models\Unit;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<OvertimeOrder>
 */
class OvertimeOrderFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $sequence = fake()->unique()->numberBetween(1, 5000);

        return [
            'unit_id' => Unit::factory(),
            'year' => 2026,
            'month' => 8,
            'sequence' => $sequence,
            'number' => str_pad((string) $sequence, 2, '0', STR_PAD_LEFT).'/VIII/UJI/2026',
            'division' => 'operasi',
            'day_type' => OvertimeDayType::HariKerja,
            'description' => fake()->sentence(),
            'target' => 'All Unit',
            'reason' => fake()->sentence(),
            'starts_at' => '2026-08-10 22:00:00',
            'ends_at' => '2026-08-11 08:00:00',
            'status' => OvertimeOrderStatus::MenungguPenugasan,
        ];
    }
}
