<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class EmployeeProfileController extends Controller
{
    /**
     * GET /api/v1/employee/profile
     * Retrieve the authenticated employee's profile.
     */
    public function show(Request $request)
    {
        $user = $request->user();

        $employee = $user->employee()->with('user')->first();

        if (!$employee) {
            return ApiResponse::error(
                'Employee profile not found.',
                null,
                404
            );
        }

        return ApiResponse::success(
            'Employee profile retrieved successfully.',
            [
                'id' => $employee->id,
                'employee_code' => $employee->employee_code,
                'full_name' => $employee->user->name,
                'email' => $employee->user->email,
                'phone' => $employee->user->phone,
                'department' => $employee->department,
                'designation' => $employee->designation,
                'office_location' => $employee->office_location,
                'address' => $employee->address,
                'joining_date' => $employee->joining_date,
            ]
        );
    }

    /**
     * PUT /api/v1/employee/profile
     * Update permitted fields of the authenticated employee.
     */
    public function update(Request $request)
    {
        $user = $request->user();

        $employee = $user->employee()->first();

        if (!$employee) {
            return ApiResponse::error(
                'Employee profile not found.',
                null,
                404
            );
        }

        $validated = $request->validate([
            'phone' => 'sometimes|required|string|max:15',
            'address' => 'sometimes|nullable|string|max:255',
            'department' => 'sometimes|nullable|string|max:100',
            'office_location' => 'sometimes|nullable|string|max:150',
        ]);

        DB::transaction(function () use ($user, $employee, $validated) {
            if (array_key_exists('phone', $validated)) {
                $user->phone = $validated['phone'];
                $user->save();
            }

            $employeeUpdates = [];

            if (array_key_exists('address', $validated)) {
                $employeeUpdates['address'] = $validated['address'];
            }

            if (array_key_exists('department', $validated)) {
                $employeeUpdates['department'] = $validated['department'];
            }

            if (array_key_exists('office_location', $validated)) {
                $employeeUpdates['office_location'] = $validated['office_location'];
            }

            if (!empty($employeeUpdates)) {
                $employee->update($employeeUpdates);
            }
        });

        $employee->refresh()->load('user');

        return ApiResponse::success(
            'Employee profile updated successfully.',
            [
                'id' => $employee->id,
                'employee_code' => $employee->employee_code,
                'full_name' => $employee->user->name,
                'email' => $employee->user->email,
                'phone' => $employee->user->phone,
                'department' => $employee->department,
                'designation' => $employee->designation,
                'office_location' => $employee->office_location,
                'address' => $employee->address,
                'joining_date' => $employee->joining_date,
            ]
        );
    }
}
