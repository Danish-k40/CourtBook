<?php

namespace App\Services\Booking;

use App\DTOs\Booking\CreateBookingData;
use App\Exceptions\Booking\BookingRuleViolationException;
use App\Models\Venue;
use App\Support\Time;
use Carbon\CarbonImmutable;

/** Business rules of a booking, evaluated in the venue's timezone. */
class BookingRuleValidator
{
    public const MIN_DURATION_MINUTES = 30;

    public const MAX_DURATION_MINUTES = 120;

    public const MAX_ADVANCE_DAYS = 30;

    /** @throws BookingRuleViolationException with every violated rule */
    public function validate(Venue $venue, CreateBookingData $data, ?CarbonImmutable $now = null): void
    {
        $now = ($now ?? CarbonImmutable::now())->setTimezone($venue->timezone);

        $errors = array_filter([
            'end_time' => $this->durationError($data),
            'start_time' => $this->workingHoursError($venue, $data),
            'booking_date' => $this->advanceWindowError($venue, $data, $now),
        ]);

        if ($errors !== []) {
            throw new BookingRuleViolationException(
                'The booking violates one or more booking rules.',
                array_map(fn (string $message) => [$message], $errors),
            );
        }
    }

    private function durationError(CreateBookingData $data): ?string
    {
        $minutes = $data->durationInMinutes();

        return match (true) {
            $minutes < self::MIN_DURATION_MINUTES => sprintf('Booking duration must be at least %d minutes (requested %d).', self::MIN_DURATION_MINUTES, $minutes),
            $minutes > self::MAX_DURATION_MINUTES => sprintf('Booking duration cannot exceed %d minutes (requested %d).', self::MAX_DURATION_MINUTES, $minutes),
            default => null,
        };
    }

    private function workingHoursError(Venue $venue, CreateBookingData $data): ?string
    {
        $open = Time::toDatabase($venue->open_time);
        $close = Time::toDatabase($venue->close_time);

        if ($data->startTime >= $open && $data->endTime <= $close) {
            return null;
        }

        return sprintf('Booking must be within venue working hours (%s – %s).', Time::short($open), Time::short($close));
    }

    private function advanceWindowError(Venue $venue, CreateBookingData $data, CarbonImmutable $now): ?string
    {
        $slotStart = CarbonImmutable::parse("{$data->bookingDate} {$data->startTime}", $venue->timezone);
        $lastBookableDate = $now->startOfDay()->addDays(self::MAX_ADVANCE_DAYS);

        return match (true) {
            $slotStart->lessThanOrEqualTo($now) => 'Cannot book a slot in the past.',
            $slotStart->startOfDay()->greaterThan($lastBookableDate) => sprintf(
                'Bookings are allowed only up to %d days in advance (last bookable date: %s).',
                self::MAX_ADVANCE_DAYS,
                $lastBookableDate->toDateString(),
            ),
            default => null,
        };
    }
}
