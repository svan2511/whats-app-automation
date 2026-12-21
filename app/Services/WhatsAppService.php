<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Throwable;

class WhatsAppService
{
    private const MAX_BUTTONS = 3;

    private const BUTTON_TITLE_LIMIT = 20;

    private const MAX_LIST_ROWS = 10;

    private const ROW_TITLE_LIMIT = 24;

    private const ROW_DESCRIPTION_LIMIT = 72;

    private const LIST_BUTTON_LABEL_LIMIT = 20;

    private const SECTION_TITLE_LIMIT = 24;

    private const FLOW_CTA_LIMIT = 20;

    private const HEADER_TEXT_LIMIT = 60;

    private const FOOTER_TEXT_LIMIT = 60;

    public function isConfigured(): bool
    {
        return filled(config('whatsapp.access_token')) && filled(config('whatsapp.phone_number_id'));
    }

    /**
     * Send a plain text message.
     *
     * @return array<string, mixed>|null
     */
    public function sendTextMessage(string $to, string $text): ?array
    {
        return $this->send($to, [
            'type' => 'text',
            'text' => [
                'preview_url' => false,
                'body' => $text,
            ],
        ]);
    }

    /**
     * Send an interactive reply-buttons message (max 3 buttons, title max 20 chars).
     *
     * @param  array<int, array{id: string, title: string}>  $buttons
     * @return array<string, mixed>|null
     */
    public function sendInteractiveButtons(string $to, string $bodyText, array $buttons): ?array
    {
        $formattedButtons = [];

        foreach (array_slice(array_values($buttons), 0, self::MAX_BUTTONS) as $button) {
            $formattedButtons[] = [
                'type' => 'reply',
                'reply' => [
                    'id' => (string) ($button['id'] ?? ''),
                    'title' => Str::limit((string) ($button['title'] ?? ''), self::BUTTON_TITLE_LIMIT, ''),
                ],
            ];
        }

        if ($formattedButtons === []) {
            throw new InvalidArgumentException('An interactive button message requires at least one button.');
        }

        $interactive = array_filter([
            'type' => 'button',
            'header' => $this->buttonHeader(),
            'body' => ['text' => $bodyText],
            'footer' => $this->footer(),
            'action' => ['buttons' => $formattedButtons],
        ], fn (mixed $value): bool => $value !== null);

        return $this->send($to, [
            'type' => 'interactive',
            'interactive' => $interactive,
        ]);
    }

    /**
     * Send an interactive list message (max 10 rows in total).
     *
     * @param  array<int, array{title?: string, rows: array<int, array{id: string, title: string, description?: string}>}>  $sections
     * @return array<string, mixed>|null
     */
    public function sendInteractiveList(string $to, string $bodyText, string $buttonLabel, array $sections): ?array
    {
        $remainingRows = self::MAX_LIST_ROWS;
        $formattedSections = [];

        foreach ($sections as $section) {
            if ($remainingRows <= 0) {
                break;
            }

            $rows = [];

            foreach (($section['rows'] ?? []) as $row) {
                if ($remainingRows <= 0) {
                    break;
                }

                $formattedRow = [
                    'id' => (string) ($row['id'] ?? ''),
                    'title' => Str::limit((string) ($row['title'] ?? ''), self::ROW_TITLE_LIMIT, ''),
                ];

                if (filled($row['description'] ?? null)) {
                    $formattedRow['description'] = Str::limit(
                        (string) $row['description'],
                        self::ROW_DESCRIPTION_LIMIT,
                        '',
                    );
                }

                $rows[] = $formattedRow;
                $remainingRows--;
            }

            if ($rows !== []) {
                $formattedSections[] = [
                    'title' => Str::limit((string) ($section['title'] ?? 'Options'), self::SECTION_TITLE_LIMIT, ''),
                    'rows' => $rows,
                ];
            }
        }

        if ($formattedSections === []) {
            throw new InvalidArgumentException('An interactive list message requires at least one row.');
        }

        $interactive = array_filter([
            'type' => 'list',
            'header' => $this->textHeader(),
            'body' => ['text' => $bodyText],
            'footer' => $this->footer(),
            'action' => [
                'button' => Str::limit($buttonLabel, self::LIST_BUTTON_LABEL_LIMIT, ''),
                'sections' => $formattedSections,
            ],
        ], fn (mixed $value): bool => $value !== null);

        return $this->send($to, [
            'type' => 'interactive',
            'interactive' => $interactive,
        ]);
    }

