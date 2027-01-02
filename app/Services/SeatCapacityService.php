<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\Trip;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SeatCapacityService
{
    /**
     * Calculate the seat summary from the authoritative sources:
     * the selected bus capacity and the trip's confirmed bookings.
     *
     * Saved trips.total_capacity / trips.available_seats columns are treated
     * only as a snapshot and are never used as the source of truth here.
     */
    public function calculate(Trip $trip): array
    {
        $trip->loadMissing('bus');

        $totalCapacity = max((int) ($trip->bus?->capacity ?? 0), 0);
        $occupiedSeats = $this->confirmedBookingsCount($trip);
        $availableSeats = max($totalCapacity - $occupiedSeats, 0);

        return [
            'total_capacity' => $totalCapacity,
            'occupied_seats' => $occupiedSeats,
            'available_seats' => $availableSeats,
        ];
    }

    /**
     * Refresh the saved snapshot columns on the trip.
     */
    public function syncTripCapacity(Trip $trip): array
    {
        $summary = $this->calculate($trip);

        $trip->forceFill([
            'total_capacity' => $summary['total_capacity'],
            'available_seats' => $summary['available_seats'],
        ])->save();

        return $summary;
    }

    /**
     * Cancel a booking and recalculate the trip seat capacity snapshot.
     */
    public function cancelSeat(Booking $booking): Booking
    {
        return DB::transaction(function () use ($booking) {
            $bookingTripId = Booking::query()
                ->whereKey($booking->getKey())
                ->value('trip_id');

            $trip = Trip::query()
                ->whereKey($bookingTripId)
                ->lockForUpdate()
                ->firstOrFail();

            $lockedBooking = Booking::query()
                ->whereKey($booking->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if (strtolower((string) $lockedBooking->status) !== 'cancelled') {
                $lockedBooking->update(['status' => Booking::STATUS_CANCELLED]);
            }

            $this->syncTripCapacity($trip);

            return $lockedBooking->fresh();
        });
    }

    /**
     * Create a confirmed booking only if a seat is available.
     *
     * The trip row is locked inside a transaction so concurrent requests for
     * the same trip are serialized and cannot both take the last seat.
     */
    public function reserveSeat(Trip $trip, array $attributes): Booking
    {
        return DB::transaction(function () use ($trip, $attributes) {
            $lockedTrip = Trip::query()
                ->whereKey($trip->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $status = strtolower((string) $lockedTrip->status);
            if (in_array($status, ['cancelled', 'completed'], true)) {
                throw ValidationException::withMessages([
                    'trip_id' => ['This trip is not available for booking.'],
                ]);
            }

            $summary = $this->calculate($lockedTrip);

            if ($summary['available_seats'] < 1) {
                throw ValidationException::withMessages([
                    'trip_id' => ['No seats are available for this trip.'],
                ]);
            }

            $booking = Booking::create([
                'employee_id' => $attributes['employee_id'],
                'trip_id' => $lockedTrip->id,
                'pickup_stop_id' => $attributes['pickup_stop_id'],
                'drop_stop_id' => $attributes['drop_stop_id'],
                'booking_date' => $attributes['booking_date'] ?? now(),
                'status' => Booking::STATUS_CONFIRMED,
            ]);

            $this->syncTripCapacity($lockedTrip);

            return $booking;
        });
    }

    private function confirmedBookingsCount(Trip $trip): int
    {
        if (array_key_exists('confirmed_bookings_count', $trip->getAttributes())) {
            return max((int) $trip->getAttribute('confirmed_bookings_count'), 0);
        }

        return $trip->bookings()->confirmed()->count();
    }
}
