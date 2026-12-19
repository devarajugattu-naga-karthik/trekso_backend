<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trips', function (Blueprint $table) {
            $table->id();
            $table->foreignId('route_id')->constrained('routes');
            $table->foreignId('bus_id')->constrained('buses');
            $table->foreignId('driver_id')->constrained('drivers');
            $table->date('trip_date');
            $table->dateTime('departure_time');
            $table->dateTime('arrival_time')->nullable();
            $table->string('status', 30)->default('Scheduled');
            $table->timestamp('created_at')->nullable()->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trips');
    }
};