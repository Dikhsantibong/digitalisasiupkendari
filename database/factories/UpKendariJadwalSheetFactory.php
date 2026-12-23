<?php

namespace Database\Factories;

use App\Models\UpKendariJadwalSheet;
use App\Support\UpKendariJadwal;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<UpKendariJadwalSheet>
 */
class UpKendariJadwalSheetFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'jadwal' => 'cbm-quarterly',
            'year' => 2028,
            'settings' => fn (array $attributes): array => UpKendariJadwal::defaultSettings($attributes['jadwal'], $attributes['year']),
        ];
    }
}
