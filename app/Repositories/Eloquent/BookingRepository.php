<?php

namespace App\Repositories\Eloquent;

use App\DTOs\Booking\CreateBookingData;
use App\Models\Booking;
use App\Models\Court;
use App\Repositories\Contracts\BookingRepositoryInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class BookingRepository implements BookingRepositoryInterface
{
    public function lockCourt(int $courtId): Court
    {
        // SQLite has no row locks and ignores FOR UPDATE: a no-op write takes its
        // database write lock instead, so concurrent writers queue up the same way.
        if (DB::getDriverName() === 'sqlite') {
            DB::table('courts')->where('id', $courtId)->update(['id' => DB::raw('id')]);
        }

        return Court::with('venue')->lockForUpdate()->findOrFail($courtId);
    }

    public function findOverlapping(CreateBookingData $data): Collection
    {
        // [s1, e1) overlaps [s2, e2) when s1 < e2 AND e1 > s2 — back-to-back slots don't overlap.
        return Booking::confirmed()
            ->where('court_id', $data->courtId)
            ->where('booking_date', $data->bookingDate)
            ->where('start_time', '<', $data->endTime)
            ->where('end_time', '>', $data->startTime)
            ->get(['id', 'start_time', 'end_time']);
    }

    public function create(CreateBookingData $data): Booking
    {
        return Booking::create($data->toArray());
    }

    public function confirmedOn(string $date): Collection
    {
        return Booking::confirmed()
            ->with(['court.venue', 'user'])
            ->where('booking_date', $date)
            ->orderBy('start_time')
            ->get();
    }
}
