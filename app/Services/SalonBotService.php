<?php

namespace App\Services;

use App\Enums\BookingStatus;
use App\Enums\BotStep;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\Service;
use App\Models\WhatsappSession;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

class SalonBotService
{
    private const BTN_BOOK = 'btn_book';

    private const BTN_SERVICES = 'btn_services';

    private const BTN_MY_BOOKINGS = 'btn_my_bookings';

    private const SERVICE_PREFIX = 'svc_';

    private const DATE_PREFIX = 'date_';

    private const TIME_PREFIX = 'time_';

    private const MAX_DATE_OPTIONS = 3;

    private const FLOW_DROPDOWN_TITLE_LIMIT = 30;

    private const DIVIDER = '━━━━━━━━━━━━━━━━';

    /**
     * @var array<int, string>
     */
    private const WELCOME_KEYWORDS = [
        'hi',
        'hii',
        'hello',
        'hey',
        'menu',
        'book',
        'book appointment',
        'start',
        'namaste',
        'namaskar',
        'reset',
        'home',
    ];

    public function __construct(private readonly WhatsAppService $whatsApp) {}

    /**
     * Parse an incoming Meta WhatsApp message and route it to the state machine.
     *
     * @param  array<string, mixed>  $message
     */
    public function handleIncomingMessage(array $message): void
    {
        $phone = $this->normalizePhone((string) ($message['from'] ?? ''));

        if ($phone === '') {
            return;
        }

        if ($this->isAdminPhone($phone)) {
            $this->sendAdminBookingBlockedNotice($phone);

            return;
        }

        $type = (string) ($message['type'] ?? 'text');

        if ($type === 'text') {
            $this->handleMessage($phone, (string) ($message['text']['body'] ?? ''));

            return;
        }

        if ($type === 'interactive') {
            $interactive = $message['interactive'] ?? [];

            if (($interactive['type'] ?? null) === 'nfm_reply') {
                $this->handleFlowResponse($phone, $interactive['nfm_reply']['response_json'] ?? null);

                return;
            }

            $selectionId = $interactive['button_reply']['id'] ?? $interactive['list_reply']['id'] ?? null;

            if (is_string($selectionId) && $selectionId !== '') {
                $this->handleMessage($phone, null, $selectionId);

                return;
            }

            $this->handleMessage($phone, null, null);

            return;
        }

        if ($type === 'button') {
            $selectionId = $message['button']['payload'] ?? null;

            if (is_string($selectionId) && $selectionId !== '') {
                $this->handleMessage($phone, null, $selectionId);

                return;
            }
        }

        $this->whatsApp->sendTextMessage(
            $phone,
            implode("\n", [
                '🙈 *Oops! I can only read text messages right now.*',
                '',
                'Please reply *MENU* to see how I can help you. ✨',
            ]),
        );
    }

    /**
     * Handle a message from a customer's phone number through the booking state machine.
     */
    public function handleMessage(string $phone, ?string $text = null, ?string $selectionId = null): void
    {
        $phone = $this->normalizePhone($phone);

        if ($phone === '') {
            return;
        }

        if ($this->isAdminPhone($phone)) {
            $this->sendAdminBookingBlockedNotice($phone);

            return;
        }

        $text = $text !== null ? trim($text) : null;
        $selectionId = $selectionId !== null ? trim($selectionId) : null;

        $session = $this->getSession($phone);
        $session->forceFill(['last_interaction_at' => now()])->save();

        if ($selectionId === self::BTN_SERVICES) {
            $this->handleServicesList($phone, $session);

            return;
        }

        if ($selectionId === self::BTN_MY_BOOKINGS) {
            $this->handleMyBookings($phone, $session);

            return;
        }

        if ($selectionId === self::BTN_BOOK) {
            $this->startBooking($phone, $session);

            return;
        }

        if ($this->isWelcomeKeyword($text)) {
            $this->sendWelcomeMenu($phone, $session);

            return;
        }

        if ($session->current_step === null || $session->current_step === BotStep::Idle) {
            $this->sendWelcomeMenu($phone, $session);

            return;
        }

        match ($session->current_step) {
            BotStep::SelectingService => $this->handleServiceSelection($phone, $session, $selectionId),
            BotStep::SelectingDate => $this->handleDateSelection($phone, $session, $selectionId),
            BotStep::SelectingTime => $this->handleTimeSelection($phone, $session, $selectionId),
            BotStep::EnteringName => $this->handleNameEntry($phone, $session, $text),
            default => $this->sendWelcomeMenu($phone, $session),
        };
    }

