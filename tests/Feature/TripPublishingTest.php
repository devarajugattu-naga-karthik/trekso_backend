<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Bus;
use App\Models\Driver;
use App\Models\Employee;
use App\Models\Role;
use App\Models\Route as BusRoute;
use App\Models\Stop;
use App\Models\Trip;
use App\Models\User;
use App\Services\SeatCapacityService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TripPublishingTest extends TestCase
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

    private function createTrip(array $overrides = []): Trip
    {
        $route = BusRoute::factory()->create(['status' => 'Active']);
        $bus = Bus::factory()->create(['capacity' => 40, 'status' => 'Active']);
        $driverUser = User::factory()->create();
        $driver = Driver::factory()->create([
            'user_id' => $driverUser->id,
            'availability_status' => 'Available',
        ]);

        $departure = now()->addWeek()->setTime(8, 0, 0);

        return Trip::factory()->create(array_merge([
            'route_id' => $route->id,
            'bus_id' => $bus->id,
            'driver_id' => $driver->id,
            'trip_date' => $departure->format('Y-m-d'),
            'departure_time' => $departure->format('Y-m-d H:i:s'),
            'estimated_arrival_time' => (clone $departure)->addHours(2)->format('Y-m-d H:i:s'),
            'status' => 'Draft',
        ], $overrides));
    }

    public function test_admin_can_create_and_publish_a_trip_via_api(): void
    {
        $this->actingAsRole('Admin');

        $route = BusRoute::factory()->create(['status' => 'Active']);
        $bus = Bus::factory()->create(['capacity' => 40, 'status' => 'Active']);
        $driverUser = User::factory()->create(['name' => 'Ramesh Kumar']);
        $driver = Driver::factory()->create([
            'user_id' => $driverUser->id,
            'availability_status' => 'Available',
        ]);
        $departure = now()->addWeek()->setTime(8, 0, 0);
        $arrival = (clone $departure)->addHours(2);

        $response = $this->postJson('/api/v1/admin/trips', [
            'route_id' => $route->id,
            'bus_id' => $bus->id,
            'driver_id' => $driver->id,
            'trip_date' => $departure->format('Y-m-d'),
            'departure_time' => $departure->format('Y-m-d H:i:s'),
            'estimated_arrival_time' => $arrival->format('Y-m-d H:i:s'),
            'status' => 'published',
        ]);

        $response->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Trip created successfully.')
            ->assertJsonPath('data.status', 'Published')
            ->assertJsonPath('data.route.route_name', $route->route_name)
            ->assertJsonPath(
                'data.bus.registration_number',
                $bus->registration_number ?? $bus->bus_number
            )
            ->assertJsonPath('data.driver.name', 'Ramesh Kumar')
            ->assertJsonPath('data.total_capacity', 40)
            ->assertJsonPath('data.occupied_seats', 0)
            ->assertJsonPath('data.available_seats', 40);

        $this->assertDatabaseHas('trips', [
            'route_id' => $route->id,
            'bus_id' => $bus->id,
            'driver_id' => $driver->id,
            'status' => 'Published',
        ]);
    }

    public function test_create_trip_validation_and_admin_only_access(): void
    {
        $payload = [
            'route_id' => 999,
            'bus_id' => 999,
            'driver_id' => 999,
            'trip_date' => now()->subDay()->format('Y-m-d'),
            'departure_time' => now()->subDay()->format('Y-m-d H:i:s'),
            'estimated_arrival_time' => now()->subDays(2)->format('Y-m-d H:i:s'),
        ];

        $this->postJson('/api/v1/admin/trips', $payload)
            ->assertStatus(401);

        foreach (['Employee', 'Driver'] as $role) {
            $this->actingAsRole($role);
            $this->postJson('/api/v1/admin/trips', $payload)
                ->assertStatus(403);
        }

        $this->actingAsRole('Admin');
        $this->postJson('/api/v1/admin/trips', $payload)
            ->assertStatus(422)
            ->assertJsonValidationErrors([
                'route_id',
                'bus_id',
                'driver_id',
                'estimated_arrival_time',
            ]);
    }

    public function test_admin_can_publish_a_valid_trip(): void
    {
        $trip = $this->createTrip();
        $this->actingAsRole('Admin');

        $this->postJson('/api/v1/admin/trips/' . $trip->id . '/publish')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Trip published successfully.')
            ->assertJsonPath('data.status', 'Published')
            ->assertJsonPath('data.total_capacity', 40)
            ->assertJsonPath('data.occupied_seats', 0)
            ->assertJsonPath('data.available_seats', 40);

        $this->assertDatabaseHas('trips', [
            'id' => $trip->id,
            'status' => 'Published',
        ]);
    }

    public function test_only_admin_can_publish_or_update_trip_status(): void
    {
        $trip = $this->createTrip();

        $this->postJson('/api/v1/admin/trips/' . $trip->id . '/publish')
            ->assertStatus(401);

        foreach (['Employee', 'Driver'] as $role) {
            $this->actingAsRole($role);

            $this->postJson('/api/v1/admin/trips/' . $trip->id . '/publish')
                ->assertStatus(403)
                ->assertJsonPath('success', false);

            $this->patchJson('/api/v1/admin/trips/' . $trip->id . '/status', [
                'status' => 'Published',
            ])->assertStatus(403)
                ->assertJsonPath('success', false);
        }

        $this->assertDatabaseHas('trips', [
            'id' => $trip->id,
            'status' => 'Draft',
        ]);
    }

    public function test_publish_rejects_inactive_route_bus_and_driver(): void
    {
        $this->actingAsRole('Admin');

        $inactiveRouteTrip = $this->createTrip();
        $inactiveRouteTrip->route->update(['status' => 'Inactive']);

        $this->postJson('/api/v1/admin/trips/' . $inactiveRouteTrip->id . '/publish')
            ->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonValidationErrors(['route_id']);

        $inactiveBusTrip = $this->createTrip();
        $inactiveBusTrip->bus->update(['status' => 'Maintenance']);

        $this->postJson('/api/v1/admin/trips/' . $inactiveBusTrip->id . '/publish')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['bus_id']);

        $inactiveDriverTrip = $this->createTrip();
        $inactiveDriverTrip->driver->update(['availability_status' => 'Inactive']);

        $this->postJson('/api/v1/admin/trips/' . $inactiveDriverTrip->id . '/publish')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['driver_id']);

        $this->assertDatabaseHas('trips', ['id' => $inactiveRouteTrip->id, 'status' => 'Draft']);
        $this->assertDatabaseHas('trips', ['id' => $inactiveBusTrip->id, 'status' => 'Draft']);
        $this->assertDatabaseHas('trips', ['id' => $inactiveDriverTrip->id, 'status' => 'Draft']);
    }

    public function test_publish_rejects_invalid_timing_and_zero_capacity(): void
    {
        $this->actingAsRole('Admin');

        $pastDeparture = now()->subDay()->setTime(8, 0, 0);
        $pastTrip = $this->createTrip([
            'trip_date' => $pastDeparture->format('Y-m-d'),
            'departure_time' => $pastDeparture->format('Y-m-d H:i:s'),
            'estimated_arrival_time' => (clone $pastDeparture)->addHour()->format('Y-m-d H:i:s'),
        ]);

        $this->postJson('/api/v1/admin/trips/' . $pastTrip->id . '/publish')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['trip_date', 'departure_time']);

        $departure = now()->addWeek()->setTime(9, 0, 0);
        $badArrivalTrip = $this->createTrip([
            'trip_date' => $departure->format('Y-m-d'),
            'departure_time' => $departure->format('Y-m-d H:i:s'),
            'estimated_arrival_time' => (clone $departure)->subHour()->format('Y-m-d H:i:s'),
        ]);

        $this->postJson('/api/v1/admin/trips/' . $badArrivalTrip->id . '/publish')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['estimated_arrival_time']);

        $zeroCapacityTrip = $this->createTrip();
        $zeroCapacityTrip->bus->update(['capacity' => 0]);

        $this->postJson('/api/v1/admin/trips/' . $zeroCapacityTrip->id . '/publish')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['total_capacity']);
    }

    public function test_status_update_can_cancel_trip_and_cancelled_trip_cannot_be_booked(): void
    {
        $trip = $this->createTrip();
        $this->actingAsRole('Admin');

        $this->patchJson('/api/v1/admin/trips/' . $trip->id . '/status', [
            'status' => 'published',
        ])->assertOk()
            ->assertJsonPath('data.status', 'Published');

        $this->patchJson('/api/v1/admin/trips/' . $trip->id . '/status', [
            'status' => 'cancelled',
        ])->assertOk()
            ->assertJsonPath('data.status', 'Cancelled');

        $this->patchJson('/api/v1/admin/trips/' . $trip->id . '/status', [
            'status' => 'Active',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['status']);

        $user = User::factory()->create();
        $employee = Employee::factory()->create(['user_id' => $user->id]);
        $pickup = Stop::factory()->create();
        $drop = Stop::factory()->create();

        try {
            app(SeatCapacityService::class)->reserveSeat($trip, [
                'employee_id' => $employee->id,
                'pickup_stop_id' => $pickup->id,
                'drop_stop_id' => $drop->id,
            ]);
            $this->fail('Cancelled trip should not accept bookings.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('trip_id', $exception->errors());
        }

        $this->assertSame(0, Booking::where('trip_id', $trip->id)->count());
    }
}
