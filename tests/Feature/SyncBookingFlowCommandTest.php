<?php

namespace Tests\Feature;

use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SyncBookingFlowCommandTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'whatsapp.api_url' => 'https://graph.facebook.com',
            'whatsapp.api_version' => 'v21.0',
            'whatsapp.access_token' => 'test-access-token',
            'whatsapp.business_account_id' => '2183790783011331',
            'whatsapp.flow_id' => null,
        ]);
    }

    public function test_command_creates_and_publishes_flow_when_flow_id_is_missing(): void
    {
        Http::fake([
            'graph.facebook.com/v21.0/2183790783011331/flows' => Http::response(['id' => '987654321'], 200),
            'graph.facebook.com/v21.0/987654321/publish' => Http::response(['success' => true], 200),
        ]);

        $this->artisan('whatsapp:sync-booking-flow')
            ->expectsOutputToContain('WHATSAPP_FLOW_ID=987654321')
            ->assertSuccessful();

        Http::assertSent(function (ClientRequest $request): bool {
            if ($request->url() !== 'https://graph.facebook.com/v21.0/2183790783011331/flows') {
                return false;
            }

            $data = $request->data();

            return $request->hasHeader('Authorization', 'Bearer test-access-token')
                && $data['name'] === 'Amarpali Booking Flow'
                && $data['categories'] === ['APPOINTMENT_BOOKING']
                && $data['flow_json'] === file_get_contents(resource_path('flows/booking-flow.json'));
        });

        Http::assertSent(fn (ClientRequest $request): bool => $request->url() === 'https://graph.facebook.com/v21.0/987654321/publish'
            && $request->method() === 'POST');
    }

    public function test_command_updates_existing_flow_json_and_publishes_it(): void
    {
        config(['whatsapp.flow_id' => 'flow_existing']);

        Http::fake([
            'graph.facebook.com/v21.0/flow_existing/assets' => Http::response(['success' => true], 200),
            'graph.facebook.com/v21.0/flow_existing/publish' => Http::response(['success' => true], 200),
        ]);

        $this->artisan('whatsapp:sync-booking-flow')
            ->expectsOutputToContain('WHATSAPP_FLOW_ID=flow_existing')
            ->assertSuccessful();

        Http::assertSent(fn (ClientRequest $request): bool => $request->url() === 'https://graph.facebook.com/v21.0/flow_existing/assets'
            && $request->method() === 'POST'
            && str_contains($request->body(), 'flow.json')
            && str_contains($request->body(), 'booking_date'));

        Http::assertSent(fn (ClientRequest $request): bool => $request->url() === 'https://graph.facebook.com/v21.0/flow_existing/publish'
            && $request->method() === 'POST');

        Http::assertNotSent(fn (ClientRequest $request): bool => str_contains($request->url(), '2183790783011331/flows'));
    }

    public function test_command_fails_when_flows_api_returns_an_error(): void
    {
        Http::fake([
            'graph.facebook.com/*' => Http::response([
                'error' => ['message' => 'Invalid Flow JSON'],
            ], 400),
        ]);

        $this->artisan('whatsapp:sync-booking-flow')
            ->expectsOutputToContain('Invalid Flow JSON')
            ->assertFailed();
    }

    public function test_command_fails_when_flow_json_has_validation_errors(): void
    {
        Http::fake([
            'graph.facebook.com/v21.0/2183790783011331/flows' => Http::response([
                'id' => '987654321',
                'success' => true,
                'validation_errors' => [
                    ['error' => 'INVALID_PROPERTY_VALUE', 'message' => "Invalid value found for property 'type'."],
                ],
            ], 200),
            'graph.facebook.com/v21.0/987654321/publish' => Http::response(['success' => true], 200),
        ]);

        $this->artisan('whatsapp:sync-booking-flow')
            ->expectsOutputToContain('Flow JSON validation failed:')
            ->expectsOutputToContain("Invalid value found for property 'type'.")
            ->assertFailed();

        Http::assertNotSent(fn (ClientRequest $request): bool => str_ends_with($request->url(), '/publish'));
    }

    public function test_command_requires_access_token(): void
    {
        config(['whatsapp.access_token' => null]);
        Http::fake();

        $this->artisan('whatsapp:sync-booking-flow')
            ->expectsOutputToContain('WHATSAPP_ACCESS_TOKEN')
            ->assertFailed();

        Http::assertNothingSent();
    }
}
