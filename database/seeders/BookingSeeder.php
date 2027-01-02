<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\Booking;
use App\Models\Employee;
use App\Models\Trip;
use App\Models\Stop;

class BookingSeeder extends Seeder
{
    public function run(): void
    {
        $trip = Trip::where('trip_date', '2027-01-05')
            ->whereHas('route', fn ($query) => $query->where('route_code', 'RTE001'))
            ->firstOrFail();

        $pickup = Stop::where('stop_name', 'Gannavaram Bus Stop')->firstOrFail();
        $drop = Stop::where('stop_name', 'Hanuman Junction Bus Stop')->firstOrFail();

        foreach (Employee::orderBy('id')->limit(5)->get() as $employee) {
            $booking = Booking::firstOrCreate(
                [
                    'employee_id' => $employee->id,
                    'trip_id' => $trip->id,
                ],
                [
                    'pickup_stop_id' => $pickup->id,
                    'drop_stop_id' => $drop->id,
                    'booking_date' => '2026-12-20 10:00:00',
                    'status' => 'Confirmed',
                ]
            );

            if ($booking->wasRecentlyCreated) {
                Trip::whereKey($trip->id)
                    ->where('available_seats', '>', 0)
                    ->decrement('available_seats');
            }
        }
    }
}