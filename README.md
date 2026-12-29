# Trekso Backend — Employee Bus Management System API

Laravel 13 REST API for the Employee Bus Management System with token-based authentication (Laravel Sanctum) and role-based access control (Admin, Employee, Driver).

## Tech Stack
- PHP 8.3+ / Laravel 13
- Laravel Sanctum 4 (API tokens)
- MySQL
- Laravel `Hash` (bcrypt, 12 rounds)

## Setup
```bash
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate --seed
php artisan serve
```
The API runs at `http://127.0.0.1:8000` by default.

## Authentication

Authentication uses **Laravel Sanctum bearer tokens**.

1. Call `POST /api/v1/login` with `email` and `password`.
2. Receive an `access_token` and send it on later requests:
   ```
   Authorization: Bearer YOUR_ACCESS_TOKEN
   ```
3. Call `POST /api/v1/logout` (authenticated) to revoke the **current** token.

### Synthetic Development Accounts
Seeded by `database/seeders/UserSeeder.php` / `RoleSeeder.php`. These are **synthetic development accounts only** (emails use `example.test`); never use real employee credentials.

| Name | Email | Role | Password |
|---|---|---|---|
| Admin User | `admin@example.test` | Admin | `TreksoDev@2026!` |
| Ravi Kumar | `employee1@example.test` | Employee | `TreksoDev@2026!` |
| Kiran Reddy | `driver1@example.test` | Driver | `TreksoDev@2026!` |

Roles are stored in `roles` and linked to users through the `user_roles` pivot table (`User::roles()` / `Role::users()`); there is no `role` column on `users`.

### Password Hashing
- Passwords are stored only as bcrypt hashes (`Hash::make()` in `UserSeeder`, `UserFactory`, and `EmployeeController::store`).
- `app/Models/User.php` uses the `'password' => 'hashed'` cast (auto-hashes plaintext assignments, never double-hashes existing hashes).
- Password verification uses `Hash::check($submitted, $user->password)` in `AuthController::login`.
- `User::$hidden = ['password', 'remember_token']` and explicit safe-field selection in `AuthController::profile` prevent password hashes from appearing in API responses.

### Login
```http
POST /api/v1/login
Content-Type: application/json

{
    "email": "employee1@example.test",
    "password": "TreksoDev@2026!"
}
```
Successful response (`200 OK`):
```json
{
    "success": true,
    "message": "Login successful.",
    "errors": null,
    "data": {
        "user": {
            "id": 2,
            "name": "Ravi Kumar",
            "email": "employee1@example.test",
            "role": "Employee",
            "roles": ["Employee"]
        },
        "access_token": "1|example_token_value",
        "token_type": "Bearer"
    }
}
```
- Wrong password or unknown email → `401 Unauthorized` (`Invalid email or password.`)
- Missing/invalid fields → `422 Unprocessable Entity` (`Validation failed.` with `errors`)

### Using the token
```bash
curl -H "Authorization: Bearer YOUR_ACCESS_TOKEN" http://127.0.0.1:8000/api/v1/profile
```

### Logout
```http
POST /api/v1/logout
Authorization: Bearer YOUR_ACCESS_TOKEN
```
Returns `200 OK` (`Logout successful.`) and revokes only that token; reusing it afterwards returns `401 Unauthenticated.`

## Authorization (Roles)

Role checks are enforced by `App\Http\Middleware\RoleMiddleware`, registered as the `role` middleware alias in `bootstrap/app.php`. It loads roles from the `user_roles` relationship and returns:
- `401 Unauthenticated.` when no valid token is supplied (`auth:sanctum`)
- `403 You do not have permission to access this resource.` when the user does not have one of the allowed roles

### Endpoint Access Matrix
| Method | Endpoint | Access |
|---|---|---|
| GET | `/api/health` | Public |
| POST | `/api/v1/login` | Public |
| POST | `/api/v1/logout` | Any authenticated user |
| GET | `/api/v1/profile` | Any authenticated user |
| GET | `/api/user` | Any authenticated user (Sanctum default) |
| GET | `/api/v1/buses`, `/api/v1/buses/{id}`, `/api/v1/trips` | Admin, Employee, Driver |
| GET | `/api/v1/employees`, `/api/v1/employees/{id}` | Admin, Employee |
| GET | `/api/v1/employee/dashboard` | Employee only |
| GET | `/api/v1/driver/dashboard` | Driver only |
| GET | `/api/v1/admin/dashboard` | Admin only |
| GET | `/api/v1/admin/employees`, `/api/v1/admin/buses`, `/api/v1/admin/trips` | Admin only |
| POST | `/api/v1/employees` | Admin only |

All API responses follow the shape:
```json
{ "success": true, "message": "...", "errors": null, "data": {} }
```

## Project Structure (Authentication & RBAC)
```
app/
 └── Http/
      ├── Controllers/Api/V1/
      │    ├── AuthController.php      # login, logout, profile
      │    └── ...                     # Employee, Bus, Trip controllers
      └── Middleware/
           └── RoleMiddleware.php      # role:... checks (401/403)
routes/
 └── api.php                            # versioned v1 routes grouped by access
bootstrap/
 └── app.php                            # role alias, 401/403/404/422 JSON handling
docs/
 ├── TASK-01-Authentication-and-Authorization-Notes.md
 └── postman/
      ├── Employee_Bus_Management_API_V1.postman_collection.json
      └── Employee_Bus_Management_Auth_RBAC.json
```

## Testing with Postman
Import `docs/postman/Employee_Bus_Management_Auth_RBAC.json` into Postman and run requests **in order (TC1 → TC10)**. Login requests automatically store `employee_token`, `driver_token`, and `admin_token` as collection variables; the collection tests login, role access, `401`/`403` handling, logout, and revoked-token reuse.

Quick command-line check (PowerShell):
```powershell
$login = Invoke-RestMethod -Uri 'http://127.0.0.1:8000/api/v1/login' -Method Post -ContentType 'application/json' `
  -Body '{"email":"employee1@example.test","password":"TreksoDev@2026!"}'
$headers = @{ Authorization = "Bearer $($login.data.access_token)" }
Invoke-RestMethod -Uri 'http://127.0.0.1:8000/api/v1/employee/dashboard' -Headers $headers   # 200
Invoke-RestMethod -Uri 'http://127.0.0.1:8000/api/v1/admin/dashboard' -Headers $headers      # 403
```

## Security Notes
- `.env` and other `.env.*` files (except `.env.example`) are git-ignored; never commit credentials.
- Only synthetic `example.test` accounts with a development password are seeded; do not commit production or real employee credentials.
- Password hashes are hidden from serialization and never returned by auth endpoints.
