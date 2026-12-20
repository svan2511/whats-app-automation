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
}
