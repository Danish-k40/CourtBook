<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Report\VenuePerformanceRequest;
use App\Http\Requests\Report\VenueReportRequest;
use App\Http\Resources\VenuePerformanceResource;
use App\Http\Resources\VenueReportResource;
use App\Models\Venue;
use App\Services\Report\VenueReportService;
use App\Support\ApiResponse;
use App\Support\PublicId;
use Illuminate\Http\JsonResponse;

class VenueReportController extends Controller
{
    public function __construct(private readonly VenueReportService $reports) {}

    public function index(VenueReportRequest $request): JsonResponse
    {
        $filters = $request->toDto();
        $report = $this->reports->bookingCounts($filters);

        return ApiResponse::success(VenueReportResource::collection($report['venues']), 'Venue report generated successfully.', extra: [
            'filters' => array_merge($filters->toArray(), ['venue_id' => $filters->venueId ? PublicId::encode(Venue::class, $filters->venueId) : null]),
            'highest_count_venues' => VenueReportResource::collection($report['highest']),
            'lowest_count_venues' => VenueReportResource::collection($report['lowest']),
        ]);
    }

    public function performance(VenuePerformanceRequest $request): JsonResponse
    {
        $filters = $request->toDto();

        return ApiResponse::success(VenuePerformanceResource::collection($this->reports->performance($filters)), 'Venue performance generated successfully.', extra: [
            'period' => ['month' => $filters->month, 'year' => $filters->year],
            'ranking' => 'dense',
        ]);
    }
}
