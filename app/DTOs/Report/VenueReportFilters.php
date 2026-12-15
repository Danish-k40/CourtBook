<?php

namespace App\DTOs\Report;

use App\Support\Period;

final readonly class VenueReportFilters
{
    public function __construct(
        public ?int $month = null,
        public ?int $year = null,
        public ?int $venueId = null,
        public ?int $minCount = null,
        public ?int $maxCount = null,
        public int $page = 1,
        public int $perPage = 20,
        public string $sortBy = 'booking_count',
        public string $sortDir = 'desc',
        public int $topN = 5,
    ) {}

    public static function fromRequest(array $validated): self
    {
        $int = fn (string $key) => isset($validated[$key]) ? (int) $validated[$key] : null;

        return new self(
            month: $int('month'),
            year: $int('year'),
            venueId: $int('venue_id'),
            minCount: $int('min_count'),
            maxCount: $int('max_count'),
            page: $int('page') ?? 1,
            perPage: $int('per_page') ?? 20,
            sortBy: $validated['sort_by'] ?? 'booking_count',
            sortDir: $validated['sort_dir'] ?? 'desc',
            topN: $int('top_n') ?? 5,
        );
    }

    /** Booking-date range for the filter, or null for "all time". */
    public function period(): ?array
    {
        return match (true) {
            $this->year !== null && $this->month !== null => Period::month($this->year, $this->month),
            $this->year !== null => Period::year($this->year),
            default => null,
        };
    }

    public function toArray(): array
    {
        return [
            'month' => $this->month,
            'year' => $this->year,
            'venue_id' => $this->venueId,
            'min_count' => $this->minCount,
            'max_count' => $this->maxCount,
            'sort_by' => $this->sortBy,
            'sort_dir' => $this->sortDir,
            'top_n' => $this->topN,
        ];
    }
}
