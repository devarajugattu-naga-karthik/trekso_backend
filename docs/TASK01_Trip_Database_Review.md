# Task 01 — Existing Database and Relationships Review

Scope: `routes`, `buses`, `drivers`, `trips`, and `bookings` tables in the
`trekso_practice` (MySQL) database, checked against both the migrations and the
actual live schema (`php artisan db:table ...`).

## Relationship map

- `routes` 1 ─── * `trips` (`trips.route_id` → `routes.id`)
- `buses` 1 ─── * `trips` (`trips.bus_id` → `buses.id`)
- `drivers` 1 ─── * `trips` (`trips.driver_id` → `drivers.id`)
- `trips` 1 ─── * `bookings` (`bookings.trip_id` → `trips.id`)
- `employees` 1 ─── * `bookings` (`bookings.employee_id` → `employees.id`)
- `stops` 1 ─── * `bookings` (pickup/drop stop FKs)
- `bookings` 1 ─── 1 `boarding_records`
- `routes` * ─── * `stops` through `route_stops`
- `buses.driver_id` → `drivers.id` (nullable active bus assignment);
  `trips` keeps its own `bus_id`/`driver_id` snapshot so historical trips stay
  intact when the active bus-driver assignment changes.
- `drivers.user_id` → `users.id` (1:1).

Existing Eloquent relations already cover all of the above:
`Route::trips()`, `Bus::trips()`, `Driver::trips()`, `Trip::route()`,
`Trip::bus()`, `Trip::driver()`, `Trip::bookings()`, `Booking::trip()`, etc.

## `trips` field verification (before changes)

| Required field | Existing column | Result |
|---|---|---|
| `id` | `id` (bigint unsigned PK, auto-increment) | Present |
| `route_id` | `route_id` FK → `routes.id` | Present |
| `bus_id` | `bus_id` FK → `buses.id` | Present |
| `driver_id` | `driver_id` FK → `drivers.id` | Present |
| `trip_date` | `trip_date` (date) | Present |
| `departure_time` | `departure_time` (datetime) | Present |
| `estimated_arrival_time` | `arrival_time` (nullable datetime) | Supported under a different name |
| `total_capacity` | — | Missing |
| `available_seats` | — | Missing |
| `status` | `status` varchar(30), default `Scheduled` | Present; supports `Draft`, `Scheduled`, `Published`, `Cancelled` |

Note: `route_stops.arrival_time` and `route_stops.stop_order`/`pickup_available`/
`drop_available` are stop-level data and unrelated to `trips.arrival_time`.

## Schema changes applied

Migration: `database/migrations/2027_01_02_000000_update_trips_table_for_scheduling_fields.php`

1. Renamed `trips.arrival_time` → `trips.estimated_arrival_time` instead of
   adding a duplicate arrival-time column.
2. Added `trips.total_capacity` (unsigned int, default 0) and
   `trips.available_seats` (unsigned int, default 0).
3. Backfilled existing trips:
   - `total_capacity` from the assigned bus `buses.capacity`.
   - `available_seats` = capacity minus active (`not Cancelled/Rejected`)
     bookings. Existing data: trip 1 → 30 total / 25 available (5 confirmed
     bookings), trip 2 → 40 / 40, trip 3 → 50 / 50.
4. No duplicate foreign keys or relationships were created; the existing
   `route_id`, `bus_id`, and `driver_id` FKs are reused.
5. No status schema change was needed. Allowed values remain flexible in the
   existing `varchar(30)` column and will be enforced by validation when trip
   write endpoints are added.

Supporting updates: `Trip::$fillable`, `TripFactory`, `TripSeeder`, and
`BookingSeeder` now use `estimated_arrival_time` / capacity fields and keep
seeded seat counts in sync with seeded bookings.

Verification: migration applied to the live database; all 104 backend tests
pass (1805 assertions).
