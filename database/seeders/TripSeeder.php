<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\Trip;
use App\Models\Route;
use App\Models\Bus;
use App\Models\Driver;

class TripSeeder extends Seeder
{
    public function run(): void
    {
        $route1 = Route::where('route_code', 'RTE001')->firstOrFail();
        $route2 = Route::where('route_code', 'RTE002')->firstOrFail();

        $bus1 = Bus::where('bus_number', 'BUS-001')->firstOrFail();
        $bus2 = Bus::where('bus_number', 'BUS-002')->firstOrFail();
        $bus3 = Bus::where('bus_number', 'BUS-003')->firstOrFail();

        $driver1 = Driver::where('driver_code', 'DRV001')->firstOrFail();
        $driver2 = Driver::where('driver_code', 'DRV002')->firstOrFail();

        $trips = [
            [$route1->id, $bus1->id, $driver1->id, '2027-01-05', '08:00:00'],
            [$route1->id, $bus2->id, $driver2->id, '2027-01-06', '08:30:00'],
            [$route2->id, $bus3->id, $driver1->id, '2027-01-05', '09:00:00'],
        ];

        foreach ($trips as [$routeId, $busId, $driverId, $date, $time]) {
            $departure = $date . ' ' . $time;
            $arrival = date('Y-m-d H:i:s', strtotime($departure . ' +90 minutes'));

            $capacity = Bus::whereKey($busId)->value('capacity') ?? 0;

            $data = Trip::factory()->make([
                'route_id' => $routeId,
                'bus_id' => $busId,
                'driver_id' => $driverId,
                'trip_date' => $date,
                'departure_time' => $departure,
                'estimated_arrival_time' => $arrival,
                'total_capacity' => $capacity,
                'available_seats' => $capacity,
                'status' => 'Scheduled',
            ])->getAttributes();

            Trip::firstOrCreate(
                [
                    'route_id' => $routeId,
                    'bus_id' => $busId,
                    'driver_id' => $driverId,
                    'trip_date' => $date,
                    'departure_time' => $departure,
                ],
                $data
            );
        }
    }
}