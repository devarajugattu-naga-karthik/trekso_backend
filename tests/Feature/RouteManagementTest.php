<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\Route as BusRoute;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class RouteManagementTest extends TestCase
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

    private function validPayload(array $overrides = []): array
    {
        return array_merge([
            'route_name' => 'Vijayawada - Hanuman Junction',
            'route_code' => 'RTE001',
            'start_location' => 'Vijayawada',
            'end_location' => 'Hanuman Junction',
            'description' => 'Daily office route',
            'status' => 'Active',
        ], $overrides);
    }

    public function test_admin_can_create_route(): void
    {
        $this->actingAsRole('Admin');

        $response = $this->postJson('/api/v1/admin/routes', $this->validPayload());

        $response->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Route created successfully.')
            ->assertJsonPath('data.route_name', 'Vijayawada - Hanuman Junction')
            ->assertJsonPath('data.route_code', 'RTE001')
            ->assertJsonPath('data.start_location', 'Vijayawada')
            ->assertJsonPath('data.starting_point', 'Vijayawada')
            ->assertJsonPath('data.end_location', 'Hanuman Junction')
            ->assertJsonPath('data.destination', 'Hanuman Junction')
            ->assertJsonPath('data.description', 'Daily office route')
            ->assertJsonPath('data.status', 'Active')
            ->assertJsonPath('data.is_active', true);

        $this->assertDatabaseHas('routes', [
            'route_code' => 'RTE001',
            'route_name' => 'Vijayawada - Hanuman Junction',
            'start_location' => 'Vijayawada',
            'end_location' => 'Hanuman Junction',
            'description' => 'Daily office route',
            'status' => 'Active',
        ]);
    }

    public function test_route_creation_accepts_aliases_and_lowercase_status(): void
    {
        $this->actingAsRole('Admin');

        $this->postJson('/api/v1/admin/routes', [
            'route_name' => 'Vijayawada - Guntur',
            'route_code' => 'RTE002',
            'starting_point' => 'Vijayawada',
            'destination' => 'Guntur',
            'status' => 'active',
        ])->assertCreated()
            ->assertJsonPath('data.start_location', 'Vijayawada')
            ->assertJsonPath('data.end_location', 'Guntur')
            ->assertJsonPath('data.status', 'Active')
            ->assertJsonPath('data.description', null);
    }

    public function test_route_creation_validates_required_and_unique_fields(): void
    {
        BusRoute::factory()->create(['route_code' => 'RTE001']);
        $this->actingAsRole('Admin');

        $this->postJson('/api/v1/admin/routes', [])
            ->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Validation failed.')
            ->assertJsonStructure(['errors' => ['route_name', 'route_code', 'start_location', 'end_location']]);

        $this->postJson('/api/v1/admin/routes', $this->validPayload())
            ->assertStatus(422)
            ->assertJsonStructure(['errors' => ['route_code']]);

        $this->postJson('/api/v1/admin/routes', $this->validPayload([
            'route_code' => 'RTE003',
            'start_location' => 'Vijayawada',
            'end_location' => 'Vijayawada',
        ]))->assertStatus(422)
            ->assertJsonStructure(['errors' => ['end_location']]);

        $this->postJson('/api/v1/admin/routes', $this->validPayload([
            'route_code' => 'RTE004',
            'status' => 'Paused',
        ]))->assertStatus(422)
            ->assertJsonStructure(['errors' => ['status']]);
    }

    public function test_admin_can_list_routes_and_filter_by_status(): void
    {
        BusRoute::factory()->create(['route_code' => 'RTE001', 'status' => 'Active', 'route_name' => 'Route One']);
        BusRoute::factory()->create(['route_code' => 'RTE002', 'status' => 'Inactive', 'route_name' => 'Route Two']);
        $this->actingAsRole('Admin');

        $this->getJson('/api/v1/admin/routes')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonCount(2, 'data');

        $this->getJson('/api/v1/admin/routes?status=inactive')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.route_code', 'RTE002');
    }

    public function test_admin_can_view_route_details_and_missing_route_returns_404(): void
    {
        $route = BusRoute::factory()->create(['route_code' => 'RTE001']);
        $this->actingAsRole('Admin');

        $this->getJson('/api/v1/admin/routes/' . $route->id)
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.id', $route->id)
            ->assertJsonPath('data.route_code', 'RTE001');

        $this->getJson('/api/v1/admin/routes/99999')
            ->assertStatus(404)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Route not found.');
    }

    public function test_admin_can_update_route_and_route_code_uniqueness_ignores_itself(): void
    {
        $route = BusRoute::factory()->create(['route_code' => 'RTE001']);
        $other = BusRoute::factory()->create(['route_code' => 'RTE002']);
        $this->actingAsRole('Admin');

        $this->putJson('/api/v1/admin/routes/' . $route->id, [
            'route_name' => 'Updated Route',
            'route_code' => 'RTE001',
            'start_location' => 'Vijayawada',
            'end_location' => 'Guntur',
            'description' => 'Updated description',
            'status' => 'Inactive',
        ])->assertOk()
            ->assertJsonPath('message', 'Route updated successfully.')
            ->assertJsonPath('data.route_name', 'Updated Route')
            ->assertJsonPath('data.end_location', 'Guntur')
            ->assertJsonPath('data.description', 'Updated description')
            ->assertJsonPath('data.status', 'Inactive');

        $this->putJson('/api/v1/admin/routes/' . $route->id, [
            'route_code' => $other->route_code,
        ])->assertStatus(422)
            ->assertJsonStructure(['errors' => ['route_code']]);

        $this->putJson('/api/v1/admin/routes/' . $route->id, [
            'route_name' => '',
        ])->assertStatus(422)
            ->assertJsonStructure(['errors' => ['route_name']]);

        $this->putJson('/api/v1/admin/routes/99999', [
            'route_name' => 'Missing',
        ])->assertStatus(404)
            ->assertJsonPath('message', 'Route not found.');
    }

    public function test_admin_can_activate_and_deactivate_route(): void
    {
        $route = BusRoute::factory()->create(['status' => 'Active']);
        $this->actingAsRole('Admin');

        $this->patchJson('/api/v1/admin/routes/' . $route->id . '/status', [
            'status' => 'inactive',
        ])->assertOk()
            ->assertJsonPath('message', 'Route status updated successfully.')
            ->assertJsonPath('data.status', 'Inactive')
            ->assertJsonPath('data.is_active', false);

        $this->assertDatabaseHas('routes', [
            'id' => $route->id,
            'status' => 'Inactive',
        ]);

        $this->patchJson('/api/v1/admin/routes/' . $route->id . '/status', [
            'is_active' => true,
        ])->assertOk()
            ->assertJsonPath('data.status', 'Active')
            ->assertJsonPath('data.is_active', true);

        $this->patchJson('/api/v1/admin/routes/' . $route->id . '/status', [
            'status' => 'Paused',
        ])->assertStatus(422)
            ->assertJsonStructure(['errors' => ['status']]);

        $this->patchJson('/api/v1/admin/routes/99999/status', [
            'status' => 'Active',
        ])->assertStatus(404)
            ->assertJsonPath('message', 'Route not found.');
    }
}
