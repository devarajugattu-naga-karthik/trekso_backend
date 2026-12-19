<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('buses', function (Blueprint $table) {
            $table->id();
            $table->string('bus_number', 50)->unique();
            $table->string('bus_name', 100)->nullable();
            $table->integer('capacity');
            $table->string('bus_type', 50)->nullable();
            $table->string('status', 30)->default('Active');
            $table->timestamp('created_at')->nullable()->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('buses');
    }
};