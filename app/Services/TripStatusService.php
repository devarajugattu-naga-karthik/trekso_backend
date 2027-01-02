<?php

namespace App\Services;

use App\Models\Trip;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

class TripStatusService
{
    /**
     * Scheduled is kept for backward compatibility with existing trip records.
     */
    public const ALLOWED_STATUSES = [
        'Draft',
        'Scheduled',
        'Published',
        'Cancelled',
        'Completed',
    ];

    public function normalizeStatus(string $status): string
    {
        return ucfirst(strtolower(trim($status)));
    }

    public function updateStatus(Trip $trip, string $status): Trip
    {
        $normalized = $this->normalizeStatus($status);

        if ($normalized === 'Published') {
            $this->assertPublishable($trip);
        }

        $trip->update(['status' => $normalized]);

        if ($normalized === 'Published') {
            app(SeatCapacityService::class)->syncTripCapacity($trip->fresh());
        }

        return $trip->fresh();
    }

    public function publish(Trip $trip): Trip
    {
        return $this->updateStatus($trip, 'Published');
    }

    /**
     * Validate that a trip can be scheduled (Draft or directly Published).
     */
    public function assertSchedulable(Trip $trip): void
    {
        $errors = $this->schedulingErrors($trip);

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /**
     * Validate that a trip is ready for publishing, including timing in the
     * future and conflicts with other scheduled trips for the bus and driver.
     */
    public function assertPublishable(Trip $trip): void
    {
        $errors = $this->schedulingErrors($trip);

        $today = Carbon::today();
        $tripDate = $trip->trip_date ? Carbon::parse($trip->trip_date) : null;
        $departure = $trip->departure_time ? Carbon::parse($trip->departure_time) : null;

        if ($tripDate && $tripDate->lt($today)) {
            $errors['trip_date'][] = 'Trip date cannot be in the past.';
        }

        if ($departure && $departure->lte(now())) {
            $errors['departure_time'][] = 'Departure time must be in the future.';
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    private function schedulingErrors(Trip $trip): array
    {
        $trip->loadMissing(['route', 'bus', 'driver']);

        $errors = [];

        if (!$trip->route) {
            $errors['route_id'][] = 'A valid route is required.';
        } elseif (strtolower((string) $trip->route->status) !== 'active') {
            $errors['route_id'][] = 'The selected route must be active.';
        }

        if (!$trip->bus) {
            $errors['bus_id'][] = 'A valid bus is required.';
        } else {
            if (strtolower((string) $trip->bus->status) !== 'active') {
                $errors['bus_id'][] = 'The selected bus must be active.';
            }

            if ((int) $trip->bus->capacity <= 0) {
                $errors['total_capacity'][] = 'Bus capacity must be greater than zero.';
            }
        }

        if (!$trip->driver) {
            $errors['driver_id'][] = 'A valid driver is required.';
        } elseif (!in_array(strtolower((string) $trip->driver->availability_status), ['available', 'assigned'], true)) {
            $errors['driver_id'][] = 'The selected driver must be active.';
        }

        $tripDate = $trip->trip_date ? Carbon::parse($trip->trip_date) : null;
        $departure = $trip->departure_time ? Carbon::parse($trip->departure_time) : null;
        $arrival = $trip->estimated_arrival_time ? Carbon::parse($trip->estimated_arrival_time) : null;

        if (!$tripDate) {
            $errors['trip_date'][] = 'A valid trip date is required.';
        }

        if (!$departure) {
            $errors['departure_time'][] = 'A valid departure time is required.';
        } elseif ($tripDate && $departure->toDateString() !== $tripDate->toDateString()) {
            $errors['departure_time'][] = 'Departure time must match the trip date.';
        }

        if (!$arrival) {
            $errors['estimated_arrival_time'][] = 'A valid estimated arrival time is required.';
        } elseif ($departure && $arrival->lte($departure)) {
            $errors['estimated_arrival_time'][] = 'Estimated arrival time must be after departure time.';
        }

        if ($trip->bus_id && $this->hasOverlappingTrip($trip, 'bus_id', $trip->bus_id)) {
            $errors['bus_id'][] = 'The selected bus is already assigned to an overlapping trip.';
        }

        if ($trip->driver_id && $this->hasOverlappingTrip($trip, 'driver_id', $trip->driver_id)) {
            $errors['driver_id'][] = 'The selected driver is already assigned to an overlapping trip.';
        }

        return $errors;
    }

    private function hasOverlappingTrip(Trip $trip, string $column, int $resourceId): bool
    {
        if (!$trip->departure_time || !$trip->estimated_arrival_time) {
            return false;
        }

        $departure = Carbon::parse($trip->departure_time);
        $arrival = Carbon::parse($trip->estimated_arrival_time);

        if ($arrival->lte($departure)) {
            return false;
        }

        $query = Trip::query()
            ->where($column, $resourceId)
            ->whereRaw('LOWER(status) NOT IN (?, ?)', ['cancelled', 'completed'])
            ->where('departure_time', '<', $arrival->format('Y-m-d H:i:s'))
            ->where(function (Builder $query) use ($departure) {
                $query->where('estimated_arrival_time', '>', $departure->format('Y-m-d H:i:s'))
                    ->orWhere(function (Builder $query) use ($departure) {
                        $query->whereNull('estimated_arrival_time')
                            ->where('departure_time', '>', $departure->format('Y-m-d H:i:s'));
                    });
            });

        if ($trip->exists) {
            $query->where('id', '!=', $trip->getKey());
        }

        return $query->exists();
    }
}
