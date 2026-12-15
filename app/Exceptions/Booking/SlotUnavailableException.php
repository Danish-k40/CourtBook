<?php

namespace App\Exceptions\Booking;

use App\Models\Booking;
use App\Support\Time;
use Illuminate\Support\Collection;

class SlotUnavailableException extends BookingException
{
    protected int $status = 409;

    protected string $errorCode = 'SLOT_UNAVAILABLE';

    /** @param Collection<int, Booking> $conflicts */
    public static function overlapping(Collection $conflicts): self
    {
        $details = $conflicts->map(fn (Booking $booking) => sprintf(
            'Already booked %s – %s (booking %s).',
            Time::short($booking->start_time),
            Time::short($booking->end_time),
            $booking->public_id,
        ));

        return new self('The requested slot overlaps an existing booking for this court.', ['slot' => $details->values()->all()]);
    }
}
