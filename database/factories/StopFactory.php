<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;

class StopFactory extends Factory
{
    public function definition(): array
    {
        return [
            'stop_name' => fake()->unique()->city() . ' Bus Stop',
            'address' => fake()->streetAddress(),
            'latitude' => fake()->latitude(),
            'longitude' => fake()->longitude(),
            'status' => 'Active',
        ];
    }
}