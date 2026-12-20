<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\Stop;
use App\Models\Route;
use App\Models\RouteStop;

class StopSeeder extends Seeder
{
    public function run(): void
    {
        $names = [
            'Vijayawada Bus Stop',
            'Gannavaram Bus Stop',
            'Hanuman Junction Bus Stop',
            'Mangalagiri Bus Stop',
            'Guntur Bus Stop',
        ];

        foreach ($names as $name) {
            $data = Stop::factory()->make([
                'stop_name' => $name,
                'status' => 'Active',
            ])->getAttributes();

            Stop::firstOrCreate(['stop_name' => $name], $data);
        }

        $route1 = Route::where('route_code', 'RTE001')->firstOrFail();
        $route2 = Route::where('route_code', 'RTE002')->firstOrFail();

        $routeStops = [
            [$route1, ['Vijayawada Bus Stop', 'Gannavaram Bus Stop', 'Hanuman Junction Bus Stop']],
            [$route2, ['Vijayawada Bus Stop', 'Mangalagiri Bus Stop', 'Guntur Bus Stop']],
        ];

        foreach ($routeStops as [$route, $stopNames]) {
            foreach ($stopNames as $index => $stopName) {
                $stop = Stop::where('stop_name', $stopName)->firstOrFail();

                RouteStop::firstOrCreate(
                    ['route_id' => $route->id, 'stop_id' => $stop->id],
                    [
                        'stop_order' => $index + 1,
                        'arrival_time' => sprintf('%02d:%02d:00', 8 + $index, 0),
                    ]
                );
            }
        }
    }
}