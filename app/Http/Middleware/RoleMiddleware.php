<?php

namespace App\Http\Middleware;

use App\Http\Responses\ApiResponse;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RoleMiddleware
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next, ...$roles): Response
    {
        $user = $request->user();

        if (!$user) {
            return ApiResponse::error('Unauthenticated.', null, 401);
        }

        // Roles come from the roles / user_roles relationship (no role column on users).
        // Compare case-insensitively because seeded role names are Admin, Employee, Driver.
        $user->loadMissing('roles');

        $userRoles = $user->roles
            ->pluck('name')
            ->map(fn ($name) => strtolower((string) $name));

        $allowedRoles = array_map(fn ($role) => strtolower((string) $role), $roles);

        if ($userRoles->intersect($allowedRoles)->isEmpty()) {
            return ApiResponse::error(
                'You do not have permission to access this resource.',
                null,
                403
            );
        }

        return $next($request);
    }
}
