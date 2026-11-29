<?php

declare(strict_types=1);

namespace Modules\CMS\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Booking\Models\Booking;

final class Review extends Model
{
    protected $fillable = [
        'booking_id',
        'customer_name',
        'country',
        'rating',
        'content',
        'is_approved',
    ];

    protected function casts(): array
    {
        return [
            'rating' => 'integer',
            'is_approved' => 'boolean',
        ];
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    public function scopeApproved(Builder $query): Builder
    {
        return $query->where('is_approved', true);
    }

    /**
     * Reviews left on a booking of this package. Reviews with no booking
     * (site-wide business reviews) never match.
     */
    public function scopeForPackage(Builder $query, int $packageId): Builder
    {
        return $query->whereHas('booking', fn (Builder $booking) => $booking->where('package_id', $packageId));
    }
}
