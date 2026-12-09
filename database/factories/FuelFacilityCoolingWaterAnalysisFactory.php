<?php

namespace Database\Factories;

use App\Models\FuelFacilityCoolingWaterAnalysis;
use App\Models\Unit;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<FuelFacilityCoolingWaterAnalysis>
 */
class FuelFacilityCoolingWaterAnalysisFactory extends Factory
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
            'readings' => [
                3 => ['makeup_ph' => 8.21, 'makeup_tds' => 612, 'makeup_conductivity' => 791],
                12 => ['raw_ph' => 7.91, 'raw_tds' => 291, 'raw_conductivity' => 583, 'makeup_ph' => 8.24, 'makeup_tds' => 279, 'makeup_conductivity' => 576],
            ],
            'catatan' => null,
            'input_by' => null,
        ];
    }
}
