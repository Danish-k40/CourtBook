<?php

namespace App\DTOs\Report;

use App\Models\Venue;
use App\Support\Period;
use Carbon\CarbonImmutable;

final readonly class VenuePerformanceFilters
{
    public function __construct(
        public int $month,
        public int $year,
        public int $page = 1,
        public int $perPage = 20,
    ) {}

    /** Defaults to the current month in the venue timezone. */
    public static function fromRequest(array $validated): self
    {
        $now = CarbonImmutable::now(Venue::DEFAULT_TIMEZONE);

        return new self(
            month: (int) ($validated['month'] ?? $now->month),
            year: (int) ($validated['year'] ?? $now->year),
            page: (int) ($validated['page'] ?? 1),
            perPage: (int) ($validated['per_page'] ?? 20),
        );
    }

    public function period(): array
    {
        return Period::month($this->year, $this->month);
    }
}
