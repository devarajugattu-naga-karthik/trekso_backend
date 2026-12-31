<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\Route as BusRoute;
use App\Models\RouteStop;
use App\Models\Stop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class RouteAccessControlAndValidationTest extends TestCase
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

    private function makeRouteWithStop(): array
    {
        $route = BusRoute::factory()->create([
            'route_name' => 'Protected Route',
            'route_code' => 'RTE-PROTECT',
            'status' => 'Active',
        ]);

        $stop = Stop::create([
            'stop_name' => 'Protected Stop',
            'address' => 'Protected Address',
            'status' => 'Active',
        ]);

        $routeStop = RouteStop::create([
            'route_id' => $route->id,
            'stop_id' => $stop->id,
            'stop_order' => 1,
            'pickup_available' => true,
            'drop_available' => true,
        ]);

        return [$route, $stop, $routeStop];
    }

    private function routeAndStopEndpoints(BusRoute $route, Stop $stop): array
    {
        return [
            ['GET', '/api/v1/admin/routes', []],
            ['POST', '/api/v1/admin/routes', []],
            ['GET', '/api/v1/admin/routes/' . $route->id, []],
            ['PUT', '/api/v1/admin/routes/' . $route->id, ['route_name' => 'Hacked']],
            ['PATCH', '/api/v1/admin/routes/' . $route->id . '/status', ['status' => 'Inactive']],
            ['GET', '/api/v1/admin/routes/' . $route->id . '/stops', []],
            ['POST', '/api/v1/admin/routes/' . $route->id . '/stops', []],
            ['PUT', '/api/v1/admin/routes/' . $route->id . '/stops/' . $stop->id, ['stop_order' => 2]],
            ['DELETE', '/api/v1/admin/routes/' . $route->id . '/stops/' . $stop->id, []],
        ];
    }

    public function test_guest_requests_to_route_and_stop_apis_return_401(): void
    {
        [$route, $stop] = $this->makeRouteWithStop();

        foreach ($this->routeAndStopEndpoints($route, $stop) as [$method, $uri, $payload]) {
            $this->json($method, $uri, $payload, ['Accept' => 'application/json'])
                ->assertStatus(401)
                ->assertJsonPath('success', false)
                ->assertJsonPath('message', 'Unauthenticated.')
                ->assertJsonPath('errors', null)
                ->assertJsonPath('data', null);
        }
    }

    public function test_employee_and_driver_cannot_access_or_modify_routes_and_stops(): void
    {
        [$route, $stop, $routeStop] = $this->makeRouteWithStop();

        foreach (['Employee', 'Driver'] as $roleName) {
            $this->actingAsRole($roleName);

            foreach ($this->routeAndStopEndpoints($route, $stop) as [$method, $uri, $payload]) {
                $this->json($method, $uri, $payload, ['Accept' => 'application/json'])
                    ->assertStatus(403)
                    ->assertJsonPath('success', false)
                    ->assertJsonPath('message', 'You do not have permission to access this resource.')
                    ->assertJsonPath('errors', null)
                    ->assertJsonPath('data', null);
            }
        }

        $this->assertDatabaseHas('routes', [
            'id' => $route->id,
            'route_name' => 'Protected Route',
            'status' => 'Active',
        ]);
        $this->assertDatabaseHas('route_stops', [
            'id' => $routeStop->id,
            'route_id' => $route->id,
            'stop_id' => $stop->id,
            'stop_order' => 1,
        ]);
    }

    public function test_route_validation_returns_422_with_field_level_errors(): void
    {
        $route = BusRoute::factory()->create(['route_code' => 'RTE001']);
        $this->actingAsRole('Admin');

        $this->postJson('/api/v1/admin/routes', [])
            ->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Validation failed.')
            ->assertJsonStructure([
                'success',
                'message',
                'errors' => ['route_name', 'route_code', 'start_location', 'end_location'],
                'data',
            ]);

        $this->postJson('/api/v1/admin/routes', [
            'route_name' => '   ',
            'route_code' => '   ',
            'start_location' => '',
            'end_location' => '',
        ])->assertStatus(422)
            ->assertJsonStructure(['errors' => ['route_name', 'route_code', 'start_location', 'end_location']]);

        $this->postJson('/api/v1/admin/routes', [
            'route_name' => 'Duplicate Code Route',
            'route_code' => 'RTE001',
            'start_location' => 'Vijayawada',
            'end_location' => 'Guntur',
        ])->assertStatus(422)
            ->assertJsonStructure(['errors' => ['route_code']]);

        $this->postJson('/api/v1/admin/routes', [
            'route_name' => 'Same Endpoints Route',
            'route_code' => 'RTE002',
            'start_location' => 'Vijayawada',
            'end_location' => 'Vijayawada',
        ])->assertStatus(422)
            ->assertJsonStructure(['errors' => ['end_location']]);

        $this->putJson('/api/v1/admin/routes/' . $route->id, [
            'route_code' => 'RTE001',
            'route_name' => '',
        ])->assertStatus(422)
            ->assertJsonStructure(['errors' => ['route_name']]);

        $this->patchJson('/api/v1/admin/routes/' . $route->id . '/status', [
            'status' => 'Unknown',
        ])->assertStatus(422)
            ->assertJsonStructure(['errors' => ['status']]);
    }

    public function test_route_stop_validation_returns_422_with_field_level_errors(): void
    {
        [$route, $stop] = $this->makeRouteWithStop();
        $this->actingAsRole('Admin');

        $this->postJson('/api/v1/admin/routes/' . $route->id . '/stops', [
            'stop_name' => '',
            'address' => '',
            'stop_order' => 0,
            'pickup_available' => 'maybe',
            'drop_available' => 'maybe',
            'status' => 'Deleted',
        ])->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Validation failed.')
            ->assertJsonStructure([
                'errors' => [
                    'stop_name',
                    'stop_order',
                    'pickup_available',
                    'drop_available',
                    'status',
                ],
            ]);

        $this->postJson('/api/v1/admin/routes/' . $route->id . '/stops', [
            'stop_name' => 'Duplicate Stop',
            'stop_order' => 1,
        ])->assertStatus(422)
            ->assertJsonStructure(['errors' => ['stop_order']]);

        $this->postJson('/api/v1/admin/routes/' . $route->id . '/stops', [
            'stop_name' => 'Protected Stop',
            'stop_order' => 2,
        ])->assertStatus(422)
            ->assertJsonStructure(['errors' => ['stop_name']]);

        $this->putJson('/api/v1/admin/routes/' . $route->id . '/stops/' . $stop->id, [
            'stop_order' => 0,
            'pickup_available' => 'invalid',
        ])->assertStatus(422)
            ->assertJsonStructure(['errors' => ['stop_order', 'pickup_available']]);

        $this->putJson('/api/v1/admin/routes/' . $route->id . '/stops/' . $stop->id, [
            'stop_name' => '',
        ])->assertStatus(422)
            ->assertJsonStructure(['errors' => ['stop_name']]);
    }

    public function test_missing_routes_and_stops_return_404(): void
    {
        [$route, , $routeStop] = $this->makeRouteWithStop();
        $this->actingAsRole('Admin');

        $this->getJson('/api/v1/admin/routes/999999')
            ->assertStatus(404)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Route not found.');

        $this->putJson('/api/v1/admin/routes/999999', ['route_name' => 'Missing'])
            ->assertStatus(404)
            ->assertJsonPath('message', 'Route not found.');

        $this->patchJson('/api/v1/admin/routes/999999/status', ['status' => 'Active'])
            ->assertStatus(404)
            ->assertJsonPath('message', 'Route not found.');

        $this->getJson('/api/v1/admin/routes/999999/stops')
            ->assertStatus(404)
            ->assertJsonPath('message', 'Route not found.');

        $this->postJson('/api/v1/admin/routes/999999/stops', [
            'stop_name' => 'X',
            'stop_order' => 1,
        ])->assertStatus(404)
            ->assertJsonPath('message', 'Route not found.');

        $this->putJson('/api/v1/admin/routes/' . $route->id . '/stops/999999', [
            'stop_order' => 2,
        ])->assertStatus(404)
            ->assertJsonPath('message', 'Stop not found on this route.');

        $this->deleteJson('/api/v1/admin/routes/' . $route->id . '/stops/999999')
            ->assertStatus(404)
            ->assertJsonPath('message', 'Stop not found on this route.');

        $this->assertDatabaseHas('route_stops', ['id' => $routeStop->id]);
    }

    public function test_admin_route_and_stop_lifecycle_returns_expected_success_codes(): void
    {
        $this->actingAsRole('Admin');

        $routeId = $this->postJson('/api/v1/admin/routes', [
            'route_name' => 'Status Code Route',
            'route_code' => 'RTE-STATUS',
            'start_location' => 'Vijayawada',
            'end_location' => 'Guntur',
            'description' => 'Lifecycle check',
            'status' => 'active',
        ])->assertCreated()
            ->assertJsonPath('success', true)
            ->json('data.id');

        $this->getJson('/api/v1/admin/routes')->assertOk();
        $this->getJson('/api/v1/admin/routes/' . $routeId)->assertOk();

        $stopId = $this->postJson('/api/v1/admin/routes/' . $routeId . '/stops', [
            'stop_name' => 'Lifecycle Stop',
            'address' => 'Somewhere',
            'stop_order' => 1,
            'pickup_available' => true,
            'drop_available' => true,
        ])->assertCreated()
            ->json('data.stop_id');

        $this->getJson('/api/v1/admin/routes/' . $routeId . '/stops')->assertOk();

        $this->putJson('/api/v1/admin/routes/' . $routeId . '/stops/' . $stopId, [
            'stop_order' => 1,
            'drop_available' => false,
        ])->assertOk();

        $this->putJson('/api/v1/admin/routes/' . $routeId, [
            'route_name' => 'Status Code Route Updated',
        ])->assertOk();

        $this->patchJson('/api/v1/admin/routes/' . $routeId . '/status', [
            'status' => 'inactive',
        ])->assertOk();

        $this->deleteJson('/api/v1/admin/routes/' . $routeId . '/stops/' . $stopId)
            ->assertOk();
    }
}
