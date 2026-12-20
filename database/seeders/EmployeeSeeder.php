<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\User;
use App\Models\Employee;

class EmployeeSeeder extends Seeder
{
    public function run(): void
    {
        $employees = [
            ['employee1@example.test', 'EMP001', 'Technology'],
            ['employee2@example.test', 'EMP002', 'HR'],
            ['employee3@example.test', 'EMP003', 'Finance'],
            ['employee4@example.test', 'EMP004', 'Operations'],
            ['employee5@example.test', 'EMP005', 'Technology'],
        ];

        foreach ($employees as [$email, $code, $department]) {
            $user = User::where('email', $email)->firstOrFail();

            $data = Employee::factory()->make([
                'user_id' => $user->id,
                'employee_code' => $code,
                'department' => $department,
            ])->getAttributes();

            Employee::firstOrCreate(['employee_code' => $code], $data);
        }
    }
}