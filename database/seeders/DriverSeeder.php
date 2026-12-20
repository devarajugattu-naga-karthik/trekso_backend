<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\User;
use App\Models\Driver;

class DriverSeeder extends Seeder
{
    public function run(): void
    {
        $drivers = [
            ['driver1@example.test', 'DRV001', 'AP-DRV-00000001'],
            ['driver2@example.test', 'DRV002', 'AP-DRV-00000002'],
        ];

        foreach ($drivers as [$email, $code, $license]) {
            $user = User::where('email', $email)->firstOrFail();

            $data = Driver::factory()->make([
                'user_id' => $user->id,
                'driver_code' => $code,
                'license_number' => $license,
            ])->getAttributes();

            Driver::firstOrCreate(['driver_code' => $code], $data);
        }
    }
}