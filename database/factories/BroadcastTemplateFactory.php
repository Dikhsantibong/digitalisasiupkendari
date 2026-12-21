<?php

namespace Database\Factories;

use App\Models\BroadcastTemplate;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BroadcastTemplate>
 */
class BroadcastTemplateFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => 'Laporan Harian '.fake()->unique()->numberBetween(1, 9999),
            'body' => "*LAPORAN HARIAN {unit}*\nTanggal: {tanggal}\n\n[[blok:status_mesin]]",
            'description' => null,
            'is_active' => true,
        ];
    }
}
