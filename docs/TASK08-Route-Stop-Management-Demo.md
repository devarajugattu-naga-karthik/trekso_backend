# Task 08 - Route & Stop Management Demonstration

This document records the live API demonstration for route creation/editing, stop
management/arranging, validation failures, access control, and the employee route
list API. Secrets and access tokens are intentionally omitted.

## Automated verification

- Backend feature suite: `php artisan test`
  - **104 tests, 1805 assertions passed**
- Task 08 integration scenarios: `tests/Feature/Task08RouteIntegrationTest.php`
  - 10 tests covering all required scenarios
- Postman/Newman collection:
  - `postman/Task08_Route_Integration_Testing.postman_collection.json`
  - Live run: **20 requests, 0 failed, 40 assertions passed**
- Flutter app:
  - `flutter analyze` - no issues
  - `flutter test` - **130 tests passed**

## Live demonstration transcript (summary)

The demonstration ran against `php artisan serve` on `http://127.0.0.1:8000`.
The temporary demo route and stops were removed after the demonstration.

### 1. Create route - `POST /api/v1/admin/routes` -> `201 Created`

Request:

```json
{
  "route_name": "Task 08 Demo Route",
  "route_code": "RTE-T08-DEMO-<timestamp>",
  "start_location": "Vijayawada",
  "end_location": "Campus",
  "description": "Initial description",
  "estimated_duration": 45,
  "status": "active"
}
```

Response data:

```json
{
  "route_name": "Task 08 Demo Route",
  "start_location": "Vijayawada",
  "end_location": "Campus",
  "description": "Initial description",
  "estimated_duration": 45,
  "status": "Active",
  "is_active": true
}
```

### 2. Edit route - `PUT /api/v1/admin/routes/{id}` -> `200 OK`

Request:

```json
{
  "route_name": "Task 08 Demo Route (Edited)",
  "description": "Updated via edit route API",
  "estimated_duration": 50
}
```

Response data confirmed the updated name, description, and duration.

### 3. Add multiple stops - `POST /api/v1/admin/routes/{id}/stops` -> `201 Created`

Bulk request added three stops with orders `1`, `2`, `3` and pickup/drop flags:

| Order | Stop | Pickup | Drop |
|---|---|---|---|
| 1 | Task08 Demo Vijayawada Bus Stand | Yes | Yes |
| 2 | Task08 Demo Benz Circle | Yes | No |
| 3 | Task08 Demo Campus Gate | No | Yes |

### 4. Duplicate stop validation - `POST .../stops` -> `422 Unprocessable Entity`

```json
{
  "success": false,
  "message": "Validation failed.",
  "errors": {
    "stop_name": ["This stop is already attached to the route."]
  }
}
```

### 5. Duplicate stop order validation - `POST .../stops` -> `422 Unprocessable Entity`

Adding another stop with occupied `stop_order: 1`:

```json
{
  "success": false,
  "message": "Validation failed.",
  "errors": {
    "stop_order": ["The stop order has already been taken for this route."]
  }
}
```

### 6. Invalid sequence validation - `POST .../stops` -> `422 Unprocessable Entity`

Bulk request with `stop_order: 0` and another occupied order:

```json
{
  "success": false,
  "message": "Validation failed.",
  "errors": {
    "stops.0.stop_order": ["The stop order field must be at least 1."],
    "stops.1.stop_order": ["The stop order has already been taken for this route."]
  }
}
```

### 7. Arrange stops - `PUT /api/v1/admin/routes/{id}/stops/{stopId}` -> `200 OK`

Moved **Task08 Demo Campus Gate** from order `3` to `1`. The API re-sequenced the
route contiguously; `GET .../stops` returned:

| Order | Stop |
|---|---|
| 1 | Task08 Demo Campus Gate |
| 2 | Task08 Demo Vijayawada Bus Stand |
| 3 | Task08 Demo Benz Circle |

### 8. Employee route list API - `GET /api/v1/employee/routes` -> `200 OK`

```json
{
  "success": true,
  "message": "Available routes fetched successfully",
  "data": [
    {
      "route_name": "Task 08 Demo Route (Edited)",
      "status": "active",
      "stops": [
        {
          "stop_name": "Task08 Demo Campus Gate",
          "stop_order": 1,
          "is_pickup_point": false,
          "is_drop_point": true
        },
        {
          "stop_name": "Task08 Demo Vijayawada Bus Stand",
          "stop_order": 2,
          "is_pickup_point": true,
          "is_drop_point": true
        },
        {
          "stop_name": "Task08 Demo Benz Circle",
          "stop_order": 3,
          "is_pickup_point": true,
          "is_drop_point": false
        }
      ]
    }
  ]
}
```

### 9. Access control and inactive route exclusion

- Employee `GET /api/v1/admin/routes` -> `403 Forbidden` with
  `"You do not have permission to access this resource."`
- Admin `PATCH /api/v1/admin/routes/{id}/status` with `{"status":"Inactive"}` ->
  `200 OK`, `status: "Inactive"`, `is_active: false`
- Employee `GET /api/v1/employee/routes` after deactivation did **not** include
  the inactive demo route.
