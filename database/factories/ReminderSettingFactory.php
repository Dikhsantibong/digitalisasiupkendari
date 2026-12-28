<?php

namespace Database\Factories;

use App\Models\ReminderSetting;
use App\Services\Notifications\ReminderSettings;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ReminderSetting>
 */
class ReminderSettingFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'reminder' => ReminderSettings::LOGSHEET,
            'is_active' => true,
            'values' => null,
            'updated_by' => null,
        ];
    }

    public function off(): static
    {
        return $this->state(['is_active' => false]);
    }
}
