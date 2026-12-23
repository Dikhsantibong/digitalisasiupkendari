<?php

namespace Database\Factories;

use App\Models\Unit;
use App\Models\UpKendariFormulirRecord;
use App\Support\UpKendariFormulir;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<UpKendariFormulirRecord>
 */
class UpKendariFormulirRecordFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'formulir' => 'kebisingan',
            'unit_id' => Unit::factory(),
            'site_unit_id' => Unit::factory(),
            'measured_at' => '2026-12-21',
            'values' => fn (array $attributes): array => UpKendariFormulir::values($attributes['formulir']),
            'photos' => [],
        ];
    }
}
