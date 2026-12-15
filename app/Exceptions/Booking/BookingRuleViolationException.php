<?php

namespace App\Exceptions\Booking;

class BookingRuleViolationException extends BookingException
{
    protected int $status = 422;

    protected string $errorCode = 'BOOKING_RULE_VIOLATION';
}
