<?php

namespace Tests\Feature;

use App\Services\WhatsAppService;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use Tests\TestCase;

class WhatsAppServiceTest extends TestCase
{
    private int $whatsAppResponseStatus = 200;

    protected function setUp(): void
    {
        parent::setUp();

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

    public function test_send_text_message_posts_expected_payload_to_cloud_api(): void
    {
        $response = app(WhatsAppService::class)->sendTextMessage('919876543210', 'Hello 👋');

        $this->assertSame('wamid.outgoing', $response['messages'][0]['id'] ?? null);

        Http::assertSent(function (ClientRequest $request): bool {
            $data = $request->data();

            return $request->url() === 'https://graph.facebook.com/v21.0/1234567890/messages'
                && $request->hasHeader('Authorization', 'Bearer test-access-token')
                && $data['messaging_product'] === 'whatsapp'
                && $data['recipient_type'] === 'individual'
                && $data['to'] === '919876543210'
                && $data['type'] === 'text'
                && $data['text']['preview_url'] === false
                && $data['text']['body'] === 'Hello 👋';
        });
    }

    public function test_button_message_limits_to_three_buttons_and_truncates_titles(): void
    {
        app(WhatsAppService::class)->sendInteractiveButtons('919876543210', 'Pick one', [
            ['id' => 'btn_1', 'title' => 'Book Appointment'],
            ['id' => 'btn_2', 'title' => 'This title is definitely longer than twenty chars'],
            ['id' => 'btn_3', 'title' => 'Services & Prices'],
            ['id' => 'btn_4', 'title' => 'Ignored Button'],
        ]);

        Http::assertSent(function (ClientRequest $request): bool {
            $data = $request->data();
            $buttons = $data['interactive']['action']['buttons'] ?? [];

            if (count($buttons) !== 3) {
                return false;
            }

            $replies = array_column($buttons, 'reply');

            return $data['type'] === 'interactive'
                && $data['interactive']['type'] === 'button'
                && $data['interactive']['body']['text'] === 'Pick one'
                && array_column($replies, 'id') === ['btn_1', 'btn_2', 'btn_3']
                && collect($replies)->every(fn (array $reply): bool => mb_strlen($reply['title']) <= 20)
                && mb_strlen($replies[1]['title']) === 20;
        });
    }

    public function test_list_message_limits_total_rows_to_ten_and_truncates_fields(): void
    {
        $sections = [];

        for ($section = 1; $section <= 3; $section++) {
            $rows = [];

            for ($row = 1; $row <= 5; $row++) {
                $rows[] = [
                    'id' => "row_{$section}_{$row}",
                    'title' => 'A very long service title that exceeds the limit',
                    'description' => str_repeat('Description ', 10),
                ];
            }

            $sections[] = [
                'title' => 'A very long section title exceeding the limit',
                'rows' => $rows,
            ];
        }

        app(WhatsAppService::class)->sendInteractiveList(
            '919876543210',
            'Choose an option',
            'A very long button label indeed',
            $sections,
        );

        Http::assertSent(function (ClientRequest $request): bool {
            $interactive = $request->data()['interactive'] ?? [];
            $sentSections = $interactive['action']['sections'] ?? [];
            $totalRows = array_sum(array_map(fn (array $section): int => count($section['rows']), $sentSections));

            return $interactive['type'] === 'list'
                && $interactive['body']['text'] === 'Choose an option'
                && $totalRows === 10
                && count($sentSections) === 2
                && mb_strlen($interactive['action']['button']) <= 20
                && mb_strlen($sentSections[0]['title']) <= 24
                && mb_strlen($sentSections[0]['rows'][0]['title']) <= 24
                && mb_strlen($sentSections[0]['rows'][0]['description']) <= 72;
        });
    }

    public function test_interactive_buttons_require_at_least_one_button(): void
    {
        $this->expectException(InvalidArgumentException::class);

        app(WhatsAppService::class)->sendInteractiveButtons('919876543210', 'No buttons', []);
    }

    public function test_interactive_list_requires_at_least_one_row(): void
    {
        $this->expectException(InvalidArgumentException::class);

        app(WhatsAppService::class)->sendInteractiveList('919876543210', 'No rows', 'Open', [
            ['title' => 'Empty', 'rows' => []],
        ]);
    }

    public function test_messages_are_skipped_when_credentials_are_missing(): void
    {
        config([
            'whatsapp.access_token' => null,
            'whatsapp.phone_number_id' => null,
        ]);

        $service = app(WhatsAppService::class);

        $this->assertFalse($service->isConfigured());
        $this->assertNull($service->sendTextMessage('919876543210', 'Hi there'));
        Http::assertNothingSent();
    }

    public function test_failed_api_response_returns_null(): void
    {
        $this->whatsAppResponseStatus = 401;

        $this->assertNull(app(WhatsAppService::class)->sendTextMessage('919876543210', 'Hi there'));

        Http::assertSentCount(1);
    }

    public function test_button_message_uses_https_brand_header_image_and_footer(): void
    {
        config([
            'whatsapp.studio_name' => 'Amarpali Beauty Studio',
            'whatsapp.header_image_url' => 'https://cdn.example.com/amarpali-banner.png',
            'whatsapp.message_footer' => 'Amarpali Beauty Studio • Raipur',
        ]);

        app(WhatsAppService::class)->sendInteractiveButtons('919876543210', 'Pick one', [
            ['id' => 'btn_1', 'title' => 'Book Now'],
        ]);

        Http::assertSent(function (ClientRequest $request): bool {
            $interactive = $request->data()['interactive'] ?? [];

            return ($interactive['header'] ?? null) === [
                'type' => 'image',
                'image' => ['link' => 'https://cdn.example.com/amarpali-banner.png'],
            ]
                && ($interactive['footer'] ?? null) === ['text' => 'Amarpali Beauty Studio • Raipur'];
        });
    }

    public function test_button_message_uses_default_banner_from_https_app_url(): void
    {
        config([
            'whatsapp.studio_name' => 'Amarpali Beauty Studio',
            'whatsapp.header_image_url' => null,
            'app.url' => 'https://amarpali-automation-api.onrender.com',
        ]);

        app(WhatsAppService::class)->sendInteractiveButtons('919876543210', 'Pick one', [
            ['id' => 'btn_1', 'title' => 'Book Now'],
        ]);

        Http::assertSent(function (ClientRequest $request): bool {
            $interactive = $request->data()['interactive'] ?? [];

            return ($interactive['header'] ?? null) === [
                'type' => 'image',
                'image' => ['link' => 'https://amarpali-automation-api.onrender.com/images/amarpali-banner.png'],
            ];
        });
    }

    public function test_button_message_falls_back_to_text_header_when_image_url_is_not_https(): void
    {
        config([
            'whatsapp.studio_name' => 'Amarpali Beauty Studio',
            'whatsapp.header_image_url' => null,
            'app.url' => 'http://localhost:8000',
        ]);

        app(WhatsAppService::class)->sendInteractiveButtons('919876543210', 'Pick one', [
            ['id' => 'btn_1', 'title' => 'Book Now'],
        ]);

        Http::assertSent(function (ClientRequest $request): bool {
            $interactive = $request->data()['interactive'] ?? [];

            return ($interactive['header'] ?? null) === [
                'type' => 'text',
                'text' => 'Amarpali Beauty Studio',
            ];
        });
    }

    public function test_list_message_uses_text_header_and_footer(): void
    {
        config([
            'whatsapp.studio_name' => 'Amarpali Beauty Studio',
            'whatsapp.header_image_url' => 'https://cdn.example.com/amarpali-banner.png',
            'whatsapp.message_footer' => 'Amarpali Beauty Studio • Raipur',
        ]);

        app(WhatsAppService::class)->sendInteractiveList('919876543210', 'Pick a slot', 'Open', [
            ['title' => 'Slots', 'rows' => [['id' => 'row_1', 'title' => '10:00 AM']]],
        ]);

        Http::assertSent(function (ClientRequest $request): bool {
            $interactive = $request->data()['interactive'] ?? [];

            return ($interactive['header'] ?? null) === [
                'type' => 'text',
                'text' => 'Amarpali Beauty Studio',
            ]
                && ($interactive['footer'] ?? null) === ['text' => 'Amarpali Beauty Studio • Raipur'];
        });
    }

    public function test_flow_message_posts_expected_payload_with_text_header_and_footer(): void
    {
        config([
            'whatsapp.studio_name' => 'Amarpali Beauty Studio',
            'whatsapp.header_image_url' => 'https://cdn.example.com/amarpali-banner.png',
            'whatsapp.message_footer' => 'Amarpali Beauty Studio • Raipur',
            'whatsapp.flow_id' => 'flow_123456',
            'whatsapp.flow_screen' => 'BOOKING',
            'whatsapp.flow_cta' => 'Book Appointment',
            'whatsapp.flow_mode' => 'published',
        ]);

        $response = app(WhatsAppService::class)->sendBookingFlow(
            '919876543210',
            'Choose your service and date.',
            'flow-token-1',
            [
                'min_date' => '2026-12-20',
                'max_date' => '2026-12-22',
                'unavailable_dates' => ['2026-12-21'],
                'services' => [
                    ['id' => 'svc_1', 'title' => 'Gold Facial', 'description' => '₹1,200 • 🕒 60 min'],
                ],
            ],
        );

        $this->assertSame('wamid.outgoing', $response['messages'][0]['id'] ?? null);

        Http::assertSent(function (ClientRequest $request): bool {
            $data = $request->data();
            $interactive = $data['interactive'] ?? [];
            $parameters = $interactive['action']['parameters'] ?? [];

            return $request->url() === 'https://graph.facebook.com/v21.0/1234567890/messages'
                && $request->hasHeader('Authorization', 'Bearer test-access-token')
                && ($data['type'] ?? null) === 'interactive'
                && ($interactive['type'] ?? null) === 'flow'
                && ($interactive['header'] ?? null) === ['type' => 'text', 'text' => 'Amarpali Beauty Studio']
                && ($interactive['body'] ?? null) === ['text' => 'Choose your service and date.']
                && ($interactive['footer'] ?? null) === ['text' => 'Amarpali Beauty Studio • Raipur']
                && ($interactive['action']['name'] ?? null) === 'flow'
                && ($parameters['flow_message_version'] ?? null) === '3'
                && ($parameters['flow_token'] ?? null) === 'flow-token-1'
                && ($parameters['flow_id'] ?? null) === 'flow_123456'
                && ($parameters['flow_cta'] ?? null) === 'Book Appointment'
                && ($parameters['flow_action'] ?? null) === 'navigate'
                && ($parameters['mode'] ?? null) === 'published'
                && ($parameters['flow_action_payload'] ?? null) === [
                    'screen' => 'BOOKING',
                    'data' => [
                        'min_date' => '2026-12-20',
                        'max_date' => '2026-12-22',
                        'unavailable_dates' => ['2026-12-21'],
                        'services' => [
                            ['id' => 'svc_1', 'title' => 'Gold Facial', 'description' => '₹1,200 • 🕒 60 min'],
                        ],
                    ],
                ];
        });
    }

    public function test_flow_message_applies_defaults_and_truncates_cta(): void
    {
        config([
            'whatsapp.studio_name' => 'Amarpali Beauty Studio',
            'whatsapp.flow_id' => 'flow_123456',
            'whatsapp.flow_screen' => null,
            'whatsapp.flow_cta' => 'This CTA label is definitely way too long',
            'whatsapp.flow_mode' => null,
        ]);

        app(WhatsAppService::class)->sendBookingFlow('919876543210', 'Open the flow.', 'flow-token-2');

        Http::assertSent(function (ClientRequest $request): bool {
            $parameters = $request->data()['interactive']['action']['parameters'] ?? [];
            $cta = $parameters['flow_cta'] ?? '';

            return mb_strwidth($cta) <= 20
                && str_starts_with($cta, 'This CTA label')
                && ($parameters['flow_action_payload'] ?? null) === ['screen' => 'BOOKING']
                && ! array_key_exists('mode', $parameters);
        });
    }

    public function test_flow_message_requires_configured_flow_id(): void
    {
        config(['whatsapp.flow_id' => null]);

        $this->expectException(InvalidArgumentException::class);

        app(WhatsAppService::class)->sendBookingFlow('919876543210', 'Open the flow.', 'flow-token-3');
    }
}
