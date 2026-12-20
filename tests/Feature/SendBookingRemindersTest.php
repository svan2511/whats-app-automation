<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Customer;
use App\Models\Service;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SendBookingRemindersTest extends TestCase
{
    use RefreshDatabase;

    private int $whatsAppResponseStatus = 200;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-12-20 10:00:00'));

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

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_command_sends_reminder_for_booking_within_two_hours_and_marks_it_sent(): void
    {
        $customer = Customer::factory()->create(['name' => 'Priya Sharma', 'phone' => '919876543210']);
        $service = Service::factory()->create(['name' => 'Gold Facial']);

        $booking = Booking::factory()->for($customer)->for($service)->confirmed()->create([
            'booking_code' => 'ABS-5001',
            'booking_date' => today()->toDateString(),
            'booking_time' => '11:30:00',
            'reminder_sent' => false,
        ]);

        $this->artisan('bookings:send-reminders')->assertExitCode(0);

        $this->assertTrue($booking->refresh()->reminder_sent);

        Http::assertSentCount(1);
        Http::assertSent(function (ClientRequest $request): bool {
            $data = $request->data();
            $text = $data['text']['body'] ?? '';

            return $data['to'] === '919876543210'
                && $data['type'] === 'text'
                && str_contains($text, 'Appointment Reminder')
                && str_contains($text, 'Priya Sharma')
                && str_contains($text, 'ABS-5001')
                && str_contains($text, 'Gold Facial')
                && str_contains($text, 'today')
                && str_contains($text, '11:30 AM')
                && str_contains($text, (string) config('whatsapp.studio_address'));
        });
    }

    public function test_command_includes_bookings_starting_exactly_at_the_two_hour_boundary(): void
    {
        $booking = Booking::factory()->confirmed()->create([
            'booking_date' => today()->toDateString(),
            'booking_time' => '12:00:00',
            'reminder_sent' => false,
        ]);

        $this->artisan('bookings:send-reminders')->assertExitCode(0);

        $this->assertTrue($booking->refresh()->reminder_sent);
        Http::assertSentCount(1);
    }

    public function test_command_skips_bookings_outside_the_window_or_not_eligible(): void
    {
        $customer = Customer::factory()->create();
        $service = Service::factory()->create();

        $tooLate = Booking::factory()->for($customer)->for($service)->confirmed()->create([
            'booking_date' => today()->toDateString(),
            'booking_time' => '12:30:00',
            'reminder_sent' => false,
        ]);
        $pending = Booking::factory()->for($customer)->for($service)->pending()->create([
            'booking_date' => today()->toDateString(),
            'booking_time' => '11:00:00',
            'reminder_sent' => false,
        ]);
        $cancelled = Booking::factory()->for($customer)->for($service)->cancelled()->create([
            'booking_date' => today()->toDateString(),
            'booking_time' => '11:00:00',
            'reminder_sent' => false,
        ]);
        $completed = Booking::factory()->for($customer)->for($service)->completed()->create([
            'booking_date' => today()->toDateString(),
            'booking_time' => '11:00:00',
            'reminder_sent' => false,
        ]);
        $alreadySent = Booking::factory()->for($customer)->for($service)->confirmed()->create([
            'booking_date' => today()->toDateString(),
            'booking_time' => '11:00:00',
            'reminder_sent' => true,
        ]);
        $yesterday = Booking::factory()->for($customer)->for($service)->confirmed()->create([
            'booking_date' => today()->subDay()->toDateString(),
            'booking_time' => '11:00:00',
            'reminder_sent' => false,
        ]);
        $tomorrow = Booking::factory()->for($customer)->for($service)->confirmed()->create([
            'booking_date' => today()->addDay()->toDateString(),
            'booking_time' => '11:00:00',
            'reminder_sent' => false,
        ]);

        $this->artisan('bookings:send-reminders')
            ->expectsOutputToContain('No upcoming bookings need a reminder right now.')
            ->assertExitCode(0);

        Http::assertNothingSent();

        $this->assertFalse($tooLate->refresh()->reminder_sent);
        $this->assertFalse($pending->refresh()->reminder_sent);
        $this->assertFalse($cancelled->refresh()->reminder_sent);
        $this->assertFalse($completed->refresh()->reminder_sent);
        $this->assertTrue($alreadySent->refresh()->reminder_sent);
        $this->assertFalse($yesterday->refresh()->reminder_sent);
        $this->assertFalse($tomorrow->refresh()->reminder_sent);
    }

    public function test_command_does_not_mark_reminder_sent_when_whatsapp_request_fails(): void
    {
        $this->whatsAppResponseStatus = 401;

        $booking = Booking::factory()->confirmed()->create([
            'booking_date' => today()->toDateString(),
            'booking_time' => '11:00:00',
            'reminder_sent' => false,
        ]);

        $this->artisan('bookings:send-reminders')->assertExitCode(1);

        $this->assertFalse($booking->refresh()->reminder_sent);
        Http::assertSentCount(1);
    }

    public function test_command_marks_reminder_sent_in_dry_run_when_whatsapp_is_not_configured(): void
    {
        config([
            'whatsapp.access_token' => null,
            'whatsapp.phone_number_id' => null,
        ]);

        $booking = Booking::factory()->confirmed()->create([
            'booking_date' => today()->toDateString(),
            'booking_time' => '11:00:00',
            'reminder_sent' => false,
        ]);

        $this->artisan('bookings:send-reminders')
            ->expectsOutputToContain('dry-run')
            ->assertExitCode(0);

        $this->assertTrue($booking->refresh()->reminder_sent);
        Http::assertNothingSent();
    }

    public function test_command_handles_empty_schedule_gracefully(): void
    {
        $this->artisan('bookings:send-reminders')
            ->expectsOutputToContain('No upcoming bookings need a reminder right now.')
            ->assertExitCode(0);

        Http::assertNothingSent();
    }
}
