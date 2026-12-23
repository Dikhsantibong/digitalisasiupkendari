<?php

namespace Database\Factories;

use App\Models\ProjectLeaderDocumentRecord;
use App\Models\Unit;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProjectLeaderDocumentRecord>
 */
class ProjectLeaderDocumentRecordFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'unit_id' => Unit::factory(),
            'type' => 'koordinator-project',
            'month' => 11,
            'year' => 2026,
            'format' => 'html',
            'content_html' => '<p>Laporan</p>',
            'content_version' => 1,
        ];
    }
}
