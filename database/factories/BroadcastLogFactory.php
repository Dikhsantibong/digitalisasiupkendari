<?php

namespace Database\Factories;

use App\Enums\BroadcastStatus;
use App\Models\BroadcastLog;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BroadcastLog>
 */
class BroadcastLogFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'dedupe_key' => 'test|'.fake()->unique()->uuid(),
            'target_name' => 'WAG Uji',
            'destination' => '120363000000000000@g.us',
            'data_date' => '2026-12-20',
            'message' => 'Pesan uji',
            'status' => BroadcastStatus::Pending,
            'attempts' => 0,
        ];
    }
}
