<?php

namespace Database\Factories;

use App\Enums\BotMessageStatus;
use App\Models\BotMessage;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BotMessage>
 */
class BotMessageFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'inbox_key' => 'test|'.fake()->unique()->uuid(),
            'sender' => '6281200000000',
            'text' => 'menu',
            'status' => BotMessageStatus::Pending,
        ];
    }
}
