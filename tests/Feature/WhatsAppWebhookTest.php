<?php

namespace Tests\Feature;

use App\Services\SalonBotService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Tests\TestCase;

class WhatsAppWebhookTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'whatsapp.api_version' => 'v21.0',
            'whatsapp.phone_number_id' => '1234567890',
            'whatsapp.access_token' => 'test-access-token',
            'whatsapp.verify_token' => 'test-verify-token',
            'whatsapp.booking_mode' => 'service',
            'whatsapp.admin_phone' => null,
        ]);

        Http::fake([
            'graph.facebook.com/*' => Http::response([
                'messaging_product' => 'whatsapp',
                'messages' => [['id' => 'wamid.outgoing']],
            ], 200),
        ]);
    }

    public function test_webhook_verification_returns_challenge_for_valid_token(): void
    {
        $response = $this->get('/webhooks/whatsapp?hub.mode=subscribe&hub.verify_token=test-verify-token&hub.challenge=challenge-123');

        $response->assertOk();
        $this->assertSame('challenge-123', $response->getContent());
        $this->assertStringStartsWith('text/plain', (string) $response->headers->get('Content-Type'));
    }

    public function test_webhook_verification_rejects_an_invalid_token(): void
    {
        $this->get('/webhooks/whatsapp?hub.mode=subscribe&hub.verify_token=wrong-token&hub.challenge=challenge-123')
            ->assertForbidden();
    }

    public function test_webhook_returns_ok_and_processes_incoming_text_message(): void
    {
        $response = $this->postJson('/webhooks/whatsapp', $this->webhookPayload([
            $this->textMessage('Hi'),
        ]));

        $response->assertOk();
        $this->assertSame('EVENT_RECEIVED', $response->getContent());

        Http::assertSent(function (ClientRequest $request): bool {
            $data = $request->data();

            return $request->url() === 'https://graph.facebook.com/v21.0/1234567890/messages'
                && $data['to'] === '919876543210'
                && $data['type'] === 'interactive'
                && $data['interactive']['type'] === 'button'
                && array_column(array_column($data['interactive']['action']['buttons'], 'reply'), 'id')
                    === ['btn_book', 'btn_services', 'btn_my_bookings'];
        });

        $this->assertDatabaseHas('whatsapp_sessions', [
            'phone' => '919876543210',
            'current_step' => 'IDLE',
        ]);
    }

    public function test_webhook_ignores_status_callbacks_gracefully(): void
    {
        $payload = [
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
                        'statuses' => [[
                            'id' => 'wamid.incoming',
                            'status' => 'delivered',
                            'timestamp' => '1700000000',
                            'recipient_id' => '919876543210',
                        ]],
                    ],
                ]],
            ]],
        ];

        $response = $this->postJson('/webhooks/whatsapp', $payload);

        $response->assertOk();
        $this->assertSame('EVENT_RECEIVED', $response->getContent());
        Http::assertNothingSent();
        $this->assertDatabaseCount('whatsapp_sessions', 0);
    }

    public function test_webhook_logs_failed_status_errors_with_delivery_details(): void
    {
        Log::spy();

        $payload = [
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
                        'statuses' => [[
                            'id' => 'wamid.failed-outgoing',
                            'status' => 'failed',
                            'timestamp' => '1700000000',
                            'recipient_id' => '917906951581',
                            'errors' => [[
                                'code' => 131047,
                                'title' => 'Re-engagement message',
                                'message' => 'More than 24 hours have passed since the recipient last replied.',
                                'error_data' => [
                                    'details' => 'Free-form messages can only be sent within 24 hours.',
                                ],
                            ]],
                        ]],
                    ],
                ]],
            ]],
        ];

        $this->postJson('/webhooks/whatsapp', $payload)->assertOk();

        Log::shouldHaveReceived('error')
            ->withArgs(fn (string $message, array $context): bool => $message === 'WhatsApp message delivery failed.'
                && $context['message_id'] === 'wamid.failed-outgoing'
                && $context['recipient_id'] === '917906951581'
                && $context['errors'] === [[
                    'code' => 131047,
                    'title' => 'Re-engagement message',
                    'message' => 'More than 24 hours have passed since the recipient last replied.',
                    'details' => 'Free-form messages can only be sent within 24 hours.',
                ]])
            ->once();

        Http::assertNothingSent();
    }

    public function test_webhook_still_returns_ok_when_message_processing_throws(): void
    {
        $this->mock(SalonBotService::class, function ($mock): void {
            $mock->shouldReceive('handleIncomingMessage')
                ->once()
                ->andThrow(new RuntimeException('Something broke'));
        });

        $response = $this->postJson('/webhooks/whatsapp', $this->webhookPayload([
            $this->textMessage('Hi'),
        ]));

        $response->assertOk();
        $this->assertSame('EVENT_RECEIVED', $response->getContent());
    }

    /**
     * @param  array<int, array<string, mixed>>  $messages
     * @return array<string, mixed>
     */
    private function webhookPayload(array $messages = []): array
    {
        return [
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
                        'messages' => $messages,
                    ],
                ]],
            ]],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function textMessage(string $body, string $from = '919876543210'): array
    {
        return [
            'from' => $from,
            'id' => 'wamid.in.'.uniqid(),
            'timestamp' => (string) now()->timestamp,
            'type' => 'text',
            'text' => ['body' => $body],
        ];
    }
}