    /**
     * Send an interactive WhatsApp Flow message that opens the booking Flow.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>|null
     */
    public function sendBookingFlow(string $to, string $bodyText, string $flowToken, array $data = []): ?array
    {
        $flowId = trim((string) config('whatsapp.flow_id'));

        if ($flowId === '') {
            throw new InvalidArgumentException('A WhatsApp Flow ID must be configured to send a booking Flow.');
        }

        if (trim($flowToken) === '') {
            throw new InvalidArgumentException('A Flow token is required to send a booking Flow.');
        }

        $cta = trim((string) config('whatsapp.flow_cta'));
        $cta = $cta !== '' ? $cta : 'Book Appointment';

        $screen = trim((string) config('whatsapp.flow_screen'));
        $screen = $screen !== '' ? $screen : 'BOOKING';

        $mode = trim((string) config('whatsapp.flow_mode'));

        $parameters = array_filter([
            'flow_message_version' => '3',
            'flow_token' => $flowToken,
            'flow_id' => $flowId,
            'flow_cta' => Str::limit($cta, self::FLOW_CTA_LIMIT, ''),
            'flow_action' => 'navigate',
            'flow_action_payload' => array_filter([
                'screen' => $screen,
                'data' => $data !== [] ? $data : null,
            ], fn (mixed $value): bool => $value !== null),
            'mode' => $mode !== '' ? $mode : null,
        ], fn (mixed $value): bool => $value !== null && $value !== '');

        $interactive = array_filter([
            'type' => 'flow',
            'header' => $this->textHeader(),
            'body' => ['text' => $bodyText],
            'footer' => $this->footer(),
            'action' => [
                'name' => 'flow',
                'parameters' => $parameters,
            ],
        ], fn (mixed $value): bool => $value !== null);

        return $this->send($to, [
            'type' => 'interactive',
            'interactive' => $interactive,
        ]);
    }

    /**
     * Build the branded header for reply-button messages, falling back to text
     * when no public HTTPS image URL is available.
     *
     * @return array<string, mixed>|null
     */
    private function buttonHeader(): ?array
    {
        $imageUrl = $this->headerImageUrl();

        if ($imageUrl !== null) {
            return [
                'type' => 'image',
                'image' => ['link' => $imageUrl],
            ];
        }

        return $this->textHeader();
    }

    /**
     * @return array{type: string, text: string}|null
     */
    private function textHeader(): ?array
    {
        $studioName = trim((string) config('whatsapp.studio_name'));

        if ($studioName === '') {
            return null;
        }

        return [
            'type' => 'text',
            'text' => Str::limit($studioName, self::HEADER_TEXT_LIMIT, ''),
        ];
    }

    private function headerImageUrl(): ?string
    {
        $imageUrl = trim((string) config('whatsapp.header_image_url'));

        if ($imageUrl === '') {
            $baseUrl = rtrim(trim((string) config('app.url')), '/');
            $imagePath = ltrim((string) config('whatsapp.header_image_path', 'images/amarpali-banner.png'), '/');
            $imageUrl = $baseUrl !== '' && $imagePath !== '' ? $baseUrl.'/'.$imagePath : '';
        }

        return str_starts_with(mb_strtolower($imageUrl), 'https://') ? $imageUrl : null;
    }

    /**
     * @return array{text: string}|null
     */
    private function footer(): ?array
    {
        $footerText = trim((string) config('whatsapp.message_footer'));

        if ($footerText === '') {
            return null;
        }

        return ['text' => Str::limit($footerText, self::FOOTER_TEXT_LIMIT, '')];
    }

    /**
     * @param  array<string, mixed>  $message
     * @return array<string, mixed>|null
     */
    protected function send(string $to, array $message): ?array
    {
        $payload = [
            'messaging_product' => 'whatsapp',
            'recipient_type' => 'individual',
            'to' => $to,
            ...$message,
        ];

        if (! $this->isConfigured()) {
            Log::info('WhatsApp message skipped: API credentials are not configured.', [
                'to' => $to,
                'payload' => $payload,
            ]);

            return null;
        }

        $url = sprintf(
            '%s/%s/%s/messages',
            rtrim((string) config('whatsapp.api_url'), '/'),
            (string) config('whatsapp.api_version'),
            (string) config('whatsapp.phone_number_id'),
        );

        try {
            $response = Http::withToken((string) config('whatsapp.access_token'))
                ->acceptJson()
                ->asJson()
                ->timeout(15)
                ->post($url, $payload);

            if ($response->failed()) {
                Log::error('WhatsApp API request failed.', [
                    'to' => $to,
                    'status' => $response->status(),
                    'response' => $response->json() ?? $response->body(),
                ]);

                return null;
            }

            /** @var array<string, mixed>|null $json */
            $json = $response->json();

            return $json;
        } catch (ConnectionException $exception) {
            Log::error('WhatsApp API connection failed.', [
                'to' => $to,
                'error' => $exception->getMessage(),
            ]);

            return null;
        } catch (Throwable $exception) {
            Log::error('WhatsApp API request threw an exception.', [
                'to' => $to,
                'error' => $exception->getMessage(),
            ]);

            return null;
        }
    }
}
