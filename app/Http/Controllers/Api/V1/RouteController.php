<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\Route as BusRoute;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class RouteController extends Controller
{
    private const ALLOWED_STATUSES = ['Active', 'Inactive'];

    // GET /api/v1/admin/routes
    // Optional filter: ?status=active or ?status=inactive
    public function index(Request $request)
    {
        $query = BusRoute::query()->orderBy('id');

        $statusFilter = $request->query('status');

        if (is_string($statusFilter) && trim($statusFilter) !== '') {
            $normalized = ucfirst(strtolower(trim($statusFilter)));

            if (!in_array($normalized, self::ALLOWED_STATUSES, true)) {
                $query->whereRaw('1 = 0');
            } else {
                $query->whereRaw('LOWER(status) = ?', [strtolower($normalized)]);
            }
        }

        $routes = $query->get()->map(fn (BusRoute $route) => $this->formatRoute($route));

        return ApiResponse::success(
            'Routes retrieved successfully.',
            $routes
        );
    }

    // GET /api/v1/admin/routes/{id}
    public function show($id)
    {
        $route = BusRoute::find($id);

        if (!$route) {
            return ApiResponse::error('Route not found.', null, 404);
        }

        return ApiResponse::success(
            'Route retrieved successfully.',
            $this->formatRoute($route)
        );
    }

    // POST /api/v1/admin/routes
    public function store(Request $request)
    {
        $this->normalizeInput($request);

        $validator = Validator::make($request->all(), [
            'route_name' => 'required|string|max:100',
            'route_code' => 'required|string|max:50|unique:routes,route_code',
            'start_location' => 'required|string|max:150',
            'end_location' => 'required|string|max:150',
            'description' => 'nullable|string|max:1000',
            'estimated_duration' => 'nullable|integer|min:1|max:1440',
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

        if ($this->sameLocation($validated['start_location'], $validated['end_location'])) {
            return ApiResponse::error(
                'Validation failed.',
                ['end_location' => ['Destination must be different from the starting point.']],
                422
            );
        }

        $route = BusRoute::create([
            'route_name' => trim($validated['route_name']),
            'route_code' => trim($validated['route_code']),
            'start_location' => trim($validated['start_location']),
            'end_location' => trim($validated['end_location']),
            'description' => $this->nullableTrim($validated['description'] ?? null),
            'estimated_duration' => $validated['estimated_duration'] ?? null,
            'status' => $validated['status'] ?? 'Active',
        ]);

        return ApiResponse::success(
            'Route created successfully.',
            $this->formatRoute($route),
            201
        );
    }

    // PUT /api/v1/admin/routes/{id}
    public function update(Request $request, $id)
    {
        $route = BusRoute::find($id);

        if (!$route) {
            return ApiResponse::error('Route not found.', null, 404);
        }

        $this->normalizeInput($request);

        $validator = Validator::make($request->all(), [
            'route_name' => 'sometimes|required|string|max:100',
            'route_code' => [
                'sometimes',
                'required',
                'string',
                'max:50',
                Rule::unique('routes', 'route_code')->ignore($route->id),
            ],
            'start_location' => 'sometimes|required|string|max:150',
            'end_location' => 'sometimes|required|string|max:150',
            'description' => 'sometimes|nullable|string|max:1000',
            'estimated_duration' => 'sometimes|nullable|integer|min:1|max:1440',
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

        $effectiveStart = $validated['start_location'] ?? $route->start_location;
        $effectiveEnd = $validated['end_location'] ?? $route->end_location;

        if ($this->sameLocation($effectiveStart, $effectiveEnd)) {
            return ApiResponse::error(
                'Validation failed.',
                ['end_location' => ['Destination must be different from the starting point.']],
                422
            );
        }

        $updates = [];

        foreach (['route_name', 'route_code', 'start_location', 'end_location'] as $field) {
            if (array_key_exists($field, $validated)) {
                $updates[$field] = trim($validated[$field]);
            }
        }

        if (array_key_exists('description', $validated)) {
            $updates['description'] = $this->nullableTrim($validated['description']);
        }

        if (array_key_exists('estimated_duration', $validated)) {
            $updates['estimated_duration'] = $validated['estimated_duration'];
        }

        if (array_key_exists('status', $validated)) {
            $updates['status'] = $validated['status'];
        }

        if (!empty($updates)) {
            $route->update($updates);
        }

        $route->refresh();

        return ApiResponse::success(
            'Route updated successfully.',
            $this->formatRoute($route)
        );
    }

    // PATCH /api/v1/admin/routes/{id}/status
    public function updateStatus(Request $request, $id)
    {
        $route = BusRoute::find($id);

        if (!$route) {
            return ApiResponse::error('Route not found.', null, 404);
        }

        $this->normalizeStatusInput($request);

        $validator = Validator::make($request->all(), [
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

        $route->update(['status' => $validator->validated()['status']]);
        $route->refresh();

        return ApiResponse::success(
            'Route status updated successfully.',
            $this->formatRoute($route)
        );
    }

    /**
     * Accept task-spec aliases (`starting_point`, `destination`) and
     * case-insensitive status values, normalizing to the existing
     * routes schema conventions.
     */
    private function normalizeInput(Request $request): void
    {
        if (!$request->has('start_location') && is_string($request->input('starting_point'))) {
            $request->merge(['start_location' => $request->input('starting_point')]);
        }

        if (!$request->has('end_location') && is_string($request->input('destination'))) {
            $request->merge(['end_location' => $request->input('destination')]);
        }

        foreach (['route_name', 'route_code', 'start_location', 'end_location'] as $field) {
            if (is_string($request->input($field))) {
                $request->merge([$field => trim($request->input($field))]);
            }
        }

        if (is_string($request->input('description'))) {
            $request->merge(['description' => trim($request->input('description'))]);
        }

        $this->normalizeStatusInput($request);
    }

    private function normalizeStatusInput(Request $request): void
    {
        $status = $request->input('status');

        if (!is_string($status) && !$request->has('status') && $request->has('is_active')) {
            $isActive = filter_var($request->input('is_active'), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);

            if ($isActive !== null) {
                $status = $isActive ? 'Active' : 'Inactive';
            }
        }

        if (is_string($status)) {
            $request->merge([
                'status' => ucfirst(strtolower(trim($status))),
            ]);
        }
    }

    private function sameLocation(?string $start, ?string $end): bool
    {
        return strtolower(trim((string) $start)) === strtolower(trim((string) $end));
    }

    private function nullableTrim(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }

    private function formatRoute(BusRoute $route): array
    {
        return [
            'id' => $route->id,
            'route_name' => $route->route_name,
            'route_code' => $route->route_code,
            'start_location' => $route->start_location,
            'starting_point' => $route->start_location,
            'end_location' => $route->end_location,
            'destination' => $route->end_location,
            'description' => $route->description,
            'estimated_duration' => $route->estimated_duration !== null
                ? (int) $route->estimated_duration
                : null,
            'status' => $route->status,
            'is_active' => strtolower((string) $route->status) === 'active',
        ];
    }
}
