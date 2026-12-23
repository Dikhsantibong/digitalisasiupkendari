<?php

namespace Database\Factories;

use App\Models\Unit;
use App\Models\UpKendariJadwalRow;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<UpKendariJadwalRow>
 */
class UpKendariJadwalRowFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'jadwal' => 'cbm-quarterly',
            'year' => 2028,
            'unit_id' => Unit::factory(),
            'site_unit_id' => Unit::factory(),
            'rencana' => ['1-4'],
            'realisasi' => [],
        ];
    }
}
