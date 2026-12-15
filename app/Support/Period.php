<?php

namespace App\Support;

use Carbon\CarbonImmutable;

/** Inclusive [from, to] date ranges (Y-m-d) used to filter bookings.booking_date. */
final class Period
{
    /** @return array{0: string, 1: string} */
    public static function month(int $year, int $month): array
    {
        $start = CarbonImmutable::create($year, $month, 1);

        return [$start->toDateString(), $start->endOfMonth()->toDateString()];
    }

    /** @return array{0: string, 1: string} */
    public static function year(int $year): array
    {
        return ["{$year}-01-01", "{$year}-12-31"];
    }
}
