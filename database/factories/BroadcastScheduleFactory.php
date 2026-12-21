<?php

namespace Database\Factories;

use App\Models\BroadcastSchedule;
use App\Models\BroadcastTemplate;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BroadcastSchedule>
 */
class BroadcastScheduleFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => 'Harian pagi',
            'broadcast_template_id' => BroadcastTemplate::factory(),
            'send_time' => '07:00',
            'days' => null,
            'data_day' => 'kemarin',
            'is_active' => true,
            'last_run_on' => null,
        ];
    }
}
