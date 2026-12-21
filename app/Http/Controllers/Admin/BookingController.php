<?php

namespace App\Http\Controllers\Admin;

use App\Enums\BookingStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\BookingResource;
use App\Models\Booking;
use App\Services\WhatsAppService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

class BookingController extends Controller
{
    /**
     * List bookings with optional status, date and search filters.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $validated = $request->validate([
            'status' => ['nullable', 'string', Rule::in(array_column(BookingStatus::cases(), 'value'))],
            'date' => ['nullable', 'date_format:Y-m-d'],
            'search' => ['nullable', 'string', 'max:100'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $query = Booking::query()->with(['customer', 'service']);

        if (! empty($validated['status'])) {
            $query->where('status', $validated['status']);
        }

        if (! empty($validated['date'])) {
            $query->whereDate('booking_date', $validated['date']);
        }

        if (! empty($validated['search'])) {
            $search = $validated['search'];

            $query->where(function (Builder $builder) use ($search): void {
                $builder->whereLike('booking_code', '%'.$search.'%', caseSensitive: false)
                    ->orWhereHas('customer', function (Builder $customerQuery) use ($search): void {
                        $customerQuery->whereLike('name', '%'.$search.'%', caseSensitive: false)
                            ->orWhereLike('phone', '%'.$search.'%', caseSensitive: false);
                    })
                    ->orWhereHas('service', function (Builder $serviceQuery) use ($search): void {
                        $serviceQuery->whereLike('name', '%'.$search.'%', caseSensitive: false);
                    });
            });
        }

        $bookings = $query
            ->orderByDesc('booking_date')
            ->orderByDesc('booking_time')
            ->orderByDesc('id')
            ->paginate((int) ($validated['per_page'] ?? 20))
            ->withQueryString();

        return BookingResource::collection($bookings);
    }

    /**
     * Update a booking status and notify the customer on WhatsApp for confirm/cancel.
     */
    public function updateStatus(Request $request, Booking $booking, WhatsAppService $whatsApp): BookingResource
    {
        $validated = $request->validate([
            'status' => ['required', 'string', Rule::in([
                BookingStatus::Confirmed->value,
                BookingStatus::Cancelled->value,
                BookingStatus::Completed->value,
            ])],
        ]);

        $newStatus = BookingStatus::from($validated['status']);
        $previousStatus = $booking->status;

        $booking->update(['status' => $newStatus]);
        $booking->load(['customer', 'service']);

        $notificationStatus = 'not_required';

        if ($newStatus !== $previousStatus && in_array($newStatus, [BookingStatus::Confirmed, BookingStatus::Cancelled], true)) {
            $notificationStatus = $this->notifyCustomer($booking, $newStatus, $whatsApp);
        }

        return (new BookingResource($booking))->additional([
            'message' => "Booking {$booking->booking_code} marked as {$newStatus->label()}.",
            'notification_status' => $notificationStatus,
        ]);
    }

    /**
     * @return 'sent'|'skipped'|'failed'
     */
    private function notifyCustomer(Booking $booking, BookingStatus $status, WhatsAppService $whatsApp): string
    {
        $phone = $booking->customer?->phone;

        if ($phone === null) {
            return 'failed';
        }

        $configured = $whatsApp->isConfigured();
        $response = $whatsApp->sendTextMessage($phone, $this->statusNotificationText($booking, $status));

        if (! $configured) {
            return 'skipped';
        }

        return $response !== null ? 'sent' : 'failed';
    }

    private function statusNotificationText(Booking $booking, BookingStatus $status): string
    {
        $greeting = filled($booking->customer?->name)
            ? 'Hi '.$booking->customer->name.','
            : 'Hi,';

        $serviceName = $booking->service?->name ?? 'your appointment';
        $date = $booking->booking_date?->format('D, d M Y') ?? '';
        $time = $booking->booking_time_formatted ?? '';
        $code = $booking->booking_code;

        if ($status === BookingStatus::Confirmed) {
            return implode("\n", [
                '✅ *Booking Confirmed*',
                '',
                $greeting,
                'Great news — your appointment is all set! ✨',
                '',
                '━━━━━━━━━━━━━━━━',
                '🎟️ *Booking ID:* '.$code,
                '💆 *Service:* '.$serviceName,
                '📅 *Date:* '.$date,
                '🕰️ *Time:* '.$time,
                '━━━━━━━━━━━━━━━━',
                '',
                'Your visit is confirmed for the slot above — we can\'t wait to pamper you! 💫',
                '',
                '📍 *Studio Address:*',
                (string) config('whatsapp.studio_address'),
                '',
                'See you soon! 🌸',
            ]);
        }

        return implode("\n", [
            '❌ *Booking Cancelled*',
            '',
            $greeting,
            'Your booking has been cancelled as requested.',
            '',
            '━━━━━━━━━━━━━━━━',
            '🎟️ *Booking ID:* '.$code,
            '💆 *Service:* '.$serviceName,
            '📅 *Date:* '.$date,
            '🕰️ *Time:* '.$time,
            '━━━━━━━━━━━━━━━━',
            '',
            'We\'d love to see you again — reply *BOOK* to reschedule. 💕',
        ]);
    }
}
