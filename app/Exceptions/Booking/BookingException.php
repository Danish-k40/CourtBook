<?php

namespace App\Exceptions\Booking;

use RuntimeException;

abstract class BookingException extends RuntimeException
{
    protected int $status = 422;

    protected string $errorCode = 'BOOKING_ERROR';

    /** @param array<string, list<string>> $errors */
    public function __construct(string $message, public readonly array $errors = [])
    {
        parent::__construct($message);
    }

    public function status(): int
    {
        return $this->status;
    }

    public function errorCode(): string
    {
        return $this->errorCode;
    }
}
