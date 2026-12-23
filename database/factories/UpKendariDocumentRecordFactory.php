<?php

namespace Database\Factories;

use App\Models\Unit;
use App\Models\UpKendariDocumentRecord;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<UpKendariDocumentRecord>
 */
class UpKendariDocumentRecordFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'unit_id' => Unit::factory(),
            'semester' => 2,
            'year' => 2026,
            'format' => 'html',
            'content_version' => 1,
        ];
    }
}
