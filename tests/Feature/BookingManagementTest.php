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

class BookingManagementTest extends TestCase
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
            'whatsapp.booking_mode' => 'service',
            'whatsapp.admin_phone' => null,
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

    public function test_selecting_a_booking_shows_update_cancel_and_back_buttons(): void
    {
        $service = Service::factory()->create(['name' => 'Gold Facial', 'price' => 1200]);
        $customer = Customer::factory()->create(['phone' => self::PHONE]);
        $booking = Booking::factory()->for($customer)->for($service)->confirmed()->create([
            'booking_code' => 'ABS-2001',
            'booking_date' => today()->addDay()->toDateString(),
            'booking_time' => '11:00:00',
        ]);

        $this->bot()->handleMessage(self::PHONE, null, 'mng_'.$booking->id);

        $message = $this->lastMessageTo(self::PHONE);
        $this->assertSame('interactive', $message['type']);
        $this->assertSame('button', $message['interactive']['type']);

        $body = $message['interactive']['body']['text'];
        $this->assertStringContainsString('Manage Booking', $body);
        $this->assertStringContainsString('ABS-2001', $body);
        $this->assertStringContainsString('Gold Facial', $body);
        $this->assertStringContainsString(today()->addDay()->format('D, d M Y'), $body);
        $this->assertStringContainsString('11:00 AM', $body);

        $buttons = array_column($message['interactive']['action']['buttons'], 'reply');
        $this->assertSame(['act_update', 'act_cancel', 'act_back'], array_column($buttons, 'id'));
        $this->assertSame(
            ['✏️ Update Booking', '❌ Cancel Booking', '⬅️ Back to Menu'],
            array_column($buttons, 'title'),
        );

        $session = $this->botSession(self::PHONE);
        $this->assertSame(BotStep::ManagingBooking, $session->current_step);
        $this->assertSame(['booking_id' => $booking->id], $session->payload);
    }

    public function test_customer_cannot_manage_another_customers_or_inactive_bookings(): void
    {
        $service = Service::factory()->create();
        $customer = Customer::factory()->create(['phone' => self::PHONE]);
        $otherCustomer = Customer::factory()->create();

        $otherCustomersBooking = Booking::factory()->for($otherCustomer)->for($service)->confirmed()->create([
            'booking_date' => today()->addDay()->toDateString(),
            'booking_time' => '11:00:00',
        ]);
        $cancelledBooking = Booking::factory()->for($customer)->for($service)->cancelled()->create([
            'booking_date' => today()->addDay()->toDateString(),
            'booking_time' => '12:00:00',
        ]);
        $completedBooking = Booking::factory()->for($customer)->for($service)->completed()->create([
            'booking_date' => today()->addDay()->toDateString(),
            'booking_time' => '13:00:00',
        ]);
        $pastBooking = Booking::factory()->for($customer)->for($service)->confirmed()->create([
            'booking_date' => today()->subDay()->toDateString(),
            'booking_time' => '14:00:00',
        ]);

        foreach ([$otherCustomersBooking, $cancelledBooking, $completedBooking, $pastBooking] as $booking) {
            $sentBefore = count($this->sentMessages());

            $this->bot()->handleMessage(self::PHONE, null, 'mng_'.$booking->id);

            $messages = array_slice($this->sentMessages(), $sentBefore);
            $this->assertCount(1, $messages);
            $this->assertSame('text', $messages[0]['type']);
            $this->assertStringContainsString('Booking not found', $messages[0]['text']['body']);
            $this->assertSame(BotStep::Idle, $this->botSession(self::PHONE)->current_step);
        }
    }

    public function test_booking_actions_without_an_active_management_session_fall_back_to_menu(): void
    {
        $service = Service::factory()->create();
        $customer = Customer::factory()->create(['phone' => self::PHONE]);
        $booking = Booking::factory()->for($customer)->for($service)->confirmed()->create([
            'booking_date' => today()->addDay()->toDateString(),
            'booking_time' => '11:00:00',
        ]);

        foreach (['act_update', 'act_cancel', 'act_confirm_cancel', 'act_keep_booking'] as $action) {
            $sentBefore = count($this->sentMessages());

            $this->bot()->handleMessage(self::PHONE, null, $action);

            $messages = array_slice($this->sentMessages(), $sentBefore);
            $this->assertCount(1, $messages);
            $this->assertSame('button', $messages[0]['interactive']['type']);
            $buttons = array_column($messages[0]['interactive']['action']['buttons'], 'reply');
            $this->assertSame(['btn_book', 'btn_services', 'btn_my_bookings'], array_column($buttons, 'id'));
        }

        $this->assertSame(BookingStatus::Confirmed, $booking->fresh()->status);
        $this->assertSame(BotStep::Idle, $this->botSession(self::PHONE)->current_step);
    }

    public function test_update_booking_in_service_mode_changes_details_and_notifies_admin(): void
    {
        config(['whatsapp.admin_phone' => '98765 00000']);

        $service = Service::factory()->create([
            'name' => 'Gold Facial',
            'category' => 'Skin',
            'duration_minutes' => 60,
            'price' => 1200,
        ]);
        $newService = Service::factory()->create([
            'name' => 'Hair Spa',
            'category' => 'Hair',
            'duration_minutes' => 60,
            'price' => 800,
        ]);
        $customer = Customer::factory()->create(['name' => 'Priya Sharma', 'phone' => self::PHONE]);
        $tomorrow = today()->addDay();
        $dayAfter = today()->addDays(2);

        $booking = Booking::factory()->for($customer)->for($service)->confirmed()->create([
            'booking_code' => 'ABS-2001',
            'booking_date' => $tomorrow->toDateString(),
            'booking_time' => '11:00:00',
            'reminder_sent' => true,
        ]);

        Booking::factory()->for($service)->confirmed()->create([
            'booking_date' => $tomorrow->toDateString(),
            'booking_time' => '15:00:00',
        ]);

        $this->bot()->handleMessage(self::PHONE, null, 'mng_'.$booking->id);
        $this->bot()->handleMessage(self::PHONE, null, 'act_update');

        $listMessage = $this->lastMessageTo(self::PHONE);
        $this->assertSame('interactive', $listMessage['type']);
        $this->assertSame('list', $listMessage['interactive']['type']);
        $this->assertSame('✨ Select Service', $listMessage['interactive']['action']['button']);
        $this->assertStringContainsString('ABS-2001', $listMessage['interactive']['body']['text']);

        $session = $this->botSession(self::PHONE);
        $this->assertSame(BotStep::ReschedulingService, $session->current_step);
        $this->assertSame(['booking_id' => $booking->id], $session->payload);

        $this->bot()->handleMessage(self::PHONE, null, 'svc_'.$newService->id);

        $dateMessage = $this->lastMessageTo(self::PHONE);
        $this->assertSame('button', $dateMessage['interactive']['type']);
        $this->assertStringContainsString('Pick a new day', $dateMessage['interactive']['body']['text']);
        $this->assertStringContainsString('ABS-2001', $dateMessage['interactive']['body']['text']);

        $session = $this->botSession(self::PHONE);
        $this->assertSame(BotStep::ReschedulingDate, $session->current_step);
        $this->assertSame([
            'booking_id' => $booking->id,
            'service_id' => $newService->id,
        ], $session->payload);

        $this->bot()->handleMessage(self::PHONE, null, 'date_'.$dayAfter->toDateString());

        $timeMessage = $this->lastMessageTo(self::PHONE);
        $this->assertSame('list', $timeMessage['interactive']['type']);
        $this->assertStringContainsString('Choose a new time', $timeMessage['interactive']['body']['text']);
        $rows = $timeMessage['interactive']['action']['sections'][0]['rows'];
        $this->assertContains('time_12:00', array_column($rows, 'id'));
        $this->assertSame('Hair Spa • 60 min', $rows[0]['description']);

        $session = $this->botSession(self::PHONE);
        $this->assertSame(BotStep::ReschedulingTime, $session->current_step);
        $this->assertSame([
            'booking_id' => $booking->id,
            'service_id' => $newService->id,
            'date' => $dayAfter->toDateString(),
        ], $session->payload);

        $this->bot()->handleMessage(self::PHONE, null, 'time_12:00');

        $updatedMessage = $this->lastMessageTo(self::PHONE);
        $this->assertSame('interactive', $updatedMessage['type']);
        $this->assertSame('button', $updatedMessage['interactive']['type']);
        $body = $updatedMessage['interactive']['body']['text'];
        $this->assertStringContainsString('Booking Updated', $body);
        $this->assertStringContainsString('ABS-2001', $body);
        $this->assertStringContainsString('Hair Spa', $body);
        $this->assertStringContainsString($dayAfter->format('D, d M Y'), $body);
        $this->assertStringContainsString('12:00 PM', $body);
        $this->assertStringContainsString('₹800', $body);
        $buttons = array_column($updatedMessage['interactive']['action']['buttons'], 'reply');
        $this->assertSame(['btn_book', 'btn_my_bookings'], array_column($buttons, 'id'));

        $booking->refresh();
        $this->assertSame($newService->id, $booking->service_id);
        $this->assertSame($dayAfter->toDateString(), $booking->booking_date->toDateString());
        $this->assertSame('12:00:00', $booking->booking_time);
        $this->assertSame(BookingStatus::Confirmed, $booking->status);
        $this->assertFalse($booking->reminder_sent);

        $adminMessages = $this->sentMessagesTo('919876500000');
        $this->assertCount(1, $adminMessages);
        $this->assertSame('text', $adminMessages[0]['type']);
        $adminBody = $adminMessages[0]['text']['body'];
        $this->assertStringContainsString('Booking Updated Alert', $adminBody);
        $this->assertStringContainsString('Priya Sharma', $adminBody);
        $this->assertStringContainsString(self::PHONE, $adminBody);
        $this->assertStringContainsString('Hair Spa', $adminBody);
        $this->assertStringContainsString($dayAfter->format('D, d M Y'), $adminBody);
        $this->assertStringContainsString('12:00 PM', $adminBody);
        $this->assertStringContainsString('ABS-2001', $adminBody);
        $this->assertStringContainsString('₹800', $adminBody);

        $this->assertSame(BotStep::Idle, $this->botSession(self::PHONE)->current_step);
    }

    public function test_reschedule_time_options_include_own_slot_and_exclude_other_bookings(): void
    {
        $service = Service::factory()->create(['name' => 'Gold Facial']);
        $customer = Customer::factory()->create(['phone' => self::PHONE]);
        $tomorrow = today()->addDay();

        $booking = Booking::factory()->for($customer)->for($service)->confirmed()->create([
            'booking_date' => $tomorrow->toDateString(),
            'booking_time' => '11:00:00',
        ]);

        Booking::factory()->for($service)->confirmed()->create([
            'booking_date' => $tomorrow->toDateString(),
            'booking_time' => '15:00:00',
        ]);

        $this->assertNotContains('11:00', $this->bot()->availableTimeSlots($tomorrow));
        $this->assertContains('11:00', $this->bot()->availableTimeSlots($tomorrow, $booking->id));

        $this->bot()->handleMessage(self::PHONE, null, 'mng_'.$booking->id);
        $this->bot()->handleMessage(self::PHONE, null, 'act_update');
        $this->bot()->handleMessage(self::PHONE, null, 'svc_'.$service->id);
        $this->bot()->handleMessage(self::PHONE, null, 'date_'.$tomorrow->toDateString());

        $timeMessage = $this->lastMessageTo(self::PHONE);
        $rows = $timeMessage['interactive']['action']['sections'][0]['rows'];
        $ids = array_column($rows, 'id');

        $this->assertContains('time_11:00', $ids);
        $this->assertNotContains('time_15:00', $ids);
    }

    public function test_reschedule_can_keep_the_current_slot(): void
    {
        $service = Service::factory()->create(['name' => 'Gold Facial']);
        $customer = Customer::factory()->create(['phone' => self::PHONE]);
        $tomorrow = today()->addDay();

        $booking = Booking::factory()->for($customer)->for($service)->confirmed()->create([
            'booking_code' => 'ABS-2001',
            'booking_date' => $tomorrow->toDateString(),
            'booking_time' => '11:00:00',
        ]);

        $this->bot()->handleMessage(self::PHONE, null, 'mng_'.$booking->id);
        $this->bot()->handleMessage(self::PHONE, null, 'act_update');
        $this->bot()->handleMessage(self::PHONE, null, 'svc_'.$service->id);
        $this->bot()->handleMessage(self::PHONE, null, 'date_'.$tomorrow->toDateString());

        $rows = $this->lastMessageTo(self::PHONE)['interactive']['action']['sections'][0]['rows'];
        $this->assertContains('time_11:00', array_column($rows, 'id'));

        $this->bot()->handleMessage(self::PHONE, null, 'time_11:00');

        $message = $this->lastMessageTo(self::PHONE);
        $this->assertStringContainsString('Booking Updated', $message['interactive']['body']['text']);

        $this->assertDatabaseHas('bookings', [
            'id' => $booking->id,
            'service_id' => $service->id,
            'booking_date' => $tomorrow->toDateString(),
            'booking_time' => '11:00:00',
            'status' => 'confirmed',
        ]);
        $this->assertSame(BotStep::Idle, $this->botSession(self::PHONE)->current_step);
    }

    public function test_reschedule_rejects_an_unavailable_time_and_reprompts(): void
    {
        $service = Service::factory()->create(['name' => 'Gold Facial']);
        $customer = Customer::factory()->create(['phone' => self::PHONE]);
        $tomorrow = today()->addDay();

        $booking = Booking::factory()->for($customer)->for($service)->confirmed()->create([
            'booking_date' => $tomorrow->toDateString(),
            'booking_time' => '11:00:00',
        ]);

        Booking::factory()->for($service)->confirmed()->create([
            'booking_date' => $tomorrow->toDateString(),
            'booking_time' => '12:00:00',
        ]);

        $this->bot()->handleMessage(self::PHONE, null, 'mng_'.$booking->id);
        $this->bot()->handleMessage(self::PHONE, null, 'act_update');
        $this->bot()->handleMessage(self::PHONE, null, 'svc_'.$service->id);
        $this->bot()->handleMessage(self::PHONE, null, 'date_'.$tomorrow->toDateString());

        $sentBefore = count($this->sentMessages());
        $this->bot()->handleMessage(self::PHONE, null, 'time_12:00');

        $messages = array_slice($this->sentMessages(), $sentBefore);
        $this->assertCount(2, $messages);
        $this->assertStringContainsString('That time slot is no longer available.', $messages[0]['text']['body']);
        $this->assertSame('list', $messages[1]['interactive']['type']);

        $ids = array_column($messages[1]['interactive']['action']['sections'][0]['rows'], 'id');
        $this->assertNotContains('time_12:00', $ids);
        $this->assertContains('time_11:00', $ids);

        $booking->refresh();
        $this->assertSame('11:00:00', $booking->booking_time);
        $this->assertSame($tomorrow->toDateString(), $booking->booking_date->toDateString());
        $this->assertSame(BotStep::ReschedulingTime, $this->botSession(self::PHONE)->current_step);
    }

    public function test_reschedule_rejects_invalid_service_and_date_selections(): void
    {
        $service = Service::factory()->create(['name' => 'Gold Facial']);
        $inactive = Service::factory()->inactive()->create();
        $customer = Customer::factory()->create(['phone' => self::PHONE]);

        $booking = Booking::factory()->for($customer)->for($service)->confirmed()->create([
            'booking_date' => today()->addDay()->toDateString(),
            'booking_time' => '11:00:00',
        ]);

        $this->bot()->handleMessage(self::PHONE, null, 'mng_'.$booking->id);
        $this->bot()->handleMessage(self::PHONE, null, 'act_update');

        foreach (['svc_999999', 'svc_'.$inactive->id] as $selection) {
            $sentBefore = count($this->sentMessages());

            $this->bot()->handleMessage(self::PHONE, null, $selection);

            $messages = array_slice($this->sentMessages(), $sentBefore);
            $this->assertCount(2, $messages);
            $this->assertStringContainsString('Please choose a service from the list below.', $messages[0]['text']['body']);
            $this->assertSame('list', $messages[1]['interactive']['type']);
            $this->assertSame(BotStep::ReschedulingService, $this->botSession(self::PHONE)->current_step);
        }

        $this->bot()->handleMessage(self::PHONE, null, 'svc_'.$service->id);
        $sentBefore = count($this->sentMessages());

        $this->bot()->handleMessage(self::PHONE, null, 'date_2020-01-01');

        $messages = array_slice($this->sentMessages(), $sentBefore);
        $this->assertCount(2, $messages);
        $this->assertStringContainsString('Please choose one of the available dates below.', $messages[0]['text']['body']);
        $this->assertSame('button', $messages[1]['interactive']['type']);
        $this->assertSame(BotStep::ReschedulingDate, $this->botSession(self::PHONE)->current_step);
    }

    public function test_update_booking_in_direct_mode_skips_service_selection(): void
    {
        config([
            'whatsapp.booking_mode' => 'direct',
            'whatsapp.direct_service_name' => 'Clinic Visit',
            'whatsapp.direct_service_category' => 'Appointment',
            'whatsapp.direct_service_duration_minutes' => 15,
            'whatsapp.direct_service_price' => 500,
        ]);

        $oldService = Service::factory()->create(['name' => 'Old Service']);
        $customer = Customer::factory()->create(['name' => 'Riya Sen', 'phone' => self::PHONE]);
        $tomorrow = today()->addDay();

        $booking = Booking::factory()->for($customer)->for($oldService)->confirmed()->create([
            'booking_code' => 'ABS-2001',
            'booking_date' => $tomorrow->toDateString(),
            'booking_time' => '11:00:00',
        ]);

        $this->bot()->handleMessage(self::PHONE, null, 'mng_'.$booking->id);
        $this->bot()->handleMessage(self::PHONE, null, 'act_update');

        $dateMessage = $this->lastMessageTo(self::PHONE);
        $this->assertSame('button', $dateMessage['interactive']['type']);
        $this->assertStringContainsString('Pick a new day', $dateMessage['interactive']['body']['text']);

        $directService = Service::query()->where('name', 'Clinic Visit')->firstOrFail();
        $session = $this->botSession(self::PHONE);
        $this->assertSame(BotStep::ReschedulingDate, $session->current_step);
        $this->assertSame([
            'booking_id' => $booking->id,
            'service_id' => $directService->id,
        ], $session->payload);

        $this->bot()->handleMessage(self::PHONE, null, 'date_'.$tomorrow->toDateString());

        $timeMessage = $this->lastMessageTo(self::PHONE);
        $this->assertSame('list', $timeMessage['interactive']['type']);
        $rows = $timeMessage['interactive']['action']['sections'][0]['rows'];
        $this->assertSame('Clinic Visit • 15 min', $rows[0]['description']);

        $this->bot()->handleMessage(self::PHONE, null, 'time_12:00');

        $updatedMessage = $this->lastMessageTo(self::PHONE);
        $this->assertStringContainsString('Booking Updated', $updatedMessage['interactive']['body']['text']);
        $this->assertStringContainsString('Clinic Visit', $updatedMessage['interactive']['body']['text']);
        $this->assertStringContainsString('₹500', $updatedMessage['interactive']['body']['text']);

        $booking->refresh();
        $this->assertSame($directService->id, $booking->service_id);
        $this->assertSame('12:00:00', $booking->booking_time);
        $this->assertSame(BotStep::Idle, $this->botSession(self::PHONE)->current_step);
    }

    public function test_cancel_booking_requires_confirmation_and_notifies_admin(): void
    {
        config(['whatsapp.admin_phone' => '98765 00000']);

        $service = Service::factory()->create(['name' => 'Gold Facial', 'price' => 1200]);
        $customer = Customer::factory()->create(['name' => 'Priya Sharma', 'phone' => self::PHONE]);
        $booking = Booking::factory()->for($customer)->for($service)->confirmed()->create([
            'booking_code' => 'ABS-2001',
            'booking_date' => today()->addDay()->toDateString(),
            'booking_time' => '11:00:00',
        ]);

        $this->bot()->handleMessage(self::PHONE, null, 'mng_'.$booking->id);
        $this->bot()->handleMessage(self::PHONE, null, 'act_cancel');

        $confirmMessage = $this->lastMessageTo(self::PHONE);
        $this->assertSame('interactive', $confirmMessage['type']);
        $this->assertSame('button', $confirmMessage['interactive']['type']);
        $body = $confirmMessage['interactive']['body']['text'];
        $this->assertStringContainsString('Cancel Booking?', $body);
        $this->assertStringContainsString('ABS-2001', $body);
        $this->assertStringContainsString('Gold Facial', $body);

        $buttons = array_column($confirmMessage['interactive']['action']['buttons'], 'reply');
        $this->assertSame(['act_confirm_cancel', 'act_keep_booking'], array_column($buttons, 'id'));
        $this->assertSame(BotStep::ConfirmingCancel, $this->botSession(self::PHONE)->current_step);
        $this->assertSame(BookingStatus::Confirmed, $booking->fresh()->status);

        $this->bot()->handleMessage(self::PHONE, null, 'act_confirm_cancel');

        $cancelledMessage = $this->lastMessageTo(self::PHONE);
        $this->assertSame('interactive', $cancelledMessage['type']);
        $this->assertSame('button', $cancelledMessage['interactive']['type']);
        $body = $cancelledMessage['interactive']['body']['text'];
        $this->assertStringContainsString('Booking Cancelled', $body);
        $this->assertStringContainsString('ABS-2001', $body);
        $this->assertStringContainsString('Gold Facial', $body);
        $buttons = array_column($cancelledMessage['interactive']['action']['buttons'], 'reply');
        $this->assertSame(['btn_book', 'btn_my_bookings'], array_column($buttons, 'id'));

        $this->assertSame(BookingStatus::Cancelled, $booking->fresh()->status);
        $this->assertSame(BotStep::Idle, $this->botSession(self::PHONE)->current_step);

        $adminMessages = $this->sentMessagesTo('919876500000');
        $this->assertCount(1, $adminMessages);
        $this->assertSame('text', $adminMessages[0]['type']);
        $adminBody = $adminMessages[0]['text']['body'];
        $this->assertStringContainsString('Booking Cancelled Alert', $adminBody);
        $this->assertStringContainsString('Priya Sharma', $adminBody);
        $this->assertStringContainsString(self::PHONE, $adminBody);
        $this->assertStringContainsString('Gold Facial', $adminBody);
        $this->assertStringContainsString('ABS-2001', $adminBody);
        $this->assertStringContainsString('₹1,200', $adminBody);
    }

    public function test_keeping_booking_after_cancel_prompt_keeps_it_confirmed(): void
    {
        $service = Service::factory()->create(['name' => 'Gold Facial']);
        $customer = Customer::factory()->create(['phone' => self::PHONE]);
        $booking = Booking::factory()->for($customer)->for($service)->confirmed()->create([
            'booking_code' => 'ABS-2001',
            'booking_date' => today()->addDay()->toDateString(),
            'booking_time' => '11:00:00',
        ]);

        $this->bot()->handleMessage(self::PHONE, null, 'mng_'.$booking->id);
        $this->bot()->handleMessage(self::PHONE, null, 'act_cancel');
        $this->bot()->handleMessage(self::PHONE, null, 'act_keep_booking');

        $keptMessage = $this->lastMessageTo(self::PHONE);
        $this->assertSame('interactive', $keptMessage['type']);
        $this->assertSame('button', $keptMessage['interactive']['type']);
        $body = $keptMessage['interactive']['body']['text'];
        $this->assertStringContainsString('Booking Kept', $body);
        $this->assertStringContainsString('ABS-2001', $body);

        $buttons = array_column($keptMessage['interactive']['action']['buttons'], 'reply');
        $this->assertSame(['btn_my_bookings', 'btn_book'], array_column($buttons, 'id'));

        $this->assertSame(BookingStatus::Confirmed, $booking->fresh()->status);
        $this->assertSame(BotStep::Idle, $this->botSession(self::PHONE)->current_step);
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
     * @return array<int, array<string, mixed>>
     */
    private function sentMessagesTo(string $phone): array
    {
        return array_values(array_filter(
            $this->sentMessages(),
            fn (array $message): bool => $message['to'] === $phone,
        ));
    }

    /**
     * @return array<string, mixed>
     */
    private function lastMessageTo(string $phone): array
    {
        $messages = $this->sentMessagesTo($phone);
        $this->assertNotEmpty($messages, 'Expected at least one WhatsApp message to be sent to '.$phone.'.');

        return $messages[array_key_last($messages)];
    }
}
