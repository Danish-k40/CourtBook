<?php

namespace App\DTOs\Booking;

use App\Support\Time;

/** Validated input of "reserve slot". Date and times are in the venue's timezone. */
final readonly class CreateBookingData
{
    public function __construct(
        public int $userId,
        public int $courtId,
        public string $bookingDate,
        public string $startTime,
        public string $endTime,
    ) {}

    public static function fromRequest(int $userId, array $validated): self
    {
        return new self(
            userId: $userId,
            courtId: (int) $validated['court_id'],
            bookingDate: $validated['booking_date'],
            startTime: Time::toDatabase($validated['start_time']),
            endTime: Time::toDatabase($validated['end_time']),
        );
    }

    public function durationInMinutes(): int
    {
        return Time::minutesBetween($this->startTime, $this->endTime);
    }

    /** Column => value, ready for Booking::create(). */
    public function toArray(): array
    {
        return [
            'user_id' => $this->userId,
            'court_id' => $this->courtId,
            'booking_date' => $this->bookingDate,
            'start_time' => $this->startTime,
            'end_time' => $this->endTime,
        ];
    }
}
