<?php

namespace App\Models;

use Database\Factories\ServiceFactory;
use Illuminate\Database\Eloquent\Attributes\Appends;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'category', 'duration_minutes', 'price', 'is_active'])]
#[Appends(['price_formatted'])]
class Service extends Model
{
    /** @use HasFactory<ServiceFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'duration_minutes' => 'integer',
            'price' => 'float',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return HasMany<Booking, $this>
     */
    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }

    /**
     * @return Attribute<string, never>
     */
    protected function priceFormatted(): Attribute
    {
        return Attribute::get(fn (): string => self::formatPrice((float) $this->price));
    }

    public static function formatPrice(float $price): string
    {
        $decimals = fmod($price, 1.0) === 0.0 ? 0 : 2;

        return '₹'.number_format($price, $decimals);
    }

    /**
     * Get (or create) the single service used for direct bookings and make sure it is active.
     */
    public static function directBookingService(): self
    {
        $name = trim((string) config('whatsapp.direct_service_name'));
        $name = $name !== '' ? $name : 'General Consultation';

        $category = trim((string) config('whatsapp.direct_service_category'));
        $category = $category !== '' ? $category : 'Appointment';

        /** @var self $service */
        $service = self::query()->firstOrCreate(
            ['name' => $name],
            [
                'category' => $category,
                'duration_minutes' => max(1, (int) config('whatsapp.direct_service_duration_minutes', 30)),
                'price' => max(0, (float) config('whatsapp.direct_service_price', 0)),
                'is_active' => true,
            ],
        );

        if (! $service->is_active) {
            $service->update(['is_active' => true]);
        }

        return $service;
    }
}
