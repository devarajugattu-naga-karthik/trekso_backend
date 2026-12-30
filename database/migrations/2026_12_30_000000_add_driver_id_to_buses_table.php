<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Adds the single active bus -> driver assignment relationship.
     *
     * Trips keep their own bus_id/driver_id snapshot so historical trip
     * records stay intact when the active assignment changes.
     */
    public function up(): void
    {
        Schema::table('buses', function (Blueprint $table) {
            $table->foreignId('driver_id')
                ->nullable()
                ->after('status')
                ->constrained('drivers')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('buses', function (Blueprint $table) {
            $table->dropConstrainedForeignId('driver_id');
        });
    }
};
