<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bookings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees');
            $table->foreignId('trip_id')->constrained('trips');
            $table->foreignId('pickup_stop_id')->constrained('stops');
            $table->foreignId('drop_stop_id')->constrained('stops');
            $table->dateTime('booking_date')->nullable()->useCurrent();
            $table->string('status', 30)->default('Pending');
            $table->timestamp('created_at')->nullable()->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bookings');
    }
};