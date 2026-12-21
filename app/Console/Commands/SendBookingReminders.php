<?php

namespace App\Console\Commands;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Services\WhatsAppService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

#[Signature('bookings:send-reminders')]
#[Description('Send WhatsApp reminders for confirmed bookings starting within the next 2 hours')]
class SendBookingReminders extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(WhatsAppService $whatsApp): int
    {
        $now = now();
        $windowEnd = $now->copy()->addHours(2);

        $bookings = Booking::query()
            ->with(['customer', 'service'])
            ->where('status', BookingStatus::Confirmed->value)
            ->where('reminder_sent', false)
            ->whereDate('booking_date', '>=', $now->toDateString())
            ->whereDate('booking_date', '<=', $windowEnd->toDateString())
            ->get()
            ->filter(function (Booking $booking) use ($now, $windowEnd): bool {
                $startsAt = $booking->startsAt();

                return $startsAt->greaterThanOrEqualTo($now) && $startsAt->lessThanOrEqualTo($windowEnd);
            })
            ->values();

        if ($bookings->isEmpty()) {
            $this->info('No upcoming bookings need a reminder right now.');

            return self::SUCCESS;
        }

        $configured = $whatsApp->isConfigured();
        $sentCount = 0;
        $failedCount = 0;

        foreach ($bookings as $booking) {
            $phone = $booking->customer?->phone;

            if ($phone === null) {
                $failedCount++;
                $this->warn("Skipped {$booking->booking_code}: customer phone is missing.");

                continue;
            }

            $response = $whatsApp->sendTextMessage($phone, $this->reminderText($booking, $now));

            if ($response === null && $configured) {
                $failedCount++;
                $this->error("Failed to send reminder for {$booking->booking_code}.");

                continue;
            }

            $booking->update(['reminder_sent' => true]);
            $sentCount++;

            $mode = $configured ? 'sent' : 'dry-run, WhatsApp not configured';
            $this->info("Reminder for {$booking->booking_code} ({$phone}) processed [{$mode}].");
        }

        $this->newLine();
        $this->info("Reminders sent: {$sentCount}, failed: {$failedCount}");

        return $failedCount > 0 ? self::FAILURE : self::SUCCESS;
    }

    private function reminderText(Booking $booking, Carbon $now): string
    {
        $serviceName = $booking->service?->name ?? 'your appointment';
        $time = Carbon::parse($booking->booking_time)->format('g:i A');
        $date = $booking->startsAt()->isSameDay($now)
            ? 'Today'
            : $booking->booking_date->format('D, d M Y');
        $customerName = $booking->customer?->name;

        return implode("\n", [
            '⏰ *Appointment Reminder*',
            '',
            filled($customerName) ? "Hi {$customerName}," : 'Hi there,',
            'Your appointment is just around the corner! ✨',
            '',
            '━━━━━━━━━━━━━━━━',
            '🎟️ *Booking ID:* '.$booking->booking_code,
            '💆 *Service:* '.$serviceName,
            '📅 *When:* '.$date.' at '.$time,
            '━━━━━━━━━━━━━━━━',
            '',
            '📍 *Studio Address:*',
            (string) config('whatsapp.studio_address'),
            '',
            '💬 Need to reschedule? Simply reply *MENU*.',
            "We can't wait to pamper you! 🌸",
        ]);
    }
}
