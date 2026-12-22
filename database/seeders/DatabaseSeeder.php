<?php

namespace Database\Seeders;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\Service;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call(AdminUserSeeder::class);

        if (strtolower(trim((string) config('whatsapp.booking_mode', 'service'))) === 'direct') {
            $this->call(DirectBookingServiceSeeder::class);

            return;
        }

        $services = [
            ['name' => 'Haircut & Styling', 'category' => 'Hair', 'duration_minutes' => 45, 'price' => 350],
            ['name' => 'Hair Spa', 'category' => 'Hair', 'duration_minutes' => 60, 'price' => 800],
            ['name' => 'Hair Coloring', 'category' => 'Hair', 'duration_minutes' => 90, 'price' => 1500],
            ['name' => 'Gold Facial', 'category' => 'Skin', 'duration_minutes' => 60, 'price' => 1200],
            ['name' => 'Clean Up & Detan', 'category' => 'Skin', 'duration_minutes' => 45, 'price' => 600],
            ['name' => 'Manicure & Pedicure', 'category' => 'Spa', 'duration_minutes' => 60, 'price' => 700],
            ['name' => 'Relaxing Body Massage', 'category' => 'Spa', 'duration_minutes' => 60, 'price' => 1400],
            ['name' => 'Bridal Makeup Trial', 'category' => 'Makeup', 'duration_minutes' => 90, 'price' => 2500],
        ];

        foreach ($services as $service) {
            Service::query()->updateOrCreate(
                ['name' => $service['name']],
                [...$service, 'is_active' => true],
            );
        }

        $priya = Customer::query()->updateOrCreate(
            ['phone' => '919876543210'],
            ['name' => 'Priya Sharma'],
        );

        $neha = Customer::query()->updateOrCreate(
            ['phone' => '919812345678'],
            ['name' => 'Neha Verma'],
        );

        $sampleBookings = [
            [
                'booking_code' => 'ABS-1001',
                'customer_id' => $priya->id,
                'service_name' => 'Gold Facial',
                'booking_time' => '12:00:00',
                'status' => BookingStatus::Confirmed,
            ],
            [
                'booking_code' => 'ABS-1002',
                'customer_id' => $neha->id,
                'service_name' => 'Haircut & Styling',
                'booking_time' => '16:00:00',
                'status' => BookingStatus::Pending,
            ],
        ];

        foreach ($sampleBookings as $sample) {
            $service = Service::query()->where('name', $sample['service_name'])->firstOrFail();

            Booking::query()->updateOrCreate(
                ['booking_code' => $sample['booking_code']],
                [
                    'customer_id' => $sample['customer_id'],
                    'service_id' => $service->id,
                    'booking_date' => today()->toDateString(),
                    'booking_time' => $sample['booking_time'],
                    'status' => $sample['status'],
                    'reminder_sent' => false,
                ],
            );
        }
    }
}
