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

/**
 * TASK 08 full-stack integration scenarios for route and stop management.
 * Each test maps directly to the ten required test scenarios.
 */
class Task08RouteIntegrationTest extends TestCase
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

    private function createRoute(array $overrides = []): BusRoute
    {
        return BusRoute::factory()->create(array_merge([
            'route_name' => 'Vijayawada to College',
            'route_code' => 'VJA001',
            'start_location' => 'Vijayawada',
            'end_location' => 'College',
            'status' => 'Active',
        ], $overrides));
    }

    private function attachStop(
        BusRoute $route,
        string $name,
        int $order,
        bool $pickup = true,
        bool $drop = true
    ): Stop {
        $stop = Stop::create([
            'stop_name' => $name,
            'address' => $name . ' Address',
            'status' => 'Active',
        ]);

        RouteStop::create([
            'route_id' => $route->id,
            'stop_id' => $stop->id,
            'stop_order' => $order,
            'pickup_available' => $pickup,
            'drop_available' => $drop,
        ]);

        return $stop;
    }

    public function test_01_create_a_new_route(): void
    {
        $this->actingAsRole('Admin');

        $this->postJson('/api/v1/admin/routes', [
            'route_name' => 'Vijayawada to College',
            'route_code' => 'VJA001',
            'start_location' => 'Vijayawada',
            'end_location' => 'College',
            'status' => 'active',
        ])->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Route created successfully.')
            ->assertJsonPath('data.route_name', 'Vijayawada to College')
            ->assertJsonPath('data.route_code', 'VJA001')
            ->assertJsonPath('data.start_location', 'Vijayawada')
            ->assertJsonPath('data.end_location', 'College')
            ->assertJsonPath('data.status', 'Active');

        $this->assertDatabaseHas('routes', [
            'route_code' => 'VJA001',
            'status' => 'Active',
        ]);
    }

    public function test_02_create_route_with_existing_route_code_is_rejected(): void
    {
        $this->createRoute(['route_code' => 'VJA001']);
        $this->actingAsRole('Admin');

        $this->postJson('/api/v1/admin/routes', [
            'route_name' => 'Duplicate Code Route',
            'route_code' => 'VJA001',
            'start_location' => 'Vijayawada',
            'end_location' => 'Guntur',
        ])->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Validation failed.')
            ->assertJsonStructure(['errors' => ['route_code']]);

        $this->assertDatabaseCount('routes', 1);
    }

    public function test_03_add_multiple_stops_to_a_route(): void
    {
        $route = $this->createRoute();
        $this->actingAsRole('Admin');

        $this->postJson('/api/v1/admin/routes/' . $route->id . '/stops', [
            'stops' => [
                [
                    'stop_name' => 'Vijayawada Bus Stand',
                    'address' => 'PNBS',
                    'stop_order' => 1,
                    'pickup_available' => true,
                    'drop_available' => true,
                ],
                [
                    'stop_name' => 'Benz Circle',
                    'address' => 'Benz Circle Main Road',
                    'stop_order' => 2,
                    'pickup_available' => true,
                    'drop_available' => false,
                ],
                [
                    'stop_name' => 'College',
                    'address' => 'College Road',
                    'stop_order' => 3,
                    'pickup_available' => false,
                    'drop_available' => true,
                ],
            ],
        ])->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Stops added to route successfully.')
            ->assertJsonCount(3, 'data')
            ->assertJsonPath('data.0.stop_name', 'Vijayawada Bus Stand')
            ->assertJsonPath('data.0.stop_order', 1)
            ->assertJsonPath('data.1.stop_name', 'Benz Circle')
            ->assertJsonPath('data.1.stop_order', 2)
            ->assertJsonPath('data.2.stop_name', 'College')
            ->assertJsonPath('data.2.stop_order', 3);

        $this->assertDatabaseCount('route_stops', 3);
        $this->assertDatabaseCount('stops', 3);

        $this->getJson('/api/v1/admin/routes/' . $route->id . '/stops')
            ->assertOk()
            ->assertJsonCount(3, 'data');
    }

    public function test_04_adding_the_same_stop_twice_is_rejected(): void
    {
        $route = $this->createRoute();
        $this->actingAsRole('Admin');

        $this->postJson('/api/v1/admin/routes/' . $route->id . '/stops', [
            'stop_name' => 'Vijayawada Bus Stand',
            'address' => 'PNBS',
            'stop_order' => 1,
        ])->assertCreated();

        $this->postJson('/api/v1/admin/routes/' . $route->id . '/stops', [
            'stop_name' => 'Vijayawada Bus Stand',
            'address' => 'PNBS',
            'stop_order' => 2,
        ])->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Validation failed.')
            ->assertJsonPath(
                'errors.stop_name.0',
                'This stop is already attached to the route.'
            );

        $this->assertDatabaseCount('stops', 1);
        $this->assertDatabaseCount('route_stops', 1);
    }

    public function test_05_adding_two_stops_with_the_same_order_is_rejected(): void
    {
        $route = $this->createRoute();
        $this->actingAsRole('Admin');

        $response = $this->postJson('/api/v1/admin/routes/' . $route->id . '/stops', [
            'stops' => [
                [
                    'stop_name' => 'Stop One',
                    'stop_order' => 2,
                ],
                [
                    'stop_name' => 'Stop Two',
                    'stop_order' => 2,
                ],
            ],
        ])->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Validation failed.');

        $errors = $response->json('errors');
        $this->assertSame(
            'Two stops in the same route cannot have the same sequence number.',
            $errors['stops.1.stop_order'][0] ?? null
        );

        $this->assertDatabaseCount('route_stops', 0);
        $this->assertDatabaseCount('stops', 0);

        // Adding a single stop with an occupied order is also rejected.
        $this->attachStop($route, 'Existing Stop', 1);

        $this->postJson('/api/v1/admin/routes/' . $route->id . '/stops', [
            'stop_name' => 'Another Stop',
            'stop_order' => 1,
        ])->assertStatus(422)
            ->assertJsonPath(
                'errors.stop_order.0',
                'The stop order has already been taken for this route.'
            );

        $this->assertDatabaseCount('route_stops', 1);
    }

    public function test_06_update_a_stops_sequence_reorders_the_route(): void
    {
        $route = $this->createRoute();
        $stopA = $this->attachStop($route, 'Stop A', 1);
        $this->attachStop($route, 'Stop B', 2);
        $stopC = $this->attachStop($route, 'Stop C', 3);
        $this->actingAsRole('Admin');

        $this->putJson(
            '/api/v1/admin/routes/' . $route->id . '/stops/' . $stopC->id,
            ['stop_order' => 1]
        )->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Route stop updated successfully.')
            ->assertJsonPath('data.stop_name', 'Stop C')
            ->assertJsonPath('data.stop_order', 1);

        $this->getJson('/api/v1/admin/routes/' . $route->id . '/stops')
            ->assertOk()
            ->assertJsonCount(3, 'data')
            ->assertJsonPath('data.0.stop_name', 'Stop C')
            ->assertJsonPath('data.0.stop_order', 1)
            ->assertJsonPath('data.1.stop_name', 'Stop A')
            ->assertJsonPath('data.1.stop_order', 2)
            ->assertJsonPath('data.2.stop_name', 'Stop B')
            ->assertJsonPath('data.2.stop_order', 3);

        $this->assertDatabaseHas('route_stops', [
            'route_id' => $route->id,
            'stop_id' => $stopA->id,
            'stop_order' => 2,
        ]);
    }

    public function test_07_change_a_route_from_active_to_inactive(): void
    {
        $route = $this->createRoute(['status' => 'Active']);
        $this->actingAsRole('Admin');

        $this->patchJson(
            '/api/v1/admin/routes/' . $route->id . '/status',
            ['status' => 'Inactive']
        )->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Route status updated successfully.')
            ->assertJsonPath('data.status', 'Inactive')
            ->assertJsonPath('data.is_active', false);

        $this->assertDatabaseHas('routes', [
            'id' => $route->id,
            'status' => 'Inactive',
        ]);
    }

    public function test_08_inactive_routes_are_not_returned_to_employees(): void
    {
        $activeRoute = $this->createRoute([
            'route_name' => 'Active Employee Route',
            'route_code' => 'ACT001',
            'status' => 'Active',
        ]);
        $this->attachStop($activeRoute, 'Active Stop', 1);

        $inactiveRoute = $this->createRoute([
            'route_name' => 'Inactive Employee Route',
            'route_code' => 'INA001',
            'status' => 'Inactive',
        ]);
        $this->attachStop($inactiveRoute, 'Hidden Stop', 1);

        $this->actingAsRole('Employee');

        $response = $this->getJson('/api/v1/employee/routes');

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Available routes fetched successfully')
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.route_code', 'ACT001')
            ->assertJsonPath('data.0.status', 'active');

        $response->assertJsonMissing(['route_code' => 'INA001']);
        $response->assertJsonMissing(['stop_name' => 'Hidden Stop']);
    }

    public function test_09_employees_cannot_access_admin_route_management_apis(): void
    {
        $route = $this->createRoute(['status' => 'Active']);
        $this->attachStop($route, 'Protected Stop', 1);
        $this->actingAsRole('Employee');

        $endpoints = [
            ['GET', '/api/v1/admin/routes', []],
            ['POST', '/api/v1/admin/routes', [
                'route_name' => 'Employee Hacked Route',
                'route_code' => 'HACK001',
                'start_location' => 'A',
                'end_location' => 'B',
            ]],
            ['GET', '/api/v1/admin/routes/' . $route->id, []],
            ['PUT', '/api/v1/admin/routes/' . $route->id, [
                'route_name' => 'Employee Hacked Update',
            ]],
            ['PATCH', '/api/v1/admin/routes/' . $route->id . '/status', [
                'status' => 'Inactive',
            ]],
            ['GET', '/api/v1/admin/routes/' . $route->id . '/stops', []],
            ['POST', '/api/v1/admin/routes/' . $route->id . '/stops', [
                'stop_name' => 'Hacked Stop',
                'stop_order' => 2,
            ]],
            ['PUT', '/api/v1/admin/routes/' . $route->id . '/stops/1', [
                'stop_order' => 2,
            ]],
            ['DELETE', '/api/v1/admin/routes/' . $route->id . '/stops/1', []],
        ];

        foreach ($endpoints as [$method, $uri, $payload]) {
            $this->json($method, $uri, $payload)
                ->assertStatus(403)
                ->assertJsonPath('success', false)
                ->assertJsonPath(
                    'message',
                    'You do not have permission to access this resource.'
                )
                ->assertJsonPath('errors', null)
                ->assertJsonPath('data', null);
        }

        $this->assertDatabaseMissing('routes', ['route_code' => 'HACK001']);
        $this->assertDatabaseHas('routes', [
            'id' => $route->id,
            'route_name' => 'Vijayawada to College',
            'status' => 'Active',
        ]);
        $this->assertDatabaseCount('route_stops', 1);
    }

    public function test_10_employee_route_list_displays_stops_in_correct_order(): void
    {
        $route = $this->createRoute([
            'route_name' => 'Vijayawada to College',
            'route_code' => 'VJA001',
            'status' => 'Active',
        ]);

        // Insert out of sequence to verify the API orders them by stop_order.
        $this->attachStop($route, 'College', 3, false, true);
        $this->attachStop($route, 'Vijayawada Bus Stand', 1, true, true);
        $this->attachStop($route, 'Benz Circle', 2, true, false);

        $this->actingAsRole('Employee');

        $this->getJson('/api/v1/employee/routes')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Available routes fetched successfully')
            ->assertJsonPath('data.0.route_name', 'Vijayawada to College')
            ->assertJsonPath('data.0.route_code', 'VJA001')
            ->assertJsonPath('data.0.start_location', 'Vijayawada')
            ->assertJsonPath('data.0.end_location', 'College')
            ->assertJsonPath('data.0.status', 'active')
            ->assertJsonCount(3, 'data.0.stops')
            ->assertJsonPath('data.0.stops.0.stop_name', 'Vijayawada Bus Stand')
            ->assertJsonPath('data.0.stops.0.stop_order', 1)
            ->assertJsonPath('data.0.stops.0.is_pickup_point', true)
            ->assertJsonPath('data.0.stops.0.is_drop_point', true)
            ->assertJsonPath('data.0.stops.1.stop_name', 'Benz Circle')
            ->assertJsonPath('data.0.stops.1.stop_order', 2)
            ->assertJsonPath('data.0.stops.1.is_pickup_point', true)
            ->assertJsonPath('data.0.stops.1.is_drop_point', false)
            ->assertJsonPath('data.0.stops.2.stop_name', 'College')
            ->assertJsonPath('data.0.stops.2.stop_order', 3)
            ->assertJsonPath('data.0.stops.2.is_pickup_point', false)
            ->assertJsonPath('data.0.stops.2.is_drop_point', true);
    }
}
