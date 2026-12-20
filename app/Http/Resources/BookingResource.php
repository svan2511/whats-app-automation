<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Carbon;

class BookingResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'booking_code' => $this->booking_code,
            'customer' => $this->customer ? [
                'id' => $this->customer->id,
                'name' => $this->customer->name,
                'phone' => $this->customer->phone,
            ] : null,
            'service' => $this->service ? [
                'id' => $this->service->id,
                'name' => $this->service->name,
                'category' => $this->service->category,
                'duration_minutes' => $this->service->duration_minutes,
                'price' => $this->service->price,
                'price_formatted' => $this->service->price_formatted,
            ] : null,
            'booking_date' => $this->booking_date?->toDateString(),
            'booking_date_formatted' => $this->booking_date?->format('D, d M Y'),
            'booking_time' => blank($this->booking_time)
                ? null
                : Carbon::parse($this->booking_time)->format('H:i'),
            'booking_time_formatted' => $this->booking_time_formatted,
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'price' => $this->service?->price,
            'price_formatted' => $this->service?->price_formatted,
            'reminder_sent' => $this->reminder_sent,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
