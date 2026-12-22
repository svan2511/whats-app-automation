<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Enums\BotStep;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\Service;
use App\Models\WhatsappSession;
use App\Services\SalonBotService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SalonBotFlowTest extends TestCase
{
    use RefreshDatabase;

    private const PHONE = '919876543210';

    private bool $failWhatsAppRequests = false;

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
            'whatsapp.booking_mode' => 'service',
            'whatsapp.admin_phone' => null,
        ]);

        Http::fake(function () {
            if ($this->failWhatsAppRequests) {
                return Http::response([
                    'error' => ['message' => 'Blocked by Integrity', 'code' => 139000],
                ], 400);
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

    public function test_greeting_sends_welcome_menu_with_three_buttons(): void
    {
        $this->bot()->handleMessage('98765 43210', 'Hi!');

        $message = $this->lastSentMessage();

        $this->assertSame('interactive', $message['type']);
        $this->assertSame('button', $message['interactive']['type']);
        $this->assertStringContainsString('Welcome to Amarpali Beauty Studio', $message['interactive']['body']['text']);

        $buttons = array_column($message['interactive']['action']['buttons'], 'reply');
        $this->assertSame(['btn_book', 'btn_services', 'btn_my_bookings'], array_column($buttons, 'id'));
        $this->assertSame(['📅 Book Appointment', '💎 Service Menu', '📋 My Bookings'], array_column($buttons, 'title'));

        $session = $this->botSession(self::PHONE);
        $this->assertSame(BotStep::Idle, $session->current_step);
        $this->assertSame([], $session->payload);
        $this->assertNotNull($session->last_interaction_at);
    }

    public function test_services_and_prices_lists_active_services_grouped_by_category(): void
    {
        Service::factory()->create(['name' => 'Haircut & Styling', 'category' => 'Hair', 'duration_minutes' => 45, 'price' => 350]);
        Service::factory()->create(['name' => 'Gold Facial', 'category' => 'Skin', 'duration_minutes' => 60, 'price' => 1200]);
        Service::factory()->create(['name' => 'Manicure & Pedicure', 'category' => 'Spa', 'duration_minutes' => 60, 'price' => 700]);
        Service::factory()->inactive()->create(['name' => 'Bridal Makeup Trial', 'category' => 'Makeup', 'duration_minutes' => 90, 'price' => 2500]);

        $this->bot()->handleMessage(self::PHONE, null, 'btn_services');

        $messages = $this->sentMessages();
        $this->assertCount(2, $messages);

        $pricesText = $messages[0]['text']['body'];

        $this->assertStringContainsString('*Services & Prices*', $pricesText);
        $this->assertStringContainsString("💇‍♀️ *Hair*\n• Haircut & Styling — ₹350 • 🕒 45 min", $pricesText);
        $this->assertStringContainsString("✨ *Skin*\n• Gold Facial — ₹1,200 • 🕒 60 min", $pricesText);
        $this->assertStringContainsString("🌿 *Spa*\n• Manicure & Pedicure — ₹700 • 🕒 60 min", $pricesText);
        $this->assertStringNotContainsString('Bridal Makeup Trial', $pricesText);
        $this->assertStringContainsString('Reply *BOOK*', $pricesText);

        $followUp = $messages[1];
        $this->assertSame('interactive', $followUp['type']);
        $this->assertSame('button', $followUp['interactive']['type']);
        $buttons = array_column($followUp['interactive']['action']['buttons'], 'reply');
        $this->assertSame([['id' => 'btn_book', 'title' => '📅 Book Now']], $buttons);

        $this->assertSame(BotStep::Idle, $this->botSession(self::PHONE)->current_step);
    }

    public function test_book_button_sends_service_list_and_sets_selecting_service_step(): void
    {
        $haircut = Service::factory()->create(['name' => 'Haircut & Styling', 'category' => 'Hair', 'duration_minutes' => 45, 'price' => 350]);
        $facial = Service::factory()->create(['name' => 'Gold Facial', 'category' => 'Skin', 'duration_minutes' => 60, 'price' => 1200]);
        Service::factory()->inactive()->create(['name' => 'Hidden Service', 'category' => 'Spa', 'duration_minutes' => 30, 'price' => 100]);

        $this->bot()->handleMessage(self::PHONE, null, 'btn_book');

        $message = $this->lastSentMessage();
        $this->assertSame('interactive', $message['type']);
        $this->assertSame('list', $message['interactive']['type']);
        $this->assertSame('✨ Select Service', $message['interactive']['action']['button']);

        $sections = $message['interactive']['action']['sections'];
        $this->assertCount(2, $sections);
        $this->assertSame('💇‍♀️ Hair', $sections[0]['title']);
        $this->assertSame([
            'id' => 'svc_'.$haircut->id,
            'title' => 'Haircut & Styling',
            'description' => '₹350 • 🕒 45 min',
        ], $sections[0]['rows'][0]);
        $this->assertSame('✨ Skin', $sections[1]['title']);
        $this->assertSame('svc_'.$facial->id, $sections[1]['rows'][0]['id']);

        $session = $this->botSession(self::PHONE);
        $this->assertSame(BotStep::SelectingService, $session->current_step);
        $this->assertSame([], $session->payload);
    }

    public function test_selecting_a_service_sends_three_date_buttons(): void
    {
        $service = Service::factory()->create();

        $this->bot()->handleMessage(self::PHONE, null, 'btn_book');
        $this->bot()->handleMessage(self::PHONE, null, 'svc_'.$service->id);

        $message = $this->lastSentMessage();
        $this->assertSame('interactive', $message['type']);
        $this->assertSame('button', $message['interactive']['type']);

        $buttons = array_column($message['interactive']['action']['buttons'], 'reply');

        $this->assertSame([
            'id' => 'date_2026-12-20',
            'title' => '🌞 Today, 20 Dec',
        ], $buttons[0]);
        $this->assertSame([
            'id' => 'date_2026-12-21',
            'title' => '⛅ Tomorrow, 21 Dec',
        ], $buttons[1]);
        $this->assertSame([
            'id' => 'date_2026-12-22',
            'title' => '⏩ Day After, 22 Dec',
        ], $buttons[2]);

        $session = $this->botSession(self::PHONE);
        $this->assertSame(BotStep::SelectingDate, $session->current_step);
        $this->assertSame(['service_id' => $service->id], $session->payload);
    }

    public function test_time_slots_exclude_pending_and_confirmed_bookings_only(): void
    {
        $service = Service::factory()->create(['name' => 'Gold Facial', 'duration_minutes' => 60, 'price' => 1200]);
        $date = today()->addDay()->toDateString();

        $customer = Customer::factory()->create();

        Booking::factory()->for($customer)->for($service)->confirmed()->create(['booking_date' => $date, 'booking_time' => '11:00:00']);
        Booking::factory()->for($customer)->for($service)->pending()->create(['booking_date' => $date, 'booking_time' => '15:00:00']);
        Booking::factory()->for($customer)->for($service)->cancelled()->create(['booking_date' => $date, 'booking_time' => '16:00:00']);
        Booking::factory()->for($customer)->for($service)->completed()->create(['booking_date' => $date, 'booking_time' => '17:00:00']);

        $this->bot()->handleMessage(self::PHONE, null, 'btn_book');
        $this->bot()->handleMessage(self::PHONE, null, 'svc_'.$service->id);
        $this->bot()->handleMessage(self::PHONE, null, 'date_'.$date);

        $message = $this->lastSentMessage();
        $this->assertSame('list', $message['interactive']['type']);
        $this->assertStringContainsString('Available slots for', $message['interactive']['body']['text']);

        $rows = $message['interactive']['action']['sections'][0]['rows'];
        $rowIds = array_column($rows, 'id');

        $this->assertSame([
            'time_10:00',
            'time_12:00',
            'time_13:00',
            'time_14:00',
            'time_16:00',
            'time_17:00',
            'time_18:00',
            'time_19:00',
        ], $rowIds);

        $this->assertSame('🕙 10:00 AM', $rows[0]['title']);
        $this->assertSame('Gold Facial • 60 min', $rows[0]['description']);
        $this->assertSame('🕖 7:00 PM', $rows[array_key_last($rows)]['title']);

        $session = $this->botSession(self::PHONE);
        $this->assertSame(BotStep::SelectingTime, $session->current_step);
        $this->assertSame($date, $session->payload['date']);
    }

    public function test_new_customer_full_booking_flow_asks_name_then_confirms_booking(): void
    {
        $service = Service::factory()->create([
            'name' => 'Gold Facial',
            'category' => 'Skin',
            'duration_minutes' => 60,
            'price' => 1200,
        ]);
        $tomorrow = today()->addDay()->toDateString();

        $this->bot()->handleMessage(self::PHONE, 'Hi');
        $this->bot()->handleMessage(self::PHONE, null, 'btn_book');
        $this->bot()->handleMessage(self::PHONE, null, 'svc_'.$service->id);
        $this->bot()->handleMessage(self::PHONE, null, 'date_'.$tomorrow);
        $this->bot()->handleMessage(self::PHONE, null, 'time_11:00');

        $namePrompt = $this->lastSentMessage();
        $this->assertSame('text', $namePrompt['type']);
        $this->assertStringContainsString('Gold Facial', $namePrompt['text']['body']);
        $this->assertStringContainsString('11:00 AM', $namePrompt['text']['body']);
        $this->assertStringContainsString('₹1,200', $namePrompt['text']['body']);
        $this->assertStringContainsString('Please reply with your full name to confirm.', $namePrompt['text']['body']);

        $session = $this->botSession(self::PHONE);
        $this->assertSame(BotStep::EnteringName, $session->current_step);
        $this->assertSame([
            'service_id' => $service->id,
            'date' => $tomorrow,
            'time' => '11:00:00',
        ], $session->payload);

        $this->bot()->handleMessage(self::PHONE, '  Anjali   Gupta ');

        $confirmation = $this->lastSentMessage();
        $this->assertSame('interactive', $confirmation['type']);
        $this->assertSame('button', $confirmation['interactive']['type']);
        $body = $confirmation['interactive']['body']['text'];
        $this->assertStringContainsString('Booking Confirmed', $body);
        $this->assertStringContainsString('ABS-1001', $body);
        $this->assertStringContainsString('Gold Facial', $body);
        $this->assertStringContainsString(today()->addDay()->format('D, d M Y'), $body);
        $this->assertStringContainsString('11:00 AM', $body);
        $this->assertStringContainsString('₹1,200', $body);
        $this->assertStringContainsString((string) config('whatsapp.studio_address'), $body);

        $confirmationButtons = array_column($confirmation['interactive']['action']['buttons'], 'reply');
        $this->assertSame(['btn_book', 'btn_my_bookings'], array_column($confirmationButtons, 'id'));

        $customer = Customer::query()->firstWhere('phone', self::PHONE);
        $this->assertNotNull($customer);
        $this->assertSame('Anjali Gupta', $customer->name);

        $this->assertDatabaseHas('bookings', [
            'booking_code' => 'ABS-1001',
            'customer_id' => $customer->id,
            'service_id' => $service->id,
            'booking_date' => $tomorrow,
            'booking_time' => '11:00:00',
            'status' => 'confirmed',
            'reminder_sent' => false,
        ]);

        $session->refresh();
        $this->assertSame(BotStep::Idle, $session->current_step);
        $this->assertSame([], $session->payload);
    }

    public function test_new_booking_sends_admin_alert_with_today_counts(): void
    {
        config(['whatsapp.admin_phone' => '98765 00000, 919812345678, 9876500000']);

        $service = Service::factory()->create([
            'name' => 'Gold Facial',
            'category' => 'Skin',
            'duration_minutes' => 60,
            'price' => 1200,
        ]);
        $otherService = Service::factory()->create(['name' => 'Haircut', 'category' => 'Hair']);

        Booking::factory()->for(Customer::factory()->create(['phone' => '919000000001']))->for($otherService)->confirmed()->create([
            'booking_code' => 'ABS-2001',
            'booking_date' => today()->toDateString(),
            'booking_time' => '15:00:00',
        ]);
        Booking::factory()->for(Customer::factory()->create(['phone' => '919000000002']))->for($otherService)->confirmed()->create([
            'booking_code' => 'ABS-2002',
            'booking_date' => today()->addDay()->toDateString(),
            'booking_time' => '16:00:00',
        ]);
        Booking::factory()->for(Customer::factory()->create(['phone' => '919000000003']))->for($otherService)->cancelled()->create([
            'booking_code' => 'ABS-2003',
            'booking_date' => today()->toDateString(),
            'booking_time' => '17:00:00',
        ]);

        $this->bot()->handleMessage(self::PHONE, 'Hi');
        $this->bot()->handleMessage(self::PHONE, null, 'btn_book');
        $this->bot()->handleMessage(self::PHONE, null, 'svc_'.$service->id);
        $this->bot()->handleMessage(self::PHONE, null, 'date_'.today()->toDateString());
        $this->bot()->handleMessage(self::PHONE, null, 'time_10:00');
        $this->bot()->handleMessage(self::PHONE, 'Anjali Gupta');

        $booking = Booking::query()
            ->whereHas('customer', fn ($query) => $query->where('phone', self::PHONE))
            ->firstOrFail();

        $adminMessages = array_values(array_filter(
            $this->sentMessages(),
            fn (array $message): bool => in_array($message['to'], ['919876500000', '919812345678'], true),
        ));

        $this->assertCount(2, $adminMessages);
        $this->assertSame(['919876500000', '919812345678'], array_column($adminMessages, 'to'));

        foreach ($adminMessages as $message) {
            $this->assertSame('text', $message['type']);
            $body = $message['text']['body'];

            $this->assertStringContainsString('New Booking Alert', $body);
            $this->assertStringContainsString('Anjali Gupta', $body);
            $this->assertStringContainsString(self::PHONE, $body);
            $this->assertStringContainsString('Gold Facial', $body);
            $this->assertStringContainsString(today()->format('D, d M Y'), $body);
            $this->assertStringContainsString('10:00 AM', $body);
            $this->assertStringContainsString($booking->booking_code, $body);
            $this->assertStringContainsString('₹1,200', $body);
            $this->assertStringContainsString("Today's Appointments:* 2", $body);
            $this->assertStringContainsString('Booked Today:* 3', $body);
        }
    }

    public function test_admin_alert_is_skipped_when_admin_phone_is_not_configured(): void
    {
        config(['whatsapp.admin_phone' => null]);

        $service = Service::factory()->create(['name' => 'Hair Spa', 'duration_minutes' => 60, 'price' => 800]);
        Customer::factory()->create(['name' => 'Priya Sharma', 'phone' => self::PHONE]);

        $this->bot()->handleMessage(self::PHONE, null, 'btn_book');
        $this->bot()->handleMessage(self::PHONE, null, 'svc_'.$service->id);
        $this->bot()->handleMessage(self::PHONE, null, 'date_'.today()->toDateString());
        $this->bot()->handleMessage(self::PHONE, null, 'time_10:00');

        $messages = $this->sentMessages();
        $this->assertNotEmpty($messages);

        foreach ($messages as $message) {
            $this->assertSame(self::PHONE, $message['to']);
        }

        $this->assertDatabaseHas('bookings', ['service_id' => $service->id, 'booking_time' => '10:00:00']);
    }

    public function test_admin_number_cannot_use_the_booking_bot(): void
    {
        config(['whatsapp.admin_phone' => '919812345678']);

        $this->bot()->handleIncomingMessage($this->textMessage('Hi', '919812345678'));
        $this->bot()->handleIncomingMessage($this->interactiveMessage('button_reply', 'btn_book', 'Book Appointment', '919812345678'));

        $messages = $this->sentMessages();
        $this->assertCount(2, $messages);

        foreach ($messages as $message) {
            $this->assertSame('919812345678', $message['to']);
            $this->assertSame('text', $message['type']);
            $this->assertStringContainsString('Studio Admin Number', $message['text']['body']);
            $this->assertStringContainsString('cannot make bookings', $message['text']['body']);
        }

        $this->assertDatabaseCount('whatsapp_sessions', 0);
        $this->assertDatabaseCount('bookings', 0);
    }

    public function test_admin_number_cannot_submit_a_booking_flow_response(): void
    {
        config(['whatsapp.admin_phone' => '919812345678']);

        $service = Service::factory()->create();

        $this->bot()->handleIncomingMessage([
            'from' => '919812345678',
            'id' => 'wamid.admin.flow',
            'timestamp' => (string) now()->timestamp,
            'type' => 'interactive',
            'interactive' => [
                'type' => 'nfm_reply',
                'nfm_reply' => [
                    'name' => 'flow',
                    'body' => 'Sent',
                    'response_json' => json_encode([
                        'flow_token' => 'admin-token',
                        'service_id' => 'svc_'.$service->id,
                        'booking_date' => today()->toDateString(),
                    ]),
                ],
            ],
        ]);

        $message = $this->lastSentMessage();
        $this->assertSame('text', $message['type']);
        $this->assertStringContainsString('Studio Admin Number', $message['text']['body']);

        $this->assertDatabaseCount('whatsapp_sessions', 0);
        $this->assertDatabaseCount('bookings', 0);
    }

    public function test_existing_customer_skips_name_prompt_and_booking_code_increments(): void
    {
        $service = Service::factory()->create(['name' => 'Hair Spa', 'duration_minutes' => 60, 'price' => 800]);
        $customer = Customer::factory()->create(['name' => 'Priya Sharma', 'phone' => self::PHONE]);
        $tomorrow = today()->addDay()->toDateString();

        Booking::factory()->for($customer)->for($service)->confirmed()->create([
            'booking_code' => 'ABS-1005',
            'booking_date' => $tomorrow,
            'booking_time' => '17:00:00',
        ]);

        $this->bot()->handleMessage(self::PHONE, null, 'btn_book');
        $this->bot()->handleMessage(self::PHONE, null, 'svc_'.$service->id);
        $this->bot()->handleMessage(self::PHONE, null, 'date_'.$tomorrow);
        $this->bot()->handleMessage(self::PHONE, null, 'time_10:00');

        $confirmation = $this->lastSentMessage();
        $this->assertSame('interactive', $confirmation['type']);
        $body = $confirmation['interactive']['body']['text'];
        $this->assertStringContainsString('ABS-1006', $body);
        $this->assertStringContainsString('Hair Spa', $body);
        $this->assertStringContainsString('10:00 AM', $body);

        $this->assertDatabaseHas('bookings', [
            'booking_code' => 'ABS-1006',
            'customer_id' => $customer->id,
            'booking_date' => $tomorrow,
            'booking_time' => '10:00:00',
            'status' => 'confirmed',
        ]);

        $this->assertSame(BotStep::Idle, $this->botSession(self::PHONE)->current_step);
    }

    public function test_invalid_service_selection_reprompts_the_service_list(): void
    {
        $service = Service::factory()->create(['name' => 'Haircut & Styling']);
        $inactive = Service::factory()->inactive()->create();

        $this->bot()->handleMessage(self::PHONE, null, 'btn_book');
        $sentBefore = count($this->sentMessages());

        $this->bot()->handleMessage(self::PHONE, 'Haircut please');

        $messages = array_slice($this->sentMessages(), $sentBefore);
        $this->assertCount(2, $messages);
        $this->assertSame('text', $messages[0]['type']);
        $this->assertStringContainsString('Please choose a service from the list below.', $messages[0]['text']['body']);
        $this->assertSame('list', $messages[1]['interactive']['type']);
        $this->assertSame('svc_'.$service->id, $messages[1]['interactive']['action']['sections'][0]['rows'][0]['id']);
        $this->assertSame(BotStep::SelectingService, $this->botSession(self::PHONE)->current_step);

        $sentBefore = count($this->sentMessages());
        $this->bot()->handleMessage(self::PHONE, null, 'svc_'.$inactive->id);

        $messages = array_slice($this->sentMessages(), $sentBefore);
        $this->assertCount(2, $messages);
        $this->assertSame('list', $messages[1]['interactive']['type']);
        $this->assertSame(BotStep::SelectingService, $this->botSession(self::PHONE)->current_step);
    }

    public function test_invalid_date_selection_reprompts_the_date_buttons(): void
    {
        $service = Service::factory()->create();

        $this->bot()->handleMessage(self::PHONE, null, 'btn_book');
        $this->bot()->handleMessage(self::PHONE, null, 'svc_'.$service->id);

        $sentBefore = count($this->sentMessages());

        $this->bot()->handleMessage(self::PHONE, null, 'date_2020-01-01');

        $messages = array_slice($this->sentMessages(), $sentBefore);
        $this->assertCount(2, $messages);
        $this->assertStringContainsString('Please choose one of the available dates below.', $messages[0]['text']['body']);
        $this->assertSame('button', $messages[1]['interactive']['type']);
        $this->assertSame(BotStep::SelectingDate, $this->botSession(self::PHONE)->current_step);
    }

    public function test_all_slots_booked_prompts_for_another_date(): void
    {
        $service = Service::factory()->create();
        $tomorrow = today()->addDay()->toDateString();

        foreach ($this->bot()->availableTimeSlots(today()->addDay()) as $slot) {
            Booking::factory()->for($service)->confirmed()->create([
                'booking_date' => $tomorrow,
                'booking_time' => $slot.':00',
            ]);
        }

        $this->bot()->handleMessage(self::PHONE, null, 'btn_book');
        $this->bot()->handleMessage(self::PHONE, null, 'svc_'.$service->id);

        $sentBefore = count($this->sentMessages());

        $this->bot()->handleMessage(self::PHONE, null, 'date_'.$tomorrow);

        $messages = array_slice($this->sentMessages(), $sentBefore);
        $this->assertCount(2, $messages);
        $this->assertStringContainsString('are already booked. Please choose another date.', $messages[0]['text']['body']);
        $this->assertSame('button', $messages[1]['interactive']['type']);

        $session = $this->botSession(self::PHONE);
        $this->assertSame(BotStep::SelectingDate, $session->current_step);
        $this->assertSame($service->id, $session->payload['service_id']);
    }

    public function test_slot_taken_between_time_selection_and_name_entry_is_rejected(): void
    {
        $service = Service::factory()->create(['name' => 'Hair Spa']);
        $tomorrow = today()->addDay()->toDateString();

        $this->bot()->handleMessage(self::PHONE, null, 'btn_book');
        $this->bot()->handleMessage(self::PHONE, null, 'svc_'.$service->id);
        $this->bot()->handleMessage(self::PHONE, null, 'date_'.$tomorrow);
        $this->bot()->handleMessage(self::PHONE, null, 'time_10:00');

        Booking::factory()->for($service)->confirmed()->create([
            'booking_date' => $tomorrow,
            'booking_time' => '10:00:00',
        ]);

        $sentBefore = count($this->sentMessages());

        $this->bot()->handleMessage(self::PHONE, 'Riya Sen');

        $messages = array_slice($this->sentMessages(), $sentBefore);
        $this->assertCount(2, $messages);
        $this->assertStringContainsString('just booked by someone else', $messages[0]['text']['body']);
        $this->assertSame('list', $messages[1]['interactive']['type']);

        $rowIds = array_column($messages[1]['interactive']['action']['sections'][0]['rows'], 'id');
        $this->assertNotContains('time_10:00', $rowIds);

        $this->assertDatabaseCount('bookings', 1);
        $this->assertSame(BotStep::SelectingTime, $this->botSession(self::PHONE)->current_step);
    }

    public function test_my_bookings_lists_only_upcoming_active_bookings_for_the_customer(): void
    {
        $service = Service::factory()->create(['name' => 'Gold Facial', 'price' => 1200]);
        $customer = Customer::factory()->create(['phone' => self::PHONE]);

        $confirmed = Booking::factory()->for($customer)->for($service)->confirmed()->create([
            'booking_code' => 'ABS-2001',
            'booking_date' => today()->addDay()->toDateString(),
            'booking_time' => '11:00:00',
        ]);
        $pending = Booking::factory()->for($customer)->for($service)->pending()->create([
            'booking_code' => 'ABS-2002',
            'booking_date' => today()->toDateString(),
            'booking_time' => '16:00:00',
        ]);
        Booking::factory()->for($customer)->for($service)->cancelled()->create([
            'booking_code' => 'ABS-2003',
            'booking_date' => today()->addDay()->toDateString(),
            'booking_time' => '12:00:00',
        ]);
        Booking::factory()->for($customer)->for($service)->completed()->create([
            'booking_code' => 'ABS-2004',
            'booking_date' => today()->subDay()->toDateString(),
            'booking_time' => '12:00:00',
        ]);
        Booking::factory()->for($service)->confirmed()->create([
            'booking_code' => 'ABS-2005',
            'booking_date' => today()->addDay()->toDateString(),
            'booking_time' => '13:00:00',
        ]);

        $this->bot()->handleMessage(self::PHONE, null, 'btn_my_bookings');

        $messages = $this->sentMessages();
        $this->assertCount(2, $messages);

        $message = $messages[0];
        $this->assertSame('text', $message['type']);

        $body = $message['text']['body'];
        $this->assertStringContainsString('Your Upcoming Bookings', $body);
        $this->assertStringContainsString('ABS-2001', $body);
        $this->assertStringContainsString('ABS-2002', $body);
        $this->assertStringContainsString('Gold Facial', $body);
        $this->assertStringContainsString('11:00 AM', $body);
        $this->assertStringContainsString('Confirmed', $body);
        $this->assertStringContainsString('Pending', $body);
        $this->assertStringContainsString('Choose a booking below', $body);
        $this->assertStringNotContainsString('ABS-2003', $body);
        $this->assertStringNotContainsString('ABS-2004', $body);
        $this->assertStringNotContainsString('ABS-2005', $body);

        $list = $messages[1];
        $this->assertSame('interactive', $list['type']);
        $this->assertSame('list', $list['interactive']['type']);
        $this->assertStringContainsString('Manage a booking', $list['interactive']['body']['text']);
        $this->assertSame('⚙️ Manage', $list['interactive']['action']['button']);

        $rows = $list['interactive']['action']['sections'][0]['rows'];
        $this->assertSame(['mng_'.$pending->id, 'mng_'.$confirmed->id], array_column($rows, 'id'));
        $this->assertSame(['ABS-2002', 'ABS-2001'], array_column($rows, 'title'));
        $this->assertSame(
            'Gold Facial • '.today()->format('D, d M').' • 4:00 PM',
            $rows[0]['description'],
        );
        $this->assertSame(
            'Gold Facial • '.today()->addDay()->format('D, d M').' • 11:00 AM',
            $rows[1]['description'],
        );

        $this->assertSame(BotStep::Idle, $this->botSession(self::PHONE)->current_step);
    }

    public function test_my_bookings_without_bookings_sends_empty_state_with_book_button(): void
    {
        $this->bot()->handleMessage(self::PHONE, null, 'btn_my_bookings');

        $messages = $this->sentMessages();
        $this->assertCount(2, $messages);
        $this->assertStringContainsString('no upcoming bookings', $messages[0]['text']['body']);
        $this->assertSame('button', $messages[1]['interactive']['type']);
        $this->assertSame('btn_book', $messages[1]['interactive']['action']['buttons'][0]['reply']['id']);
    }

    public function test_welcome_keyword_resets_an_in_progress_session(): void
    {
        WhatsappSession::factory()->create([
            'phone' => self::PHONE,
            'current_step' => BotStep::SelectingTime,
            'payload' => ['service_id' => 1, 'date' => today()->addDay()->toDateString()],
        ]);

        $this->bot()->handleMessage(self::PHONE, 'Menu!');

        $message = $this->lastSentMessage();
        $this->assertSame('button', $message['interactive']['type']);

        $session = $this->botSession(self::PHONE);
        $this->assertSame(BotStep::Idle, $session->current_step);
        $this->assertSame([], $session->payload);
    }

    public function test_unsupported_message_types_get_a_helpful_reply(): void
    {
        $this->bot()->handleIncomingMessage([
            'from' => self::PHONE,
            'id' => 'wamid.image',
            'timestamp' => '1766200000',
            'type' => 'image',
            'image' => ['id' => 'media-id', 'mime_type' => 'image/jpeg'],
        ]);

        $message = $this->lastSentMessage();
        $this->assertSame('text', $message['type']);
        $this->assertStringContainsString('only read text messages', $message['text']['body']);
    }

    public function test_full_booking_conversation_through_webhook_endpoint(): void
    {
        $service = Service::factory()->create(['name' => 'Bridal Makeup Trial', 'price' => 2500]);
        $tomorrow = today()->addDay()->toDateString();

        $this->postWebhookMessage($this->textMessage('Hi'));
        $this->postWebhookMessage($this->interactiveMessage('button_reply', 'btn_book', 'Book Appointment'));
        $this->postWebhookMessage($this->interactiveMessage('list_reply', 'svc_'.$service->id, 'Bridal Makeup Trial'));
        $this->postWebhookMessage($this->interactiveMessage('button_reply', 'date_'.$tomorrow, 'Tomorrow'));
        $this->postWebhookMessage($this->interactiveMessage('list_reply', 'time_10:00', '10:00 AM'));
        $this->postWebhookMessage($this->textMessage('Sneha Patil'));

        $customer = Customer::query()->firstWhere('phone', self::PHONE);
        $this->assertNotNull($customer);
        $this->assertSame('Sneha Patil', $customer->name);

        $booking = Booking::query()->firstWhere('booking_code', 'ABS-1001');
        $this->assertNotNull($booking);
        $this->assertSame(BookingStatus::Confirmed, $booking->status);
        $this->assertSame($tomorrow, $booking->booking_date->toDateString());
        $this->assertSame('10:00:00', $booking->booking_time);
        $this->assertSame($customer->id, $booking->customer_id);

        $this->assertSame(BotStep::Idle, $this->botSession(self::PHONE)->current_step);
    }

    public function test_past_time_slots_are_hidden_for_today(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-20 13:30:00'));

        $service = Service::factory()->create(['name' => 'Hair Spa', 'duration_minutes' => 60, 'price' => 800]);

        $this->bot()->handleMessage(self::PHONE, null, 'btn_book');
        $this->bot()->handleMessage(self::PHONE, null, 'svc_'.$service->id);
        $this->bot()->handleMessage(self::PHONE, null, 'date_2026-12-20');

        $message = $this->lastSentMessage();
        $rows = $message['interactive']['action']['sections'][0]['rows'];

        $this->assertSame([
            'time_14:00',
            'time_15:00',
            'time_16:00',
            'time_17:00',
            'time_18:00',
            'time_19:00',
        ], array_column($rows, 'id'));
        $this->assertSame('🕑 2:00 PM', $rows[0]['title']);
        $this->assertSame('Hair Spa • 60 min', $rows[0]['description']);

        $this->assertSame(['14:00', '15:00', '16:00', '17:00', '18:00', '19:00'], $this->bot()->availableTimeSlots(Carbon::today()));
        $this->assertSame([], $this->bot()->availableTimeSlots(Carbon::yesterday()));
    }

    public function test_date_buttons_hide_today_when_no_slots_remain(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-20 19:30:00'));

        $service = Service::factory()->create();

        $this->bot()->handleMessage(self::PHONE, null, 'btn_book');
        $this->bot()->handleMessage(self::PHONE, null, 'svc_'.$service->id);

        $message = $this->lastSentMessage();
        $buttons = array_column($message['interactive']['action']['buttons'], 'reply');

        $this->assertSame([
            ['id' => 'date_2026-12-21', 'title' => '⛅ Tomorrow, 21 Dec'],
            ['id' => 'date_2026-12-22', 'title' => '⏩ Day After, 22 Dec'],
        ], $buttons);
        $this->assertSame(BotStep::SelectingDate, $this->botSession(self::PHONE)->current_step);
    }

    public function test_date_selection_beyond_booking_window_is_rejected(): void
    {
        $service = Service::factory()->create();

        $this->bot()->handleMessage(self::PHONE, null, 'btn_book');
        $this->bot()->handleMessage(self::PHONE, null, 'svc_'.$service->id);

        $sentBefore = count($this->sentMessages());

        $this->bot()->handleMessage(self::PHONE, null, 'date_2026-12-23');

        $messages = array_slice($this->sentMessages(), $sentBefore);
        $this->assertCount(2, $messages);
        $this->assertStringContainsString('Please choose one of the available dates below.', $messages[0]['text']['body']);
        $this->assertSame('button', $messages[1]['interactive']['type']);
        $this->assertSame(BotStep::SelectingDate, $this->botSession(self::PHONE)->current_step);
    }

    public function test_book_button_sends_whatsapp_flow_with_services_and_calendar_bounds_when_configured(): void
    {
        $this->configureFlow();

        $haircut = Service::factory()->create([
            'name' => 'Haircut & Styling',
            'category' => 'Hair',
            'duration_minutes' => 45,
            'price' => 350,
        ]);
        $facial = Service::factory()->create([
            'name' => 'Gold Facial',
            'category' => 'Skin',
            'duration_minutes' => 60,
            'price' => 1200,
        ]);
        Service::factory()->inactive()->create(['name' => 'Hidden Service', 'category' => 'Hair']);

        $this->bot()->handleMessage(self::PHONE, null, 'btn_book');

        $message = $this->lastSentMessage();
        $this->assertSame('interactive', $message['type']);
        $this->assertSame('flow', $message['interactive']['type']);
        $this->assertSame(['type' => 'text', 'text' => 'Amarpali Beauty Studio'], $message['interactive']['header']);
        $this->assertSame('flow', $message['interactive']['action']['name']);
        $this->assertArrayHasKey('footer', $message['interactive']);

        $parameters = $message['interactive']['action']['parameters'];
        $this->assertSame('3', $parameters['flow_message_version']);
        $this->assertSame('flow_123456', $parameters['flow_id']);
        $this->assertSame('Book Appointment', $parameters['flow_cta']);
        $this->assertSame('navigate', $parameters['flow_action']);
        $this->assertSame('published', $parameters['mode']);
        $this->assertSame('BOOKING', $parameters['flow_action_payload']['screen']);
        $this->assertNotEmpty($parameters['flow_token']);

        $data = $parameters['flow_action_payload']['data'];
        $this->assertSame([
            ['id' => 'svc_'.$haircut->id, 'title' => '💇‍♀️ Haircut & Styling', 'description' => '₹350 • 🕒 45 min'],
            ['id' => 'svc_'.$facial->id, 'title' => '✨ Gold Facial', 'description' => '₹1,200 • 🕒 60 min'],
        ], $data['services']);
        $this->assertSame('2026-12-20', $data['min_date']);
        $this->assertSame('2026-12-22', $data['max_date']);
        $this->assertSame([], $data['unavailable_dates']);

        $session = $this->botSession(self::PHONE);
        $this->assertSame(BotStep::SelectingService, $session->current_step);
        $this->assertSame($parameters['flow_token'], $session->payload['flow_token']);
    }

    public function test_book_button_falls_back_to_service_list_when_flow_send_fails(): void
    {
        $this->configureFlow();

        $service = Service::factory()->create(['name' => 'Gold Facial', 'category' => 'Skin']);
        Service::factory()->create(['name' => 'Haircut & Styling', 'category' => 'Hair']);
        $this->failWhatsAppRequests = true;

        $this->bot()->handleMessage(self::PHONE, null, 'btn_book');

        $messages = $this->sentMessages();
        $this->assertCount(2, $messages);
        $this->assertSame('flow', $messages[0]['interactive']['type']);

        $fallback = $messages[1];
        $this->assertSame('interactive', $fallback['type']);
        $this->assertSame('list', $fallback['interactive']['type']);
        $this->assertSame('✨ Select Service', $fallback['interactive']['action']['button']);

        $rows = array_merge(...array_column($fallback['interactive']['action']['sections'], 'rows'));
        $this->assertContains('svc_'.$service->id, array_column($rows, 'id'));

        $session = $this->botSession(self::PHONE);
        $this->assertSame(BotStep::SelectingService, $session->current_step);
        $this->assertSame([], $session->payload);
    }

    public function test_flow_calendar_starts_from_tomorrow_after_closing_time(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-20 19:30:00'));
        $this->configureFlow();
        Service::factory()->create();

        $this->bot()->handleMessage(self::PHONE, null, 'btn_book');

        $data = $this->lastSentMessage()['interactive']['action']['parameters']['flow_action_payload']['data'];
        $this->assertSame('2026-12-21', $data['min_date']);
        $this->assertSame('2026-12-22', $data['max_date']);
        $this->assertSame([], $data['unavailable_dates']);
    }

    public function test_flow_completion_shows_time_slots_and_moves_to_time_step(): void
    {
        $this->configureFlow();
        $service = Service::factory()->create(['name' => 'Gold Facial', 'duration_minutes' => 60, 'price' => 1200]);
        $tomorrow = today()->addDay();

        $this->bot()->handleMessage(self::PHONE, null, 'btn_book');
        $flowToken = $this->botSession(self::PHONE)->payload['flow_token'];

        $this->bot()->handleIncomingMessage($this->flowReplyMessage([
            'flow_token' => $flowToken,
            'service_id' => 'svc_'.$service->id,
            'booking_date' => $tomorrow->toDateString(),
        ]));

        $message = $this->lastSentMessage();
        $this->assertSame('list', $message['interactive']['type']);
        $this->assertStringContainsString('Available slots for '.$tomorrow->format('D, d M'), $message['interactive']['body']['text']);

        $rows = $message['interactive']['action']['sections'][0]['rows'];
        $this->assertSame('time_10:00', $rows[0]['id']);
        $this->assertSame('🕙 10:00 AM', $rows[0]['title']);
        $this->assertSame('Gold Facial • 60 min', $rows[0]['description']);
        $this->assertCount(10, $rows);

        $session = $this->botSession(self::PHONE);
        $this->assertSame(BotStep::SelectingTime, $session->current_step);
        $this->assertSame([
            'service_id' => $service->id,
            'date' => $tomorrow->toDateString(),
        ], $session->payload);
    }

    public function test_flow_completion_for_today_hides_past_time_slots(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-20 15:15:00'));
        $this->configureFlow();
        $service = Service::factory()->create(['name' => 'Gold Facial']);

        $this->bot()->handleMessage(self::PHONE, null, 'btn_book');
        $flowToken = $this->botSession(self::PHONE)->payload['flow_token'];

        $this->bot()->handleIncomingMessage($this->flowReplyMessage([
            'flow_token' => $flowToken,
            'service_id' => 'svc_'.$service->id,
            'booking_date' => '2026-12-20',
        ]));

        $message = $this->lastSentMessage();
        $rows = $message['interactive']['action']['sections'][0]['rows'];
        $this->assertSame(['time_16:00', 'time_17:00', 'time_18:00', 'time_19:00'], array_column($rows, 'id'));
    }

    public function test_flow_response_for_fully_booked_date_reopens_flow_with_unavailable_date(): void
    {
        $this->configureFlow();
        $service = Service::factory()->create();
        $tomorrow = today()->addDay();

        foreach ($this->bot()->availableTimeSlots($tomorrow) as $slot) {
            Booking::factory()->for($service)->confirmed()->create([
                'booking_date' => $tomorrow->toDateString(),
                'booking_time' => $slot.':00',
            ]);
        }

        $this->bot()->handleMessage(self::PHONE, null, 'btn_book');
        $firstToken = $this->botSession(self::PHONE)->payload['flow_token'];
        $sentBefore = count($this->sentMessages());

        $this->bot()->handleIncomingMessage($this->flowReplyMessage([
            'flow_token' => $firstToken,
            'service_id' => 'svc_'.$service->id,
            'booking_date' => $tomorrow->toDateString(),
        ]));

        $messages = array_slice($this->sentMessages(), $sentBefore);
        $this->assertCount(2, $messages);
        $this->assertSame('text', $messages[0]['type']);
        $this->assertStringContainsString('no slots are available on '.$tomorrow->format('D, d M'), $messages[0]['text']['body']);

        $flow = $messages[1];
        $this->assertSame('flow', $flow['interactive']['type']);

        $parameters = $flow['interactive']['action']['parameters'];
        $data = $parameters['flow_action_payload']['data'];
        $this->assertSame('2026-12-20', $data['min_date']);
        $this->assertSame('2026-12-22', $data['max_date']);
        $this->assertSame([$tomorrow->toDateString()], $data['unavailable_dates']);

        $session = $this->botSession(self::PHONE);
        $this->assertSame(BotStep::SelectingService, $session->current_step);
        $this->assertNotSame($firstToken, $session->payload['flow_token']);
        $this->assertSame($parameters['flow_token'], $session->payload['flow_token']);
    }

    public function test_flow_response_with_invalid_date_reopens_flow(): void
    {
        $this->configureFlow();
        $service = Service::factory()->create();

        $this->bot()->handleMessage(self::PHONE, null, 'btn_book');
        $flowToken = $this->botSession(self::PHONE)->payload['flow_token'];
        $sentBefore = count($this->sentMessages());

        $this->bot()->handleIncomingMessage($this->flowReplyMessage([
            'flow_token' => $flowToken,
            'service_id' => 'svc_'.$service->id,
            'booking_date' => '2026-12-19',
        ]));

        $messages = array_slice($this->sentMessages(), $sentBefore);
        $this->assertCount(2, $messages);
        $this->assertStringContainsString('That selection is not valid.', $messages[0]['text']['body']);
        $this->assertSame('flow', $messages[1]['interactive']['type']);
        $this->assertSame(BotStep::SelectingService, $this->botSession(self::PHONE)->current_step);
    }

    public function test_flow_response_with_expired_token_asks_to_restart(): void
    {
        $this->configureFlow();
        $service = Service::factory()->create();

        $this->bot()->handleMessage(self::PHONE, null, 'btn_book');
        $sentBefore = count($this->sentMessages());

        $this->bot()->handleIncomingMessage($this->flowReplyMessage([
            'flow_token' => 'stale-token',
            'service_id' => 'svc_'.$service->id,
            'booking_date' => today()->addDay()->toDateString(),
        ]));

        $messages = array_slice($this->sentMessages(), $sentBefore);
        $this->assertCount(1, $messages);
        $this->assertSame('text', $messages[0]['type']);
        $this->assertStringContainsString('expired', $messages[0]['text']['body']);
        $this->assertSame(BotStep::SelectingService, $this->botSession(self::PHONE)->current_step);
    }

    public function test_flow_booking_reports_when_every_date_is_fully_booked(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-20 19:30:00'));
        $this->configureFlow();
        $service = Service::factory()->create();

        foreach ([1, 2] as $offset) {
            $date = today()->addDays($offset);

            foreach ($this->bot()->availableTimeSlots($date) as $slot) {
                Booking::factory()->for($service)->confirmed()->create([
                    'booking_date' => $date->toDateString(),
                    'booking_time' => $slot.':00',
                ]);
            }
        }

        $this->bot()->handleMessage(self::PHONE, null, 'btn_book');

        $message = $this->lastSentMessage();
        $this->assertSame('text', $message['type']);
        $this->assertStringContainsString('All slots are booked for the next few days.', $message['text']['body']);
        $this->assertSame(BotStep::Idle, $this->botSession(self::PHONE)->current_step);
    }

    public function test_flow_booking_completes_through_webhook_endpoint(): void
    {
        $this->configureFlow();
        $service = Service::factory()->create(['name' => 'Gold Facial', 'price' => 1200]);
        $tomorrow = today()->addDay()->toDateString();

        $this->postWebhookMessage($this->textMessage('Hi'));
        $this->postWebhookMessage($this->interactiveMessage('button_reply', 'btn_book', 'Book Appointment'));

        $flowToken = $this->botSession(self::PHONE)->payload['flow_token'];

        $this->postWebhookMessage($this->flowReplyMessage([
            'flow_token' => $flowToken,
            'service_id' => 'svc_'.$service->id,
            'booking_date' => $tomorrow,
        ]));
        $this->postWebhookMessage($this->interactiveMessage('list_reply', 'time_10:00', '10:00 AM'));
        $this->postWebhookMessage($this->textMessage('Neha Verma'));

        $booking = Booking::query()->firstWhere('booking_code', 'ABS-1001');
        $this->assertNotNull($booking);
        $this->assertSame(BookingStatus::Confirmed, $booking->status);
        $this->assertSame($tomorrow, $booking->booking_date->toDateString());
        $this->assertSame('10:00:00', $booking->booking_time);
        $this->assertSame('Neha Verma', $booking->customer?->name);
        $this->assertSame(BotStep::Idle, $this->botSession(self::PHONE)->current_step);
    }

    private function configureFlow(): void
    {
        config([
            'whatsapp.flow_id' => 'flow_123456',
            'whatsapp.flow_screen' => 'BOOKING',
            'whatsapp.flow_cta' => 'Book Appointment',
            'whatsapp.flow_mode' => 'published',
            'whatsapp.booking_days_ahead' => 2,
        ]);
    }

    /**
     * @param  array<string, mixed>  $response
     * @return array<string, mixed>
     */
    private function flowReplyMessage(array $response): array
    {
        return [
            'from' => self::PHONE,
            'id' => 'wamid.in.'.uniqid(),
            'timestamp' => (string) now()->timestamp,
            'type' => 'interactive',
            'interactive' => [
                'type' => 'nfm_reply',
                'nfm_reply' => [
                    'name' => 'flow',
                    'body' => 'Sent',
                    'response_json' => json_encode($response),
                ],
            ],
        ];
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

    /**
     * @return array<string, mixed>
     */
    private function textMessage(string $body, string $from = self::PHONE): array
    {
        return [
            'from' => $from,
            'id' => 'wamid.in.'.uniqid(),
            'timestamp' => (string) now()->timestamp,
            'type' => 'text',
            'text' => ['body' => $body],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function interactiveMessage(string $replyType, string $id, string $title, string $from = self::PHONE): array
    {
        return [
            'from' => $from,
            'id' => 'wamid.in.'.uniqid(),
            'timestamp' => (string) now()->timestamp,
            'type' => 'interactive',
            'interactive' => [
                'type' => $replyType,
                $replyType => ['id' => $id, 'title' => $title],
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $message
     */
    private function postWebhookMessage(array $message): void
    {
        $this->postJson('/webhooks/whatsapp', [
            'object' => 'whatsapp_business_account',
            'entry' => [[
                'id' => 'WABA_ID',
                'changes' => [[
                    'field' => 'messages',
                    'value' => [
                        'messaging_product' => 'whatsapp',
                        'metadata' => [
                            'display_phone_number' => '15550000000',
                            'phone_number_id' => '1234567890',
                        ],
                        'messages' => [$message],
                    ],
                ]],
            ]],
        ])->assertOk();
    }
}
