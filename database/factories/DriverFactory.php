<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;

class DriverFactory extends Factory
{
    public function definition(): array
    {
        return [
            'driver_code' => fake()->unique()->bothify('DRV####'),
            'license_number' => fake()->unique()->bothify('AP-DRV-########'),
            'license_expiry' => fake()->dateTimeBetween('+1 year', '+5 years')->format('Y-m-d'),
            'experience_years' => fake()->numberBetween(2, 20),
            'availability_status' => 'Available',
        ];
    }
}