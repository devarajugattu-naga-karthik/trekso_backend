<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;

class AuthController extends Controller
{
    // POST /api/v1/login
    public function login(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'email' => 'required|email|max:150',
            'password' => 'required|string',
        ]);

        if ($validator->fails()) {
            return ApiResponse::error(
                'Validation failed.',
                $validator->errors(),
                422
            );
        }

        $user = User::where('email', $request->email)->first();

        if (!$user || !Hash::check($request->password, $user->password)) {
            return ApiResponse::error(
                'Invalid email or password.',
                null,
                401
            );
        }

        // Roles come from the roles / user_roles relationship (no role column on users).
        $user->load('roles:id,name');

        $token = $user->createToken('employee-bus-app')->plainTextToken;

        return ApiResponse::success(
            'Login successful.',
            [
                'user' => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'role' => $user->roles->first()?->name,
                    'roles' => $user->roles->pluck('name')->values()->all(),
                ],
                'access_token' => $token,
                'token_type' => 'Bearer',
            ]
        );
    }

    // POST /api/v1/logout (requires auth:sanctum)
    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()?->delete();

        return ApiResponse::success('Logout successful.');
    }

    // GET /api/v1/profile (requires auth:sanctum)
    public function profile(Request $request)
    {
        $user = $request->user()->load('roles:id,name');

        // Explicitly select safe fields; never expose password hashes or tokens.
        return ApiResponse::success('Profile retrieved successfully.', [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'phone' => $user->phone,
            'status' => $user->status,
            'role' => $user->roles->first()?->name,
            'roles' => $user->roles->pluck('name')->values()->all(),
        ]);
    }
}
