<?php

namespace Tests\Feature;

use App\Enums\BotStep;
use App\Models\Service;
use App\Models\WhatsappSession;
use App\Services\SalonBotService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class DirectBookingModeTest extends TestCase
{
    use RefreshDatabase;

    private const PHONE = '919876543210';

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-12-20 09:00:00'));

        config([
            'whatsapp.api_version' => 'v21.0',
            'whatsapp.phone_number_id' => '1234567890',
            'whatsapp.access_token' => 'test-access-token',
            'whatsapp.flow_id' => null,
            'whatsapp.flow_screen' => 'BOOKING',
            'whatsapp.flow_cta' => 'Book Appointment',
            'whatsapp.flow_mode' => 'published',
            'whatsapp.booking_days_ahead' => 2,
            'whatsapp.admin_phone' => null,
            'whatsapp.booking_mode' => 'direct',
            'whatsapp.direct_service_name' => 'General Consultation',
            'whatsapp.direct_service_category' => 'Appointment',
            'whatsapp.direct_service_duration_minutes' => 30,
            'whatsapp.direct_service_price' => 0,
        ]);

        Http::fake(fn () => Http::response([
            'messaging_product' => 'whatsapp',
            'messages' => [['id' => 'wamid.outgoing']],
        ], 200));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_welcome_menu_hides_service_menu_button_in_direct_mode(): void
    {
        $this->bot()->handleMessage(self::PHONE, 'Hi');

        $message = $this->lastSentMessage();
        $this->assertSame('interactive', $message['type']);
        $this->assertSame('button', $message['interactive']['type']);

        $body = $message['interactive']['body']['text'];
        $this->assertStringContainsString('Welcome to Amarpali Beauty Studio', $body);
        $this->assertStringNotContainsString('explore our services', $body);
        $this->assertStringContainsString('Book your appointment', $body);

        $buttons = array_column($message['interactive']['action']['buttons'], 'reply');
        $this->assertSame(['btn_book', 'btn_my_bookings'], array_column($buttons, 'id'));
        $this->assertSame(['📅 Book Appointment', '📋 My Bookings'], array_column($buttons, 'title'));
    }

    public function test_book_button_skips_service_selection_and_creates_default_service(): void
    {
        $this->assertDatabaseCount('services', 0);

        $this->bot()->handleMessage(self::PHONE, null, 'btn_book');

        $message = $this->lastSentMessage();
        $this->assertSame('button', $message['interactive']['type']);

        $buttons = array_column($message['interactive']['action']['buttons'], 'reply');
        $this->assertSame([
            ['id' => 'date_2026-12-20', 'title' => '🌞 Today, 20 Dec'],
            ['id' => 'date_2026-12-21', 'title' => '⛅ Tomorrow, 21 Dec'],
            ['id' => 'date_2026-12-22', 'title' => '⏩ Day After, 22 Dec'],
        ], $buttons);

        $service = Service::query()->sole();
        $this->assertSame('General Consultation', $service->name);
        $this->assertSame('Appointment', $service->category);
        $this->assertSame(30, $service->duration_minutes);
        $this->assertSame(0.0, $service->price);
        $this->assertTrue($service->is_active);

        $session = $this->botSession(self::PHONE);
        $this->assertSame(BotStep::SelectingDate, $session->current_step);
        $this->assertSame(['service_id' => $service->id], $session->payload);
    }

    public function test_direct_mode_booking_uses_configured_default_service_and_ignores_flow(): void
    {
        config([
            'whatsapp.flow_id' => 'flow_123456',
            'whatsapp.direct_service_name' => 'Clinic Visit',
            'whatsapp.direct_service_category' => 'Consultation',
            'whatsapp.direct_service_duration_minutes' => 15,
            'whatsapp.direct_service_price' => 500,
        ]);

        $tomorrow = today()->addDay()->toDateString();

        $this->bot()->handleMessage(self::PHONE, 'Hi');
        $this->bot()->handleMessage(self::PHONE, null, 'btn_book');

        $dateMessage = $this->lastSentMessage();
        $this->assertSame('button', $dateMessage['interactive']['type']);
        $dateButtons = array_column($dateMessage['interactive']['action']['buttons'], 'reply');
        $this->assertSame('date_2026-12-20', $dateButtons[0]['id']);

        $this->bot()->handleMessage(self::PHONE, null, 'date_'.$tomorrow);

        $timeMessage = $this->lastSentMessage();
        $this->assertSame('list', $timeMessage['interactive']['type']);
        $rows = $timeMessage['interactive']['action']['sections'][0]['rows'];
        $this->assertSame('time_10:00', $rows[0]['id']);
        $this->assertSame('Clinic Visit • 15 min', $rows[0]['description']);

        $this->bot()->handleMessage(self::PHONE, null, 'time_11:00');

        $namePrompt = $this->lastSentMessage();
        $this->assertSame('text', $namePrompt['type']);
        $body = $namePrompt['text']['body'];
        $this->assertStringContainsString('Clinic Visit', $body);
        $this->assertStringContainsString('11:00 AM', $body);
        $this->assertStringContainsString('₹500', $body);
        $this->assertStringContainsString('Please reply with your full name to confirm.', $body);
        $this->assertSame(BotStep::EnteringName, $this->botSession(self::PHONE)->current_step);

        $this->bot()->handleMessage(self::PHONE, 'Anjali Gupta');

        $confirmation = $this->lastSentMessage();
        $this->assertSame('interactive', $confirmation['type']);
        $this->assertSame('button', $confirmation['interactive']['type']);
        $body = $confirmation['interactive']['body']['text'];
        $this->assertStringContainsString('Booking Confirmed', $body);
        $this->assertStringContainsString('ABS-1001', $body);
        $this->assertStringContainsString('Clinic Visit', $body);
        $this->assertStringContainsString('11:00 AM', $body);
        $this->assertStringContainsString('₹500', $body);

        $service = Service::query()->sole();
        $this->assertSame('Clinic Visit', $service->name);
        $this->assertSame('Consultation', $service->category);
        $this->assertSame(15, $service->duration_minutes);
        $this->assertSame(500.0, $service->price);
        $this->assertTrue($service->is_active);

        $this->assertDatabaseHas('bookings', [
            'booking_code' => 'ABS-1001',
            'service_id' => $service->id,
            'booking_date' => $tomorrow,
            'booking_time' => '11:00:00',
            'status' => 'confirmed',
        ]);
        $this->assertSame(BotStep::Idle, $this->botSession(self::PHONE)->current_step);
    }

    public function test_btn_services_in_direct_mode_redirects_to_date_selection(): void
    {
        $this->bot()->handleMessage(self::PHONE, null, 'btn_services');

        $messages = $this->sentMessages();
        $this->assertCount(2, $messages);
        $this->assertSame('text', $messages[0]['type']);
        $this->assertStringContainsString('No service selection needed!', $messages[0]['text']['body']);
        $this->assertSame('button', $messages[1]['interactive']['type']);

        $buttons = array_column($messages[1]['interactive']['action']['buttons'], 'reply');
        $this->assertSame('date_2026-12-20', $buttons[0]['id']);

        $service = Service::query()->sole();
        $session = $this->botSession(self::PHONE);
        $this->assertSame(BotStep::SelectingDate, $session->current_step);
        $this->assertSame(['service_id' => $service->id], $session->payload);
    }

    public function test_direct_mode_reactivates_inactive_default_service_instead_of_duplicating(): void
    {
        $service = Service::factory()->inactive()->create([
            'name' => 'General Consultation',
            'category' => 'Old Category',
            'duration_minutes' => 45,
            'price' => 100,
        ]);

        $this->bot()->handleMessage(self::PHONE, null, 'btn_book');

        $this->assertDatabaseCount('services', 1);

        $service->refresh();
        $this->assertTrue($service->is_active);
        $this->assertSame('Old Category', $service->category);
        $this->assertSame(45, $service->duration_minutes);

        $this->assertSame(['service_id' => $service->id], $this->botSession(self::PHONE)->payload);
    }

    public function test_direct_mode_ignores_flow_responses_and_restarts_date_selection(): void
    {
        config(['whatsapp.flow_id' => 'flow_123456']);

        $this->bot()->handleIncomingMessage([
            'from' => self::PHONE,
            'id' => 'wamid.flow',
            'timestamp' => (string) now()->timestamp,
            'type' => 'interactive',
            'interactive' => [
                'type' => 'nfm_reply',
                'nfm_reply' => [
                    'name' => 'flow',
                    'body' => 'Sent',
                    'response_json' => json_encode([
                        'flow_token' => 'stale-token',
                        'service_id' => 'svc_1',
                        'booking_date' => today()->addDay()->toDateString(),
                    ]),
                ],
            ],
        ]);

        $message = $this->lastSentMessage();
        $this->assertSame('button', $message['interactive']['type']);
        $this->assertSame('date_2026-12-20', $message['interactive']['action']['buttons'][0]['reply']['id']);

        $session = $this->botSession(self::PHONE);
        $this->assertSame(BotStep::SelectingDate, $session->current_step);
        $this->assertArrayNotHasKey('flow_token', $session->payload);
        $this->assertDatabaseCount('bookings', 0);
    }

    private function bot(): SalonBotService
    {
        return app(SalonBotService::class);
    }

    private function botSession(string $phone): WhatsappSession
    {
        return WhatsappSession::query()->where('phone', $phone)->firstOrFail();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function sentMessages(): array
    {
        return Http::recorded()
            ->map(fn (array $pair): array => $pair[0]->data())
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function lastSentMessage(): array
    {
        $messages = $this->sentMessages();
        $this->assertNotEmpty($messages, 'Expected at least one WhatsApp message to be sent.');

        return $messages[array_key_last($messages)];
    }
}
