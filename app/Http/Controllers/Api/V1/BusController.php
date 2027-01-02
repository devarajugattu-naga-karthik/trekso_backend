<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\Bus;
use App\Models\Driver;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class BusController extends Controller
{
    private const ALLOWED_STATUSES = ['Active', 'Inactive', 'Maintenance'];

    // GET /api/v1/buses and GET /api/v1/admin/buses
    // Optional filter: ?status=active or ?active=1
    public function index(Request $request)
    {
        $query = Bus::with(['driver.user'])->orderBy('id');

        $statusFilter = $request->query('status');

        if (!is_string($statusFilter) || trim($statusFilter) === '') {
            $statusFilter = $request->boolean('active') ? 'Active' : null;
        }

        if (is_string($statusFilter) && trim($statusFilter) !== '') {
            $normalized = ucfirst(strtolower(trim($statusFilter)));
            $query->whereRaw('LOWER(status) = ?', [strtolower($normalized)]);
        }

        $buses = $query->get()->map(fn (Bus $bus) => $this->formatBus($bus));

        return ApiResponse::success(
            'Buses retrieved successfully.',
            $buses
        );
    }

    // GET /api/v1/buses/{id} and GET /api/v1/admin/buses/{id}
    public function show($id)
    {
        $bus = Bus::with(['driver.user'])->find($id);

        if (!$bus) {
            return ApiResponse::error(
                'Bus not found.',
                null,
                404
            );
        }

        return ApiResponse::success(
            'Bus retrieved successfully.',
            $this->formatBus($bus)
        );
    }

    // POST /api/v1/admin/buses
    public function store(Request $request)
    {
        $this->normalizeInput($request);

        $validator = Validator::make($request->all(), [
            'bus_number' => 'required|string|max:50|unique:buses,bus_number',
            'bus_name' => 'nullable|string|max:100',
            'capacity' => 'required|integer|min:1|max:100',
            'bus_type' => 'nullable|string|max:50',
            'status' => [
                'required',
                'string',
                Rule::in(self::ALLOWED_STATUSES),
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

        $bus = Bus::create([
            'bus_number' => trim($validated['bus_number']),
            'bus_name' => $validated['bus_name'] ?? null,
            'capacity' => $validated['capacity'],
            'bus_type' => $validated['bus_type'] ?? null,
            'status' => $validated['status'],
        ]);

        $bus->load(['driver.user']);

        return ApiResponse::success(
            'Bus registered successfully.',
            $this->formatBus($bus),
            201
        );
    }

    // PUT /api/v1/admin/buses/{id}
    public function update(Request $request, $id)
    {
        $bus = Bus::find($id);

        if (!$bus) {
            return ApiResponse::error(
                'Bus not found.',
                null,
                404
            );
        }

        $this->normalizeInput($request);

        $validator = Validator::make($request->all(), [
            'bus_number' => [
                'sometimes',
                'required',
                'string',
                'max:50',
                Rule::unique('buses', 'bus_number')->ignore($bus->id),
            ],
            'bus_name' => 'sometimes|nullable|string|max:100',
            'capacity' => 'sometimes|required|integer|min:1|max:100',
            'bus_type' => 'sometimes|nullable|string|max:50',
            'status' => [
                'sometimes',
                'required',
                'string',
                Rule::in(self::ALLOWED_STATUSES),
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

        if (array_key_exists('bus_number', $validated)) {
            $validated['bus_number'] = trim($validated['bus_number']);
        }

        $bus->update($validated);
        $bus->refresh()->load(['driver.user']);

        return ApiResponse::success(
            'Bus updated successfully.',
            $this->formatBus($bus)
        );
    }

    // DELETE /api/v1/admin/buses/{id}
    public function destroy($id)
    {
        $bus = Bus::withCount('trips')->find($id);

        if (!$bus) {
            return ApiResponse::error(
                'Bus not found.',
                null,
                404
            );
        }

        if ($bus->driver_id !== null) {
            return ApiResponse::error(
                'Bus cannot be deleted while a driver is assigned. Remove the driver assignment first.',
                null,
                409
            );
        }

        if ($bus->trips_count > 0) {
            return ApiResponse::error(
                'Bus cannot be deleted because it is associated with existing trips. Set its status to Inactive instead.',
                null,
                409
            );
        }

        $bus->delete();

        return ApiResponse::success('Bus deleted successfully.');
    }

    // POST /api/v1/admin/buses/{id}/assign-driver
    public function assignDriver(Request $request, $id)
    {
        $bus = Bus::with(['driver.user'])->find($id);

        if (!$bus) {
            return ApiResponse::error('Bus not found.', null, 404);
        }

        $validator = Validator::make($request->all(), [
            'driver_id' => 'required|integer|exists:drivers,id',
        ]);

        if ($validator->fails()) {
            return ApiResponse::error(
                'Validation failed.',
                $validator->errors(),
                422
            );
        }

        $driver = Driver::with(['user', 'bus'])->find($validator->validated()['driver_id']);

        if (!$driver) {
            return ApiResponse::error('Driver not found.', null, 404);
        }

        if (strtolower(trim((string) $bus->status)) !== 'active') {
            return ApiResponse::error(
                'Only active buses can be assigned a driver.',
                null,
                409
            );
        }

        if (strtolower(trim((string) $driver->availability_status)) !== 'available') {
            return ApiResponse::error(
                'Only available drivers can be assigned.',
                null,
                409
            );
        }

        if (!$driver->user || strtolower(trim((string) $driver->user->status)) !== 'active') {
            return ApiResponse::error(
                'The driver account is not active.',
                null,
                409
            );
        }

        $existingAssignment = Bus::where('driver_id', $driver->id)->first();

        if ($existingAssignment) {
            if ($existingAssignment->id === $bus->id) {
                return ApiResponse::error(
                    'Driver is already assigned to this bus.',
                    null,
                    409
                );
            }

            return ApiResponse::error(
                'Driver is already assigned to another bus.',
                null,
                409
            );
        }

        DB::transaction(function () use ($bus, $driver) {
            $previousDriver = $bus->driver;

            if ($previousDriver && strtolower(trim((string) $previousDriver->availability_status)) === 'assigned') {
                $previousDriver->update(['availability_status' => 'Available']);
            }

            $bus->update(['driver_id' => $driver->id]);
            $driver->update(['availability_status' => 'Assigned']);
        });

        $bus->refresh()->load(['driver.user']);
        $driver->refresh()->load(['user']);

        return ApiResponse::success('Driver assigned successfully.', [
            'bus_id' => $bus->id,
            'driver_id' => $driver->id,
            'assigned' => true,
            'bus' => $this->formatBus($bus),
            'driver' => $this->formatDriverSummary($driver),
        ]);
    }

    // DELETE /api/v1/admin/buses/{id}/assign-driver
    public function removeDriver($id)
    {
        $bus = Bus::with(['driver.user'])->find($id);

        if (!$bus) {
            return ApiResponse::error('Bus not found.', null, 404);
        }

        if ($bus->driver_id === null) {
            return ApiResponse::error(
                'No driver is currently assigned to this bus.',
                null,
                409
            );
        }

        $releasedDriver = $bus->driver;

        DB::transaction(function () use ($bus, $releasedDriver) {
            $bus->update(['driver_id' => null]);

            if ($releasedDriver && strtolower(trim((string) $releasedDriver->availability_status)) === 'assigned') {
                $releasedDriver->update(['availability_status' => 'Available']);
            }
        });

        $bus->refresh()->load(['driver.user']);

        return ApiResponse::success('Driver assignment removed successfully.', [
            'bus_id' => $bus->id,
            'driver_id' => null,
            'assigned' => false,
            'released_driver_id' => $releasedDriver?->id,
            'bus' => $this->formatBus($bus),
        ]);
    }

    /**
     * Accept the task-spec alias `registration_number` and case-insensitive
     * status values, normalizing to the existing `buses` schema conventions.
     */
    private function normalizeInput(Request $request): void
    {
        if (!$request->has('bus_number') && is_string($request->input('registration_number'))) {
            $request->merge(['bus_number' => $request->input('registration_number')]);
        }

        if (is_string($request->input('bus_number'))) {
            $request->merge(['bus_number' => trim($request->input('bus_number'))]);
        }

        if (is_string($request->input('status'))) {
            $request->merge([
                'status' => ucfirst(strtolower(trim($request->input('status')))),
            ]);
        }
    }

    /**
     * Serialize a bus, exposing `registration_number` as an alias of the
     * existing `bus_number` column and the driver assigned to the bus.
     */
    private function formatBus(Bus $bus): array
    {
        return [
            'id' => $bus->id,
            'bus_number' => $bus->bus_number,
            'registration_number' => $bus->bus_number,
            'bus_name' => $bus->bus_name,
            'capacity' => (int) $bus->capacity,
            'bus_type' => $bus->bus_type,
            'status' => $bus->status,
            'driver_id' => $bus->driver_id,
            'driver' => $bus->driver ? $this->formatDriverSummary($bus->driver) : null,
        ];
    }

    private function formatDriverSummary(Driver $driver): array
    {
        $user = $driver->user;

        return [
            'id' => $driver->id,
            'driver_code' => $driver->driver_code,
            'name' => $user?->name,
            'phone' => $user?->phone,
            'email' => $user?->email,
            'status' => $driver->availability_status,
            'availability_status' => $driver->availability_status,
        ];
    }
}
