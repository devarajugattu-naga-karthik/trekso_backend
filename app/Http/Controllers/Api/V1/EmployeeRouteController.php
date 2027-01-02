<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\Route as BusRoute;
use App\Models\RouteStop;

class EmployeeRouteController extends Controller
{
    // GET /api/v1/employee/routes
    // Returns active routes with their stops ordered by stop_order.
    public function index()
    {
        $routes = BusRoute::query()
            ->whereRaw('LOWER(status) = ?', ['active'])
            ->with([
                'routeStops' => function ($query) {
                    $query->with('stop')
                        ->orderBy('stop_order')
                        ->orderBy('id');
                },
            ])
            ->orderBy('id')
            ->get()
            ->map(fn (BusRoute $route) => $this->formatRoute($route))
            ->values();

        return ApiResponse::success(
            'Available routes fetched successfully',
            $routes
        );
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
            'status' => strtolower((string) $route->status),
            'stops' => $route->routeStops
                ->map(fn (RouteStop $routeStop) => $this->formatStop($routeStop))
                ->values()
                ->all(),
        ];
    }

    private function formatStop(RouteStop $routeStop): array
    {
        $stop = $routeStop->stop;
        $pickupAvailable = (bool) $routeStop->pickup_available;
        $dropAvailable = (bool) $routeStop->drop_available;

        return [
            'id' => $stop?->id,
            'stop_id' => $stop?->id,
            'stop_name' => $stop?->stop_name,
            'address' => $stop?->address,
            'stop_order' => (int) $routeStop->stop_order,
            'is_pickup_point' => $pickupAvailable,
            'is_drop_point' => $dropAvailable,
            'pickup_available' => $pickupAvailable,
            'drop_available' => $dropAvailable,
            'arrival_time' => $routeStop->arrival_time,
        ];
    }
}
