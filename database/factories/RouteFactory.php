<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;

class RouteFactory extends Factory
{
    public function definition(): array
    {
        return [
            'route_name' => fake()->city() . ' Office Route',
            'route_code' => fake()->unique()->bothify('RTE###'),
            'start_location' => fake()->city(),
            'end_location' => fake()->city(),
            'estimated_duration' => fake()->numberBetween(30, 120),
            'status' => 'Active',
        ];
    }
}