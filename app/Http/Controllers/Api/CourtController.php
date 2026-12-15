<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Court\CourtListRequest;
use App\Http\Resources\CourtResource;
use App\Services\Court\CourtService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

class CourtController extends Controller
{
    public function __construct(private readonly CourtService $courts) {}

    public function index(CourtListRequest $request): JsonResponse
    {
        return ApiResponse::success(CourtResource::collection($this->courts->list($request->toDto())), 'Courts retrieved successfully.');
    }
}
