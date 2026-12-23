<?php

namespace Database\Factories;

use App\Models\Unit;
use App\Models\UpKendariProjectRecord;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<UpKendariProjectRecord>
 */
class UpKendariProjectRecordFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'input' => 'daftar-ik',
            'unit_id' => Unit::factory(),
            'sort_order' => 1,
            'data' => ['judul' => 'IK '.$this->faker->words(3, true)],
            'files' => [],
        ];
    }
}
