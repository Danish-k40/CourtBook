<?php

namespace App\Services\Report;

use App\DTOs\Report\VenuePerformanceFilters;
use App\DTOs\Report\VenueReportFilters;
use App\Repositories\Contracts\VenueRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

class VenueReportService
{
    public function __construct(private readonly VenueRepositoryInterface $venues) {}

    /** @return array{venues: LengthAwarePaginator, highest: Collection, lowest: Collection} */
    public function bookingCounts(VenueReportFilters $filters): array
    {
        return [
            'venues' => $this->venues->paginateWithBookingCounts($filters),
            'highest' => $this->venues->topByBookingCount($filters, 'desc'),
            'lowest' => $this->venues->topByBookingCount($filters, 'asc'),
        ];
    }

    public function performance(VenuePerformanceFilters $filters): LengthAwarePaginator
    {
        return $this->venues->paginatePerformance($filters);
    }
}
