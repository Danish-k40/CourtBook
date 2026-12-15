<?php

namespace Tests;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Court;
use App\Models\User;
use App\Models\Venue;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Log;

abstract class TestCase extends BaseTestCase
{
    /** Frozen "now": Monday 14 Dec 2026, 10:00 IST. */
    protected const NOW_IST = '2026-12-14 10:00:00';

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse(self::NOW_IST, 'Asia/Kolkata'));
        // Keep test output clean; channel() returns the spy so Log::channel('x')->info() can be asserted.
        Log::spy()->shouldReceive('channel')->andReturnSelf();
    }

    protected function makeCourt(array $venueAttributes = [], array $courtAttributes = []): Court
    {
        $venue = Venue::factory()->create($venueAttributes + ['open_time' => '06:00:00', 'close_time' => '22:00:00']);

        return Court::factory()->for($venue)->create($courtAttributes);
    }

    protected function bookFor(Court $court, string $date, string $start, string $end, BookingStatus $status = BookingStatus::Confirmed, ?User $user = null): Booking
    {
        return Booking::factory()->create([
            'court_id' => $court->id,
            'user_id' => ($user ?? User::factory()->create())->id,
            'booking_date' => $date,
            'start_time' => $start,
            'end_time' => $end,
            'status' => $status,
        ]);
    }

    /** Create $count non-overlapping confirmed bookings for a venue in the given month. */
    protected function seedBookings(Venue $venue, int $count, int $year = 2026, int $month = 12, BookingStatus $status = BookingStatus::Confirmed): void
    {
        $court = $venue->courts()->first() ?? Court::factory()->for($venue)->create();
        $user = User::factory()->create();

        for ($i = 0; $i < $count; $i++) {
            $day = ($i % 28) + 1;
            $hour = 6 + intdiv($i, 28);
            $this->bookFor($court, sprintf('%04d-%02d-%02d', $year, $month, $day), sprintf('%02d:00:00', $hour), sprintf('%02d:00:00', $hour + 1), $status, $user);
        }
    }
}
