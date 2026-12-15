<?php

namespace App\Services\Booking;

use App\DTOs\Booking\CreateBookingData;
use App\Exceptions\Booking\BookingException;
use App\Exceptions\Booking\SlotUnavailableException;
use App\Models\Booking;
use App\Repositories\Contracts\BookingRepositoryInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class BookingService
{
    private const TRANSACTION_ATTEMPTS = 3; // retried on deadlock

    public function __construct(
        private readonly BookingRepositoryInterface $bookings,
        private readonly BookingRuleValidator $rules,
    ) {}

    /** @throws BookingException */
    public function reserve(CreateBookingData $data): Booking
    {
        try {
            $booking = DB::transaction(fn () => $this->createExclusively($data), self::TRANSACTION_ATTEMPTS);
        } catch (BookingException $e) {
            Log::channel('bookings')->warning('booking.rejected', $data->toArray() + [
                'reason' => $e->errorCode(),
                'errors' => $e->errors,
            ]);

            throw $e;
        }

        Log::channel('bookings')->info('booking.confirmed', $data->toArray() + ['booking_id' => $booking->id]);

        return $booking->load('court.venue', 'user');
    }

    /**
     * The court row stays locked until the transaction commits, so concurrent requests
     * for the same court run one at a time and cannot both pass the overlap check.
     */
    private function createExclusively(CreateBookingData $data): Booking
    {
        $court = $this->bookings->lockCourt($data->courtId);

        $this->rules->validate($court->venue, $data);

        $conflicts = $this->bookings->findOverlapping($data);
        if ($conflicts->isNotEmpty()) {
            throw SlotUnavailableException::overlapping($conflicts);
        }

        return $this->bookings->create($data);
    }
}
