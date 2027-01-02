<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Aligns the existing trips table with the trip scheduling requirements.
     *
     * `arrival_time` already represents the expected arrival time, so it is
     * renamed instead of adding a duplicate `estimated_arrival_time` column.
     * Seat capacity and availability are added as trip-level snapshots; the
     * bus capacity is backfilled and active bookings are deducted.
     */
    public function up(): void
    {
        Schema::table('trips', function (Blueprint $table) {
            $table->renameColumn('arrival_time', 'estimated_arrival_time');
            $table->unsignedInteger('total_capacity')->default(0)->after('estimated_arrival_time');
            $table->unsignedInteger('available_seats')->default(0)->after('total_capacity');
        });

        DB::table('trips')->orderBy('id')->get(['id', 'bus_id'])->each(function ($trip) {
            $capacity = (int) DB::table('buses')
                ->where('id', $trip->bus_id)
                ->value('capacity');

            $bookedSeats = DB::table('bookings')
                ->where('trip_id', $trip->id)
                ->whereNotIn('status', ['Cancelled', 'Rejected'])
                ->count();

            DB::table('trips')
                ->where('id', $trip->id)
                ->update([
                    'total_capacity' => $capacity,
                    'available_seats' => max($capacity - $bookedSeats, 0),
                ]);
        });
    }

    public function down(): void
    {
        Schema::table('trips', function (Blueprint $table) {
            $table->dropColumn(['available_seats', 'total_capacity']);
            $table->renameColumn('estimated_arrival_time', 'arrival_time');
        });
    }
};
