<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\Service;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AdminBookingTest extends TestCase
{
    use RefreshDatabase;

    private int $whatsAppResponseStatus = 200;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->create());

        config([
            'whatsapp.api_version' => 'v21.0',
            'whatsapp.phone_number_id' => '1234567890',
            'whatsapp.access_token' => 'test-access-token',
        ]);

        Http::fake(function (ClientRequest $request) {
            if ($this->whatsAppResponseStatus >= 400) {
                return Http::response([
                    'error' => ['message' => 'Mocked API failure'],
                ], $this->whatsAppResponseStatus);
            }

            return Http::response([
                'messaging_product' => 'whatsapp',
                'messages' => [['id' => 'wamid.outgoing']],
            ], 200);
        });
    }

    public function test_bookings_index_returns_paginated_bookings_ordered_by_date_and_time(): void
    {
        $service = Service::factory()->create(['name' => 'Gold Facial', 'price' => 1200]);
        $customer = Customer::factory()->create(['name' => 'Priya Sharma', 'phone' => '919876543210']);

        Booking::factory()->for($customer)->for($service)->confirmed()->create([
            'booking_code' => 'ABS-4101',
            'booking_date' => today()->addDay()->toDateString(),
            'booking_time' => '10:00:00',
        ]);
        Booking::factory()->for($customer)->for($service)->pending()->create([
            'booking_code' => 'ABS-4102',
            'booking_date' => today()->toDateString(),
            'booking_time' => '15:00:00',
        ]);

        $this->getJson('/api/admin/bookings')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('data.0.booking_code', 'ABS-4101')
            ->assertJsonPath('data.1.booking_code', 'ABS-4102')
            ->assertJsonPath('data.0.customer.name', 'Priya Sharma')
            ->assertJsonPath('data.0.service.name', 'Gold Facial')
            ->assertJsonPath('data.0.status', 'confirmed')
            ->assertJsonPath('data.0.booking_time_formatted', '10:00 AM')
            ->assertJsonPath('data.0.price', 1200)
            ->assertJsonPath('data.0.price_formatted', '₹1,200');
    }

    public function test_bookings_index_respects_per_page_parameter(): void
    {
        Booking::factory()->count(3)->create();

        $this->getJson('/api/admin/bookings?per_page=2')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('meta.per_page', 2)
            ->assertJsonPath('meta.last_page', 2);
    }

    public function test_bookings_index_filters_by_status_date_and_search(): void
    {
        $facial = Service::factory()->create(['name' => 'Gold Facial']);
        $spa = Service::factory()->create(['name' => 'Hair Spa']);
        $priya = Customer::factory()->create(['name' => 'Priya Sharma', 'phone' => '919876543210']);
        $rahul = Customer::factory()->create(['name' => 'Rahul Mehta', 'phone' => '919800000001']);

        Booking::factory()->for($priya)->for($facial)->confirmed()->create([
            'booking_code' => 'ABS-7777',
            'booking_date' => today()->toDateString(),
            'booking_time' => '10:00:00',
        ]);
        Booking::factory()->for($rahul)->for($spa)->pending()->create([
            'booking_code' => 'ABS-8888',
            'booking_date' => today()->addDay()->toDateString(),
            'booking_time' => '11:00:00',
        ]);

        $this->getJson('/api/admin/bookings?status=pending')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.booking_code', 'ABS-8888');

        $this->getJson('/api/admin/bookings?date='.today()->toDateString())
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.booking_code', 'ABS-7777');

        foreach (['ABS-7777', 'Priya', '9876543210', 'Gold Facial', 'abs-7777', 'priya', 'gold facial'] as $search) {
            $this->getJson('/api/admin/bookings?'.http_build_query(['search' => $search]))
                ->assertOk()
                ->assertJsonCount(1, 'data')
                ->assertJsonPath('data.0.booking_code', 'ABS-7777');
        }

        $this->getJson('/api/admin/bookings?'.http_build_query(['search' => 'No Matching Booking']))
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_bookings_index_validates_filter_parameters(): void
    {
        $this->getJson('/api/admin/bookings?status=invalid')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('status');

        $this->getJson('/api/admin/bookings?date=20-12-2026')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('date');

        $this->getJson('/api/admin/bookings?per_page=0')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('per_page');
    }

    public function test_admin_can_confirm_pending_booking_and_customer_receives_notification(): void
    {
        $booking = $this->makeBooking(BookingStatus::Pending, 'ABS-4001');

        $this->postJson("/api/admin/bookings/{$booking->id}/status", ['status' => 'confirmed'])
            ->assertOk()
            ->assertJsonPath('data.status', 'confirmed')
            ->assertJsonPath('data.status_label', 'Confirmed')
            ->assertJsonPath('message', 'Booking ABS-4001 marked as Confirmed.')
            ->assertJsonPath('notification_status', 'sent');

        $this->assertSame(BookingStatus::Confirmed, $booking->refresh()->status);

        Http::assertSent(function (ClientRequest $request): bool {
            $data = $request->data();
            $text = $data['text']['body'] ?? '';

            return $data['to'] === '919876543210'
                && $data['type'] === 'text'
                && str_contains($text, 'Booking Confirmed')
                && str_contains($text, 'Hi Priya Sharma,')
                && str_contains($text, 'ABS-4001')
                && str_contains($text, 'Gold Facial')
                && str_contains($text, 'confirmed for')
                && str_contains($text, '11:00 AM')
                && str_contains($text, (string) config('whatsapp.studio_address'));
        });
    }

    public function test_admin_can_cancel_confirmed_booking_and_customer_receives_notification(): void
    {
        $booking = $this->makeBooking(BookingStatus::Confirmed, 'ABS-4002');

        $this->postJson("/api/admin/bookings/{$booking->id}/status", ['status' => 'cancelled'])
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled')
            ->assertJsonPath('message', 'Booking ABS-4002 marked as Cancelled.')
            ->assertJsonPath('notification_status', 'sent');

        $this->assertSame(BookingStatus::Cancelled, $booking->refresh()->status);

        Http::assertSent(function (ClientRequest $request): bool {
            $text = $request->data()['text']['body'] ?? '';

            return str_contains($text, 'Booking Cancelled')
                && str_contains($text, 'ABS-4002')
                && str_contains($text, 'has been cancelled')
                && str_contains($text, '*BOOK*');
        });
    }

    public function test_admin_can_mark_booking_completed_without_sending_notification(): void
    {
        $booking = $this->makeBooking(BookingStatus::Confirmed, 'ABS-4003');

        $this->postJson("/api/admin/bookings/{$booking->id}/status", ['status' => 'completed'])
            ->assertOk()
            ->assertJsonPath('data.status', 'completed')
            ->assertJsonPath('notification_status', 'not_required');

        $this->assertSame(BookingStatus::Completed, $booking->refresh()->status);
        Http::assertNothingSent();
    }

    public function test_setting_same_confirmed_status_does_not_resend_notification(): void
    {
        $booking = $this->makeBooking(BookingStatus::Confirmed, 'ABS-4004');

        $this->postJson("/api/admin/bookings/{$booking->id}/status", ['status' => 'confirmed'])
            ->assertOk()
            ->assertJsonPath('data.status', 'confirmed')
            ->assertJsonPath('notification_status', 'not_required');

        Http::assertNothingSent();
    }

    public function test_notification_is_skipped_when_whatsapp_credentials_are_missing(): void
    {
        config([
            'whatsapp.access_token' => null,
            'whatsapp.phone_number_id' => null,
        ]);

        $booking = $this->makeBooking(BookingStatus::Pending, 'ABS-4005');

        $this->postJson("/api/admin/bookings/{$booking->id}/status", ['status' => 'confirmed'])
            ->assertOk()
            ->assertJsonPath('data.status', 'confirmed')
            ->assertJsonPath('notification_status', 'skipped');

        $this->assertSame(BookingStatus::Confirmed, $booking->refresh()->status);
        Http::assertNothingSent();
    }

    public function test_notification_failure_is_reported_but_status_is_still_updated(): void
    {
        $this->whatsAppResponseStatus = 500;

        $booking = $this->makeBooking(BookingStatus::Pending, 'ABS-4006');

        $this->postJson("/api/admin/bookings/{$booking->id}/status", ['status' => 'confirmed'])
            ->assertOk()
            ->assertJsonPath('data.status', 'confirmed')
            ->assertJsonPath('notification_status', 'failed');

        $this->assertSame(BookingStatus::Confirmed, $booking->refresh()->status);
    }

    public function test_status_update_rejects_invalid_statuses(): void
    {
        $booking = $this->makeBooking(BookingStatus::Pending, 'ABS-4007');

        foreach (['pending', 'anything', ''] as $invalidStatus) {
            $this->postJson("/api/admin/bookings/{$booking->id}/status", ['status' => $invalidStatus])
                ->assertUnprocessable()
                ->assertJsonValidationErrors('status');
        }

        $this->postJson("/api/admin/bookings/{$booking->id}/status", [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('status');

        $this->assertSame(BookingStatus::Pending, $booking->refresh()->status);
        Http::assertNothingSent();
    }

    public function test_status_update_returns_not_found_for_unknown_booking(): void
    {
        $this->postJson('/api/admin/bookings/999999/status', ['status' => 'confirmed'])
            ->assertNotFound();
    }

    private function makeBooking(BookingStatus $status, string $code): Booking
    {
        $service = Service::factory()->create(['name' => 'Gold Facial', 'price' => 1200]);
        $customer = Customer::factory()->create(['name' => 'Priya Sharma', 'phone' => '919876543210']);

        return Booking::factory()->for($customer)->for($service)->create([
            'booking_code' => $code,
            'booking_date' => today()->toDateString(),
            'booking_time' => '11:00:00',
            'status' => $status,
            'reminder_sent' => false,
        ]);
    }
}
