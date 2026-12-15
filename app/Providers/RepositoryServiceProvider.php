<?php

namespace App\Providers;

use App\Repositories\Contracts\BookingRepositoryInterface;
use App\Repositories\Contracts\CourtRepositoryInterface;
use App\Repositories\Contracts\VenueRepositoryInterface;
use App\Repositories\Eloquent\BookingRepository;
use App\Repositories\Eloquent\CourtRepository;
use App\Repositories\Eloquent\VenueRepository;
use Illuminate\Support\ServiceProvider;

class RepositoryServiceProvider extends ServiceProvider
{
    public array $bindings = [
        BookingRepositoryInterface::class => BookingRepository::class,
        CourtRepositoryInterface::class => CourtRepository::class,
        VenueRepositoryInterface::class => VenueRepository::class,
    ];
}
