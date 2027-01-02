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
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * TASK 07: End-to-end trip scheduling and seat capacity test scenarios.
 */
class TripSchedulingIntegrationTest extends TestCase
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

    /**
     * @return array{0: BusRoute, 1: Bus, 2: Driver}
     */
    private function createActiveResources(int $capacity = 40): array
    {
        $route = BusRoute::factory()->create(['status' => 'Active']);
        $bus = Bus::factory()->create(['capacity' => $capacity, 'status' => 'Active']);
        $driverUser = User::factory()->create(['name' => 'Ramesh Kumar']);
        $driver = Driver::factory()->create([
            'user_id' => $driverUser->id,
            'availability_status' => 'Available',
        ]);

        return [$route, $bus, $driver];
    }

    private function departureAt(int $hour = 8): Carbon
    {
        return now()->addDays(10)->setTime($hour, 0, 0);
    }

    private function tripPayload(
        BusRoute $route,
        Bus $bus,
        Driver $driver,
        Carbon $departure,
        array $overrides = []
    ): array {
        $arrival = (clone $departure)->addHours(2);

        return array_merge([
            'route_id' => $route->id,
            'bus_id' => $bus->id,
            'driver_id' => $driver->id,
            'trip_date' => $departure->format('Y-m-d'),
            'departure_time' => $departure->format('Y-m-d H:i:s'),
            'estimated_arrival_time' => $arrival->format('Y-m-d H:i:s'),
            'status' => 'draft',
        ], $overrides);
    }

    /**
     * @return array{0: Employee, 1: Stop, 2: Stop}
     */
    private function createBookingReferences(): array
    {
        $user = User::factory()->create();
        $employee = Employee::factory()->create(['user_id' => $user->id]);
        $pickup = Stop::factory()->create();
        $drop = Stop::factory()->create();

        return [$employee, $pickup, $drop];
    }

    public function test_1_create_trip_with_valid_route_bus_and_driver(): void
    {
        $this->actingAsRole('Admin');
        [$route, $bus, $driver] = $this->createActiveResources(40);

        $this->postJson(
            '/api/v1/admin/trips',
            $this->tripPayload($route, $bus, $driver, $this->departureAt(), [
                'status' => 'published',
            ])
        )
            ->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.status', 'Published')
            ->assertJsonPath('data.route.route_name', $route->route_name)
            ->assertJsonPath('data.driver.name', 'Ramesh Kumar')
            ->assertJsonPath('data.total_capacity', 40)
            ->assertJsonPath('data.occupied_seats', 0)
            ->assertJsonPath('data.available_seats', 40);
    }

    public function test_2_3_4_reject_inactive_route_bus_and_driver_on_create(): void
    {
        $this->actingAsRole('Admin');

        [$route, $bus, $driver] = $this->createActiveResources();
        $route->update(['status' => 'Inactive']);
        $this->postJson(
            '/api/v1/admin/trips',
            $this->tripPayload($route, $bus, $driver, $this->departureAt())
        )->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonValidationErrors(['route_id']);

        [$route, $bus, $driver] = $this->createActiveResources();
        $bus->update(['status' => 'Maintenance']);
        $this->postJson(
            '/api/v1/admin/trips',
            $this->tripPayload($route, $bus, $driver, $this->departureAt())
        )->assertStatus(422)
            ->assertJsonValidationErrors(['bus_id']);

        [$route, $bus, $driver] = $this->createActiveResources();
        $driver->update(['availability_status' => 'Inactive']);
        $this->postJson(
            '/api/v1/admin/trips',
            $this->tripPayload($route, $bus, $driver, $this->departureAt())
        )->assertStatus(422)
            ->assertJsonValidationErrors(['driver_id']);

        $this->assertSame(0, Trip::count());
    }

    public function test_5_reject_arrival_time_earlier_than_departure(): void
    {
        $this->actingAsRole('Admin');
        [$route, $bus, $driver] = $this->createActiveResources();
        $departure = $this->departureAt(10);

        $this->postJson(
            '/api/v1/admin/trips',
            $this->tripPayload($route, $bus, $driver, $departure, [
                'estimated_arrival_time' => (clone $departure)
                    ->subHour()
                    ->format('Y-m-d H:i:s'),
            ])
        )->assertStatus(422)
            ->assertJsonValidationErrors(['estimated_arrival_time']);

        $this->assertSame(0, Trip::count());
    }

    public function test_6_reject_same_bus_on_overlapping_trips_but_allow_adjacent(): void
    {
        $this->actingAsRole('Admin');
        [$route, $bus, $driver] = $this->createActiveResources();
        $departure = $this->departureAt(8);

        $this->postJson(
            '/api/v1/admin/trips',
            $this->tripPayload($route, $bus, $driver, $departure)
        )->assertCreated();

        // Overlapping 09:00 - 11:00 while existing trip is 08:00 - 10:00.
        $overlapDeparture = (clone $departure)->setTime(9, 0, 0);
        $this->postJson(
            '/api/v1/admin/trips',
            $this->tripPayload($route, $bus, $driver, $overlapDeparture)
        )->assertStatus(422)
            ->assertJsonValidationErrors(['bus_id']);

        // Adjacent 10:00 - 12:00 starts exactly when the first trip arrives.
        $adjacentDeparture = (clone $departure)->setTime(10, 0, 0);
        $this->postJson(
            '/api/v1/admin/trips',
            $this->tripPayload($route, $bus, $driver, $adjacentDeparture)
        )->assertCreated();

        $this->assertSame(2, Trip::count());
    }

    public function test_7_reject_same_driver_on_overlapping_trips(): void
    {
        $this->actingAsRole('Admin');
        [$routeA, $busA, $driver] = $this->createActiveResources();
        [$routeB, $busB] = $this->createActiveResources();
        $departure = $this->departureAt(8);

        $this->postJson(
            '/api/v1/admin/trips',
            $this->tripPayload($routeA, $busA, $driver, $departure)
        )->assertCreated();

        $this->postJson(
            '/api/v1/admin/trips',
            $this->tripPayload(
                $routeB,
                $busB,
                $driver,
                (clone $departure)->setTime(9, 0, 0)
            )
        )->assertStatus(422)
            ->assertJsonValidationErrors(['driver_id']);

        $this->assertSame(1, Trip::count());
    }

    public function test_8_verify_total_bus_capacity_is_returned(): void
    {
        $this->actingAsRole('Admin');
        [$route, $bus, $driver] = $this->createActiveResources(45);

        $response = $this->postJson(
            '/api/v1/admin/trips',
            $this->tripPayload($route, $bus, $driver, $this->departureAt())
        )->assertCreated()
            ->assertJsonPath('data.total_capacity', 45)
            ->assertJsonPath('data.available_seats', 45);

        $tripId = $response->json('data.id');

        $this->getJson('/api/v1/admin/trips/' . $tripId)
            ->assertOk()
            ->assertJsonPath('data.total_capacity', 45)
            ->assertJsonPath('data.occupied_seats', 0)
            ->assertJsonPath('data.available_seats', 45);
    }

    public function test_9_10_booking_and_cancellation_recalculate_available_seats(): void
    {
        $this->actingAsRole('Admin');
        [$route, $bus, $driver] = $this->createActiveResources(40);
        [$employee, $pickup, $drop] = $this->createBookingReferences();

        $tripResponse = $this->postJson(
            '/api/v1/admin/trips',
            $this->tripPayload($route, $bus, $driver, $this->departureAt(), [
                'status' => 'published',
            ])
        )->assertCreated();
        $tripId = $tripResponse->json('data.id');

        $bookingIds = [];
        for ($i = 1; $i <= 3; $i++) {
            $bookingResponse = $this->postJson('/api/v1/admin/bookings', [
                'employee_id' => $employee->id,
                'trip_id' => $tripId,
                'pickup_stop_id' => $pickup->id,
                'drop_stop_id' => $drop->id,
            ])->assertCreated()
                ->assertJsonPath('success', true)
                ->assertJsonPath('data.booking.status', Booking::STATUS_CONFIRMED)
                ->assertJsonPath('data.trip.total_capacity', 40)
                ->assertJsonPath('data.trip.occupied_seats', $i)
                ->assertJsonPath('data.trip.available_seats', 40 - $i);

            $bookingIds[] = $bookingResponse->json('data.booking.id');
        }

        $this->getJson('/api/v1/admin/trips/' . $tripId)
            ->assertOk()
            ->assertJsonPath('data.total_capacity', 40)
            ->assertJsonPath('data.occupied_seats', 3)
            ->assertJsonPath('data.available_seats', 37);

        $this->patchJson('/api/v1/admin/bookings/' . $bookingIds[0] . '/cancel')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.booking.status', Booking::STATUS_CANCELLED)
            ->assertJsonPath('data.trip.total_capacity', 40)
            ->assertJsonPath('data.trip.occupied_seats', 2)
            ->assertJsonPath('data.trip.available_seats', 38);

        $this->getJson('/api/v1/admin/trips/' . $tripId)
            ->assertOk()
            ->assertJsonPath('data.occupied_seats', 2)
            ->assertJsonPath('data.available_seats', 38);

        // Cancelling again is idempotent and does not change seat totals.
        $this->patchJson('/api/v1/admin/bookings/' . $bookingIds[0] . '/cancel')
            ->assertOk()
            ->assertJsonPath('data.booking.status', Booking::STATUS_CANCELLED)
            ->assertJsonPath('data.trip.occupied_seats', 2)
            ->assertJsonPath('data.trip.available_seats', 38);
    }

    public function test_11_publishing_trip_with_invalid_information_is_rejected(): void
    {
        $this->actingAsRole('Admin');
        [$route, $bus, $driver] = $this->createActiveResources(40);

        $response = $this->postJson(
            '/api/v1/admin/trips',
            $this->tripPayload($route, $bus, $driver, $this->departureAt())
        )->assertCreated();

        $trip = Trip::findOrFail($response->json('data.id'));
        $trip->route->update(['status' => 'Inactive']);
        $trip->bus->update(['status' => 'Maintenance']);

        $past = now()->subDay()->setTime(8, 0, 0);
        $trip->update([
            'trip_date' => $past->format('Y-m-d'),
            'departure_time' => $past->format('Y-m-d H:i:s'),
            'estimated_arrival_time' => (clone $past)->subHour()->format('Y-m-d H:i:s'),
        ]);

        $this->postJson('/api/v1/admin/trips/' . $trip->id . '/publish')
            ->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonValidationErrors([
                'route_id',
                'bus_id',
                'trip_date',
                'departure_time',
                'estimated_arrival_time',
            ]);

        $this->assertDatabaseHas('trips', [
            'id' => $trip->id,
            'status' => 'Draft',
        ]);
    }

    public function test_publishing_rejects_overlapping_draft_and_booking_endpoints_are_admin_only(): void
    {
        $this->actingAsRole('Admin');
        [$route, $bus, $driver] = $this->createActiveResources();
        $departure = $this->departureAt(8);

        $first = $this->postJson(
            '/api/v1/admin/trips',
            $this->tripPayload($route, $bus, $driver, $departure, [
                'status' => 'published',
            ])
        )->assertCreated();

        // Simulate a legacy draft inserted directly into the database.
        $overlappingDraft = Trip::factory()->create([
            'route_id' => $route->id,
            'bus_id' => $bus->id,
            'driver_id' => $driver->id,
            'trip_date' => $departure->format('Y-m-d'),
            'departure_time' => (clone $departure)->setTime(9, 0, 0)->format('Y-m-d H:i:s'),
            'estimated_arrival_time' => (clone $departure)->setTime(11, 0, 0)->format('Y-m-d H:i:s'),
            'status' => 'Draft',
        ]);

        $this->postJson('/api/v1/admin/trips/' . $overlappingDraft->id . '/publish')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['bus_id', 'driver_id']);

        $this->assertDatabaseHas('trips', [
            'id' => $overlappingDraft->id,
            'status' => 'Draft',
        ]);

        [$employee, $pickup, $drop] = $this->createBookingReferences();
        $this->actingAsRole('Employee');
        $this->postJson('/api/v1/admin/bookings', [
            'employee_id' => $employee->id,
            'trip_id' => $first->json('data.id'),
            'pickup_stop_id' => $pickup->id,
            'drop_stop_id' => $drop->id,
        ])->assertStatus(403);
    }

    public function test_12_published_trip_details_contain_fields_used_by_flutter(): void
    {
        $this->actingAsRole('Admin');
        [$route, $bus, $driver] = $this->createActiveResources(40);
        $driver->user->update(['name' => 'Ramesh Kumar']);
        $departure = $this->departureAt(8);

        $response = $this->postJson(
            '/api/v1/admin/trips',
            $this->tripPayload($route, $bus, $driver, $departure, [
                'status' => 'published',
            ])
        )->assertCreated();
        $tripId = $response->json('data.id');

        $this->getJson('/api/v1/admin/trips/' . $tripId)
            ->assertOk()
            ->assertJsonPath('data.status', 'Published')
            ->assertJsonPath('data.route.route_name', $route->route_name)
            ->assertJsonPath('data.bus.registration_number', $bus->bus_number)
            ->assertJsonPath('data.driver.name', 'Ramesh Kumar')
            ->assertJsonPath('data.trip_date', $departure->format('Y-m-d'))
            ->assertJsonPath('data.departure_time', $departure->format('Y-m-d H:i:s'))
            ->assertJsonPath(
                'data.estimated_arrival_time',
                (clone $departure)->addHours(2)->format('Y-m-d H:i:s')
            )
            ->assertJsonPath('data.total_capacity', 40)
            ->assertJsonPath('data.occupied_seats', 0)
            ->assertJsonPath('data.available_seats', 40);
    }
}
