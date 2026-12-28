<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\Trip;

class TripController extends Controller
{
    // GET /api/v1/trips
    public function index()
    {
        $trips = Trip::with([
            'route',
            'bus',
            'driver',
        ])->orderBy('trip_date')->get();

        return ApiResponse::success(
            'Trips retrieved successfully.',
            $trips
        );
    }
}
