<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Throwable;

#[Signature('whatsapp:sync-booking-flow {--name= : Flow name to use when creating a new Flow}')]
#[Description('Create or update the booking Flow from resources/flows/booking-flow.json and publish it')]
class SyncBookingFlow extends Command
{
    private const DEFAULT_FLOW_NAME = 'Amarpali Booking Flow';

    private const FLOW_CATEGORY = 'APPOINTMENT_BOOKING';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $token = trim((string) config('whatsapp.access_token'));
        $baseUrl = rtrim((string) config('whatsapp.api_url', 'https://graph.facebook.com'), '/');
        $version = trim((string) config('whatsapp.api_version', 'v21.0'));
        $businessAccountId = trim((string) config('whatsapp.business_account_id'));
        $flowId = trim((string) config('whatsapp.flow_id'));

        if ($token === '') {
            $this->error('WHATSAPP_ACCESS_TOKEN is not configured.');

            return self::FAILURE;
        }

        if ($flowId === '' && $businessAccountId === '') {
            $this->error('Set WHATSAPP_BUSINESS_ACCOUNT_ID, or WHATSAPP_FLOW_ID to update an existing Flow.');

            return self::FAILURE;
        }

        $flowJsonPath = resource_path('flows/booking-flow.json');
        $flowJson = is_file($flowJsonPath) ? file_get_contents($flowJsonPath) : false;

        if ($flowJson === false || trim($flowJson) === '') {
            $this->error("Booking Flow JSON not found at {$flowJsonPath}.");

            return self::FAILURE;
        }

        if (! json_validate($flowJson)) {
            $this->error("Booking Flow JSON is invalid: {$flowJsonPath}.");

            return self::FAILURE;
        }

        try {
            if ($flowId === '') {
                $name = trim((string) ($this->option('name') ?? ''));
                $name = $name !== '' ? $name : self::DEFAULT_FLOW_NAME;

                $response = $this->client($token)->asJson()->post(
                    "{$baseUrl}/{$version}/{$businessAccountId}/flows",
                    [
                        'name' => $name,
                        'categories' => [self::FLOW_CATEGORY],
                        'flow_json' => $flowJson,
                    ],
                );

                if ($response->failed()) {
                    $this->error('Failed to create Flow: '.$this->errorMessage($response));

                    return self::FAILURE;
                }

                if ($this->reportValidationErrors($response)) {
                    return self::FAILURE;
                }

                $flowId = trim((string) ($response->json('id') ?? ''));

                if ($flowId === '') {
                    $this->error('Flow creation succeeded but the API response did not include an id.');

                    return self::FAILURE;
                }

                $this->info("Created Flow {$flowId}.");
            } else {
                $response = $this->client($token)
                    ->attach('file', $flowJson, 'flow.json')
                    ->post("{$baseUrl}/{$version}/{$flowId}/assets", [
                        'name' => 'flow.json',
                        'asset_type' => 'FLOW_JSON',
                    ]);

                if ($response->failed()) {
                    $this->error('Failed to update Flow JSON: '.$this->errorMessage($response));

                    return self::FAILURE;
                }

                if ($this->reportValidationErrors($response)) {
                    return self::FAILURE;
                }

                $this->info("Updated Flow JSON for {$flowId}.");
            }

            $publish = $this->client($token)->post("{$baseUrl}/{$version}/{$flowId}/publish");

            if ($publish->failed()) {
                $this->error('Failed to publish Flow '.$flowId.': '.$this->errorMessage($publish));
                $this->line('Add or update this in your environment:');
                $this->line("WHATSAPP_FLOW_ID={$flowId}");

                return self::FAILURE;
            }
        } catch (Throwable $exception) {
            $this->error('WhatsApp Flows API request failed: '.$exception->getMessage());

            return self::FAILURE;
        }

        $this->info("Published Flow {$flowId}.");
        $this->line('Add or update this in your environment:');
        $this->line("WHATSAPP_FLOW_ID={$flowId}");

        return self::SUCCESS;
    }

    private function client(string $token): PendingRequest
    {
        return Http::withToken($token)->acceptJson()->timeout(30);
    }

    private function errorMessage(Response $response): string
    {
        $message = $response->json('error.message');

        return is_string($message) && $message !== ''
            ? $message
            : 'HTTP '.$response->status();
    }

    private function reportValidationErrors(Response $response): bool
    {
        $errors = $response->json('validation_errors');

        if (! is_array($errors) || $errors === []) {
            return false;
        }

        $this->error('Flow JSON validation failed:');

        foreach ($errors as $error) {
            $message = is_array($error) ? ($error['message'] ?? null) : null;

            if (is_string($message) && $message !== '') {
                $this->line(' - '.$message);
            }
        }

        return true;
    }
}
