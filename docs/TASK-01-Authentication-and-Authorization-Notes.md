# TASK 01 — Authentication & Authorization (Notes)

Owner: Backend Developer | Project: Trekso Backend (Laravel 13 + Sanctum)

## 1. Authentication — "Who are you?"
Verifies a user's identity using credentials (email + password) or a credential token. In this project the identity lives in the `users` table (`database/migrations/0001_01_01_000000_create_users_table.php`) and is represented by `App\Models\User`.

**Project example:** A user logs in with `email` and `password`; the app looks up the `User` and verifies the password with `Hash::check()`. `GET /api/user` in `routes/api.php` is already wrapped in `auth:sanctum`, so only an authenticated user gets their user object back; otherwise the API returns `401 Unauthorized` (JSON rendered by `bootstrap/app.php`).

## 2. Authorization — "What are you allowed to do?"
Runs **after** authentication and decides whether the identified user may perform an action or reach a route. Failure returns `403 Forbidden`.

**Project example:** `roles` (`Admin`, `Employee`, `Driver` in `RoleSeeder`) + `user_roles` pivot (`User::roles()` in `app/Models/User.php`) define who can access which endpoint. An `Employee` must not reach driver-only or admin-only endpoints. Note: `/api/v1/*` routes in `routes/api.php` are currently public — auth and role checks are to be added in the upcoming implementation tasks.

## 3. Authentication vs. Authorization

| | Authentication | Authorization |
|---|---|---|
| Question | Who is the user? | What can the user access? |
| Order | First | Second (needs an authenticated user) |
| Evidence | Password, bearer token, session cookie | Role, permission, policy |
| Project example | Login with `employee1@example.test` + password → Sanctum token | `Employee` role allowed on `/api/v1/employees`, denied on admin-only routes |
| Failure code | `401 Unauthorized` | `403 Forbidden` |

