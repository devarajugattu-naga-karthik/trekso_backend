<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\BoardingRecord;
use App\Models\Booking;
use App\Models\User;

class BoardingRecordSeeder extends Seeder
{
    public function run(): void
    {
        $admin = User::where('email', 'admin@example.test')->firstOrFail();

        foreach (Booking::orderBy('id')->limit(3)->get() as $booking) {
            BoardingRecord::firstOrCreate(
                ['booking_id' => $booking->id],
                [
                    'boarded_at' => '2027-01-05 08:05:00',
                    'dropped_at' => '2027-01-05 09:15:00',
                    'boarding_stop_id' => $booking->pickup_stop_id,
                    'drop_stop_id' => $booking->drop_stop_id,
                    'recorded_by' => $admin->id,
                    'status' => 'Completed',
                ]
            );
        }
    }
}