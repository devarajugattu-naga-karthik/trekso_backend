<?php

namespace Tests\Feature;

use App\Models\Bus;
use App\Models\Driver;
use App\Models\Role;
use App\Models\Route as BusRoute;
use App\Models\Trip;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class BusManagementTest extends TestCase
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

    private function createTripForBus(Bus $bus): Trip
    {
        $driverUser = User::factory()->create(['name' => 'Kiran Reddy']);
        $driver = Driver::factory()->create([
            'user_id' => $driverUser->id,
            'driver_code' => 'DRV001',
        ]);
        $route = BusRoute::factory()->create();

        return Trip::factory()->create([
            'route_id' => $route->id,
            'bus_id' => $bus->id,
            'driver_id' => $driver->id,
            'trip_date' => now()->addWeek()->format('Y-m-d'),
            'departure_time' => now()->addWeek()->format('Y-m-d H:i:s'),
            'status' => 'Scheduled',
        ]);
    }

    public function test_admin_can_register_bus_using_registration_number_and_lowercase_status(): void
    {
        $this->actingAsRole('Admin');

        $response = $this->postJson('/api/v1/admin/buses', [
            'registration_number' => 'AP16AB1234',
            'capacity' => 40,
            'status' => 'active',
        ]);

        $response->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Bus registered successfully.')
            ->assertJsonPath('data.bus_number', 'AP16AB1234')
            ->assertJsonPath('data.registration_number', 'AP16AB1234')
            ->assertJsonPath('data.capacity', 40)
            ->assertJsonPath('data.status', 'Active')
            ->assertJsonPath('data.driver', null);

        $this->assertDatabaseHas('buses', [
            'bus_number' => 'AP16AB1234',
            'capacity' => 40,
            'status' => 'Active',
        ]);
    }

    public function test_admin_can_register_bus_with_optional_fields(): void
    {
        $this->actingAsRole('Admin');

        $response = $this->postJson('/api/v1/admin/buses', [
            'bus_number' => 'BUS-010',
            'bus_name' => 'Evening Express',
            'capacity' => 50,
            'bus_type' => 'AC',
            'status' => 'Inactive',
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.bus_number', 'BUS-010')
            ->assertJsonPath('data.bus_name', 'Evening Express')
            ->assertJsonPath('data.bus_type', 'AC')
            ->assertJsonPath('data.status', 'Inactive');
    }

    public function test_bus_registration_validates_input(): void
    {
        $this->actingAsRole('Admin');

        $this->postJson('/api/v1/admin/buses', [])
            ->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Validation failed.')
            ->assertJsonStructure(['errors' => ['bus_number', 'capacity', 'status']]);

        $this->postJson('/api/v1/admin/buses', [
            'registration_number' => 'AP16AB1234',
            'capacity' => 0,
            'status' => 'broken',
        ])->assertStatus(422)
            ->assertJsonStructure(['errors' => ['capacity', 'status']]);

        $this->postJson('/api/v1/admin/buses', [
            'registration_number' => 'AP16AB1234',
            'capacity' => 101,
            'status' => 'active',
        ])->assertStatus(422)
            ->assertJsonStructure(['errors' => ['capacity']]);
    }

    public function test_duplicate_bus_number_is_rejected(): void
    {
        Bus::factory()->create(['bus_number' => 'BUS-001']);
        $this->actingAsRole('Admin');

        $this->postJson('/api/v1/admin/buses', [
            'registration_number' => 'BUS-001',
            'capacity' => 40,
            'status' => 'active',
        ])->assertStatus(422)
            ->assertJsonStructure(['errors' => ['bus_number']]);
    }

    public function test_admin_can_list_buses_with_assigned_driver(): void
    {
        $busWithTrip = Bus::factory()->create([
            'bus_number' => 'BUS-001',
            'capacity' => 40,
            'status' => 'Active',
        ]);
        $trip = $this->createTripForBus($busWithTrip);
        $busWithTrip->update(['driver_id' => $trip->driver_id]);

        Bus::factory()->create([
            'bus_number' => 'BUS-002',
            'capacity' => 30,
            'status' => 'Inactive',
        ]);

        $this->actingAsRole('Admin');

        $this->getJson('/api/v1/admin/buses')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Buses retrieved successfully.')
            ->assertJsonPath('data.0.id', $busWithTrip->id)
            ->assertJsonPath('data.0.bus_number', 'BUS-001')
            ->assertJsonPath('data.0.registration_number', 'BUS-001')
            ->assertJsonPath('data.0.capacity', 40)
            ->assertJsonPath('data.0.status', 'Active')
            ->assertJsonPath('data.0.driver.driver_code', 'DRV001')
            ->assertJsonPath('data.0.driver.name', 'Kiran Reddy')
            ->assertJsonPath('data.1.driver', null);
    }

    public function test_admin_can_view_single_bus_and_missing_bus_returns_404(): void
    {
        $bus = Bus::factory()->create(['bus_number' => 'BUS-005']);
        $trip = $this->createTripForBus($bus);
        $bus->update(['driver_id' => $trip->driver_id]);

        $this->actingAsRole('Admin');

        $this->getJson('/api/v1/admin/buses/' . $bus->id)
            ->assertOk()
            ->assertJsonPath('message', 'Bus retrieved successfully.')
            ->assertJsonPath('data.id', $bus->id)
            ->assertJsonPath('data.bus_number', 'BUS-005')
            ->assertJsonPath('data.driver.driver_code', 'DRV001');

        $this->getJson('/api/v1/admin/buses/99999')
            ->assertNotFound()
            ->assertJsonPath('message', 'Bus not found.');
    }

    public function test_admin_can_update_bus_and_unique_rule_ignores_current_bus(): void
    {
        $bus = Bus::factory()->create([
            'bus_number' => 'BUS-001',
            'capacity' => 30,
            'status' => 'Active',
        ]);
        $otherBus = Bus::factory()->create(['bus_number' => 'BUS-002']);

        $this->actingAsRole('Admin');

        // Keeping its own registration number must not trigger a duplicate error.
        $this->putJson('/api/v1/admin/buses/' . $bus->id, [
            'registration_number' => 'BUS-001',
            'capacity' => 45,
            'status' => 'maintenance',
        ])->assertOk()
            ->assertJsonPath('message', 'Bus updated successfully.')
            ->assertJsonPath('data.bus_number', 'BUS-001')
            ->assertJsonPath('data.capacity', 45)
            ->assertJsonPath('data.status', 'Maintenance');

        // Another bus's registration number must be rejected.
        $this->putJson('/api/v1/admin/buses/' . $bus->id, [
            'registration_number' => $otherBus->bus_number,
            'capacity' => 45,
        ])->assertStatus(422)
            ->assertJsonStructure(['errors' => ['bus_number']]);

        // Unknown bus returns 404.
        $this->putJson('/api/v1/admin/buses/99999', ['capacity' => 45])
            ->assertNotFound();
    }

    public function test_admin_can_delete_bus_without_trips(): void
    {
        $bus = Bus::factory()->create();
        $this->actingAsRole('Admin');

        $this->deleteJson('/api/v1/admin/buses/' . $bus->id)
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Bus deleted successfully.');

        $this->assertDatabaseMissing('buses', ['id' => $bus->id]);
    }

    public function test_bus_with_existing_trips_cannot_be_deleted(): void
    {
        $bus = Bus::factory()->create();
        $this->createTripForBus($bus);
        $this->actingAsRole('Admin');

        $this->deleteJson('/api/v1/admin/buses/' . $bus->id)
            ->assertStatus(409)
            ->assertJsonPath('success', false)
            ->assertJsonPath(
                'message',
                'Bus cannot be deleted because it is associated with existing trips. Set its status to Inactive instead.'
            );

        $this->assertDatabaseHas('buses', ['id' => $bus->id]);
    }

    public function test_non_admin_cannot_manage_buses(): void
    {
        $bus = Bus::factory()->create();

        foreach (['Employee', 'Driver'] as $role) {
            $this->actingAsRole($role);

            $this->getJson('/api/v1/admin/buses')->assertForbidden();
            $this->postJson('/api/v1/admin/buses', [
                'registration_number' => 'BUS-XYZ',
                'capacity' => 40,
                'status' => 'active',
            ])->assertForbidden();
            $this->getJson('/api/v1/admin/buses/' . $bus->id)->assertForbidden();
            $this->putJson('/api/v1/admin/buses/' . $bus->id, ['capacity' => 20])->assertForbidden();
            $this->deleteJson('/api/v1/admin/buses/' . $bus->id)->assertForbidden();
        }
    }

    public function test_unauthenticated_user_is_rejected(): void
    {
        $this->getJson('/api/v1/admin/buses')->assertUnauthorized();
        $this->postJson('/api/v1/admin/buses', [])->assertUnauthorized();
    }

    public function test_shared_bus_read_routes_remain_available_to_all_roles(): void
    {
        $bus = Bus::factory()->create(['bus_number' => 'BUS-SHARED']);

        foreach (['Admin', 'Employee', 'Driver'] as $role) {
            $this->actingAsRole($role);

            $this->getJson('/api/v1/buses')
                ->assertOk()
                ->assertJsonPath('data.0.bus_number', 'BUS-SHARED');

            $this->getJson('/api/v1/buses/' . $bus->id)
                ->assertOk()
                ->assertJsonPath('data.id', $bus->id);
        }
    }
}