## 4. Password Hashing
Password hashing is a **one-way, salted** transformation (bcrypt/Argon2 via Laravel's `Hash` facade) so plaintext passwords are never stored. Login compares the submitted plaintext with `Hash::check($plain, $user->password)`; hashes cannot be reversed.

**Project examples:**
- `app/Http/Controllers/Api/V1/EmployeeController.php:69` → `Hash::make($validated['password'])` when creating an employee's `User`.
- `database/seeders/UserSeeder.php:31` → `Hash::make('TreksoDev@2026!')` for all seeded accounts.
- `.env` sets `BCRYPT_ROUNDS=12`; `users.password` is `string(255)` to hold the hash.
- Note: `app/Models/User.php` has no `'password' => 'hashed'` cast, so every code path creating/updating a password must hash explicitly.

## 5. Token-Based Authentication (Sanctum)
`laravel/sanctum` is already in `composer.json`. A client sends `Authorization: Bearer <plain-text-token>`; Sanctum stores only a SHA-256 hash of the token in `personal_access_tokens`, finds the associated user, and attaches it to the request. This is stateless and suited to mobile apps, Postman, and third-party API clients; tokens can be scoped and revoked (`$user->currentAccessToken()->delete()`).

**Project examples:**
- `routes/api.php:36` → `Route::get('/user', ...)->middleware('auth:sanctum')`.
- `config/sanctum.php` → `guard` = `['web']`, `stateful` domains, `expiration` = `null`.
- Upcoming login flow: `$user->createToken('trekso-api')->plainTextToken`. This requires `User` to extend `Illuminate\Foundation\Auth\User` (`Authenticatable`) and use `Laravel\Sanctum\HasApiTokens` — neither is present yet.

## 6. Session-Based Authentication
The server keeps session state (here `SESSION_DRIVER=database` in `.env`) and sends a session ID cookie to the browser; subsequent requests carry that cookie. Web routes use CSRF protection (`ValidateCsrfToken` in `bootstrap/app.php` / `config/sanctum.php`). Sanctum also supports first-party SPA cookie auth for the domains listed in `stateful`.

| Token (Sanctum bearer) | Session (cookie) |
|---|---|
| Stateless on client; token in `Authorization` header | Stateful; session cookie |
| No CSRF token needed | CSRF protection required |
| Best for API/mobile/Postman | Best for server-rendered web / first-party SPA |

## 7. Middleware in Laravel
Middleware is a request filter that runs **before** a route/controller (and can also modify the response). Registered in `bootstrap/app.php ->withMiddleware(...)`; applied to routes via `->middleware('auth:sanctum')` or route groups.

**Project examples / intended usage:**
```php
// routes/api.php (already present)
Route::get('/user', fn (Request $request) => $request->user())
    ->middleware('auth:sanctum');

// Upcoming protection pattern (role middleware not yet created)
Route::middleware(['auth:sanctum'])->prefix('v1')->group(function () {
    Route::get('/employees', [EmployeeController::class, 'index'])->middleware('role:Admin,Employee');
    Route::post('/employees', [EmployeeController::class, 'store'])->middleware('role:Admin');
});
```
`bootstrap/app.php` also shows middleware's response side: API exceptions (`401`, `403`, `404`, `422`) are converted to the JSON shape from `App\Http\Responses\ApiResponse`.

## 8. Role-Based Access Control (RBAC)
Access is granted according to the role(s) assigned to a user, rather than per user. The project already has the RBAC schema:
- `roles` table (`RoleSeeder` creates `Admin`, `Employee`, `Driver`)
- `user_roles` pivot table (`User::roles()` = `belongsToMany(Role::class, 'user_roles')`, `Role::users()`)
- `UserSeeder` assigns roles with `$user->roles()->syncWithoutDetaching([$role->id])`.

**Practical example (mapped to seeded data):**

| Task persona | Seeded project user | Role |
|---|---|---|
| Rahul (Employee) | `Ravi Kumar` — `employee1@example.test` | `Employee` |
| Arjun (Driver) | `Kiran Reddy` — `driver1@example.test` (note: seeded `Arjun Patel` has the `Employee` role) | `Driver` |
| Admin User | `Admin User` — `admin@example.test` | `Admin` |

All three authenticate successfully and receive tokens, but authorization differs:

| Endpoint (proposed access matrix) | Admin | Employee | Driver |
|---|---|---|---|
| `GET /api/v1/employees`, `GET /api/v1/buses`, `GET /api/v1/trips` | Yes | Yes | Yes |
| `POST /api/v1/employees` | Yes | No (`403`) | No (`403`) |
| Driver-only endpoints (e.g. assigned trips / boarding) | Yes | No (`403`) | Yes |
| Admin-only endpoints (e.g. user/role management) | Yes | No (`403`) | No (`403`) |

Enforcement can be a custom `role` middleware (e.g. `role:Admin`) checking `$request->user()->roles->contains('name', 'Admin')`, or Laravel Gates/Policies. This matrix is the target design; none of these `/api/v1/*` restrictions are enforced yet.

## 9. Permission-Based Access Control
A finer-grained model where each user/role holds explicit permissions such as `employee.create`, `trip.view`, `boarding.record`. Roles act as bundles of permissions; Laravel implements this with Gates/Policies (`Gate::define`, `$user->can('update', $bus)`) or a package such as `spatie/laravel-permission` (not installed here).

**Project example (future):** `Admin` gets all permissions; `Employee` gets `employee.view`, `booking.create`; `Driver` gets `trip.view`, `boarding.record`. Unlike pure RBAC, a single user can be granted an extra permission without creating a new role. The project currently has no `permissions` table, Gates, or Policies.

## Current Status in the Repo
- **Ready:** `laravel/sanctum` dependency; hashed passwords in `EmployeeController::store` and `UserSeeder`; `roles`/`user_roles` tables, models, and relations; `auth:sanctum` on `/api/user`; JSON API error formatting.
- **Still to build in later tasks:** `User` as `Authenticatable` + `HasApiTokens`; login/logout/me endpoints issuing and revoking Sanctum tokens; role/permission middleware or Gates; protecting `/api/v1/*` routes; feature tests for `401` vs `403`.
