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

class DriverAssignmentTest extends TestCase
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

    private function createDriver(string $availability = 'Available', string $userStatus = 'Active', array $attributes = []): Driver
    {
        $role = Role::firstOrCreate(['name' => 'Driver']);
        $user = User::factory()->create(array_merge(['status' => $userStatus], $attributes));
        $user->roles()->attach($role->id);

        return Driver::factory()->create([
            'user_id' => $user->id,
            'availability_status' => $availability,
        ]);
    }

    private function createBus(string $status = 'Active', array $attributes = []): Bus
    {
        return Bus::factory()->create(array_merge(['status' => $status], $attributes));
    }

    private function createTrip(Bus $bus, Driver $driver): Trip
    {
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

    public function test_admin_can_list_available_drivers_and_active_buses(): void
    {
        $available = $this->createDriver('Available', 'Active', ['name' => 'Available Driver', 'email' => 'available@example.com']);
        $assignedBus = $this->createBus('Active', ['bus_number' => 'BUS-A']);
        $assigned = $this->createDriver('Assigned', 'Active', ['name' => 'Assigned Driver', 'email' => 'assigned@example.com']);
        $assignedBus->update(['driver_id' => $assigned->id]);
        $this->createDriver('Inactive', 'Active', ['name' => 'Inactive Driver', 'email' => 'inactive@example.com']);
        $this->createBus('Inactive', ['bus_number' => 'BUS-I']);
        $this->createBus('Maintenance', ['bus_number' => 'BUS-M']);

        $this->actingAsRole('Admin');

        $this->getJson('/api/v1/admin/drivers?status=available')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $available->id)
            ->assertJsonPath('data.0.assigned_bus', null);

        $this->getJson('/api/v1/admin/drivers?available=1')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $available->id);

        $this->getJson('/api/v1/admin/buses?status=active')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $assignedBus->id);

        $this->getJson('/api/v1/admin/buses?active=1')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $assignedBus->id);
    }

    public function test_admin_can_assign_available_driver_to_active_bus(): void
    {
        $bus = $this->createBus('Active', ['bus_number' => 'BUS-001']);
        $driver = $this->createDriver('Available', 'Active', ['name' => 'Ramesh Kumar']);

        $this->actingAsRole('Admin');

        $this->postJson('/api/v1/admin/buses/' . $bus->id . '/assign-driver', [
            'driver_id' => $driver->id,
        ])->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Driver assigned successfully.')
            ->assertJsonPath('data.bus_id', $bus->id)
            ->assertJsonPath('data.driver_id', $driver->id)
            ->assertJsonPath('data.assigned', true)
            ->assertJsonPath('data.bus.driver_id', $driver->id)
            ->assertJsonPath('data.bus.driver.name', 'Ramesh Kumar')
            ->assertJsonPath('data.driver.status', 'Assigned');

        $this->assertDatabaseHas('buses', ['id' => $bus->id, 'driver_id' => $driver->id]);
        $this->assertDatabaseHas('drivers', ['id' => $driver->id, 'availability_status' => 'Assigned']);

        // Assignment information is retrievable from both resources.
        $this->getJson('/api/v1/admin/buses/' . $bus->id)
            ->assertOk()
            ->assertJsonPath('data.driver.id', $driver->id)
            ->assertJsonPath('data.driver_id', $driver->id);

        $this->getJson('/api/v1/admin/drivers/' . $driver->id)
            ->assertOk()
            ->assertJsonPath('data.status', 'Assigned')
            ->assertJsonPath('data.assigned_bus.id', $bus->id)
            ->assertJsonPath('data.assigned_bus.registration_number', 'BUS-001');
    }

    public function test_unavailable_or_inactive_driver_cannot_be_assigned(): void
    {
        $bus = $this->createBus('Active');
        $assignedDriver = $this->createDriver('Assigned');
        $inactiveDriver = $this->createDriver('Inactive');
        $inactiveAccountDriver = $this->createDriver('Available', 'Inactive');

        $this->actingAsRole('Admin');

        $this->postJson('/api/v1/admin/buses/' . $bus->id . '/assign-driver', [
            'driver_id' => $assignedDriver->id,
        ])->assertStatus(409)
            ->assertJsonPath('message', 'Only available drivers can be assigned.');

        $this->postJson('/api/v1/admin/buses/' . $bus->id . '/assign-driver', [
            'driver_id' => $inactiveDriver->id,
        ])->assertStatus(409)
            ->assertJsonPath('message', 'Only available drivers can be assigned.');

        $this->postJson('/api/v1/admin/buses/' . $bus->id . '/assign-driver', [
            'driver_id' => $inactiveAccountDriver->id,
        ])->assertStatus(409)
            ->assertJsonPath('message', 'The driver account is not active.');

        $this->assertNull($bus->fresh()->driver_id);
    }

    public function test_inactive_or_maintenance_bus_cannot_receive_assignment(): void
    {
        $driver = $this->createDriver('Available');
        $inactiveBus = $this->createBus('Inactive');
        $maintenanceBus = $this->createBus('Maintenance');

        $this->actingAsRole('Admin');

        foreach ([$inactiveBus, $maintenanceBus] as $bus) {
            $this->postJson('/api/v1/admin/buses/' . $bus->id . '/assign-driver', [
                'driver_id' => $driver->id,
            ])->assertStatus(409)
                ->assertJsonPath('message', 'Only active buses can be assigned a driver.');

            $this->assertNull($bus->fresh()->driver_id);
        }

        $this->assertSame('Available', $driver->fresh()->availability_status);
    }

    public function test_driver_cannot_be_assigned_to_multiple_buses_or_duplicated(): void
    {
        $busOne = $this->createBus('Active', ['bus_number' => 'BUS-001']);
        $busTwo = $this->createBus('Active', ['bus_number' => 'BUS-002']);
        $driver = $this->createDriver('Assigned');

        // Simulate an existing assignment while status is still stale.
        $busOne->update(['driver_id' => $driver->id]);
        $driver->update(['availability_status' => 'Available']);

        $this->actingAsRole('Admin');

        $this->postJson('/api/v1/admin/buses/' . $busOne->id . '/assign-driver', [
            'driver_id' => $driver->id,
        ])->assertStatus(409)
            ->assertJsonPath('message', 'Driver is already assigned to this bus.');

        $this->postJson('/api/v1/admin/buses/' . $busTwo->id . '/assign-driver', [
            'driver_id' => $driver->id,
        ])->assertStatus(409)
            ->assertJsonPath('message', 'Driver is already assigned to another bus.');

        $this->assertNull($busTwo->fresh()->driver_id);
    }

    public function test_changing_assigned_driver_releases_previous_driver_and_preserves_trips(): void
    {
        $bus = $this->createBus('Active', ['bus_number' => 'BUS-001']);
        $oldDriver = $this->createDriver('Assigned', 'Active', ['name' => 'Old Driver']);
        $newDriver = $this->createDriver('Available', 'Active', ['name' => 'New Driver']);
        $bus->update(['driver_id' => $oldDriver->id]);
        $trip = $this->createTrip($bus, $oldDriver);

        $this->actingAsRole('Admin');

        $this->postJson('/api/v1/admin/buses/' . $bus->id . '/assign-driver', [
            'driver_id' => $newDriver->id,
        ])->assertOk()
            ->assertJsonPath('data.bus_id', $bus->id)
            ->assertJsonPath('data.driver_id', $newDriver->id)
            ->assertJsonPath('data.driver.name', 'New Driver');

        $this->assertDatabaseHas('buses', ['id' => $bus->id, 'driver_id' => $newDriver->id]);
        $this->assertDatabaseHas('drivers', ['id' => $newDriver->id, 'availability_status' => 'Assigned']);
        $this->assertDatabaseHas('drivers', ['id' => $oldDriver->id, 'availability_status' => 'Available']);

        // Historical trip keeps its original driver snapshot.
        $this->assertDatabaseHas('trips', [
            'id' => $trip->id,
            'bus_id' => $bus->id,
            'driver_id' => $oldDriver->id,
        ]);
    }

    public function test_failed_driver_change_does_not_release_current_driver(): void
    {
        $bus = $this->createBus('Active');
        $currentDriver = $this->createDriver('Assigned');
        $unavailableDriver = $this->createDriver('Inactive');
        $bus->update(['driver_id' => $currentDriver->id]);

        $this->actingAsRole('Admin');

        $this->postJson('/api/v1/admin/buses/' . $bus->id . '/assign-driver', [
            'driver_id' => $unavailableDriver->id,
        ])->assertStatus(409);

        $this->assertSame($currentDriver->id, $bus->fresh()->driver_id);
        $this->assertSame('Assigned', $currentDriver->fresh()->availability_status);
    }

    public function test_admin_can_remove_assignment_and_driver_becomes_available(): void
    {
        $bus = $this->createBus('Active', ['bus_number' => 'BUS-001']);
        $driver = $this->createDriver('Assigned', 'Active', ['name' => 'Ramesh Kumar']);
        $bus->update(['driver_id' => $driver->id]);
        $trip = $this->createTrip($bus, $driver);

        $this->actingAsRole('Admin');

        $this->deleteJson('/api/v1/admin/buses/' . $bus->id . '/assign-driver')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Driver assignment removed successfully.')
            ->assertJsonPath('data.bus_id', $bus->id)
            ->assertJsonPath('data.driver_id', null)
            ->assertJsonPath('data.assigned', false)
            ->assertJsonPath('data.bus.driver', null);

        $this->assertDatabaseHas('buses', ['id' => $bus->id, 'driver_id' => null]);
        $this->assertDatabaseHas('drivers', ['id' => $driver->id, 'availability_status' => 'Available']);

        // Trip records remain unchanged after assignment removal.
        $this->assertDatabaseHas('trips', [
            'id' => $trip->id,
            'bus_id' => $bus->id,
            'driver_id' => $driver->id,
        ]);

        $this->deleteJson('/api/v1/admin/buses/' . $bus->id . '/assign-driver')
            ->assertStatus(409)
            ->assertJsonPath('message', 'No driver is currently assigned to this bus.');
    }

    public function test_assigned_bus_or_driver_cannot_be_deleted_without_removing_assignment(): void
    {
        $bus = $this->createBus('Active');
        $driver = $this->createDriver('Assigned');
        $bus->update(['driver_id' => $driver->id]);

        $this->actingAsRole('Admin');

        $this->deleteJson('/api/v1/admin/buses/' . $bus->id)
            ->assertStatus(409)
            ->assertJsonPath(
                'message',
                'Bus cannot be deleted while a driver is assigned. Remove the driver assignment first.'
            );

        $this->deleteJson('/api/v1/admin/drivers/' . $driver->id)
            ->assertStatus(409)
            ->assertJsonPath(
                'message',
                'Driver cannot be deleted while assigned to a bus. Remove the assignment first.'
            );
    }

    public function test_assign_driver_validates_driver_id(): void
    {
        $bus = $this->createBus('Active');
        $this->actingAsRole('Admin');

        $this->postJson('/api/v1/admin/buses/' . $bus->id . '/assign-driver', [])
            ->assertStatus(422)
            ->assertJsonStructure(['errors' => ['driver_id']]);

        $this->postJson('/api/v1/admin/buses/' . $bus->id . '/assign-driver', [
            'driver_id' => 99999,
        ])->assertStatus(422)
            ->assertJsonStructure(['errors' => ['driver_id']]);

        $this->postJson('/api/v1/admin/buses/99999/assign-driver', [
            'driver_id' => 1,
        ])->assertNotFound();

        $this->deleteJson('/api/v1/admin/buses/99999/assign-driver')
            ->assertNotFound();
    }

    public function test_non_admin_cannot_assign_or_remove_drivers(): void
    {
        $bus = $this->createBus('Active');
        $driver = $this->createDriver('Available');

        foreach (['Employee', 'Driver'] as $role) {
            $this->actingAsRole($role);

            $this->postJson('/api/v1/admin/buses/' . $bus->id . '/assign-driver', [
                'driver_id' => $driver->id,
            ])->assertForbidden();

            $this->deleteJson('/api/v1/admin/buses/' . $bus->id . '/assign-driver')
                ->assertForbidden();
        }
    }

    public function test_unauthenticated_user_cannot_assign_or_remove_drivers(): void
    {
        $bus = $this->createBus('Active');

        $this->postJson('/api/v1/admin/buses/' . $bus->id . '/assign-driver', [
            'driver_id' => 1,
        ])->assertUnauthorized();

        $this->deleteJson('/api/v1/admin/buses/' . $bus->id . '/assign-driver')
            ->assertUnauthorized();
    }
}
