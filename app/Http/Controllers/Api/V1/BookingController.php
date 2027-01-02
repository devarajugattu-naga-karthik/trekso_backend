<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\Booking;
use App\Models\Trip;
use App\Services\SeatCapacityService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class BookingController extends Controller
{
    public function __construct(
        private SeatCapacityService $seatCapacity,
    ) {
    }

    // POST /api/v1/admin/bookings
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'employee_id' => 'required|integer|exists:employees,id',
            'trip_id' => 'required|integer|exists:trips,id',
            'pickup_stop_id' => 'required|integer|exists:stops,id',
            'drop_stop_id' => 'required|integer|exists:stops,id',
        ]);

        if ($validator->fails()) {
            return ApiResponse::error('Validation failed.', $validator->errors(), 422);
        }

        $validated = $validator->validated();
        $trip = Trip::findOrFail($validated['trip_id']);
        $booking = $this->seatCapacity->reserveSeat($trip, $validated);

        return ApiResponse::success(
            'Booking confirmed successfully.',
            $this->bookingResponseData($booking, $trip->fresh()),
            201
        );
    }

    // PATCH /api/v1/admin/bookings/{id}/cancel
    public function cancel($id)
    {
        $booking = Booking::find($id);

        if (!$booking) {
            return ApiResponse::error('Booking not found.', null, 404);
        }

        $booking = $this->seatCapacity->cancelSeat($booking);
        $trip = Trip::findOrFail($booking->trip_id);

        return ApiResponse::success(
            'Booking cancelled successfully.',
            $this->bookingResponseData($booking, $trip)
        );
    }

    private function bookingResponseData(Booking $booking, Trip $trip): array
    {
        $summary = $this->seatCapacity->calculate($trip);

        return [
            'booking' => $booking,
            'trip' => array_merge([
                'id' => $trip->id,
                'status' => $trip->status,
            ], $summary),
        ];
    }
}
