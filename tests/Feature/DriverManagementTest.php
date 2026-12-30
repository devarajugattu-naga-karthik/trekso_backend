<?php

namespace Tests\Feature;

use App\Models\Bus;
use App\Models\Driver;
use App\Models\Role;
use App\Models\Route as BusRoute;
use App\Models\Trip;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class DriverManagementTest extends TestCase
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

    private function validDriverPayload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Ramesh Kumar',
            'phone' => '9876543210',
            'email' => 'ramesh@example.com',
            'license_number' => 'AP-DRV-00000099',
            'license_expiry' => now()->addYear()->format('Y-m-d'),
            'status' => 'available',
        ], $overrides);
    }

    private function createDriverWithUser(string $roleName = 'Driver', array $userAttributes = [], array $driverAttributes = []): Driver
    {
        $role = Role::firstOrCreate(['name' => $roleName]);
        $user = User::factory()->create($userAttributes);
        $user->roles()->attach($role->id);

        return Driver::factory()->create(array_merge(['user_id' => $user->id], $driverAttributes));
    }

    private function createTripForDriver(Driver $driver): Trip
    {
        $bus = Bus::factory()->create(['bus_number' => 'BUS-050']);
        $bus->update(['driver_id' => $driver->id]);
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

    public function test_admin_can_register_driver_and_role_is_attached(): void
    {
        $this->actingAsRole('Admin');

        $response = $this->postJson('/api/v1/admin/drivers', $this->validDriverPayload());

        $response->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Driver registered successfully.')
            ->assertJsonPath('data.name', 'Ramesh Kumar')
            ->assertJsonPath('data.phone', '9876543210')
            ->assertJsonPath('data.email', 'ramesh@example.com')
            ->assertJsonPath('data.license_number', 'AP-DRV-00000099')
            ->assertJsonPath('data.status', 'Available')
            ->assertJsonPath('data.availability_status', 'Available')
            ->assertJsonPath('data.assigned_bus', null)
            ->assertJsonMissingPath('data.password')
            ->assertJsonMissingPath('data.access_token');

        $this->assertDatabaseHas('users', [
            'email' => 'ramesh@example.com',
            'name' => 'Ramesh Kumar',
            'phone' => '9876543210',
            'status' => 'Active',
        ]);
        $this->assertDatabaseHas('drivers', [
            'driver_code' => 'DRV001',
            'license_number' => 'AP-DRV-00000099',
            'availability_status' => 'Available',
        ]);

        $user = User::where('email', 'ramesh@example.com')->firstOrFail();
        $this->assertTrue($user->roles()->where('name', 'Driver')->exists());
    }

    public function test_registered_driver_can_login_when_password_is_supplied(): void
    {
        $this->actingAsRole('Admin');

        $this->postJson('/api/v1/admin/drivers', $this->validDriverPayload([
            'driver_code' => 'DRV700',
            'experience_years' => 5,
            'password' => 'Secret@123',
        ]))->assertCreated()
            ->assertJsonPath('data.driver_code', 'DRV700')
            ->assertJsonPath('data.experience_years', 5);

        $this->postJson('/api/v1/login', [
            'email' => 'ramesh@example.com',
            'password' => 'Secret@123',
        ])->assertOk()
            ->assertJsonPath('data.user.role', 'Driver');
    }

    public function test_driver_registration_validates_input_and_uniqueness(): void
    {
        $this->actingAsRole('Admin');

        $this->postJson('/api/v1/admin/drivers', [])
            ->assertStatus(422)
            ->assertJsonPath('message', 'Validation failed.')
            ->assertJsonStructure([
                'errors' => ['name', 'phone', 'email', 'status', 'license_number', 'license_expiry'],
            ]);

        $this->postJson('/api/v1/admin/drivers', $this->validDriverPayload([
            'phone' => str_repeat('9', 16),
            'email' => 'not-an-email',
            'status' => 'on_leave',
            'license_expiry' => now()->subDay()->format('Y-m-d'),
        ]))->assertStatus(422)
            ->assertJsonStructure([
                'errors' => ['phone', 'email', 'status', 'license_expiry'],
            ]);

        $this->createDriverWithUser('Driver', ['email' => 'existing@example.com'], [
            'driver_code' => 'DRV001',
            'license_number' => 'LIC-001',
        ]);

        $this->postJson('/api/v1/admin/drivers', $this->validDriverPayload([
            'email' => 'existing@example.com',
            'driver_code' => 'DRV001',
            'license_number' => 'LIC-001',
        ]))->assertStatus(422)
            ->assertJsonStructure([
                'errors' => ['email', 'driver_code', 'license_number'],
            ]);
    }

    public function test_admin_can_list_drivers_with_assigned_bus(): void
    {
        $driverWithTrip = $this->createDriverWithUser('Driver', [
            'name' => 'Kiran Reddy',
            'phone' => '9000000007',
            'email' => 'kiran@example.com',
        ], [
            'driver_code' => 'DRV001',
            'availability_status' => 'Assigned',
        ]);
        $this->createTripForDriver($driverWithTrip);

        $this->createDriverWithUser('Driver', [
            'name' => 'Anil Kumar',
            'phone' => '9000000008',
            'email' => 'anil@example.com',
        ], [
            'driver_code' => 'DRV002',
            'availability_status' => 'Available',
        ]);

        $this->actingAsRole('Admin');

        $this->getJson('/api/v1/admin/drivers')
            ->assertOk()
            ->assertJsonPath('message', 'Drivers retrieved successfully.')
            ->assertJsonPath('data.0.id', $driverWithTrip->id)
            ->assertJsonPath('data.0.name', 'Kiran Reddy')
            ->assertJsonPath('data.0.phone', '9000000007')
            ->assertJsonPath('data.0.email', 'kiran@example.com')
            ->assertJsonPath('data.0.status', 'Assigned')
            ->assertJsonPath('data.0.assigned_bus.bus_number', 'BUS-050')
            ->assertJsonPath('data.0.assigned_bus.registration_number', 'BUS-050')
            ->assertJsonPath('data.1.name', 'Anil Kumar')
            ->assertJsonPath('data.1.assigned_bus', null);
    }

    public function test_admin_can_view_single_driver_and_missing_driver_returns_404(): void
    {
        $driver = $this->createDriverWithUser('Driver', ['name' => 'Kiran Reddy']);
        $this->createTripForDriver($driver);

        $this->actingAsRole('Admin');

        $this->getJson('/api/v1/admin/drivers/' . $driver->id)
            ->assertOk()
            ->assertJsonPath('message', 'Driver retrieved successfully.')
            ->assertJsonPath('data.id', $driver->id)
            ->assertJsonPath('data.name', 'Kiran Reddy')
            ->assertJsonPath('data.assigned_bus.bus_number', 'BUS-050');

        $this->getJson('/api/v1/admin/drivers/99999')
            ->assertNotFound()
            ->assertJsonPath('message', 'Driver not found.');
    }

    public function test_admin_can_update_permitted_driver_fields_only(): void
    {
        $driver = $this->createDriverWithUser('Driver', [
            'name' => 'Old Name',
            'phone' => '9000000001',
            'email' => 'old@example.com',
            'password' => Hash::make('Original@123'),
        ], [
            'driver_code' => 'DRV001',
            'license_number' => 'LIC-001',
            'experience_years' => 2,
            'availability_status' => 'Available',
        ]);
        $user = $driver->user;

        $this->actingAsRole('Admin');

        $this->putJson('/api/v1/admin/drivers/' . $driver->id, [
            'name' => 'New Name',
            'phone' => '9000000002',
            'email' => 'new@example.com',
            'status' => 'assigned',
            'driver_code' => 'DRV001',
            'license_number' => 'LIC-001',
            'experience_years' => 7,
            'license_expiry' => now()->addYears(2)->format('Y-m-d'),
            // Fields that must never be modified through this endpoint.
            'password' => 'Hacked@123',
            'user_id' => 9999,
            'roles' => ['Admin'],
            'user_status' => 'Inactive',
        ])->assertOk()
            ->assertJsonPath('message', 'Driver updated successfully.')
            ->assertJsonPath('data.name', 'New Name')
            ->assertJsonPath('data.phone', '9000000002')
            ->assertJsonPath('data.email', 'new@example.com')
            ->assertJsonPath('data.status', 'Assigned')
            ->assertJsonPath('data.driver_code', 'DRV001')
            ->assertJsonPath('data.experience_years', 7);

        $user->refresh();
        $driver->refresh();

        $this->assertSame('New Name', $user->name);
        $this->assertSame('9000000002', $user->phone);
        $this->assertSame('new@example.com', $user->email);
        $this->assertSame('Active', $user->status);
        $this->assertTrue(Hash::check('Original@123', $user->password));
        $this->assertFalse(Hash::check('Hacked@123', $user->password));
        $this->assertTrue($user->roles()->where('name', 'Driver')->exists());
        $this->assertFalse($user->roles()->where('name', 'Admin')->exists());
        $this->assertSame('Assigned', $driver->availability_status);
        $this->assertSame(7, $driver->experience_years);
    }

    public function test_driver_update_uniqueness_ignores_current_driver_and_rejects_duplicates(): void
    {
        $driver = $this->createDriverWithUser('Driver', ['email' => 'one@example.com'], [
            'driver_code' => 'DRV001',
            'license_number' => 'LIC-001',
        ]);
        $this->createDriverWithUser('Driver', ['email' => 'two@example.com'], [
            'driver_code' => 'DRV002',
            'license_number' => 'LIC-002',
        ]);

        $this->actingAsRole('Admin');

        // Keeping own unique values is allowed.
        $this->putJson('/api/v1/admin/drivers/' . $driver->id, [
            'email' => 'one@example.com',
            'driver_code' => 'DRV001',
            'license_number' => 'LIC-001',
        ])->assertOk();

        // Taking another driver's values is rejected.
        $this->putJson('/api/v1/admin/drivers/' . $driver->id, [
            'email' => 'two@example.com',
            'driver_code' => 'DRV002',
            'license_number' => 'LIC-002',
        ])->assertStatus(422)
            ->assertJsonStructure([
                'errors' => ['email', 'driver_code', 'license_number'],
            ]);

        $this->putJson('/api/v1/admin/drivers/99999', ['name' => 'Nobody'])
            ->assertNotFound();
    }

    public function test_admin_can_delete_driver_without_trips(): void
    {
        $driver = $this->createDriverWithUser('Driver');
        $userId = $driver->user_id;
        $this->actingAsRole('Admin');

        $this->deleteJson('/api/v1/admin/drivers/' . $driver->id)
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Driver deleted successfully.');

        $this->assertDatabaseMissing('drivers', ['id' => $driver->id]);
        $this->assertDatabaseMissing('users', ['id' => $userId]);
        $this->assertDatabaseMissing('user_roles', ['user_id' => $userId]);
    }

    public function test_driver_with_existing_trips_cannot_be_deleted(): void
    {
        $driver = $this->createDriverWithUser('Driver', ['name' => 'Kiran Reddy'], [
            'driver_code' => 'DRV001',
        ]);
        $this->createTripForDriver($driver);
        $this->actingAsRole('Admin');

        $this->deleteJson('/api/v1/admin/drivers/' . $driver->id)
            ->assertStatus(409)
            ->assertJsonPath('success', false)
            ->assertJsonPath(
                'message',
                'Driver cannot be deleted because they have existing trip records. Set status to Inactive instead.'
            );

        $this->assertDatabaseHas('drivers', ['id' => $driver->id]);
        $this->assertDatabaseHas('users', ['id' => $driver->user_id]);
    }

    public function test_non_admin_cannot_manage_drivers(): void
    {
        $driver = $this->createDriverWithUser('Driver');

        foreach (['Employee', 'Driver'] as $role) {
            $this->actingAsRole($role);

            $this->getJson('/api/v1/admin/drivers')->assertForbidden();
            $this->postJson('/api/v1/admin/drivers', $this->validDriverPayload())
                ->assertForbidden();
            $this->getJson('/api/v1/admin/drivers/' . $driver->id)->assertForbidden();
            $this->putJson('/api/v1/admin/drivers/' . $driver->id, ['name' => 'X'])
                ->assertForbidden();
            $this->deleteJson('/api/v1/admin/drivers/' . $driver->id)->assertForbidden();
        }
    }

    public function test_unauthenticated_user_is_rejected(): void
    {
        $this->getJson('/api/v1/admin/drivers')->assertUnauthorized();
        $this->postJson('/api/v1/admin/drivers', [])->assertUnauthorized();
    }
}
