<?php

namespace App\Repositories\Eloquent;

use App\DTOs\Report\VenuePerformanceFilters;
use App\DTOs\Report\VenueReportFilters;
use App\Enums\BookingStatus;
use App\Models\Venue;
use App\Repositories\Contracts\VenueRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class VenueRepository implements VenueRepositoryInterface
{
    private const BOOKING_COUNT = 'COALESCE(bc.booking_count, 0)';

    private const SORT_COLUMNS = [
        'booking_count' => 'booking_count',
        'name' => 'venues.name',
        'id' => 'venues.id',
    ];

    public function paginateWithBookingCounts(VenueReportFilters $filters): LengthAwarePaginator
    {
        return $this->reportQuery($filters)
            ->orderBy(self::SORT_COLUMNS[$filters->sortBy], $filters->sortDir)
            ->orderBy('venues.id')
            ->paginate($filters->perPage, page: $filters->page)
            ->withQueryString();
    }

    public function topByBookingCount(VenueReportFilters $filters, string $direction): Collection
    {
        return $this->reportQuery($filters)
            ->orderBy('booking_count', $direction)
            ->orderBy('venues.name')
            ->limit($filters->topN)
            ->get();
    }

    public function paginatePerformance(VenuePerformanceFilters $filters): LengthAwarePaginator
    {
        // DENSE_RANK: tied venues share a rank and the next rank follows on (1, 1, 2).
        return $this->withBookingCount($filters->period())
            ->select([
                'venues.id as venue_id',
                'venues.name as venue_name',
                DB::raw(self::BOOKING_COUNT.' as booking_count'),
                DB::raw('DENSE_RANK() OVER (ORDER BY '.self::BOOKING_COUNT.' DESC) as venue_rank'),
            ])
            ->orderBy('venue_rank')
            ->orderBy('venues.name')
            ->paginate($filters->perPage, page: $filters->page)
            ->withQueryString();
    }

    private function reportQuery(VenueReportFilters $filters): Builder
    {
        return $this->withBookingCount($filters->period())
            ->select('venues.*', DB::raw(self::BOOKING_COUNT.' as booking_count'))
            ->when($filters->venueId, fn (Builder $q, int $id) => $q->where('venues.id', $id))
            ->when($filters->minCount !== null, fn (Builder $q) => $q->whereRaw(self::BOOKING_COUNT.' >= ?', [$filters->minCount]))
            ->when($filters->maxCount !== null, fn (Builder $q) => $q->whereRaw(self::BOOKING_COUNT.' <= ?', [$filters->maxCount]));
    }

    /** Every venue (including those with zero bookings) joined to its confirmed booking count. */
    private function withBookingCount(?array $period): Builder
    {
        $counts = DB::table('bookings')
            ->join('courts', 'courts.id', '=', 'bookings.court_id')
            ->where('bookings.status', BookingStatus::Confirmed->value)
            ->when($period, fn (QueryBuilder $q) => $q->whereBetween('bookings.booking_date', $period))
            ->groupBy('courts.venue_id')
            ->select('courts.venue_id', DB::raw('COUNT(*) as booking_count'));

        return Venue::query()->leftJoinSub($counts, 'bc', 'bc.venue_id', '=', 'venues.id');
    }
}
