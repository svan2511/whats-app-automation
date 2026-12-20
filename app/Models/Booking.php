<?php

namespace App\Models;

use App\Enums\BookingStatus;
use Database\Factories\BookingFactory;
use Illuminate\Database\Eloquent\Attributes\Appends;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

#[Fillable(['booking_code', 'customer_id', 'service_id', 'booking_date', 'booking_time', 'status', 'reminder_sent'])]
#[Appends(['booking_date_formatted', 'booking_time_formatted'])]
class Booking extends Model
{
    /** @use HasFactory<BookingFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => BookingStatus::class,
            'reminder_sent' => 'boolean',
        ];
    }

    /**
     * Store the booking date as a plain Y-m-d value and expose it as a Carbon instance.
     *
     * @return Attribute<Carbon|null, string|null>
     */
    protected function bookingDate(): Attribute
    {
        return Attribute::make(
            get: fn (mixed $value): ?Carbon => filled($value) ? Carbon::parse($value)->startOfDay() : null,
            set: fn (mixed $value): ?string => filled($value) ? Carbon::parse($value)->toDateString() : null,
        );
    }

    /**
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * @return BelongsTo<Service, $this>
     */
    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    /**
     * @return Attribute<string|null, never>
     */
    protected function bookingDateFormatted(): Attribute
    {
        return Attribute::get(fn (): ?string => $this->booking_date?->format('D, d M Y'));
    }

    /**
     * @return Attribute<string|null, never>
     */
    protected function bookingTimeFormatted(): Attribute
    {
        return Attribute::get(fn (): ?string => blank($this->booking_time)
            ? null
            : Carbon::parse($this->booking_time)->format('g:i A'));
    }

    public function startsAt(): Carbon
    {
        return Carbon::parse($this->booking_date->toDateString().' '.$this->booking_time);
    }

    /**
     * @param  Builder<Booking>  $query
     */
    public function scopeUpcoming(Builder $query): void
    {
        $query->whereDate('booking_date', '>=', today()->toDateString());
    }

    /**
     * @param  Builder<Booking>  $query
     */
    public function scopeBlockingSlots(Builder $query): void
    {
        $query->whereIn('status', [
            BookingStatus::Pending->value,
            BookingStatus::Confirmed->value,
        ]);
    }
}
