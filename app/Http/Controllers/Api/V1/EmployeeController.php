<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\Employee;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class EmployeeController extends Controller
{
    // GET /api/v1/employees
    public function index()
    {
        $employees = Employee::with('user:id,name,email')
            ->orderBy('id')
            ->get();

        return ApiResponse::success(
            'Employees retrieved successfully.',
            $employees
        );
    }

    // GET /api/v1/employees/{id}
    public function show($id)
    {
        $employee = Employee::with('user:id,name,email')
            ->find($id);

        if (!$employee) {
            return ApiResponse::error(
                'Employee not found.',
                null,
                404
            );
        }

        return ApiResponse::success(
            'Employee retrieved successfully.',
            $employee
        );
    }

    // POST /api/v1/employees
    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:100',
            'email' => 'required|email|max:150|unique:users,email',
            'password' => 'required|string|min:8',
            'phone' => 'nullable|string|max:20',

            'employee_code' => 'required|string|max:50|unique:employees,employee_code',
            'department' => 'nullable|string|max:100',
            'designation' => 'nullable|string|max:100',
            'office_location' => 'nullable|string|max:150',
            'address' => 'nullable|string|max:255',
            'joining_date' => 'nullable|date',
        ]);

        $employee = DB::transaction(function () use ($validated) {

            $user = User::create([
                'name' => $validated['name'],
                'email' => $validated['email'],
                'password' => Hash::make($validated['password']),
                'phone' => $validated['phone'] ?? null,
                'status' => 'Active',
            ]);

            return Employee::create([
                'user_id' => $user->id,
                'employee_code' => $validated['employee_code'],
                'department' => $validated['department'] ?? null,
                'designation' => $validated['designation'] ?? null,
                'office_location' => $validated['office_location'] ?? null,
                'address' => $validated['address'] ?? null,
                'joining_date' => $validated['joining_date'] ?? null,
            ]);
        });

        $employee->load('user:id,name,email');

        return ApiResponse::success(
            'Employee created successfully.',
            $employee,
            201
        );
    }
}
