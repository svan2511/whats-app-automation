<?php

namespace App\Http\Controllers;

use App\Services\SalonBotService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use Throwable;

class WhatsAppWebhookController extends Controller
{
    public function __construct(private readonly SalonBotService $salonBot) {}

    /**
     * Handle Meta's webhook verification handshake.
     */
    public function verify(Request $request): Response
    {
        $mode = $request->query('hub_mode', $request->query('hub.mode'));
        $token = $request->query('hub_verify_token', $request->query('hub.verify_token'));
        $challenge = $request->query('hub_challenge', $request->query('hub.challenge'));

        $expectedToken = (string) config('whatsapp.verify_token');

        if ($mode === 'subscribe' && $expectedToken !== '' && hash_equals($expectedToken, (string) $token)) {
            Log::info('WhatsApp webhook verified successfully.');

            return response((string) $challenge, 200)->header('Content-Type', 'text/plain');
        }

        Log::warning('WhatsApp webhook verification failed.', [
            'mode' => $mode,
        ]);

        return response('Forbidden', 403)->header('Content-Type', 'text/plain');
    }

    /**
     * Handle incoming WhatsApp messages from Meta.
     */
    public function handle(Request $request): Response
    {
        Log::info('WhatsApp webhook payload received.', [
            'payload' => $request->all(),
        ]);

        try {
            $entries = $request->input('entry', []);
            $entries = is_array($entries) ? $entries : [];

            foreach ($entries as $entry) {
                $changes = is_array($entry) ? ($entry['changes'] ?? []) : [];

                foreach ($changes as $change) {
                    $value = is_array($change) ? ($change['value'] ?? []) : [];

                    if (! empty($value['statuses'])) {
                        $this->logFailedStatuses($value['statuses']);
                        Log::debug('WhatsApp status callback ignored.');

                        continue;
                    }

                    $messages = is_array($value['messages'] ?? null) ? $value['messages'] : [];

                    foreach ($messages as $message) {
                        if (! is_array($message)) {
                            continue;
                        }

                        try {
                            $this->salonBot->handleIncomingMessage($message);
                        } catch (Throwable $exception) {
                            Log::error('Failed to process incoming WhatsApp message.', [
                                'error' => $exception->getMessage(),
                                'message' => $message,
                            ]);
                        }
                    }
                }
            }
        } catch (Throwable $exception) {
            Log::error('Failed to parse WhatsApp webhook payload.', [
                'error' => $exception->getMessage(),
            ]);
        }

        return response('EVENT_RECEIVED', 200)->header('Content-Type', 'text/plain');
    }

    private function logFailedStatuses(mixed $statuses): void
    {
        if (! is_array($statuses)) {
            return;
        }

        foreach ($statuses as $status) {
            if (! is_array($status) || ($status['status'] ?? null) !== 'failed') {
                continue;
            }

            Log::error('WhatsApp message delivery failed.', [
                'message_id' => $status['id'] ?? null,
                'recipient_id' => $status['recipient_id'] ?? null,
                'errors' => $this->flattenStatusErrors($status['errors'] ?? []),
            ]);
        }
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function flattenStatusErrors(mixed $errors): array
    {
        if (! is_array($errors)) {
            return [];
        }

        $flattened = [];

        foreach ($errors as $error) {
            if (! is_array($error)) {
                continue;
            }

            $errorData = is_array($error['error_data'] ?? null) ? $error['error_data'] : [];

            $flattened[] = array_filter([
                'code' => $error['code'] ?? null,
                'title' => $error['title'] ?? null,
                'message' => $error['message'] ?? null,
                'details' => $errorData['details'] ?? null,
            ], fn (mixed $value): bool => $value !== null);
        }

        return $flattened;
    }
}
