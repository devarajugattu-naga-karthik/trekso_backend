<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\Bus;
use App\Models\Trip;
use App\Services\SeatCapacityService;
use App\Services\TripStatusService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class TripController extends Controller
{
    public function __construct(
        private SeatCapacityService $seatCapacity,
        private TripStatusService $tripStatus,
    ) {
    }

    // GET /api/v1/trips and GET /api/v1/admin/trips
    public function index()
    {
        $trips = $this->tripQuery()
            ->orderBy('trip_date')
            ->get()
            ->map(fn (Trip $trip) => $this->formatTrip($trip));

        return ApiResponse::success(
            'Trips retrieved successfully.',
            $trips
        );
    }

    // GET /api/v1/trips/{id} and GET /api/v1/admin/trips/{id}
    public function show($id)
    {
        $trip = $this->tripQuery()->find($id);

        if (!$trip) {
            return ApiResponse::error(
                'Trip not found.',
                null,
                404
            );
        }

        return ApiResponse::success(
            'Trip retrieved successfully.',
            $this->formatTrip($trip)
        );
    }

    // POST /api/v1/admin/trips
    public function store(Request $request)
    {
        $status = $request->input('status');
        if (is_string($status)) {
            $request->merge([
                'status' => $this->tripStatus->normalizeStatus($status),
            ]);
        }

        $validator = Validator::make($request->all(), [
            'route_id' => 'required|integer|exists:routes,id',
            'bus_id' => 'required|integer|exists:buses,id',
            'driver_id' => 'required|integer|exists:drivers,id',
            'trip_date' => 'required|date',
            'departure_time' => 'required|date',
            'estimated_arrival_time' => 'required|date|after:departure_time',
            'status' => [
                'sometimes',
                'string',
                Rule::in(TripStatusService::ALLOWED_STATUSES),
            ],
        ]);

        if ($validator->fails()) {
            return ApiResponse::error(
                'Validation failed.',
                $validator->errors(),
                422
            );
        }

        $validated = $validator->validated();
        $targetStatus = $validated['status'] ?? 'Draft';
        $bus = Bus::findOrFail($validated['bus_id']);
        $capacity = max((int) $bus->capacity, 0);

        $attributes = [
            'route_id' => $validated['route_id'],
            'bus_id' => $validated['bus_id'],
            'driver_id' => $validated['driver_id'],
            'trip_date' => Carbon::parse($validated['trip_date'])->toDateString(),
            'departure_time' => Carbon::parse($validated['departure_time'])->format('Y-m-d H:i:s'),
            'estimated_arrival_time' => Carbon::parse($validated['estimated_arrival_time'])->format('Y-m-d H:i:s'),
            'total_capacity' => $capacity,
            'available_seats' => $capacity,
            'status' => 'Draft',
        ];

        $draftTrip = new Trip($attributes);
        if ($targetStatus === 'Published') {
            $this->tripStatus->assertPublishable($draftTrip);
        } else {
            $this->tripStatus->assertSchedulable($draftTrip);
        }

        $trip = DB::transaction(function () use ($attributes, $targetStatus) {
            $trip = Trip::create($attributes);

            if ($targetStatus === 'Published') {
                return $this->tripStatus->publish($trip);
            }

            if ($targetStatus !== 'Draft') {
                return $this->tripStatus->updateStatus($trip, $targetStatus);
            }

            return $trip;
        });

        return ApiResponse::success(
            'Trip created successfully.',
            $this->formatTrip($this->tripQuery()->findOrFail($trip->id)),
            201
        );
    }

    // PATCH /api/v1/admin/trips/{id}/status
    public function updateStatus(Request $request, $id)
    {
        $trip = Trip::find($id);

        if (!$trip) {
            return ApiResponse::error('Trip not found.', null, 404);
        }

        $status = $request->input('status');
        if (is_string($status)) {
            $request->merge([
                'status' => $this->tripStatus->normalizeStatus($status),
            ]);
        }

        $validator = Validator::make($request->all(), [
            'status' => [
                'required',
                'string',
                Rule::in(TripStatusService::ALLOWED_STATUSES),
            ],
        ]);

        if ($validator->fails()) {
            return ApiResponse::error(
                'Validation failed.',
                $validator->errors(),
                422
            );
        }

        $trip = $this->tripStatus->updateStatus(
            $trip,
            $validator->validated()['status']
        );

        return ApiResponse::success(
            'Trip status updated successfully.',
            $this->formatTrip($this->tripQuery()->findOrFail($trip->id))
        );
    }

    // POST/PATCH /api/v1/admin/trips/{id}/publish
    public function publish($id)
    {
        $trip = Trip::find($id);

        if (!$trip) {
            return ApiResponse::error('Trip not found.', null, 404);
        }

        $trip = $this->tripStatus->publish($trip);

        return ApiResponse::success(
            'Trip published successfully.',
            $this->formatTrip($this->tripQuery()->findOrFail($trip->id))
        );
    }

    private function tripQuery()
    {
        return Trip::with([
            'route',
            'bus',
            'driver.user',
        ])->withCount([
            'bookings as confirmed_bookings_count' => fn ($query) => $query->confirmed(),
        ]);
    }

    private function formatTrip(Trip $trip): array
    {
        $summary = $this->seatCapacity->calculate($trip);
        $data = $trip->toArray();
        unset($data['confirmed_bookings_count']);

        if (isset($data['bus']) && is_array($data['bus'])) {
            $data['bus']['registration_number'] = $data['bus']['registration_number']
                ?? $data['bus']['bus_number']
                ?? null;
        }

        if (isset($data['driver']) && is_array($data['driver'])) {
            $data['driver']['name'] = $trip->driver?->user?->name
                ?? $data['driver']['name']
                ?? '';
        }

        return array_merge($data, $summary);
    }
}
