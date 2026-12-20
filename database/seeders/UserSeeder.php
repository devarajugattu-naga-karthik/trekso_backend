<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use App\Models\User;
use App\Models\Role;

class UserSeeder extends Seeder
{
    public function run(): void
    {
        $accounts = [
            ['Admin User', 'admin@example.test', '9000000001', 'Admin'],
            ['Ravi Kumar', 'employee1@example.test', '9000000002', 'Employee'],
            ['Meena Sharma', 'employee2@example.test', '9000000003', 'Employee'],
            ['Arjun Patel', 'employee3@example.test', '9000000004', 'Employee'],
            ['Priya Reddy', 'employee4@example.test', '9000000005', 'Employee'],
            ['Sandeep Rao', 'employee5@example.test', '9000000006', 'Employee'],
            ['Kiran Reddy', 'driver1@example.test', '9000000007', 'Driver'],
            ['Anil Kumar', 'driver2@example.test', '9000000008', 'Driver'],
        ];

        foreach ($accounts as [$name, $email, $phone, $roleName]) {
            $user = User::firstOrCreate(
                ['email' => $email],
                [
                    'name' => $name,
                    'phone' => $phone,
                    'password' => Hash::make('TreksoDev@2026!'),
                    'status' => 'Active',
                ]
            );

            $role = Role::where('name', $roleName)->firstOrFail();
            $user->roles()->syncWithoutDetaching([$role->id]);
        }
    }
}