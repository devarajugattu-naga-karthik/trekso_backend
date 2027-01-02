<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\Driver;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class DriverController extends Controller
{
    private const ALLOWED_STATUSES = ['Available', 'Assigned', 'Inactive'];

    // GET /api/v1/admin/drivers
    // Optional filter: ?status=available or ?available=1
    public function index(Request $request)
    {
        $query = Driver::with(['user', 'bus'])->orderBy('id');

        $statusFilter = $request->query('status');

        if (!is_string($statusFilter) || trim($statusFilter) === '') {
            $statusFilter = $request->boolean('available') ? 'Available' : null;
        }

        if (is_string($statusFilter) && trim($statusFilter) !== '') {
            $normalized = ucfirst(strtolower(trim($statusFilter)));

            if (!in_array($normalized, self::ALLOWED_STATUSES, true)) {
                $query->whereRaw('1 = 0');
            } else {
                $query->whereRaw('LOWER(availability_status) = ?', [strtolower($normalized)]);

                if ($normalized === 'Available') {
                    // A driver with an active bus assignment is never listed as available.
                    $query->whereDoesntHave('bus');
                }
            }
        }

        $drivers = $query->get()
            ->map(fn (Driver $driver) => $this->formatDriver($driver));

        return ApiResponse::success(
            'Drivers retrieved successfully.',
            $drivers
        );
    }

    // GET /api/v1/admin/drivers/{id}
    public function show($id)
    {
        $driver = Driver::with(['user', 'bus'])->find($id);

        if (!$driver) {
            return ApiResponse::error('Driver not found.', null, 404);
        }

        return ApiResponse::success(
            'Driver retrieved successfully.',
            $this->formatDriver($driver)
        );
    }

    // POST /api/v1/admin/drivers
    public function store(Request $request)
    {
        $this->normalizeInput($request);

        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:100',
            'phone' => 'required|string|max:15',
            'email' => 'required|email|max:150|unique:users,email',
            'status' => [
                'required',
                'string',
                Rule::in(self::ALLOWED_STATUSES),
            ],
            'driver_code' => 'nullable|string|max:50|unique:drivers,driver_code',
            'license_number' => 'required|string|max:100|unique:drivers,license_number',
            'license_expiry' => 'required|date|after_or_equal:today',
            'experience_years' => 'nullable|integer|min:0|max:60',
            'password' => 'nullable|string|min:8',
        ]);

        if ($validator->fails()) {
            return ApiResponse::error(
                'Validation failed.',
                $validator->errors(),
                422
            );
        }

        $validated = $validator->validated();

        $driver = DB::transaction(function () use ($validated) {
            $user = User::create([
                'name' => trim($validated['name']),
                'email' => trim($validated['email']),
                'phone' => trim($validated['phone']),
                'password' => Hash::make($validated['password'] ?? Str::password(16)),
                'status' => 'Active',
            ]);

            $role = Role::firstOrCreate(
                ['name' => 'Driver'],
                ['description' => 'Driver']
            );
            $user->roles()->syncWithoutDetaching([$role->id]);

            return Driver::create([
                'user_id' => $user->id,
                'driver_code' => $validated['driver_code'] ?? $this->generateDriverCode(),
                'license_number' => trim($validated['license_number']),
                'license_expiry' => $validated['license_expiry'],
                'experience_years' => $validated['experience_years'] ?? 0,
                'availability_status' => $validated['status'],
            ]);
        });

        $driver->load(['user', 'bus']);

        return ApiResponse::success(
            'Driver registered successfully.',
            $this->formatDriver($driver),
            201
        );
    }

    // PUT /api/v1/admin/drivers/{id}
    public function update(Request $request, $id)
    {
        $driver = Driver::with('user')->find($id);

        if (!$driver || !$driver->user) {
            return ApiResponse::error('Driver not found.', null, 404);
        }

        $this->normalizeInput($request);

        $validator = Validator::make($request->all(), [
            'name' => 'sometimes|required|string|max:100',
            'phone' => 'sometimes|required|string|max:15',
            'email' => [
                'sometimes',
                'required',
                'email',
                'max:150',
                Rule::unique('users', 'email')->ignore($driver->user_id),
            ],
            'status' => [
                'sometimes',
                'required',
                'string',
                Rule::in(self::ALLOWED_STATUSES),
            ],
            'driver_code' => [
                'sometimes',
                'required',
                'string',
                'max:50',
                Rule::unique('drivers', 'driver_code')->ignore($driver->id),
            ],
            'license_number' => [
                'sometimes',
                'required',
                'string',
                'max:100',
                Rule::unique('drivers', 'license_number')->ignore($driver->id),
            ],
            'license_expiry' => 'sometimes|required|date',
            'experience_years' => 'sometimes|nullable|integer|min:0|max:60',
        ]);

        if ($validator->fails()) {
            return ApiResponse::error(
                'Validation failed.',
                $validator->errors(),
                422
            );
        }

        // Only permitted fields are extracted; password, roles, user_id and
        // other credential/permission fields are never accepted here.
        $validated = $validator->validated();

        DB::transaction(function () use ($driver, $validated) {
            $userUpdates = [];

            if (array_key_exists('name', $validated)) {
                $userUpdates['name'] = trim($validated['name']);
            }
            if (array_key_exists('phone', $validated)) {
                $userUpdates['phone'] = trim($validated['phone']);
            }
            if (array_key_exists('email', $validated)) {
                $userUpdates['email'] = trim($validated['email']);
            }

            if (!empty($userUpdates)) {
                $driver->user->update($userUpdates);
            }

            $driverUpdates = [];

            if (array_key_exists('status', $validated)) {
                $driverUpdates['availability_status'] = $validated['status'];
            }
            if (array_key_exists('driver_code', $validated)) {
                $driverUpdates['driver_code'] = trim($validated['driver_code']);
            }
            if (array_key_exists('license_number', $validated)) {
                $driverUpdates['license_number'] = trim($validated['license_number']);
            }
            if (array_key_exists('license_expiry', $validated)) {
                $driverUpdates['license_expiry'] = $validated['license_expiry'];
            }
            if (array_key_exists('experience_years', $validated)) {
                $driverUpdates['experience_years'] = $validated['experience_years'];
            }

            if (!empty($driverUpdates)) {
                $driver->update($driverUpdates);
            }
        });

        $driver->refresh()->load(['user', 'bus']);

        return ApiResponse::success(
            'Driver updated successfully.',
            $this->formatDriver($driver)
        );
    }

    // DELETE /api/v1/admin/drivers/{id}
    public function destroy($id)
    {
        $driver = Driver::with('user')->withCount('trips')->find($id);

        if (!$driver) {
            return ApiResponse::error('Driver not found.', null, 404);
        }

        if ($driver->trips_count > 0) {
            return ApiResponse::error(
                'Driver cannot be deleted because they have existing trip records. Set status to Inactive instead.',
                null,
                409
            );
        }

        if ($driver->bus()->exists()) {
            return ApiResponse::error(
                'Driver cannot be deleted while assigned to a bus. Remove the assignment first.',
                null,
                409
            );
        }

        $user = $driver->user;

        if ($user && $user->recordedBoardingRecords()->exists()) {
            return ApiResponse::error(
                'Driver cannot be deleted because they have existing operational records. Set status to Inactive instead.',
                null,
                409
            );
        }

        DB::transaction(function () use ($driver, $user) {
            if ($user) {
                $user->tokens()->delete();
                $user->roles()->detach();
            }

            $driver->delete();
            $user?->delete();
        });

        return ApiResponse::success('Driver deleted successfully.');
    }

    /**
     * Accept the task-spec `availability_status` alias and case-insensitive
     * status values, normalizing to the existing `drivers` schema conventions.
     */
    private function normalizeInput(Request $request): void
    {
        $status = $request->input('status');

        if (!is_string($status) && !$request->has('status')
            && is_string($request->input('availability_status'))) {
            $status = $request->input('availability_status');
        }

        if (is_string($status)) {
            $request->merge([
                'status' => ucfirst(strtolower(trim($status))),
            ]);
        }
    }

    private function generateDriverCode(): string
    {
        $next = (int) Driver::max('id') + 1;

        do {
            $code = 'DRV' . str_pad((string) $next, 3, '0', STR_PAD_LEFT);
            $next++;
        } while (Driver::where('driver_code', $code)->exists());

        return $code;
    }

    private function formatDriver(Driver $driver): array
    {
        $user = $driver->user;

        return [
            'id' => $driver->id,
            'driver_code' => $driver->driver_code,
            'name' => $user?->name,
            'phone' => $user?->phone,
            'email' => $user?->email,
            'license_number' => $driver->license_number,
            'license_expiry' => $driver->license_expiry,
            'experience_years' => (int) ($driver->experience_years ?? 0),
            'status' => $driver->availability_status,
            'availability_status' => $driver->availability_status,
            'assigned_bus' => $this->assignedBus($driver),
        ];
    }

    private function assignedBus(Driver $driver): ?array
    {
        $bus = $driver->bus;

        if (!$bus) {
            return null;
        }

        return [
            'id' => $bus->id,
            'bus_number' => $bus->bus_number,
            'registration_number' => $bus->bus_number,
            'bus_name' => $bus->bus_name,
            'capacity' => (int) $bus->capacity,
            'bus_type' => $bus->bus_type,
            'status' => $bus->status,
        ];
    }
}
