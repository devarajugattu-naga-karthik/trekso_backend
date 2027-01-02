<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;

class TripFactory extends Factory
{
    public function definition(): array
    {
        $departure = fake()->dateTimeBetween('+1 week', '+1 month');

        return [
            'trip_date' => $departure->format('Y-m-d'),
            'departure_time' => $departure->format('Y-m-d H:i:s'),
            'estimated_arrival_time' => (clone $departure)->modify('+90 minutes')->format('Y-m-d H:i:s'),
            'total_capacity' => 30,
            'available_seats' => 30,
            'status' => 'Scheduled',
        ];
    }
}