<?php

namespace App\Services\Court;

use App\DTOs\Court\CourtFilters;
use App\Repositories\Contracts\CourtRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class CourtService
{
    public function __construct(private readonly CourtRepositoryInterface $courts) {}

    public function list(CourtFilters $filters): LengthAwarePaginator
    {
        return $this->courts->paginate($filters);
    }
}
