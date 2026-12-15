<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\BookingController;
use App\Http\Controllers\Api\CourtController;
use App\Http\Controllers\Api\VenueReportController;
use Illuminate\Support\Facades\Route;

Route::post('auth/login', [AuthController::class, 'login'])->middleware('throttle:auth');

Route::middleware('auth:sanctum')->group(function () {
    Route::get('courts', [CourtController::class, 'index']);                                         // court lookup (ids for API 1)
    Route::post('bookings', [BookingController::class, 'store'])->middleware('throttle:bookings');   // API 1
    Route::get('reports/venues', [VenueReportController::class, 'index']);                           // API 2
    Route::get('reports/venues/performance', [VenueReportController::class, 'performance']);         // API 3
});
