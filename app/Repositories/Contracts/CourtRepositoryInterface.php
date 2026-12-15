<?php

namespace App\Repositories\Contracts;

use App\DTOs\Court\CourtFilters;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

interface CourtRepositoryInterface
{
    public function paginate(CourtFilters $filters): LengthAwarePaginator;
}
