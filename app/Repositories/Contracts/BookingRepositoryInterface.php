<?php

namespace App\Repositories\Contracts;

use App\DTOs\Booking\CreateBookingData;
use App\Models\Booking;
use App\Models\Court;
use Illuminate\Support\Collection;

interface BookingRepositoryInterface
{
    /** Loads the court with an exclusive row lock. Must run inside a transaction. */
    public function lockCourt(int $courtId): Court;

    /** @return Collection<int, Booking> confirmed bookings overlapping the requested slot */
    public function findOverlapping(CreateBookingData $data): Collection;

    public function create(CreateBookingData $data): Booking;

    /** @return Collection<int, Booking> */
    public function confirmedOn(string $date): Collection;
}
