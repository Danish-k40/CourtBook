<?php

namespace App\Http\Controllers;

use App\DTOs\Report\VenuePerformanceFilters;
use App\DTOs\Report\VenueReportFilters;
use App\Http\Resources\VenuePerformanceResource;
use App\Http\Resources\VenueReportResource;
use App\Models\Venue;
use App\Repositories\Contracts\BookingRepositoryInterface;
use App\Services\Report\VenueReportService;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function __construct(
        private readonly VenueReportService $reports,
        private readonly BookingRepositoryInterface $bookings,
    ) {}

    public function __invoke(Request $request): View
    {
        $input = $request->validate([
            'month' => ['nullable', 'date_format:Y-m'],
            'date' => ['nullable', 'date_format:Y-m-d'],
        ]);

        $today = CarbonImmutable::now(Venue::DEFAULT_TIMEZONE);
        $month = CarbonImmutable::createFromFormat('Y-m-d', ($input['month'] ?? $today->format('Y-m')).'-01');
        $date = $input['date'] ?? $today->toDateString();

        $ranking = VenuePerformanceResource::collection(
            $this->reports->performance(new VenuePerformanceFilters($month->month, $month->year, perPage: 100))
        )->resolve();

        $counts = $this->reports->bookingCounts(new VenueReportFilters(month: $month->month, year: $month->year, topN: 3));

        return view('dashboard', [
            'month' => $month,
            'date' => $date,
            'ranking' => $ranking,
            'maxCount' => max([1, ...array_column($ranking, 'booking_count')]),
            'highest' => VenueReportResource::collection($counts['highest'])->resolve(),
            'lowest' => VenueReportResource::collection($counts['lowest'])->resolve(),
            'bookings' => $this->bookings->confirmedOn($date),
        ]);
    }
}
