<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;

class BusFactory extends Factory
{
    public function definition(): array
    {
        return [
            'bus_number' => fake()->unique()->bothify('AP##??####'),
            'bus_name' => fake()->randomElement(['Morning Express', 'City Shuttle', 'Office Connect']),
            'capacity' => fake()->randomElement([30, 40, 45, 50]),
            'bus_type' => fake()->randomElement(['AC', 'Non-AC']),
            'status' => 'Active',
        ];
    }
}