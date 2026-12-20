<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;

class EmployeeFactory extends Factory
{
    public function definition(): array
    {
        return [
            'employee_code' => fake()->unique()->bothify('EMP####'),
            'department' => fake()->randomElement(['Technology', 'HR', 'Finance', 'Operations']),
            'designation' => fake()->jobTitle(),
            'office_location' => fake()->city(),
            'joining_date' => fake()->date(),
        ];
    }
}