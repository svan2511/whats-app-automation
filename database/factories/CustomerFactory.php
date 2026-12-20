<?php

namespace Database\Factories;

use App\Models\Customer;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Customer>
 */
class CustomerFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'phone' => '91'.fake()->unique()->numerify('9#########'),
        ];
    }

    public function withoutName(): static
    {
        return $this->state(fn (): array => [
            'name' => null,
        ]);
    }
}
