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

/**
 * TASK 09 full-stack integration scenarios for bus, driver and assignment APIs.
 * Each test maps directly to the backend test-case matrix.
 */
class FullStackIntegrationTest extends TestCase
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

    private function busPayload(array $overrides = []): array
    {
        return array_merge([
            'registration_number' => 'AP16AB1234',
            'bus_name' => 'City Express',
            'capacity' => 40,
            'status' => 'active',
        ], $overrides);
    }

    private function driverPayload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Ramesh Kumar',
            'phone' => '9876543210',
            'email' => 'integration.driver@example.com',
            'status' => 'available',
            'license_number' => 'LIC-INT-001',
            'license_expiry' => now()->addYear()->format('Y-m-d'),
            'driver_code' => 'DRV900',
            'experience_years' => 4,
        ], $overrides);
    }

    private function createDriverWithUser(array $driverAttributes = []): Driver
    {
        $role = Role::firstOrCreate(['name' => 'Driver']);
        $user = User::factory()->create([
            'name' => 'Ramesh Kumar',
            'phone' => '9876543210',
            'email' => 'driver.' . uniqid() . '@example.com',
            'status' => 'Active',
        ]);
        $user->roles()->attach($role->id);

        return Driver::factory()->create(array_merge([
            'user_id' => $user->id,
            'availability_status' => 'Available',
        ], $driverAttributes));
    }

    public function test_register_a_new_bus_creates_bus(): void
    {
        $this->actingAsRole('Admin');

        $this->postJson('/api/v1/admin/buses', $this->busPayload())
            ->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Bus registered successfully.')
            ->assertJsonPath('data.registration_number', 'AP16AB1234')
            ->assertJsonPath('data.capacity', 40)
            ->assertJsonPath('data.status', 'Active');

        $this->assertDatabaseHas('buses', [
            'bus_number' => 'AP16AB1234',
            'bus_name' => 'City Express',
            'capacity' => 40,
            'status' => 'Active',
        ]);
    }

    public function test_retrieve_all_buses_returns_bus_list(): void
    {
        Bus::factory()->create([
            'bus_number' => 'BUS-LIST-01',
            'bus_name' => 'City Express',
            'capacity' => 40,
            'status' => 'Active',
        ]);

        $this->actingAsRole('Admin');

        $this->getJson('/api/v1/admin/buses')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.0.registration_number', 'BUS-LIST-01')
            ->assertJsonPath('data.0.capacity', 40)
            ->assertJsonPath('data.0.status', 'Active');
    }

    public function test_update_bus_capacity_updates_capacity(): void
    {
        $bus = Bus::factory()->create([
            'bus_number' => 'BUS-UPD-01',
            'capacity' => 30,
            'status' => 'Active',
        ]);

        $this->actingAsRole('Admin');

        $this->putJson('/api/v1/admin/buses/' . $bus->id, ['capacity' => 45])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Bus updated successfully.')
            ->assertJsonPath('data.capacity', 45);

        $this->assertDatabaseHas('buses', ['id' => $bus->id, 'capacity' => 45]);
    }

    public function test_register_a_new_driver_creates_driver(): void
    {
        $this->actingAsRole('Admin');

        $this->postJson('/api/v1/admin/drivers', $this->driverPayload())
            ->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Driver registered successfully.')
            ->assertJsonPath('data.name', 'Ramesh Kumar')
            ->assertJsonPath('data.email', 'integration.driver@example.com')
            ->assertJsonPath('data.status', 'Available')
            ->assertJsonPath('data.availability_status', 'Available')
            ->assertJsonMissingPath('data.password');

        $this->assertDatabaseHas('users', [
            'email' => 'integration.driver@example.com',
            'name' => 'Ramesh Kumar',
            'phone' => '9876543210',
        ]);
        $this->assertDatabaseHas('drivers', [
            'driver_code' => 'DRV900',
            'license_number' => 'LIC-INT-001',
            'availability_status' => 'Available',
        ]);
    }

    public function test_retrieve_all_drivers_returns_driver_list(): void
    {
        $driver = $this->createDriverWithUser([
            'driver_code' => 'DRV-LIST-01',
            'license_number' => 'LIC-LIST-01',
        ]);

        $this->actingAsRole('Admin');

        $this->getJson('/api/v1/admin/drivers')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.0.id', $driver->id)
            ->assertJsonPath('data.0.name', 'Ramesh Kumar')
            ->assertJsonPath('data.0.status', 'Available')
            ->assertJsonPath('data.0.assigned_bus', null);
    }

    public function test_update_driver_details_updates_driver(): void
    {
        $driver = $this->createDriverWithUser([
            'driver_code' => 'DRV-UPD-01',
            'license_number' => 'LIC-UPD-01',
        ]);

        $this->actingAsRole('Admin');

        $this->putJson('/api/v1/admin/drivers/' . $driver->id, [
            'name' => 'Ramesh Kumar Updated',
            'phone' => '9000000011',
        ])->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Driver updated successfully.')
            ->assertJsonPath('data.name', 'Ramesh Kumar Updated')
            ->assertJsonPath('data.phone', '9000000011');

        $this->assertDatabaseHas('users', [
            'id' => $driver->user_id,
            'name' => 'Ramesh Kumar Updated',
            'phone' => '9000000011',
        ]);
    }

    public function test_assign_available_driver_assigns_driver_to_active_bus(): void
    {
        $bus = Bus::factory()->create([
            'bus_number' => 'BUS-ASSIGN-01',
            'capacity' => 40,
            'status' => 'Active',
        ]);
        $driver = $this->createDriverWithUser([
            'driver_code' => 'DRV-ASSIGN-01',
            'license_number' => 'LIC-ASSIGN-01',
            'availability_status' => 'Available',
        ]);

        $this->actingAsRole('Admin');

        $this->postJson('/api/v1/admin/buses/' . $bus->id . '/assign-driver', [
            'driver_id' => $driver->id,
        ])->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Driver assigned successfully.')
            ->assertJsonPath('data.bus_id', $bus->id)
            ->assertJsonPath('data.driver_id', $driver->id)
            ->assertJsonPath('data.assigned', true);

        $this->assertDatabaseHas('buses', [
            'id' => $bus->id,
            'driver_id' => $driver->id,
        ]);
        $this->assertDatabaseHas('drivers', [
            'id' => $driver->id,
            'availability_status' => 'Assigned',
        ]);
    }

    public function test_assign_already_assigned_driver_is_rejected_with_conflict(): void
    {
        $busOne = Bus::factory()->create([
            'bus_number' => 'BUS-CONFLICT-01',
            'status' => 'Active',
        ]);
        $busTwo = Bus::factory()->create([
            'bus_number' => 'BUS-CONFLICT-02',
            'status' => 'Active',
        ]);
        $driver = $this->createDriverWithUser([
            'driver_code' => 'DRV-CONFLICT-01',
            'license_number' => 'LIC-CONFLICT-01',
            'availability_status' => 'Available',
        ]);

        $this->actingAsRole('Admin');

        $this->postJson('/api/v1/admin/buses/' . $busOne->id . '/assign-driver', [
            'driver_id' => $driver->id,
        ])->assertOk();

        $this->postJson('/api/v1/admin/buses/' . $busTwo->id . '/assign-driver', [
            'driver_id' => $driver->id,
        ])->assertStatus(409)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Only available drivers can be assigned.');

        $this->assertDatabaseHas('buses', [
            'id' => $busOne->id,
            'driver_id' => $driver->id,
        ]);
        $this->assertDatabaseHas('buses', [
            'id' => $busTwo->id,
            'driver_id' => null,
        ]);
    }

    public function test_access_admin_api_as_employee_returns_403_forbidden(): void
    {
        $bus = Bus::factory()->create(['status' => 'Active']);

        $this->actingAsRole('Employee');

        $this->getJson('/api/v1/admin/buses')
            ->assertForbidden()
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'You do not have permission to access this resource.');

        $this->getJson('/api/v1/admin/drivers')
            ->assertForbidden()
            ->assertJsonPath('success', false);

        $this->postJson('/api/v1/admin/buses/' . $bus->id . '/assign-driver', [
            'driver_id' => 1,
        ])->assertForbidden()
            ->assertJsonPath('success', false);
    }

    public function test_submit_invalid_bus_capacity_returns_422_validation_error(): void
    {
        $this->actingAsRole('Admin');

        $this->postJson('/api/v1/admin/buses', $this->busPayload([
            'registration_number' => 'BUS-BAD-CAP',
            'capacity' => 0,
        ]))->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Validation failed.')
            ->assertJsonStructure(['errors' => ['capacity']]);

        $this->assertDatabaseMissing('buses', ['bus_number' => 'BUS-BAD-CAP']);
    }

    public function test_register_duplicate_bus_number_returns_validation_error(): void
    {
        Bus::factory()->create([
            'bus_number' => 'BUS-DUP-01',
            'status' => 'Active',
        ]);

        $this->actingAsRole('Admin');

        $this->postJson('/api/v1/admin/buses', $this->busPayload([
            'registration_number' => 'BUS-DUP-01',
        ]))->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Validation failed.')
            ->assertJsonStructure(['errors' => ['bus_number']]);
    }

    public function test_delete_bus_with_active_dependencies_is_prevented(): void
    {
        $busWithDriver = Bus::factory()->create([
            'bus_number' => 'BUS-DEP-01',
            'status' => 'Active',
        ]);
        $driver = $this->createDriverWithUser([
            'driver_code' => 'DRV-DEP-01',
            'license_number' => 'LIC-DEP-01',
            'availability_status' => 'Assigned',
        ]);
        $busWithDriver->update(['driver_id' => $driver->id]);

        $busWithTrip = Bus::factory()->create([
            'bus_number' => 'BUS-DEP-02',
            'status' => 'Active',
        ]);
        $tripDriver = $this->createDriverWithUser([
            'driver_code' => 'DRV-DEP-02',
            'license_number' => 'LIC-DEP-02',
            'availability_status' => 'Assigned',
        ]);
        $route = BusRoute::factory()->create();
        Trip::factory()->create([
            'route_id' => $route->id,
            'bus_id' => $busWithTrip->id,
            'driver_id' => $tripDriver->id,
            'trip_date' => now()->addWeek()->format('Y-m-d'),
            'departure_time' => now()->addWeek()->format('Y-m-d H:i:s'),
            'status' => 'Scheduled',
        ]);

        $this->actingAsRole('Admin');

        $this->deleteJson('/api/v1/admin/buses/' . $busWithDriver->id)
            ->assertStatus(409)
            ->assertJsonPath('success', false)
            ->assertJsonPath(
                'message',
                'Bus cannot be deleted while a driver is assigned. Remove the driver assignment first.'
            );
        $this->assertDatabaseHas('buses', ['id' => $busWithDriver->id]);

        $this->deleteJson('/api/v1/admin/buses/' . $busWithTrip->id)
            ->assertStatus(409)
            ->assertJsonPath('success', false)
            ->assertJsonPath(
                'message',
                'Bus cannot be deleted because it is associated with existing trips. Set its status to Inactive instead.'
            );
        $this->assertDatabaseHas('buses', ['id' => $busWithTrip->id]);
    }
}
