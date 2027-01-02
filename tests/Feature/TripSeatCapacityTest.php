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

class TripSeatCapacityTest extends TestCase
{
    use RefreshDatabase;

    private ?Employee $employee = null;
    private ?Stop $pickupStop = null;
    private ?Stop $dropStop = null;

    private function actingAsRole(string $roleName): User
    {
        $role = Role::firstOrCreate(['name' => $roleName]);
        $user = User::factory()->create();
        $user->roles()->attach($role->id);

        Sanctum::actingAs($user->fresh());

        return $user;
    }

    private function createTrip(int $capacity, array $overrides = []): Trip
    {
        $route = BusRoute::factory()->create();
        $bus = Bus::factory()->create(['capacity' => $capacity]);
        $driverUser = User::factory()->create();
        $driver = Driver::factory()->create(['user_id' => $driverUser->id]);

        return Trip::factory()->create(array_merge([
            'route_id' => $route->id,
            'bus_id' => $bus->id,
            'driver_id' => $driver->id,
            'trip_date' => now()->addWeek()->format('Y-m-d'),
            'departure_time' => now()->addWeek()->format('Y-m-d H:i:s'),
        ], $overrides));
    }

    private function ensureBookingReferences(): void
    {
        if ($this->employee !== null) {
            return;
        }

        $user = User::factory()->create();
        $this->employee = Employee::factory()->create(['user_id' => $user->id]);
        $this->pickupStop = Stop::factory()->create();
        $this->dropStop = Stop::factory()->create();
    }

    private function bookingPayload(): array
    {
        $this->ensureBookingReferences();

        return [
            'employee_id' => $this->employee->id,
            'pickup_stop_id' => $this->pickupStop->id,
            'drop_stop_id' => $this->dropStop->id,
        ];
    }

    private function createBooking(Trip $trip, string $status): Booking
    {
        $this->ensureBookingReferences();

        return Booking::create(array_merge($this->bookingPayload(), [
            'trip_id' => $trip->id,
            'booking_date' => now(),
            'status' => $status,
        ]));
    }

    public function test_trip_api_returns_calculated_capacity_and_ignores_stale_saved_values(): void
    {
        $trip = $this->createTrip(40, [
            'total_capacity' => 999,
            'available_seats' => 999,
        ]);

        // Clearly identified test booking records:
        // 25 Confirmed, 5 Cancelled and 3 Pending.
        for ($i = 0; $i < 25; $i++) {
            $this->createBooking($trip, Booking::STATUS_CONFIRMED);
        }
        for ($i = 0; $i < 5; $i++) {
            $this->createBooking($trip, Booking::STATUS_CANCELLED);
        }
        for ($i = 0; $i < 3; $i++) {
            $this->createBooking($trip, 'Pending');
        }

        $this->actingAsRole('Employee');

        $this->getJson('/api/v1/trips')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.0.total_capacity', 40)
            ->assertJsonPath('data.0.occupied_seats', 25)
            ->assertJsonPath('data.0.available_seats', 15);

        $this->getJson('/api/v1/trips/' . $trip->id)
            ->assertOk()
            ->assertJsonPath('data.total_capacity', 40)
            ->assertJsonPath('data.occupied_seats', 25)
            ->assertJsonPath('data.available_seats', 15);
    }

    public function test_available_seats_never_becomes_negative(): void
    {
        $trip = $this->createTrip(5);

        for ($i = 0; $i < 7; $i++) {
            $this->createBooking($trip, Booking::STATUS_CONFIRMED);
        }

        $summary = app(SeatCapacityService::class)->calculate($trip);

        $this->assertSame(5, $summary['total_capacity']);
        $this->assertSame(7, $summary['occupied_seats']);
        $this->assertSame(0, $summary['available_seats']);
    }

    public function test_reserve_seat_blocks_booking_when_capacity_is_full(): void
    {
        $trip = $this->createTrip(2);
        $payload = $this->bookingPayload();

        $this->createBooking($trip, Booking::STATUS_CONFIRMED);

        app(SeatCapacityService::class)->reserveSeat($trip, $payload);

        $this->assertSame(2, Booking::where('trip_id', $trip->id)->confirmed()->count());
        $this->assertDatabaseHas('trips', [
            'id' => $trip->id,
            'total_capacity' => 2,
            'available_seats' => 0,
        ]);

        try {
            app(SeatCapacityService::class)->reserveSeat($trip, $payload);
            $this->fail('Booking should have been rejected when no seats are available.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('trip_id', $exception->errors());
        }

        $this->assertSame(2, Booking::where('trip_id', $trip->id)->confirmed()->count());
        $this->assertDatabaseHas('trips', [
            'id' => $trip->id,
            'available_seats' => 0,
        ]);
    }
}
