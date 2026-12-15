<?php

namespace App\Models;

use App\Enums\BookingStatus;
use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * booking_date / start_time / end_time are stored as plain strings
 * (Y-m-d, H:i:s) in the venue's local timezone.
 */
class Booking extends Model
{
    use HasFactory, HasPublicId;

    protected $fillable = ['court_id', 'user_id', 'booking_date', 'start_time', 'end_time', 'status', 'cancelled_at'];

    protected $attributes = ['status' => 'confirmed'];

    protected function casts(): array
    {
        return [
            'status' => BookingStatus::class,
            'cancelled_at' => 'datetime',
        ];
    }

    public function court(): BelongsTo
    {
        return $this->belongsTo(Court::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function scopeConfirmed(Builder $query): Builder
    {
        return $query->where('bookings.status', BookingStatus::Confirmed->value);
    }
}
