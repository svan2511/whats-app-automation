<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Service;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->create());
    }

    public function test_services_index_lists_all_services_with_booking_counts(): void
    {
        $haircut = Service::factory()->create([
            'name' => 'Haircut & Styling',
            'category' => 'Hair',
            'duration_minutes' => 45,
            'price' => 350,
            'is_active' => true,
        ]);
        $facial = Service::factory()->create([
            'name' => 'Gold Facial',
            'category' => 'Skin',
            'duration_minutes' => 60,
            'price' => 1200,
            'is_active' => false,
        ]);

        Booking::factory()->for($haircut)->create();

        $response = $this->getJson('/api/admin/services');

        $response->assertOk()->assertJsonCount(2, 'data');

        $first = $response->json('data.0');
        $this->assertSame($haircut->id, $first['id']);
        $this->assertSame('Haircut & Styling', $first['name']);
        $this->assertSame('Hair', $first['category']);
        $this->assertSame(45, $first['duration_minutes']);
        $this->assertSame(350, $first['price']);
        $this->assertSame('₹350', $first['price_formatted']);
        $this->assertTrue($first['is_active']);
        $this->assertSame(1, $first['bookings_count']);

        $second = $response->json('data.1');
        $this->assertSame($facial->id, $second['id']);
        $this->assertSame('Gold Facial', $second['name']);
        $this->assertFalse($second['is_active']);
        $this->assertSame(0, $second['bookings_count']);
    }

    public function test_admin_can_create_a_service(): void
    {
        $this->postJson('/api/admin/services', [
            'name' => 'Nail Art',
            'category' => 'Nails',
            'duration_minutes' => 45,
            'price' => 650,
        ])
            ->assertCreated()
            ->assertJsonPath('data.name', 'Nail Art')
            ->assertJsonPath('data.category', 'Nails')
            ->assertJsonPath('data.duration_minutes', 45)
            ->assertJsonPath('data.price', 650)
            ->assertJsonPath('data.price_formatted', '₹650')
            ->assertJsonPath('data.is_active', true)
            ->assertJsonPath('message', 'Service created successfully.');

        $service = Service::query()->firstWhere('name', 'Nail Art');
        $this->assertNotNull($service);
        $this->assertSame(650.0, $service->price);
        $this->assertTrue($service->is_active);
    }

    public function test_admin_can_create_an_inactive_service(): void
    {
        $this->postJson('/api/admin/services', [
            'name' => 'Party Makeup',
            'category' => 'Makeup',
            'duration_minutes' => 60,
            'price' => 1500,
            'is_active' => false,
        ])
            ->assertCreated()
            ->assertJsonPath('data.is_active', false);
    }

    public function test_create_service_validates_input(): void
    {
        $this->postJson('/api/admin/services', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'category', 'duration_minutes', 'price']);

        $this->postJson('/api/admin/services', [
            'name' => 'Bad Service',
            'category' => 'Spa',
            'duration_minutes' => 0,
            'price' => -10,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['duration_minutes', 'price']);

        $this->assertDatabaseCount('services', 0);
    }

    public function test_admin_can_update_a_service(): void
    {
        $service = Service::factory()->create([
            'name' => 'Hair Spa',
            'category' => 'Hair',
            'duration_minutes' => 60,
            'price' => 800,
        ]);

        $this->putJson("/api/admin/services/{$service->id}", [
            'name' => 'Premium Hair Spa',
            'category' => 'Spa',
            'duration_minutes' => 75,
            'price' => 950,
            'is_active' => true,
        ])
            ->assertOk()
            ->assertJsonPath('data.name', 'Premium Hair Spa')
            ->assertJsonPath('data.category', 'Spa')
            ->assertJsonPath('data.duration_minutes', 75)
            ->assertJsonPath('data.price', 950)
            ->assertJsonPath('data.price_formatted', '₹950')
            ->assertJsonPath('message', 'Service updated successfully.');

        $service->refresh();
        $this->assertSame('Premium Hair Spa', $service->name);
        $this->assertSame(950.0, $service->price);
    }

    public function test_admin_can_partially_update_service_price(): void
    {
        $service = Service::factory()->create(['name' => 'Hair Spa', 'price' => 800]);

        $this->patchJson("/api/admin/services/{$service->id}", ['price' => 999.5])
            ->assertOk()
            ->assertJsonPath('data.name', 'Hair Spa')
            ->assertJsonPath('data.price', 999.5)
            ->assertJsonPath('data.price_formatted', '₹999.50');

        $this->assertSame(999.5, $service->refresh()->price);
    }

    public function test_update_service_validates_input(): void
    {
        $service = Service::factory()->create();

        $this->putJson("/api/admin/services/{$service->id}", ['price' => -1])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['price']);

        $this->putJson("/api/admin/services/{$service->id}", ['duration_minutes' => 5000])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['duration_minutes']);
    }

    public function test_admin_can_toggle_service_active_status(): void
    {
        $service = Service::factory()->create(['is_active' => true]);

        $this->patchJson("/api/admin/services/{$service->id}/toggle")
            ->assertOk()
            ->assertJsonPath('data.is_active', false)
            ->assertJsonPath('message', 'Service deactivated.');

        $this->assertFalse($service->refresh()->is_active);

        $this->patchJson("/api/admin/services/{$service->id}/toggle")
            ->assertOk()
            ->assertJsonPath('data.is_active', true)
            ->assertJsonPath('message', 'Service activated.');

        $this->assertTrue($service->refresh()->is_active);
    }

    public function test_admin_can_delete_a_service_without_bookings(): void
    {
        $service = Service::factory()->create();

        $this->deleteJson("/api/admin/services/{$service->id}")
            ->assertOk()
            ->assertJsonPath('message', 'Service deleted successfully.');

        $this->assertDatabaseMissing('services', ['id' => $service->id]);
    }

    public function test_admin_cannot_delete_a_service_that_has_bookings(): void
    {
        $service = Service::factory()->create();
        Booking::factory()->for($service)->create();

        $this->deleteJson("/api/admin/services/{$service->id}")
            ->assertUnprocessable()
            ->assertJsonPath('message', 'This service has bookings and cannot be deleted. Deactivate it instead.');

        $this->assertDatabaseHas('services', ['id' => $service->id]);
    }
}
