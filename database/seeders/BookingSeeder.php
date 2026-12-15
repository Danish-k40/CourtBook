<?php

namespace Database\Seeders;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\User;
use App\Models\Venue;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;

/**
 * Small, fixed data set that still shows every report rule:
 *
 *  Current month (confirmed):  16, 10, 10, 5, 4, 2, 1, 0, 0
 *   → categories               A,  B,  B, C, D, D, D, D, D
 *   → dense rank               1,  2,  2, 3, 4, 5, 6, 7, 7
 *  Previous month has a few different bookings (shows the month filter),
 *  and 2 cancelled bookings that must never be counted.
 */
class BookingSeeder extends Seeder
{
    private const CURRENT_MONTH_COUNTS = [16, 10, 10, 5, 4, 2, 1, 0, 0];

    private const PREVIOUS_MONTH_COUNTS = [1, 3, 2, 0, 0, 0, 0, 0, 0];

    private const CANCELLED_FOR_VENUES = [0, 7];

    public function run(): void
    {
        $userIds = User::pluck('id')->all();
        $venues = Venue::with('courts')->orderBy('id')->get()->values();
        $thisMonth = CarbonImmutable::now(Venue::DEFAULT_TIMEZONE)->startOfMonth();
        $lastMonth = $thisMonth->subMonthNoOverflow();

        foreach ($venues as $index => $venue) {
            $this->seedMonth($venue, $thisMonth, self::CURRENT_MONTH_COUNTS[$index] ?? 0, $userIds);
            $this->seedMonth($venue, $lastMonth, self::PREVIOUS_MONTH_COUNTS[$index] ?? 0, $userIds);
        }

        foreach (self::CANCELLED_FOR_VENUES as $index) {
            $this->book($venues[$index]->courts->first()->id, $thisMonth->addDays(20), 20, $userIds[0], BookingStatus::Cancelled);
        }
    }

    /** One 1-hour booking per day at 08:00, spread over the venue's courts, so none overlap. */
    private function seedMonth(Venue $venue, CarbonImmutable $monthStart, int $count, array $userIds): void
    {
        for ($day = 0; $day < $count; $day++) {
            $courtId = $venue->courts[$day % $venue->courts->count()]->id;
            $this->book($courtId, $monthStart->addDays($day), 8, $userIds[$day % count($userIds)]);
        }
    }

    private function book(int $courtId, CarbonImmutable $date, int $hour, int $userId, BookingStatus $status = BookingStatus::Confirmed): void
    {
        Booking::create([
            'court_id' => $courtId,
            'user_id' => $userId,
            'booking_date' => $date->toDateString(),
            'start_time' => sprintf('%02d:00:00', $hour),
            'end_time' => sprintf('%02d:00:00', $hour + 1),
            'status' => $status,
            'cancelled_at' => $status === BookingStatus::Cancelled ? now() : null,
        ]);
    }
}
