<?php

namespace App\Repositories\Eloquent;

use App\DTOs\Court\CourtFilters;
use App\Models\Court;
use App\Repositories\Contracts\CourtRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

class CourtRepository implements CourtRepositoryInterface
{
    public function paginate(CourtFilters $filters): LengthAwarePaginator
    {
        return Court::query()
            ->select('courts.*')
            ->join('venues', 'venues.id', '=', 'courts.venue_id')
            ->with('venue')
            ->when($filters->venueId, fn (Builder $q, int $id) => $q->where('courts.venue_id', $id))
            ->when($filters->bookable === true, fn (Builder $q) => $q->where('courts.is_active', true)->where('venues.is_active', true))
            ->when($filters->bookable === false, fn (Builder $q) => $q->where(
                fn (Builder $q) => $q->where('courts.is_active', false)->orWhere('venues.is_active', false)
            ))
            ->orderBy('venues.name')
            ->orderBy('courts.name')
            ->paginate($filters->perPage, page: $filters->page)
            ->withQueryString();
    }
}
