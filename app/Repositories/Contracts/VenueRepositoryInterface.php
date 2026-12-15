<?php

namespace App\Repositories\Contracts;

use App\DTOs\Report\VenuePerformanceFilters;
use App\DTOs\Report\VenueReportFilters;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

interface VenueRepositoryInterface
{
    public function paginateWithBookingCounts(VenueReportFilters $filters): LengthAwarePaginator;

    /** @param 'asc'|'desc' $direction  desc = highest first, asc = lowest first */
    public function topByBookingCount(VenueReportFilters $filters, string $direction): Collection;

    public function paginatePerformance(VenuePerformanceFilters $filters): LengthAwarePaginator;
}
