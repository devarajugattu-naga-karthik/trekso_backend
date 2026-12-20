<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\Bus;

class BusSeeder extends Seeder
{
    public function run(): void
    {
        $buses = [
            ['BUS-001', 'Morning Express', 30, 'Non-AC'],
            ['BUS-002', 'City Shuttle', 40, 'AC'],
            ['BUS-003', 'Office Connect', 50, 'AC'],
        ];

        foreach ($buses as [$number, $name, $capacity, $type]) {
            $data = Bus::factory()->make([
                'bus_number' => $number,
                'bus_name' => $name,
                'capacity' => $capacity,
                'bus_type' => $type,
                'status' => 'Active',
            ])->getAttributes();

            Bus::firstOrCreate(['bus_number' => $number], $data);
        }
    }
}