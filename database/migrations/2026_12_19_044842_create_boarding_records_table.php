<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('boarding_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->unique()->constrained('bookings');
            $table->dateTime('boarded_at')->nullable();
            $table->dateTime('dropped_at')->nullable();
            $table->foreignId('boarding_stop_id')->nullable()->constrained('stops');
            $table->foreignId('drop_stop_id')->nullable()->constrained('stops');
            $table->foreignId('recorded_by')->constrained('users');
            $table->string('status', 30)->default('Not Boarded');
            $table->timestamp('created_at')->nullable()->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('boarding_records');
    }
};