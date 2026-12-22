<?php

namespace Tests\Feature;

use App\Models\Service;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class DatabaseSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_direct_mode_seeder_creates_only_admin_and_default_service(): void
    {
        config([
            'whatsapp.booking_mode' => 'direct',
            'whatsapp.direct_service_name' => 'General Consultation',
            'whatsapp.direct_service_category' => 'Appointment',
            'whatsapp.direct_service_duration_minutes' => 30,
            'whatsapp.direct_service_price' => 0,
            'admin.name' => 'Clinic Admin',
            'admin.email' => 'clinic@example.com',
            'admin.password' => 'Secret@123',
        ]);

        $this->seed();

        $this->assertDatabaseCount('users', 1);

        $admin = User::query()->firstOrFail();
        $this->assertSame('Clinic Admin', $admin->name);
        $this->assertSame('clinic@example.com', $admin->email);
        $this->assertTrue(Hash::check('Secret@123', $admin->password));

        $this->assertDatabaseCount('services', 1);

        $service = Service::query()->sole();
        $this->assertSame('General Consultation', $service->name);
        $this->assertSame('Appointment', $service->category);
        $this->assertSame(30, $service->duration_minutes);
        $this->assertSame(0.0, $service->price);
        $this->assertTrue($service->is_active);

        $this->assertDatabaseCount('customers', 0);
        $this->assertDatabaseCount('bookings', 0);
    }

    public function test_service_mode_seeder_creates_salon_sample_data(): void
    {
        config([
            'whatsapp.booking_mode' => 'service',
            'admin.email' => 'admin@example.com',
            'admin.password' => 'Secret@123',
        ]);

        $this->seed();

        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('services', 8);
        $this->assertDatabaseCount('customers', 2);
        $this->assertDatabaseCount('bookings', 2);
    }
}
