<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class EmployeeProfileTest extends TestCase
{
    use RefreshDatabase;

    private function actingAsEmployeeWithProfile(): array
    {
        $role = Role::create(['name' => 'Employee', 'description' => 'Employee']);

        $user = User::factory()->create();
        $user->roles()->attach($role->id);

        $employee = Employee::factory()->create([
            'user_id' => $user->id,
            'employee_code' => 'EMP0001',
            'department' => 'Technology',
            'designation' => 'Developer',
            'office_location' => 'Kochi',
            'address' => '42 MG Road, Kochi',
        ]);

        Sanctum::actingAs($user->fresh());

        return [$user->fresh(), $employee];
    }

    public function test_employee_can_retrieve_own_profile(): void
    {
        [$user, $employee] = $this->actingAsEmployeeWithProfile();

        $response = $this->getJson('/api/v1/employee/profile');

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.id', $employee->id)
            ->assertJsonPath('data.employee_code', 'EMP0001')
            ->assertJsonPath('data.full_name', $user->name)
            ->assertJsonPath('data.email', $user->email)
            ->assertJsonPath('data.phone', $user->phone)
            ->assertJsonPath('data.department', 'Technology')
            ->assertJsonPath('data.designation', 'Developer')
            ->assertJsonPath('data.office_location', 'Kochi')
            ->assertJsonPath('data.address', '42 MG Road, Kochi')
            ->assertJsonMissingPath('data.password')
            ->assertJsonMissingPath('data.access_token');
    }

    public function test_unauthenticated_request_is_rejected(): void
    {
        $this->getJson('/api/v1/employee/profile')->assertUnauthorized();
    }

    public function test_employee_without_profile_receives_404(): void
    {
        $role = Role::create(['name' => 'Employee', 'description' => 'Employee']);

        $user = User::factory()->create();
        $user->roles()->attach($role->id);

        Sanctum::actingAs($user);

        $this->getJson('/api/v1/employee/profile')
            ->assertNotFound()
            ->assertJsonPath('message', 'Employee profile not found.');
    }

    public function test_employee_can_update_permitted_fields_only(): void
    {
        [$user, $employee] = $this->actingAsEmployeeWithProfile();

        $response = $this->putJson('/api/v1/employee/profile', [
            'phone' => '9999999999',
            'department' => 'Operations',
            'office_location' => 'Bangalore',
            'address' => '10 Residency Road, Bangalore',
            // Protected fields must be ignored and never updated.
            'employee_code' => 'HACKED',
            'designation' => 'CEO',
            'status' => 'Inactive',
            'password' => 'new-password',
        ]);

        $response->assertOk()
            ->assertJsonPath('data.phone', '9999999999')
            ->assertJsonPath('data.department', 'Operations')
            ->assertJsonPath('data.office_location', 'Bangalore')
            ->assertJsonPath('data.address', '10 Residency Road, Bangalore')
            ->assertJsonPath('data.employee_code', 'EMP0001')
            ->assertJsonPath('data.designation', 'Developer');

        $employee->refresh();
        $user->refresh();

        $this->assertSame('EMP0001', $employee->employee_code);
        $this->assertSame('Developer', $employee->designation);
        $this->assertSame('Active', $user->status);
        $this->assertSame('9999999999', $user->phone);
    }

    public function test_update_validates_phone(): void
    {
        $this->actingAsEmployeeWithProfile();

        $this->putJson('/api/v1/employee/profile', [
            'phone' => '',
        ])->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Validation failed.')
            ->assertJsonStructure(['success', 'message', 'errors' => ['phone'], 'data']);
    }

    public function test_phone_number_exceeding_maximum_length_is_rejected(): void
    {
        $this->actingAsEmployeeWithProfile();

        $this->putJson('/api/v1/employee/profile', [
            'phone' => str_repeat('9', 16),
        ])->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonStructure(['errors' => ['phone']]);

        // Exactly 15 characters is allowed.
        $this->putJson('/api/v1/employee/profile', [
            'phone' => str_repeat('9', 15),
        ])->assertOk();
    }

    public function test_invalid_data_types_are_rejected(): void
    {
        $this->actingAsEmployeeWithProfile();

        $this->putJson('/api/v1/employee/profile', [
            'phone' => ['not', 'a', 'string'],
            'department' => ['invalid'],
            'office_location' => ['invalid'],
        ])->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonStructure([
                'errors' => ['phone', 'department', 'office_location'],
            ]);
    }

    public function test_department_and_office_location_length_limits_are_enforced(): void
    {
        $this->actingAsEmployeeWithProfile();

        $this->putJson('/api/v1/employee/profile', [
            'department' => str_repeat('a', 101),
        ])->assertStatus(422)
            ->assertJsonStructure(['errors' => ['department']]);

        $this->putJson('/api/v1/employee/profile', [
            'office_location' => str_repeat('a', 151),
        ])->assertStatus(422)
            ->assertJsonStructure(['errors' => ['office_location']]);
    }

    public function test_nullable_fields_accept_null(): void
    {
        $this->actingAsEmployeeWithProfile();

        $this->putJson('/api/v1/employee/profile', [
            'department' => null,
            'office_location' => null,
            'address' => null,
        ])->assertOk()
            ->assertJsonPath('data.department', null)
            ->assertJsonPath('data.office_location', null)
            ->assertJsonPath('data.address', null);
    }

    public function test_address_exceeding_maximum_length_is_rejected(): void
    {
        $this->actingAsEmployeeWithProfile();

        $this->putJson('/api/v1/employee/profile', [
            'address' => str_repeat('a', 256),
        ])->assertStatus(422)
            ->assertJsonStructure(['errors' => ['address']]);

        $this->putJson('/api/v1/employee/profile', [
            'address' => str_repeat('a', 255),
        ])->assertOk();
    }

    public function test_attempt_to_update_designation_is_ignored(): void
    {
        [$user, $employee] = $this->actingAsEmployeeWithProfile();

        $this->putJson('/api/v1/employee/profile', [
            'designation' => 'Chief Executive Officer',
        ])->assertOk()
            ->assertJsonPath('data.designation', 'Developer');

        $this->assertSame('Developer', $employee->fresh()->designation);
    }

    public function test_employee_cannot_access_another_employees_profile_by_id(): void
    {
        [$user, $employee] = $this->actingAsEmployeeWithProfile();

        $role = Role::where('name', 'Employee')->firstOrFail();
        $otherUser = User::factory()->create();
        $otherUser->roles()->attach($role->id);
        $otherEmployee = Employee::factory()->create([
            'user_id' => $otherUser->id,
            'employee_code' => 'EMP0002',
            'department' => 'Finance',
            'designation' => 'Analyst',
        ]);
        $otherUser->update(['phone' => null]);

        // Supplying another employee's id in the query string is ignored.
        $this->getJson(
            '/api/v1/employee/profile?employee_id=' . $otherEmployee->id . '&id=' . $otherEmployee->id
        )
            ->assertOk()
            ->assertJsonPath('data.id', $employee->id)
            ->assertJsonPath('data.employee_code', 'EMP0001')
            ->assertJsonPath('data.email', $user->email);

        // There is no route for reading another employee's profile by id.
        $this->getJson('/api/v1/employee/profile/' . $otherEmployee->id)
            ->assertNotFound();

        // Supplying another employee/user id in the update body is ignored.
        $this->putJson('/api/v1/employee/profile', [
            'employee_id' => $otherEmployee->id,
            'user_id' => $otherUser->id,
            'phone' => '9000000010',
            'employee_code' => 'EMP-HACKED',
            'designation' => 'Manager',
        ])
            ->assertOk()
            ->assertJsonPath('data.id', $employee->id)
            ->assertJsonPath('data.employee_code', 'EMP0001')
            ->assertJsonPath('data.phone', '9000000010');

        $otherEmployee->refresh();
        $this->assertSame('EMP0002', $otherEmployee->employee_code);
        $this->assertSame('Finance', $otherEmployee->department);
        $this->assertSame('Analyst', $otherEmployee->designation);
        $this->assertNull($otherEmployee->user->phone);
    }

    public function test_non_employee_role_cannot_access_endpoints(): void
    {
        $role = Role::create(['name' => 'Driver', 'description' => 'Driver']);

        $user = User::factory()->create();
        $user->roles()->attach($role->id);

        Sanctum::actingAs($user);

        $this->getJson('/api/v1/employee/profile')->assertForbidden();
        $this->putJson('/api/v1/employee/profile', ['phone' => '9999999999'])->assertForbidden();
    }
}
