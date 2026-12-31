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

class EmployeeRouteListTest extends TestCase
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

    private function attachStop(
        BusRoute $route,
        string $name,
        int $order,
        bool $pickup,
        bool $drop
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

    public function test_guest_and_non_employee_roles_cannot_access_employee_routes(): void
    {
        $this->getJson('/api/v1/employee/routes')
            ->assertStatus(401)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Unauthenticated.');

        foreach (['Driver', 'Admin'] as $role) {
            $this->actingAsRole($role);

            $this->getJson('/api/v1/employee/routes')
                ->assertStatus(403)
                ->assertJsonPath('success', false)
                ->assertJsonPath('message', 'You do not have permission to access this resource.');
        }
    }

    public function test_employee_gets_only_active_routes_with_ordered_stops_and_point_info(): void
    {
        $activeRoute = BusRoute::factory()->create([
            'route_name' => 'Vijayawada to College',
            'route_code' => 'VJA001',
            'start_location' => 'Vijayawada',
            'end_location' => 'College',
            'status' => 'Active',
        ]);

        // Insert out of sequence to prove the API orders stops by stop_order.
        $this->attachStop($activeRoute, 'Benz Circle', 2, true, false);
        $this->attachStop($activeRoute, 'Vijayawada Bus Stand', 1, true, true);
        $this->attachStop($activeRoute, 'College', 3, false, true);

        $lowercaseActiveRoute = BusRoute::factory()->create([
            'route_name' => 'Guntur to Office',
            'route_code' => 'GNT002',
            'status' => 'active',
        ]);

        $inactiveRoute = BusRoute::factory()->create([
            'route_name' => 'Inactive Route',
            'route_code' => 'INA003',
            'status' => 'Inactive',
        ]);
        $this->attachStop($inactiveRoute, 'Hidden Stop', 1, true, true);

        $this->actingAsRole('Employee');

        $response = $this->getJson('/api/v1/employee/routes');

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('errors', null)
            ->assertJsonPath('message', 'Available routes fetched successfully')
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.id', $activeRoute->id)
            ->assertJsonPath('data.0.route_name', 'Vijayawada to College')
            ->assertJsonPath('data.0.route_code', 'VJA001')
            ->assertJsonPath('data.0.start_location', 'Vijayawada')
            ->assertJsonPath('data.0.starting_point', 'Vijayawada')
            ->assertJsonPath('data.0.end_location', 'College')
            ->assertJsonPath('data.0.destination', 'College')
            ->assertJsonPath('data.0.status', 'active')
            ->assertJsonCount(3, 'data.0.stops')
            ->assertJsonPath('data.0.stops.0.stop_name', 'Vijayawada Bus Stand')
            ->assertJsonPath('data.0.stops.0.stop_order', 1)
            ->assertJsonPath('data.0.stops.0.is_pickup_point', true)
            ->assertJsonPath('data.0.stops.0.is_drop_point', true)
            ->assertJsonPath('data.0.stops.0.pickup_available', true)
            ->assertJsonPath('data.0.stops.0.drop_available', true)
            ->assertJsonPath('data.0.stops.1.stop_name', 'Benz Circle')
            ->assertJsonPath('data.0.stops.1.stop_order', 2)
            ->assertJsonPath('data.0.stops.1.is_pickup_point', true)
            ->assertJsonPath('data.0.stops.1.is_drop_point', false)
            ->assertJsonPath('data.0.stops.2.stop_name', 'College')
            ->assertJsonPath('data.0.stops.2.stop_order', 3)
            ->assertJsonPath('data.0.stops.2.is_pickup_point', false)
            ->assertJsonPath('data.0.stops.2.is_drop_point', true)
            ->assertJsonPath('data.1.id', $lowercaseActiveRoute->id)
            ->assertJsonPath('data.1.route_code', 'GNT002')
            ->assertJsonPath('data.1.status', 'active')
            ->assertJsonPath('data.1.stops', []);

        $response->assertJsonMissing(['route_code' => 'INA003']);
        $response->assertJsonMissing(['stop_name' => 'Hidden Stop']);
    }

    public function test_employee_gets_empty_list_when_no_active_routes_exist(): void
    {
        BusRoute::factory()->create(['status' => 'Inactive']);

        $this->actingAsRole('Employee');

        $this->getJson('/api/v1/employee/routes')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Available routes fetched successfully')
            ->assertJsonPath('data', []);
    }
}
