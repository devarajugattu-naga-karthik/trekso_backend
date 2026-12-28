<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\Bus;

class BusController extends Controller
{
    // GET /api/v1/buses
    public function index()
    {
        $buses = Bus::orderBy('id')->get();

        return ApiResponse::success(
            'Buses retrieved successfully.',
            $buses
        );
    }

    // GET /api/v1/buses/{id}
    public function show($id)
    {
        $bus = Bus::find($id);

        if (!$bus) {
            return ApiResponse::error(
                'Bus not found.',
                null,
                404
            );
        }

        return ApiResponse::success(
            'Bus retrieved successfully.',
            $bus
        );
    }
}
