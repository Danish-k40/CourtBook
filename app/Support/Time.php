<?php

namespace App\Support;

final class Time
{
    /** "10:00" or "10:00:00" → "10:00:00" (database format). */
    public static function toDatabase(string $time): string
    {
        return strlen($time) === 5 ? "{$time}:00" : substr($time, 0, 8);
    }

    /** "10:00:00" → "10:00" (display format). */
    public static function short(string $time): string
    {
        return substr($time, 0, 5);
    }

    public static function minutesBetween(string $start, string $end): int
    {
        return intdiv(self::toSeconds($end) - self::toSeconds($start), 60);
    }

    private static function toSeconds(string $time): int
    {
        [$hours, $minutes, $seconds] = array_map('intval', explode(':', self::toDatabase($time)));

        return $hours * 3600 + $minutes * 60 + $seconds;
    }
}
