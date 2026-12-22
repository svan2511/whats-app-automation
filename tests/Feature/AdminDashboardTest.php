<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Customer;
use App\Models\Service;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminDashboardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->create());
    }

    public function test_dashboard_returns_overview_stats_and_recent_bookings(): void
    {
        $facial = Service::factory()->create(['name' => 'Gold Facial', 'category' => 'Skin', 'price' => 1200, 'duration_minutes' => 60]);
        $haircut = Service::factory()->create(['name' => 'Haircut & Styling', 'category' => 'Hair', 'price' => 350, 'duration_minutes' => 45]);

        $priya = Customer::factory()->create(['name' => 'Priya Sharma', 'phone' => '919876543210']);
        $neha = Customer::factory()->create(['name' => 'Neha Verma', 'phone' => '919812345678']);

        Booking::factory()->for($priya)->for($facial)->confirmed()->create([
            'booking_code' => 'ABS-3001',
            'booking_date' => today()->toDateString(),
            'booking_time' => '10:00:00',
        ]);
        Booking::factory()->for($neha)->for($haircut)->pending()->create([
            'booking_code' => 'ABS-3002',
            'booking_date' => today()->toDateString(),
            'booking_time' => '11:00:00',
        ]);
        Booking::factory()->for($priya)->for($haircut)->completed()->create([
            'booking_code' => 'ABS-3003',
            'booking_date' => today()->addDay()->toDateString(),
            'booking_time' => '12:00:00',
        ]);
        Booking::factory()->for($neha)->for($haircut)->cancelled()->create([
            'booking_code' => 'ABS-3004',
            'booking_date' => today()->subDay()->toDateString(),
            'booking_time' => '13:00:00',
        ]);

        $response = $this->getJson('/api/admin/dashboard');

        $response->assertOk()
            ->assertJsonPath('stats.todays_bookings', 2)
            ->assertJsonPath('stats.pending_bookings', 1)
            ->assertJsonPath('stats.confirmed_bookings', 1)
            ->assertJsonPath('stats.completed_bookings', 1)
            ->assertJsonPath('stats.cancelled_bookings', 1)
            ->assertJsonPath('stats.total_bookings', 4)
            ->assertJsonPath('stats.total_revenue', 1550)
            ->assertJsonPath('stats.total_revenue_formatted', '₹1,550')
            ->assertJsonPath('stats.total_services', 2)
            ->assertJsonPath('stats.active_services', 2)
            ->assertJsonCount(4, 'recent_bookings');

        $latest = $response->json('recent_bookings.0');

        $this->assertSame('ABS-3004', $latest['booking_code']);
        $this->assertSame('cancelled', $latest['status']);
        $this->assertSame('Cancelled', $latest['status_label']);
        $this->assertSame('Neha Verma', $latest['customer']['name']);
        $this->assertSame('919812345678', $latest['customer']['phone']);
        $this->assertSame('Haircut & Styling', $latest['service']['name']);
        $this->assertSame(350, $latest['price']);
        $this->assertSame('₹350', $latest['price_formatted']);
        $this->assertSame(today()->subDay()->toDateString(), $latest['booking_date']);
        $this->assertSame('13:00', $latest['booking_time']);
        $this->assertSame('1:00 PM', $latest['booking_time_formatted']);
        $this->assertFalse($latest['reminder_sent']);
    }

    public function test_dashboard_returns_zeroed_stats_when_database_is_empty(): void
    {
        $this->getJson('/api/admin/dashboard')
            ->assertOk()
            ->assertJsonPath('stats.todays_bookings', 0)
            ->assertJsonPath('stats.pending_bookings', 0)
            ->assertJsonPath('stats.total_bookings', 0)
            ->assertJsonPath('stats.total_revenue', 0)
            ->assertJsonPath('stats.total_revenue_formatted', '₹0')
            ->assertJsonPath('stats.total_services', 0)
            ->assertJsonPath('stats.active_services', 0)
            ->assertJsonCount(0, 'recent_bookings');
    }

    public function test_dashboard_revenue_uses_decimal_formatting(): void
    {
        $service = Service::factory()->create(['price' => 350.50]);
        Booking::factory()->for($service)->confirmed()->create(['booking_date' => today()->toDateString()]);
        Booking::factory()->for($service)->pending()->create(['booking_date' => today()->toDateString()]);

        $this->getJson('/api/admin/dashboard')
            ->assertOk()
            ->assertJsonPath('stats.total_revenue', 350.5)
            ->assertJsonPath('stats.total_revenue_formatted', '₹350.50');
    }
}
