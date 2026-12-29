<?php

namespace Database\Factories;

use App\Models\CustomNotification;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CustomNotification>
 */
class CustomNotificationFactory extends Factory
{
    /**
     * Every day at 08:00 WITA to everybody, on the bell and the phone.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'title' => fake()->sentence(4),
            'body' => fake()->sentence(12),
            'url' => null,
            'tone' => 'info',
            'audience' => ['all' => true],
            'send_bell' => true,
            'send_push' => true,
            'show_panel' => false,
            'panel_closable' => true,
            'panel_hours' => 24,
            'frequency' => CustomNotification::DAILY,
            'times' => ['08:00'],
            'days' => null,
            'dates' => null,
            'starts_on' => null,
            'ends_on' => null,
            'is_active' => true,
        ];
    }

    /** Only inside the application, for some hours. */
    public function panel(int $hours = 24): static
    {
        return $this->state(['send_bell' => false, 'send_push' => false, 'show_panel' => true, 'panel_hours' => $hours]);
    }
}