    public function normalizePhone(string $phone): string
    {
        $digits = preg_replace('/\D+/', '', $phone) ?? '';

        if ($digits === '') {
            return '';
        }

        $digits = ltrim($digits, '0');

        if ($digits === '') {
            return '';
        }

        if (strlen($digits) === 10) {
            return '91'.$digits;
        }

        return $digits;
    }

    private function getSession(string $phone): WhatsappSession
    {
        /** @var WhatsappSession $session */
        $session = WhatsappSession::query()->firstOrCreate(
            ['phone' => $phone],
            ['current_step' => BotStep::Idle, 'payload' => []],
        );

        return $session;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function updateSession(WhatsappSession $session, BotStep $step, array $payload = []): void
    {
        $session->update([
            'current_step' => $step,
            'payload' => $payload,
            'last_interaction_at' => now(),
        ]);
    }

    private function isWelcomeKeyword(?string $text): bool
    {
        if ($text === null || $text === '') {
            return false;
        }

        $normalized = preg_replace('/[^\p{L}\p{N}\s]+/u', ' ', mb_strtolower($text)) ?? '';
        $normalized = trim(preg_replace('/\s+/u', ' ', $normalized) ?? '');

        return in_array($normalized, self::WELCOME_KEYWORDS, true);
    }

    private function sendWelcomeMenu(string $phone, WhatsappSession $session): void
    {
        $this->updateSession($session, BotStep::Idle);

        $this->whatsApp->sendInteractiveButtons(
            $phone,
            implode("\n", [
                '✨ *Welcome to '.$this->studioName().'* ✨',
                '',
                'Where beauty meets elegance. 💫',
                'Book your appointment, explore our services, or check your upcoming visits — right here on WhatsApp.',
            ]),
            [
                ['id' => self::BTN_BOOK, 'title' => '📅 Book Appointment'],
                ['id' => self::BTN_SERVICES, 'title' => '💎 Service Menu'],
                ['id' => self::BTN_MY_BOOKINGS, 'title' => '📋 My Bookings'],
            ],
        );
    }

    /**
     * @return Collection<int, Service>
     */
    private function activeServices(): Collection
    {
        return Service::query()
            ->where('is_active', true)
            ->orderBy('category')
            ->orderBy('name')
            ->orderBy('id')
            ->get();
    }

    private function handleServicesList(string $phone, WhatsappSession $session): void
    {
        $this->updateSession($session, BotStep::Idle);

        $services = $this->activeServices();

        if ($services->isEmpty()) {
            $this->whatsApp->sendTextMessage(
                $phone,
                implode("\n", [
                    '✨ *Our service menu is being updated right now.*',
                    '',
                    'Please check back soon! 🙏',
                ]),
            );

            return;
        }

        $lines = ['💎 *Services & Prices*', self::DIVIDER, ''];

        foreach ($services->groupBy('category') as $category => $items) {
            $lines[] = $this->categoryHeading((string) $category);

            foreach ($items as $service) {
                $lines[] = "• {$service->name} — {$service->price_formatted} • 🕒 {$service->duration_minutes} min";
            }

            $lines[] = '';
        }

        $lines[] = self::DIVIDER;
        $lines[] = '💫 *Expert care, every time.*';
        $lines[] = 'Reply *BOOK* to reserve your slot.';

        $this->whatsApp->sendTextMessage($phone, trim(implode("\n", $lines)));

        $this->whatsApp->sendInteractiveButtons($phone, '✨ Ready when you are — shall we reserve your slot?', [
            ['id' => self::BTN_BOOK, 'title' => '📅 Book Now'],
        ]);
    }

    private function startBooking(string $phone, WhatsappSession $session): void
    {
        if ($this->activeServices()->isEmpty()) {
            $this->updateSession($session, BotStep::Idle);
            $this->whatsApp->sendTextMessage(
                $phone,
                '😔 Sorry, no services are available for booking right now. Please try again later.',
            );

            return;
        }

        if ($this->isFlowConfigured()) {
            $this->startFlowBooking($phone, $session);

            return;
        }

        $this->startServiceListBooking($phone, $session);
    }

    private function startServiceListBooking(string $phone, WhatsappSession $session): void
    {
        $this->updateSession($session, BotStep::SelectingService);

        $this->sendServiceList($phone, implode("\n", [
            '💇‍♀️ *Great choice!*',
            '',
            'Which service would you like to book today?',
        ]));
    }

    private function startFlowBooking(string $phone, WhatsappSession $session): void
    {
        $bookableDates = $this->bookableDates();

        if ($bookableDates === []) {
            $this->updateSession($session, BotStep::Idle);
            $this->whatsApp->sendTextMessage($phone, $this->noSlotsAvailableText());

            return;
        }

        $flowToken = (string) Str::uuid();

        $this->updateSession($session, BotStep::SelectingService, ['flow_token' => $flowToken]);

        $response = $this->whatsApp->sendBookingFlow(
            $phone,
            implode("\n", [
                '✨ *Let\'s get you booked!*',
                '',
                'Tap below to choose your service and preferred date from our calendar. 📅',
            ]),
            $flowToken,
            $this->flowScreenData($bookableDates),
        );

        if ($response !== null) {
            return;
        }

        $this->startServiceListBooking($phone, $session);
    }

    /**
     * Build the initial screen data for the booking Flow: service dropdown
     * options, calendar bounds and dates with no open slots.
     *
     * @param  array<int, Carbon>  $bookableDates
     * @return array<string, mixed>
     */
    private function flowScreenData(array $bookableDates): array
    {
        $minDate = $bookableDates[0];
        $maxDate = today()->addDays($this->bookingWindowDays());

        $services = $this->activeServices()
            ->take(200)
            ->map(fn (Service $service): array => [
                'id' => self::SERVICE_PREFIX.$service->id,
                'title' => Str::limit(
                    $this->categoryEmoji((string) $service->category).' '.$service->name,
                    self::FLOW_DROPDOWN_TITLE_LIMIT,
                    '',
                ),
                'description' => "{$service->price_formatted} • 🕒 {$service->duration_minutes} min",
            ])
            ->values()
            ->all();

        $unavailableDates = [];

        for ($date = today(); $date->lte($maxDate); $date->addDay()) {
            if ($date->lt($minDate)) {
                continue;
            }

            if ($this->availableTimeSlots($date) === []) {
                $unavailableDates[] = $date->toDateString();
            }
        }

        return [
            'services' => $services,
            'min_date' => $minDate->toDateString(),
            'max_date' => $maxDate->toDateString(),
            'unavailable_dates' => $unavailableDates,
        ];
    }

    private function sendServiceList(string $phone, string $bodyText): void
    {
        $sections = [];

        foreach ($this->activeServices()->groupBy('category') as $category => $items) {
            $rows = $items
                ->map(fn (Service $service): array => [
                    'id' => self::SERVICE_PREFIX.$service->id,
                    'title' => $service->name,
                    'description' => "{$service->price_formatted} • 🕒 {$service->duration_minutes} min",
                ])
                ->values()
                ->all();

            $sections[] = [
                'title' => $this->categoryLabel((string) $category),
                'rows' => $rows,
            ];
        }

        $this->whatsApp->sendInteractiveList($phone, $bodyText, '✨ Select Service', $sections);
    }

    private function handleServiceSelection(string $phone, WhatsappSession $session, ?string $selectionId): void
    {
        $serviceId = $this->extractPrefixedId($selectionId, self::SERVICE_PREFIX);
        $service = $serviceId !== null && ctype_digit($serviceId)
            ? Service::query()->find((int) $serviceId)
            : null;

        if ($service === null || ! $service->is_active) {
            $this->whatsApp->sendTextMessage($phone, '🙏 *Oops!* Please choose a service from the list below.');

            $this->sendServiceList($phone, '💇‍♀️ Which service would you like to book?');

            return;
        }

        $this->updateSession($session, BotStep::SelectingDate, ['service_id' => $service->id]);

        $this->sendDateOptions($phone, $session);
    }

    private function sendDateOptions(string $phone, WhatsappSession $session): void
    {
        $dates = $this->bookableDates();

        if ($dates === []) {
            $this->updateSession($session, BotStep::Idle);

            $this->whatsApp->sendTextMessage($phone, $this->noSlotsAvailableText());

            return;
        }

        $labels = [0 => '🌞 Today', 1 => '⛅ Tomorrow', 2 => '⏩ Day After'];
        $buttons = [];

        foreach (array_slice($dates, 0, self::MAX_DATE_OPTIONS) as $date) {
            $offset = (int) today()->diffInDays($date);
            $label = $labels[$offset] ?? '📅 '.$date->format('D');

            $buttons[] = [
                'id' => self::DATE_PREFIX.$date->toDateString(),
                'title' => $label.', '.$date->format('d M'),
            ];
        }

        $this->whatsApp->sendInteractiveButtons(
            $phone,
            implode("\n", [
                '📅 *Pick your preferred day*',
                '',
                'When would you like to visit us?',
            ]),
            $buttons,
        );
    }

    private function handleDateSelection(string $phone, WhatsappSession $session, ?string $selectionId): void
    {
        $payload = $session->payload ?? [];
        $service = $this->resolvePayloadService($payload);

        if ($service === null) {
            $this->startBooking($phone, $session);

            return;
        }

        $date = $this->parseDate($this->extractPrefixedId($selectionId, self::DATE_PREFIX));

        if ($date === null || ! $this->isDateInBookingWindow($date)) {
            $this->whatsApp->sendTextMessage($phone, '📅 Please choose one of the available dates below.');

            $this->sendDateOptions($phone, $session);

            return;
        }

        $payload = [
            'service_id' => $service->id,
            'date' => $date->toDateString(),
        ];

        $this->updateSession($session, BotStep::SelectingTime, $payload);

        $this->sendTimeOptions($phone, $session, $service, $date, $payload);
    }

    /**
     * Handle a completed booking Flow (interactive nfm_reply) and continue
     * with the time-slot list for the chosen service and date.
     */
    private function handleFlowResponse(string $phone, mixed $responseJson): void
    {
        $phone = $this->normalizePhone($phone);

        if ($phone === '') {
            return;
        }

        $session = $this->getSession($phone);
        $session->forceFill(['last_interaction_at' => now()])->save();

        $response = $this->decodeFlowResponse($responseJson);

        if ($response === null) {
            $this->whatsApp->sendTextMessage(
                $phone,
                '⚠️ We could not read your selection. Please reply *MENU* and try again.',
            );

            return;
        }

        $expectedToken = $session->payload['flow_token'] ?? null;
        $providedToken = $response['flow_token'] ?? null;

        if (! is_string($expectedToken) || $expectedToken === '' || ! is_string($providedToken) || ! hash_equals($expectedToken, $providedToken)) {
            $this->whatsApp->sendTextMessage(
                $phone,
                '⌛ This booking form has expired. Reply *MENU* to start a fresh booking.',
            );

            return;
        }

        $service = $this->resolveFlowService($response['service_id'] ?? null);
        $date = $this->parseDate($response['booking_date'] ?? null);

        if ($service === null || $date === null || ! $this->isDateInBookingWindow($date)) {
            $this->whatsApp->sendTextMessage(
                $phone,
                '⚠️ That selection is not valid. Please choose your service and date again.',
            );

            $this->startBooking($phone, $session);

            return;
        }

        if ($this->availableTimeSlots($date) === []) {
            $this->whatsApp->sendTextMessage(
                $phone,
                '😔 Sorry, no slots are available on '.$date->format('D, d M').'. Please pick another date.',
            );

            $this->startBooking($phone, $session);

            return;
        }

        $payload = [
            'service_id' => $service->id,
            'date' => $date->toDateString(),
        ];

        $this->updateSession($session, BotStep::SelectingTime, $payload);

        $this->sendTimeOptions($phone, $session, $service, $date, $payload);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function decodeFlowResponse(mixed $responseJson): ?array
    {
        if (is_array($responseJson)) {
            return $responseJson;
        }

        if (! is_string($responseJson) || trim($responseJson) === '') {
            return null;
        }

        $decoded = json_decode($responseJson, true);

        return is_array($decoded) ? $decoded : null;
    }

    private function resolveFlowService(mixed $selectionId): ?Service
    {
        if (! is_string($selectionId)) {
            return null;
        }

        $serviceId = $this->extractPrefixedId($selectionId, self::SERVICE_PREFIX);

        if ($serviceId === null || ! ctype_digit($serviceId)) {
            return null;
        }

        $service = Service::query()->find((int) $serviceId);

        return $service !== null && $service->is_active ? $service : null;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function sendTimeOptions(
        string $phone,
        WhatsappSession $session,
        Service $service,
        Carbon $date,
        array $payload,
    ): void {
        $slots = $this->availableTimeSlots($date);

        if ($slots === []) {
            $this->updateSession($session, BotStep::SelectingDate, $payload);

            $this->whatsApp->sendTextMessage(
                $phone,
                '😔 Sorry, all slots on '.$date->format('D, d M').' are already booked. Please choose another date.',
            );

            $this->sendDateOptions($phone, $session);

            return;
        }

        $rows = [];

        foreach ($slots as $slot) {
            $rows[] = [
                'id' => self::TIME_PREFIX.$slot,
                'title' => $this->clockEmoji($slot).' '.Carbon::createFromFormat('H:i', $slot)->format('g:i A'),
                'description' => "{$service->name} • {$service->duration_minutes} min",
            ];
        }

        $this->whatsApp->sendInteractiveList(
            $phone,
            implode("\n", [
                '🕰️ *Choose your time*',
                '',
                'Available slots for '.$date->format('D, d M').':',
            ]),
            '⏰ Select Time',
            [
                ['title' => '✨ Available Slots', 'rows' => $rows],
            ],
        );
    }

    private function handleTimeSelection(string $phone, WhatsappSession $session, ?string $selectionId): void
    {
        $payload = $session->payload ?? [];
        $service = $this->resolvePayloadService($payload);
        $date = $this->parseDate($payload['date'] ?? null);

        if ($service === null || $date === null) {
            $this->startBooking($phone, $session);

            return;
        }

        $rawTime = $this->extractPrefixedId($selectionId, self::TIME_PREFIX);
        $slots = $this->availableTimeSlots($date);

        if ($rawTime === null || ! in_array($rawTime, $slots, true)) {
            $this->whatsApp->sendTextMessage(
                $phone,
                '⚠️ That time slot is no longer available. Please pick another one below.',
            );

            $this->sendTimeOptions($phone, $session, $service, $date, $payload);

            return;
        }

        $payload['time'] = $rawTime.':00';

        $customer = Customer::query()->firstWhere('phone', $phone);

        if ($customer === null || blank($customer->name)) {
            $this->updateSession($session, BotStep::EnteringName, $payload);

            $this->whatsApp->sendTextMessage(
                $phone,
                $this->bookingSummaryText($service, $date, $rawTime)
                    ."\n\nPlease reply with your full name to confirm. ✍️",
            );

            return;
        }

        $this->createConfirmedBooking($phone, $session, $customer, $service, $date, $payload['time']);
    }

    private function handleNameEntry(string $phone, WhatsappSession $session, ?string $text): void
    {
        $payload = $session->payload ?? [];
        $service = $this->resolvePayloadService($payload);
        $date = $this->parseDate($payload['date'] ?? null);
        $time = $payload['time'] ?? null;

        if ($service === null || $date === null || ! is_string($time) || $time === '') {
            $this->startBooking($phone, $session);

            return;
        }

        $name = $text !== null ? trim(preg_replace('/\s+/u', ' ', $text) ?? '') : '';

        if (mb_strlen($name) < 2 || mb_strlen($name) > 100 || ! preg_match('/\p{L}/u', $name)) {
            $this->whatsApp->sendTextMessage(
                $phone,
                '✍️ Please reply with your full name to confirm your booking.',
            );

            return;
        }

        /** @var Customer $customer */
        $customer = Customer::query()->firstOrNew(['phone' => $phone]);
        $customer->name = $name;
        $customer->save();

        $this->createConfirmedBooking($phone, $session, $customer, $service, $date, $time);
    }

    private function createConfirmedBooking(
        string $phone,
        WhatsappSession $session,
        Customer $customer,
        Service $service,
        Carbon $date,
        string $time,
    ): void {
        $normalizedTime = Carbon::parse($time)->format('H:i:s');
        $slotKey = Carbon::parse($time)->format('H:i');

        try {
            $booking = DB::transaction(function () use ($customer, $service, $date, $normalizedTime, $slotKey): ?Booking {
                $slotTaken = Booking::query()
                    ->whereDate('booking_date', $date->toDateString())
                    ->blockingSlots()
                    ->get(['booking_time'])
                    ->contains(fn (Booking $booking): bool => Carbon::parse($booking->booking_time)->format('H:i') === $slotKey);

                if ($slotTaken) {
                    return null;
                }

                return Booking::query()->create([
                    'booking_code' => $this->generateBookingCode(),
                    'customer_id' => $customer->id,
                    'service_id' => $service->id,
                    'booking_date' => $date->toDateString(),
                    'booking_time' => $normalizedTime,
                    'status' => BookingStatus::Confirmed,
                    'reminder_sent' => false,
                ]);
            }, 3);
        } catch (Throwable $exception) {
            report($exception);

            $this->whatsApp->sendTextMessage(
                $phone,
                '😔 Something went wrong while confirming your booking. Please try again in a moment.',
            );

            return;
        }

        if ($booking === null) {
            $payload = [
                'service_id' => $service->id,
                'date' => $date->toDateString(),
            ];

            $this->updateSession($session, BotStep::SelectingTime, $payload);

            $this->whatsApp->sendTextMessage(
                $phone,
                '⏳ Sorry, that slot was just booked by someone else. Please choose another time.',
            );

            $this->sendTimeOptions($phone, $session, $service, $date, $payload);

            return;
        }

        $this->updateSession($session, BotStep::Idle);

        $booking->loadMissing(['customer', 'service']);

        $this->whatsApp->sendInteractiveButtons($phone, $this->confirmationText($booking), [
            ['id' => self::BTN_BOOK, 'title' => '📅 Book Another'],
            ['id' => self::BTN_MY_BOOKINGS, 'title' => '📋 My Bookings'],
        ]);

        $this->notifyAdminOfBooking($booking);
    }

    private function notifyAdminOfBooking(Booking $booking): void
    {
        $adminPhones = $this->adminPhones();

        if ($adminPhones === []) {
            return;
        }

        $message = $this->adminBookingAlertText($booking);

        foreach ($adminPhones as $adminPhone) {
            $this->whatsApp->sendTextMessage($adminPhone, $message);
        }
    }

    /**
     * @return array<int, string>
     */
    private function adminPhones(): array
    {
        $configured = (string) config('whatsapp.admin_phone');

        if (trim($configured) === '') {
            return [];
        }

        $phones = [];

        foreach (explode(',', $configured) as $phone) {
            $normalized = $this->normalizePhone($phone);

            if ($normalized !== '' && ! in_array($normalized, $phones, true)) {
                $phones[] = $normalized;
            }
        }

        return $phones;
    }

    private function isAdminPhone(string $phone): bool
    {
        return in_array($this->normalizePhone($phone), $this->adminPhones(), true);
    }

    private function sendAdminBookingBlockedNotice(string $phone): void
    {
        $this->whatsApp->sendTextMessage(
            $phone,
            implode("\n", [
                '🙏 *Studio Admin Number*',
                '',
                'This number is registered for booking alerts only and cannot make bookings.',
                '',
                'Please use a customer WhatsApp number to book an appointment. ✨',
            ]),
        );
    }

    private function adminBookingAlertText(Booking $booking): string
    {
        $customer = $booking->customer;
        $service = $booking->service;
        $today = today();

        $todaysAppointments = Booking::query()
            ->whereDate('booking_date', $today->toDateString())
            ->where('status', '!=', BookingStatus::Cancelled->value)
            ->count();

        $bookedToday = Booking::query()
            ->whereDate('created_at', $today->toDateString())
            ->where('status', '!=', BookingStatus::Cancelled->value)
            ->count();

        $lines = [
            '🔔 *New Booking Alert*',
            '',
            '👤 *Customer:* '.($customer?->name ?? 'Guest'),
            '📞 *Phone:* '.($customer?->phone ?? '-'),
            '💆 *Service:* '.($service?->name ?? 'Service'),
            '📅 *Date:* '.($booking->booking_date?->format('D, d M Y') ?? '-'),
            '🕰️ *Time:* '.($booking->booking_time_formatted ?? '-'),
            '🎟️ *Booking ID:* '.$booking->booking_code,
        ];

        if ($service !== null) {
            $lines[] = '💰 *Amount:* '.$service->price_formatted;
        }

        return implode("\n", [
            ...$lines,
            '',
            self::DIVIDER,
            "📊 *Today's Appointments:* ".$todaysAppointments,
            '🗓️ *Booked Today:* '.$bookedToday,
            self::DIVIDER,
            '',
            '✅ Customer has been notified on WhatsApp.',
        ]);
    }

    /**
     * Generate available hourly slots between opening and closing time, skipping booked and past slots.
     *
     * @return array<int, string>
     */
    public function availableTimeSlots(Carbon $date): array
    {
        if ($date->lt(today())) {
            return [];
        }

        $bookedSlots = Booking::query()
            ->whereDate('booking_date', $date->toDateString())
            ->blockingSlots()
            ->pluck('booking_time')
            ->map(fn (string $time): string => Carbon::parse($time)->format('H:i'))
            ->all();

        $interval = max(1, (int) config('whatsapp.slot_interval_minutes', 60));
        $cursor = Carbon::parse($date->toDateString().' '.config('whatsapp.open_time', '10:00'));
        $closing = Carbon::parse($date->toDateString().' '.config('whatsapp.close_time', '19:00'));
        $now = now();

        $slots = [];

        while ($cursor->lte($closing)) {
            $slot = $cursor->format('H:i');
            $isPast = $date->isToday() && $cursor->lte($now);

            if (! $isPast && ! in_array($slot, $bookedSlots, true)) {
                $slots[] = $slot;
            }

            $cursor->addMinutes($interval);
        }

        return $slots;
    }

    private function handleMyBookings(string $phone, WhatsappSession $session): void
    {
        $this->updateSession($session, BotStep::Idle);

        $customer = Customer::query()->firstWhere('phone', $phone);

        $bookings = $customer === null
            ? collect()
            : Booking::query()
                ->with('service')
                ->where('customer_id', $customer->id)
                ->upcoming()
                ->whereIn('status', [
                    BookingStatus::Pending->value,
                    BookingStatus::Confirmed->value,
                ])
                ->orderBy('booking_date')
                ->orderBy('booking_time')
                ->limit(10)
                ->get();

        if ($bookings->isEmpty()) {
            $this->whatsApp->sendTextMessage(
                $phone,
                implode("\n", [
                    '🗓️ *You have no upcoming bookings yet.*',
                    '',
                    'Your calendar is wide open — shall we reserve a slot for you? ✨',
                ]),
            );

            $this->whatsApp->sendInteractiveButtons($phone, 'Would you like to book an appointment?', [
                ['id' => self::BTN_BOOK, 'title' => '📅 Book Now'],
            ]);

            return;
        }

        $lines = ['🗓️ *Your Upcoming Bookings*', self::DIVIDER];

        foreach ($bookings->values() as $index => $booking) {
            $serviceName = $booking->service?->name ?? 'Service';
            $price = $booking->service?->price_formatted ?? '-';

            $lines[] = '';
            $lines[] = ($index + 1).'. *'.$booking->booking_code.'* — '.$serviceName;
            $lines[] = '   📆 '.$booking->booking_date->format('D, d M Y').' • '.Carbon::parse($booking->booking_time)->format('g:i A');
            $lines[] = '   💰 '.$price.' • '.$this->statusBadge($booking->status);
        }

        $lines[] = '';
        $lines[] = self::DIVIDER;
        $lines[] = '💬 Reply *MENU* anytime to manage your bookings.';

        $this->whatsApp->sendTextMessage($phone, trim(implode("\n", $lines)));
    }

    private function generateBookingCode(): string
    {
        $prefix = (string) config('whatsapp.booking_code_prefix', 'ABS-');
        $start = (int) config('whatsapp.booking_code_start', 1001);

        $maxUsed = Booking::query()
            ->whereLike('booking_code', $prefix.'%', caseSensitive: false)
            ->pluck('booking_code')
            ->map(fn (string $code): int => (int) substr($code, strlen($prefix)))
            ->max();

        return $prefix.max($start, ((int) $maxUsed) + 1);
    }

    private function confirmationText(Booking $booking): string
    {
        $booking->loadMissing(['service', 'customer']);
        $service = $booking->service;
        $customerName = $booking->customer?->name;

        return implode("\n", [
            '✅ *Booking Confirmed*',
            '',
            filled($customerName)
                ? "Thank you, {$customerName}! Your appointment is locked in. 💫"
                : 'Your appointment is locked in. 💫',
            '',
            self::DIVIDER,
            '🎟️ *Booking ID:* '.$booking->booking_code,
            '💆 *Service:* '.($service?->name ?? 'N/A'),
            '📅 *Date:* '.$booking->booking_date->format('D, d M Y'),
            '🕰️ *Time:* '.Carbon::parse($booking->booking_time)->format('g:i A'),
            '💰 *Amount:* '.($service?->price_formatted ?? 'N/A'),
            self::DIVIDER,
            '',
            '📍 *Studio Address:*',
            (string) config('whatsapp.studio_address'),
            '',
            '🕘 *Timings:* '.$this->openingHoursText(),
            '',
            "We can't wait to pamper you! 🌸",
        ]);
    }

    private function bookingSummaryText(Service $service, Carbon $date, string $time): string
    {
        return implode("\n", [
            '✨ *Almost done!*',
            '',
            '📋 *Booking Summary*',
            self::DIVIDER,
            '💆 *Service:* '.$service->name,
            '📅 *Date:* '.$date->format('D, d M Y'),
            '🕰️ *Time:* '.Carbon::createFromFormat('H:i', $time)->format('g:i A'),
            '💰 *Price:* '.$service->price_formatted,
            self::DIVIDER,
        ]);
    }

    private function categoryHeading(string $category): string
    {
        $name = trim($category) !== '' ? trim($category) : 'Services';

        return $this->categoryEmoji($name).' *'.$name.'*';
    }

    private function categoryLabel(string $category): string
    {
        $name = trim($category) !== '' ? trim($category) : 'Services';

        return $this->categoryEmoji($name).' '.$name;
    }

    private function categoryEmoji(string $category): string
    {
        return match (mb_strtolower(trim($category))) {
            'hair' => '💇‍♀️',
            'skin', 'facial' => '✨',
            'spa' => '🌿',
            'makeup' => '💄',
            'nails', 'nail' => '💅',
            'waxing' => '🌺',
            'threading' => '🧵',
            'massage' => '💆‍♀️',
            'bridal' => '👰',
            'men', 'grooming' => '💈',
            default => '✦',
        };
    }

    private function clockEmoji(string $time): string
    {
        $hour = (int) Carbon::createFromFormat('H:i', $time)->format('G');

        $clocks = ['🕛', '🕐', '🕑', '🕒', '🕓', '🕔', '🕕', '🕖', '🕗', '🕘', '🕙', '🕚'];

        return $clocks[$hour % 12];
    }

    private function statusBadge(BookingStatus $status): string
    {
        return match ($status) {
            BookingStatus::Confirmed => '✅ '.$status->label(),
            BookingStatus::Pending => '⏳ '.$status->label(),
            BookingStatus::Cancelled => '❌ '.$status->label(),
            BookingStatus::Completed => '🏁 '.$status->label(),
        };
    }

    private function studioName(): string
    {
        $studioName = trim((string) config('whatsapp.studio_name'));

        return $studioName !== '' ? $studioName : 'Amarpali Beauty Studio';
    }

    private function openingHoursText(): string
    {
        $openTime = Carbon::createFromFormat('H:i', (string) config('whatsapp.open_time', '10:00'));
        $closeTime = Carbon::createFromFormat('H:i', (string) config('whatsapp.close_time', '19:00'));

        return $openTime->format('g:i A').' – '.$closeTime->format('g:i A');
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function resolvePayloadService(array $payload): ?Service
    {
        $serviceId = $payload['service_id'] ?? null;

        if (! is_numeric($serviceId)) {
            return null;
        }

        $service = Service::query()->find((int) $serviceId);

        return $service !== null && $service->is_active ? $service : null;
    }

    private function extractPrefixedId(?string $selectionId, string $prefix): ?string
    {
        if ($selectionId === null || ! str_starts_with($selectionId, $prefix)) {
            return null;
        }

        $value = substr($selectionId, strlen($prefix));

        return $value !== '' ? $value : null;
    }

    private function parseDate(mixed $value): ?Carbon
    {
        if (! is_string($value) || $value === '') {
            return null;
        }

        try {
            $date = Carbon::createFromFormat('Y-m-d', $value)->startOfDay();
        } catch (Throwable) {
            return null;
        }

        return $date->toDateString() === $value ? $date : null;
    }

    private function isFlowConfigured(): bool
    {
        return filled(config('whatsapp.flow_id'));
    }

    private function bookingWindowDays(): int
    {
        return max(0, (int) config('whatsapp.booking_days_ahead', 2));
    }

    private function isDateInBookingWindow(Carbon $date): bool
    {
        return $date->gte(today()) && $date->lte(today()->addDays($this->bookingWindowDays()));
    }

    /**
     * Dates inside the booking window that still have at least one open slot.
     *
     * @return array<int, Carbon>
     */
    private function bookableDates(): array
    {
        $dates = [];

        for ($offset = 0; $offset <= $this->bookingWindowDays(); $offset++) {
            $date = today()->addDays($offset);

            if ($this->availableTimeSlots($date) !== []) {
                $dates[] = $date;
            }
        }

        return $dates;
    }

    private function noSlotsAvailableText(): string
    {
        return implode("\n", [
            '😔 *All slots are booked for the next few days.*',
            '',
            'Please try again soon, or reply *MENU* to return to the main menu. 🙏',
        ]);
    }
}
