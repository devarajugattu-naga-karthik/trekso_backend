<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\Route;

class RouteSeeder extends Seeder
{
    public function run(): void
    {
        $routes = [
            ['RTE001', 'Vijayawada - Hanuman Junction', 'Vijayawada', 'Hanuman Junction', 75],
            ['RTE002', 'Vijayawada - Guntur', 'Vijayawada', 'Guntur', 90],
        ];

        foreach ($routes as [$code, $name, $start, $end, $duration]) {
            $data = Route::factory()->make([
                'route_code' => $code,
                'route_name' => $name,
                'start_location' => $start,
                'end_location' => $end,
                'estimated_duration' => $duration,
                'status' => 'Active',
            ])->getAttributes();

            Route::firstOrCreate(['route_code' => $code], $data);
        }
    }
}