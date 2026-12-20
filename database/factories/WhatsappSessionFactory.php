<?php

namespace Database\Factories;

use App\Enums\BotStep;
use App\Models\WhatsappSession;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<WhatsappSession>
 */
class WhatsappSessionFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'phone' => '91'.fake()->unique()->numerify('9#########'),
            'current_step' => BotStep::Idle,
            'payload' => [],
            'last_interaction_at' => now(),
        ];
    }
}
