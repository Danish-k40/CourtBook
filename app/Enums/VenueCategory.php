<?php

namespace App\Enums;

enum VenueCategory: string
{
    case A = 'A';
    case B = 'B';
    case C = 'C';
    case D = 'D';

    public static function fromCount(int $bookings): self
    {
        return match (true) {
            $bookings > 15 => self::A,
            $bookings >= 10 => self::B,
            $bookings >= 5 => self::C,
            default => self::D,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::A => 'More than 15 bookings',
            self::B => '10–15 bookings',
            self::C => '5–9 bookings',
            self::D => 'Less than 5 bookings',
        };
    }
}
