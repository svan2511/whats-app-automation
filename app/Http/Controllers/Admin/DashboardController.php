<?php

namespace App\Http\Controllers\Admin;

use App\Enums\BookingStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\BookingResource;
use App\Models\Booking;
use App\Models\Service;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Collection;

class DashboardController extends Controller
{
    public function index(): JsonResponse
    {
        $statusCounts = Booking::query()
            ->selectRaw('status, COUNT(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');

        $counts = collect(BookingStatus::cases())
            ->mapWithKeys(fn (BookingStatus $status): array => [
                $status->value => (int) ($statusCounts[$status->value] ?? 0),
            ]);

        $totalRevenue = (float) Booking::query()
            ->join('services', 'services.id', '=', 'bookings.service_id')
            ->whereIn('bookings.status', [
                BookingStatus::Confirmed->value,
                BookingStatus::Completed->value,
            ])
            ->sum('services.price');

        $recentBookings = Booking::query()
            ->with(['customer', 'service'])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(8)
            ->get();

        /** @var Collection<string, int> $counts */
        return response()->json([
            'stats' => [
                'todays_bookings' => Booking::query()
                    ->whereDate('booking_date', today()->toDateString())
                    ->count(),
                'pending_bookings' => $counts[BookingStatus::Pending->value],
                'confirmed_bookings' => $counts[BookingStatus::Confirmed->value],
                'completed_bookings' => $counts[BookingStatus::Completed->value],
                'cancelled_bookings' => $counts[BookingStatus::Cancelled->value],
                'total_bookings' => $counts->sum(),
                'total_revenue' => round($totalRevenue, 2),
                'total_revenue_formatted' => Service::formatPrice($totalRevenue),
                'total_services' => Service::query()->count(),
                'active_services' => Service::query()->where('is_active', true)->count(),
            ],
            'recent_bookings' => BookingResource::collection($recentBookings),
        ]);
    }
}
