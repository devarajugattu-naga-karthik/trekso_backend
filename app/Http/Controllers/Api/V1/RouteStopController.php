<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\Route as BusRoute;
use App\Models\RouteStop;
use App\Models\Stop;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class RouteStopController extends Controller
{
    private const STOP_STATUSES = ['Active', 'Inactive'];

    // GET /api/v1/admin/routes/{id}/stops
    public function index($id)
    {
        $route = BusRoute::find($id);

        if (!$route) {
            return ApiResponse::error('Route not found.', null, 404);
        }

        $routeStops = RouteStop::with('stop')
            ->where('route_id', $route->id)
            ->orderBy('stop_order')
            ->orderBy('id')
            ->get()
            ->map(fn (RouteStop $routeStop) => $this->formatRouteStop($routeStop))
            ->values();

        return ApiResponse::success(
            'Route stops retrieved successfully.',
            $routeStops
        );
    }

    // POST /api/v1/admin/routes/{id}/stops
    // Accepts a single stop object or { "stops": [ ... ] } for bulk add.
    public function store(Request $request, $id)
    {
        $route = BusRoute::find($id);

        if (!$route) {
            return ApiResponse::error('Route not found.', null, 404);
        }

        if (!$this->routeHasValidEndpoints($route)) {
            return ApiResponse::error(
                'Route must have a valid starting point and destination before stops can be added.',
                null,
                422
            );
        }

        $isBulk = $request->has('stops');
        $rawItems = $isBulk ? $request->input('stops') : [$request->all()];

        if ($isBulk && (!is_array($rawItems) || empty($rawItems))) {
            return ApiResponse::error(
                'Validation failed.',
                ['stops' => ['The stops field must be a non-empty array.']],
                422
            );
        }

        $items = [];
        foreach ($rawItems as $index => $item) {
            $items[$index] = is_array($item) ? $this->normalizeStopInput($item) : [];
        }

        $existingRouteStops = RouteStop::with('stop')
            ->where('route_id', $route->id)
            ->get();

        $existingStopIds = $existingRouteStops->pluck('stop_id')->map(fn ($v) => (int) $v)->all();
        $existingNames = $existingRouteStops
            ->map(fn (RouteStop $rs) => strtolower(trim((string) $rs->stop?->stop_name)))
            ->filter()
            ->all();
        $existingOrders = $existingRouteStops->pluck('stop_order')->map(fn ($v) => (int) $v)->all();

        $errors = [];
        $validItems = [];
        $seenStopIds = [];
        $seenNames = [];
        $seenOrders = [];

        foreach ($items as $index => $item) {
            $prefix = $isBulk ? "stops.$index." : '';

            $validator = Validator::make($item, [
                'stop_id' => 'sometimes|nullable|integer|exists:stops,id',
                'stop_name' => 'required_without:stop_id|nullable|string|max:150',
                'address' => 'sometimes|nullable|string|max:255',
                'latitude' => 'sometimes|nullable|numeric|between:-90,90',
                'longitude' => 'sometimes|nullable|numeric|between:-180,180',
                'stop_order' => 'required|integer|min:1',
                'pickup_available' => 'sometimes|boolean',
                'drop_available' => 'sometimes|boolean',
                'arrival_time' => [
                    'sometimes',
                    'nullable',
                    'string',
                    'regex:/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/',
                ],
                'status' => [
                    'sometimes',
                    'required',
                    'string',
                    Rule::in(self::STOP_STATUSES),
                ],
            ]);

            if ($validator->fails()) {
                $this->mergeErrors($errors, $validator->errors()->toArray(), $prefix);
                continue;
            }

            $validated = $validator->validated();
            $itemHasError = false;

            $stopId = isset($validated['stop_id']) ? (int) $validated['stop_id'] : null;
            $stopName = isset($validated['stop_name']) ? strtolower(trim($validated['stop_name'])) : null;

            if ($stopId !== null) {
                $stop = Stop::find($stopId);
                $effectiveName = $stop ? strtolower(trim((string) $stop->stop_name)) : null;

                if ($stop && in_array($effectiveName, $existingNames, true)) {
                    $errors[$prefix . 'stop_id'] = ['This stop is already attached to the route.'];
                    $itemHasError = true;
                } elseif (in_array($stopId, $existingStopIds, true) || in_array($stopId, $seenStopIds, true)) {
                    $errors[$prefix . 'stop_id'] = ['This stop has already been added to the route.'];
                    $itemHasError = true;
                }

                if ($effectiveName !== null && in_array($effectiveName, $seenNames, true)) {
                    $errors[$prefix . 'stop_id'] = ['The same stop cannot be added to the route more than once.'];
                    $itemHasError = true;
                }
            } else {
                if (in_array($stopName, $existingNames, true)) {
                    $errors[$prefix . 'stop_name'] = ['This stop is already attached to the route.'];
                    $itemHasError = true;
                }

                if (in_array($stopName, $seenNames, true)) {
                    $errors[$prefix . 'stop_name'] = ['The same stop cannot be added to the route more than once.'];
                    $itemHasError = true;
                }
            }

            $order = (int) $validated['stop_order'];

            if (in_array($order, $existingOrders, true)) {
                $errors[$prefix . 'stop_order'] = ['The stop order has already been taken for this route.'];
                $itemHasError = true;
            }

            if (in_array($order, $seenOrders, true)) {
                $errors[$prefix . 'stop_order'] = ['Two stops in the same route cannot have the same sequence number.'];
                $itemHasError = true;
            }

            if ($itemHasError) {
                continue;
            }

            $seenOrders[] = $order;
            if ($stopId !== null) {
                $seenStopIds[] = $stopId;
            }
            if ($stopName !== null) {
                $seenNames[] = $stopName;
            }
            if ($stopId !== null) {
                $stop = $stop ?? Stop::find($stopId);
                if ($stop) {
                    $seenNames[] = strtolower(trim((string) $stop->stop_name));
                }
            }

            $validItems[$index] = $validated;
        }

        if (!empty($errors)) {
            return ApiResponse::error('Validation failed.', $errors, 422);
        }

        $created = DB::transaction(function () use ($route, $validItems) {
            $created = [];

            foreach ($validItems as $validated) {
                $stop = null;

                if (isset($validated['stop_id']) && $validated['stop_id'] !== null) {
                    $stop = Stop::find($validated['stop_id']);
                } else {
                    $stopName = trim($validated['stop_name']);

                    $stop = Stop::whereRaw('LOWER(stop_name) = ?', [strtolower($stopName)])->first();

                    if (!$stop) {
                        $stop = Stop::create([
                            'stop_name' => $stopName,
                            'address' => $this->nullableTrim($validated['address'] ?? null),
                            'latitude' => $validated['latitude'] ?? null,
                            'longitude' => $validated['longitude'] ?? null,
                            'status' => $validated['status'] ?? 'Active',
                        ]);
                    }
                }

                $arrivalTime = $this->normalizeArrivalTime($validated['arrival_time'] ?? null);

                $routeStop = RouteStop::create([
                    'route_id' => $route->id,
                    'stop_id' => $stop->id,
                    'stop_order' => (int) $validated['stop_order'],
                    'pickup_available' => $validated['pickup_available'] ?? true,
                    'drop_available' => $validated['drop_available'] ?? true,
                    'arrival_time' => $arrivalTime,
                ]);

                $routeStop->load('stop');
                $created[] = $routeStop;
            }

            return $created;
        });

        $formatted = array_map(fn (RouteStop $rs) => $this->formatRouteStop($rs), $created);

        if ($isBulk) {
            return ApiResponse::success(
                'Stops added to route successfully.',
                $formatted,
                201
            );
        }

        return ApiResponse::success(
            'Stop added to route successfully.',
            $formatted[0],
            201
        );
    }

    // PUT /api/v1/admin/routes/{id}/stops/{stopId}
    public function update(Request $request, $id, $stopId)
    {
        $route = BusRoute::find($id);

        if (!$route) {
            return ApiResponse::error('Route not found.', null, 404);
        }

        $routeStop = $this->findRouteStop($route->id, $stopId);

        if (!$routeStop) {
            return ApiResponse::error('Stop not found on this route.', null, 404);
        }

        $item = $this->normalizeStopInput($request->all());

        $validator = Validator::make($item, [
            'stop_name' => 'sometimes|required|string|max:150',
            'address' => 'sometimes|nullable|string|max:255',
            'latitude' => 'sometimes|nullable|numeric|between:-90,90',
            'longitude' => 'sometimes|nullable|numeric|between:-180,180',
            'stop_order' => 'sometimes|required|integer|min:1',
            'pickup_available' => 'sometimes|boolean',
            'drop_available' => 'sometimes|boolean',
            'arrival_time' => [
                'sometimes',
                'nullable',
                'string',
                'regex:/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/',
            ],
            'status' => [
                'sometimes',
                'required',
                'string',
                Rule::in(self::STOP_STATUSES),
            ],
        ]);

        if ($validator->fails()) {
            return ApiResponse::error('Validation failed.', $validator->errors(), 422);
        }

        $validated = $validator->validated();
        $routeStop->load('stop');

        if (array_key_exists('stop_name', $validated)) {
            $newName = strtolower(trim($validated['stop_name']));
            $duplicateName = RouteStop::with('stop')
                ->where('route_id', $route->id)
                ->where('id', '!=', $routeStop->id)
                ->get()
                ->contains(fn (RouteStop $rs) => strtolower(trim((string) $rs->stop?->stop_name)) === $newName);

            if ($duplicateName) {
                return ApiResponse::error(
                    'Validation failed.',
                    ['stop_name' => ['This stop is already attached to the route.']],
                    422
                );
            }
        }

        $stopUpdates = [];

        if (array_key_exists('stop_name', $validated)) {
            $stopUpdates['stop_name'] = trim($validated['stop_name']);
        }
        if (array_key_exists('address', $validated)) {
            $stopUpdates['address'] = $this->nullableTrim($validated['address']);
        }
        if (array_key_exists('latitude', $validated)) {
            $stopUpdates['latitude'] = $validated['latitude'];
        }
        if (array_key_exists('longitude', $validated)) {
            $stopUpdates['longitude'] = $validated['longitude'];
        }
        if (array_key_exists('status', $validated)) {
            $stopUpdates['status'] = $validated['status'];
        }

        $routeStopUpdates = [];

        if (array_key_exists('pickup_available', $validated)) {
            $routeStopUpdates['pickup_available'] = $validated['pickup_available'];
        }
        if (array_key_exists('drop_available', $validated)) {
            $routeStopUpdates['drop_available'] = $validated['drop_available'];
        }
        if (array_key_exists('arrival_time', $validated)) {
            $routeStopUpdates['arrival_time'] = $this->normalizeArrivalTime($validated['arrival_time']);
        }

        DB::transaction(function () use ($route, $routeStop, $stopUpdates, $routeStopUpdates, $validated) {
            if ($routeStop->stop && !empty($stopUpdates)) {
                $routeStop->stop->update($stopUpdates);
            }

            if (!empty($routeStopUpdates)) {
                $routeStop->update($routeStopUpdates);
            }

            if (array_key_exists('stop_order', $validated)) {
                $this->reorderRouteStop($route, $routeStop, (int) $validated['stop_order']);
            }
        });

        $routeStop->refresh()->load('stop');

        return ApiResponse::success(
            'Route stop updated successfully.',
            $this->formatRouteStop($routeStop)
        );
    }

    // DELETE /api/v1/admin/routes/{id}/stops/{stopId}
    public function destroy($id, $stopId)
    {
        $route = BusRoute::find($id);

        if (!$route) {
            return ApiResponse::error('Route not found.', null, 404);
        }

        $routeStop = $this->findRouteStop($route->id, $stopId);

        if (!$routeStop) {
            return ApiResponse::error('Stop not found on this route.', null, 404);
        }

        DB::transaction(function () use ($route, $routeStop) {
            $routeStop->delete();

            $remaining = RouteStop::where('route_id', $route->id)
                ->orderBy('stop_order')
                ->orderBy('id')
                ->get();

            foreach ($remaining as $index => $remainingStop) {
                $newOrder = $index + 1;

                if ((int) $remainingStop->stop_order !== $newOrder) {
                    $remainingStop->update(['stop_order' => $newOrder]);
                }
            }
        });

        return ApiResponse::success('Stop removed from route successfully.');
    }

    private function findRouteStop(int $routeId, $stopId): ?RouteStop
    {
        if (!is_numeric($stopId)) {
            return null;
        }

        $routeStop = RouteStop::where('route_id', $routeId)
            ->where('stop_id', $stopId)
            ->first();

        if ($routeStop) {
            return $routeStop;
        }

        // Also accept the route_stops primary key as the path identifier.
        return RouteStop::where('route_id', $routeId)
            ->where('id', $stopId)
            ->first();
    }

    private function reorderRouteStop(BusRoute $route, RouteStop $routeStop, int $targetOrder): void
    {
        $allStops = RouteStop::where('route_id', $route->id)
            ->orderBy('stop_order')
            ->orderBy('id')
            ->get()
            ->values();

        $others = $allStops
            ->filter(fn (RouteStop $rs) => $rs->id !== $routeStop->id)
            ->values();

        $targetIndex = max(0, min($targetOrder - 1, $others->count()));
        $others->splice($targetIndex, 0, [$routeStop]);

        foreach ($others as $index => $item) {
            $newOrder = $index + 1;

            if ((int) $item->stop_order !== $newOrder) {
                $item->update(['stop_order' => $newOrder]);
            }
        }
    }

    private function routeHasValidEndpoints(BusRoute $route): bool
    {
        $start = strtolower(trim((string) $route->start_location));
        $end = strtolower(trim((string) $route->end_location));

        return $start !== '' && $end !== '' && $start !== $end;
    }

    private function normalizeStopInput(array $item): array
    {
        if (!array_key_exists('address', $item) && array_key_exists('location', $item)) {
            $item['address'] = $item['location'];
        }

        if (!array_key_exists('stop_order', $item)) {
            if (array_key_exists('sequence', $item)) {
                $item['stop_order'] = $item['sequence'];
            } elseif (array_key_exists('order', $item)) {
                $item['stop_order'] = $item['order'];
            }
        }

        if (!array_key_exists('pickup_available', $item) && array_key_exists('pickup', $item)) {
            $item['pickup_available'] = $item['pickup'];
        }

        if (!array_key_exists('drop_available', $item) && array_key_exists('drop', $item)) {
            $item['drop_available'] = $item['drop'];
        }

        foreach (['pickup_available', 'drop_available'] as $field) {
            if (array_key_exists($field, $item) && is_string($item[$field])) {
                $normalized = strtolower(trim($item[$field]));

                if (in_array($normalized, ['yes', 'true', '1', 'y', 'on'], true)) {
                    $item[$field] = true;
                } elseif (in_array($normalized, ['no', 'false', '0', 'n', 'off'], true)) {
                    $item[$field] = false;
                }
            }
        }

        foreach (['stop_name', 'stop_code'] as $field) {
            if (isset($item[$field]) && is_string($item[$field])) {
                $item[$field] = trim($item[$field]);
            }
        }

        if (isset($item['address']) && is_string($item['address'])) {
            $item['address'] = trim($item['address']);
        }

        if (isset($item['arrival_time']) && is_string($item['arrival_time'])) {
            $item['arrival_time'] = trim($item['arrival_time']);
        }

        if (isset($item['status']) && is_string($item['status'])) {
            $item['status'] = ucfirst(strtolower(trim($item['status'])));
        }

        return $item;
    }

    private function normalizeArrivalTime(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim($value);

        if ($value === '') {
            return null;
        }

        $parts = explode(':', $value);

        if (count($parts) === 2) {
            return sprintf('%02d:%02d:00', (int) $parts[0], (int) $parts[1]);
        }

        return sprintf('%02d:%02d:%02d', (int) $parts[0], (int) $parts[1], (int) $parts[2]);
    }

    private function mergeErrors(array &$target, array $errors, string $prefix): void
    {
        foreach ($errors as $field => $messages) {
            $target[$prefix . $field] = $messages;
        }
    }

    private function nullableTrim(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }

    private function formatRouteStop(RouteStop $routeStop): array
    {
        $stop = $routeStop->stop;

        return [
            'id' => $stop?->id,
            'route_stop_id' => $routeStop->id,
            'route_id' => (int) $routeStop->route_id,
            'stop_id' => (int) $routeStop->stop_id,
            'stop_name' => $stop?->stop_name,
            'address' => $stop?->address,
            'location' => $stop?->address,
            'latitude' => $stop?->latitude !== null ? (float) $stop->latitude : null,
            'longitude' => $stop?->longitude !== null ? (float) $stop->longitude : null,
            'stop_order' => (int) $routeStop->stop_order,
            'sequence' => (int) $routeStop->stop_order,
            'pickup_available' => (bool) $routeStop->pickup_available,
            'drop_available' => (bool) $routeStop->drop_available,
            'arrival_time' => $routeStop->arrival_time,
            'status' => $stop?->status,
        ];
    }
}
