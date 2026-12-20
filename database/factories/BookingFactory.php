<?php

namespace Database\Factories;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\Service;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Booking>
 */
class BookingFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'booking_code' => 'ABS-'.fake()->unique()->numberBetween(1000, 99999),
            'customer_id' => Customer::factory(),
            'service_id' => Service::factory(),
            'booking_date' => today()->toDateString(),
            'booking_time' => fake()->randomElement(['10:00:00', '11:00:00', '12:00:00', '15:00:00', '16:00:00']),
            'status' => BookingStatus::Confirmed,
            'reminder_sent' => false,
        ];
    }

    public function pending(): static
    {
        return $this->state(fn (): array => [
            'status' => BookingStatus::Pending,
        ]);
    }

    public function confirmed(): static
    {
        return $this->state(fn (): array => [
            'status' => BookingStatus::Confirmed,
        ]);
    }

    public function cancelled(): static
    {
        return $this->state(fn (): array => [
            'status' => BookingStatus::Cancelled,
        ]);
    }

    public function completed(): static
    {
        return $this->state(fn (): array => [
            'status' => BookingStatus::Completed,
        ]);
    }
}
