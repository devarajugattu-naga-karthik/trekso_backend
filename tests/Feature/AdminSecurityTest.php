<?php

namespace Tests\Feature;

use App\Models\Bus;
use App\Models\Driver;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminSecurityTest extends TestCase
{
    use RefreshDatabase;

    private function actingAsRole(string $roleName): User
    {
        $role = Role::firstOrCreate(['name' => $roleName]);
        $user = User::factory()->create();
        $user->roles()->attach($role->id);

        Sanctum::actingAs($user->fresh());

        return $user;
    }

    private function adminEndpoints(): array
    {
        return [
            ['GET', '/api/v1/admin/buses', []],
            ['POST', '/api/v1/admin/buses', []],
            ['GET', '/api/v1/admin/buses/1', []],
            ['PUT', '/api/v1/admin/buses/1', []],
            ['DELETE', '/api/v1/admin/buses/1', []],
            ['POST', '/api/v1/admin/buses/1/assign-driver', ['driver_id' => 1]],
            ['DELETE', '/api/v1/admin/buses/1/assign-driver', []],
            ['GET', '/api/v1/admin/drivers', []],
            ['POST', '/api/v1/admin/drivers', []],
            ['GET', '/api/v1/admin/drivers/1', []],
            ['PUT', '/api/v1/admin/drivers/1', []],
            ['DELETE', '/api/v1/admin/drivers/1', []],
            ['GET', '/api/v1/admin/employees', []],
            ['POST', '/api/v1/admin/employees', []],
            ['GET', '/api/v1/admin/routes', []],
            ['POST', '/api/v1/admin/routes', []],
            ['GET', '/api/v1/admin/routes/1', []],
            ['PUT', '/api/v1/admin/routes/1', []],
            ['PATCH', '/api/v1/admin/routes/1/status', []],
            ['GET', '/api/v1/admin/routes/1/stops', []],
            ['POST', '/api/v1/admin/routes/1/stops', []],
            ['PUT', '/api/v1/admin/routes/1/stops/1', []],
            ['DELETE', '/api/v1/admin/routes/1/stops/1', []],
            ['GET', '/api/v1/admin/trips', []],
            ['GET', '/api/v1/admin/dashboard', []],
        ];
    }

    private function assertErrorEnvelope($response, int $status, ?string $message = null): void
    {
        $response->assertStatus($status)
            ->assertJsonPath('success', false)
            ->assertJsonPath('errors', null)
            ->assertJsonPath('data', null)
            ->assertJsonStructure(['success', 'message', 'errors', 'data']);

        if ($message !== null) {
            $response->assertJsonPath('message', $message);
        }
    }

    public function test_all_admin_routes_have_sanctum_and_admin_role_middleware(): void
    {
        $adminRoutes = collect(Route::getRoutes()->getRoutes())
            ->filter(fn ($route) => str_starts_with($route->uri(), 'api/v1/admin/'));

        $this->assertNotEmpty($adminRoutes);

        foreach ($adminRoutes as $route) {
            $resolvedMiddleware = $this->app['router']->gatherRouteMiddleware($route);

            $this->assertContains(
                'Illuminate\Auth\Middleware\Authenticate:sanctum',
                $resolvedMiddleware,
                $route->uri() . ' is missing auth:sanctum'
            );
            $this->assertContains(
                'App\Http\Middleware\RoleMiddleware:admin',
                $resolvedMiddleware,
                $route->uri() . ' is missing role:admin'
            );
        }
    }

    public function test_unauthenticated_requests_receive_401_envelope_for_all_admin_endpoints(): void
    {
        foreach ($this->adminEndpoints() as [$method, $uri, $payload]) {
            $response = $this->json($method, $uri, $payload, ['Accept' => 'application/json']);

            $this->assertErrorEnvelope($response, 401, 'Unauthenticated.');
        }
    }

    public function test_employee_and_driver_receive_403_envelope_for_all_admin_endpoints(): void
    {
        foreach (['Employee', 'Driver'] as $role) {
            $this->actingAsRole($role);

            foreach ($this->adminEndpoints() as [$method, $uri, $payload]) {
                $response = $this->json($method, $uri, $payload, ['Accept' => 'application/json']);

                $this->assertErrorEnvelope(
                    $response,
                    403,
                    'You do not have permission to access this resource.'
                );
            }
        }
    }

    public function test_admin_can_access_management_endpoints(): void
    {
        $this->actingAsRole('Admin');

        $this->getJson('/api/v1/admin/buses')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('errors', null)
            ->assertJsonStructure(['success', 'message', 'errors', 'data']);

        $this->getJson('/api/v1/admin/drivers')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('errors', null)
            ->assertJsonStructure(['success', 'message', 'errors', 'data']);
    }

    public function test_duplicate_bus_and_driver_data_are_rejected_with_422(): void
    {
        $this->actingAsRole('Admin');

        Bus::factory()->create(['bus_number' => 'BUS-001']);
        $driverUser = User::factory()->create(['email' => 'existing@example.com']);
        Driver::factory()->create([
            'user_id' => $driverUser->id,
            'driver_code' => 'DRV001',
            'license_number' => 'LIC-001',
        ]);

        $this->postJson('/api/v1/admin/buses', [
            'registration_number' => 'BUS-001',
            'capacity' => 40,
            'status' => 'active',
        ])->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Validation failed.')
            ->assertJsonStructure(['errors' => ['bus_number']]);

        $this->postJson('/api/v1/admin/drivers', [
            'name' => 'Duplicate Driver',
            'phone' => '9876543210',
            'email' => 'existing@example.com',
            'license_number' => 'LIC-001',
            'license_expiry' => now()->addYear()->format('Y-m-d'),
            'status' => 'available',
            'driver_code' => 'DRV001',
        ])->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Validation failed.')
            ->assertJsonStructure(['errors' => ['email', 'driver_code', 'license_number']]);
    }

    public function test_invalid_assignment_returns_404_409_and_422_envelopes(): void
    {
        $this->actingAsRole('Admin');

        $this->getJson('/api/v1/admin/buses/99999')
            ->assertStatus(404)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Bus not found.');

        $this->getJson('/api/v1/admin/drivers/99999')
            ->assertStatus(404)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Driver not found.');

        $bus = Bus::factory()->create(['status' => 'Active']);
        $inactiveBus = Bus::factory()->create(['status' => 'Inactive']);
        $user = User::factory()->create();
        $driver = Driver::factory()->create([
            'user_id' => $user->id,
            'availability_status' => 'Available',
        ]);

        // Nonexistent driver -> validation 422.
        $this->postJson('/api/v1/admin/buses/' . $bus->id . '/assign-driver', [
            'driver_id' => 99999,
        ])->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Validation failed.')
            ->assertJsonStructure(['errors' => ['driver_id']]);

        // Inactive bus -> conflict 409.
        $this->postJson('/api/v1/admin/buses/' . $inactiveBus->id . '/assign-driver', [
            'driver_id' => $driver->id,
        ])->assertStatus(409)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Only active buses can be assigned a driver.');

        // Valid assignment -> 200, duplicate assignment -> conflict 409.
        $this->postJson('/api/v1/admin/buses/' . $bus->id . '/assign-driver', [
            'driver_id' => $driver->id,
        ])->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.bus_id', $bus->id)
            ->assertJsonPath('data.driver_id', $driver->id);

        $this->postJson('/api/v1/admin/buses/' . $bus->id . '/assign-driver', [
            'driver_id' => $driver->id,
        ])->assertStatus(409)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Only available drivers can be assigned.');
    }

    public function test_unexpected_server_errors_do_not_expose_internal_details(): void
    {
        Route::middleware('api')->get('/api/v1/_test/server-error', function () {
            throw new \RuntimeException('SQLSTATE[HY000] secret database error');
        });

        $response = $this->getJson('/api/v1/_test/server-error');

        $this->assertErrorEnvelope($response, 500, 'An unexpected server error occurred.');
        $response->assertDontSee('SQLSTATE');
        $response->assertDontSee('secret database error');
    }
}
