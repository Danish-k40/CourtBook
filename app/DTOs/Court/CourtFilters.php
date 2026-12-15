<?php

namespace App\DTOs\Court;

final readonly class CourtFilters
{
    public function __construct(
        public ?int $venueId = null,
        public ?bool $bookable = null,
        public int $page = 1,
        public int $perPage = 20,
    ) {}

    public static function fromRequest(array $validated): self
    {
        return new self(
            venueId: isset($validated['venue_id']) ? (int) $validated['venue_id'] : null,
            bookable: isset($validated['bookable']) ? filter_var($validated['bookable'], FILTER_VALIDATE_BOOLEAN) : null,
            page: (int) ($validated['page'] ?? 1),
            perPage: (int) ($validated['per_page'] ?? 20),
        );
    }
}
