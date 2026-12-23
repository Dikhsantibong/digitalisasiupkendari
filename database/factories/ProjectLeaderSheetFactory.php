<?php

namespace Database\Factories;

use App\Models\ProjectLeaderSheet;
use App\Models\Unit;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProjectLeaderSheet>
 */
class ProjectLeaderSheetFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'unit_id' => Unit::factory(),
            'sheet' => 'respon-layanan',
            'month' => 11,
            'year' => 2026,
            'rows' => [],
        ];
    }
}
