<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\Route as BusRoute;
use App\Models\RouteStop;
use App\Models\Stop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class RouteStopManagementTest extends TestCase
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

    private function stopPayload(array $overrides = []): array
    {
        return array_merge([
            'stop_name' => 'Vijayawada Bus Stand',
            'address' => 'Vijayawada',
            'stop_order' => 1,
            'pickup_available' => true,
            'drop_available' => true,
        ], $overrides);
    }

    private function attachStop(BusRoute $route, string $name, int $order, bool $pickup = true, bool $drop = true): Stop
    {
        $stop = Stop::create([
            'stop_name' => $name,
            'address' => $name . ' Address',
            'status' => 'Active',
        ]);

        RouteStop::create([
            'route_id' => $route->id,
            'stop_id' => $stop->id,
            'stop_order' => $order,
            'pickup_available' => $pickup,
            'drop_available' => $drop,
        ]);

        return $stop;
    }

    public function test_admin_can_add_a_stop_to_route_and_view_ordered_route_stops(): void
    {
        $route = BusRoute::factory()->create();
        $this->actingAsRole('Admin');

        $this->postJson('/api/v1/admin/routes/' . $route->id . '/stops', [
            'stop_name' => 'Benz Circle',
            'location' => 'Benz Circle Main Road',
            'sequence' => 2,
            'pickup' => 'Yes',
            'drop' => 'No',
        ])->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Stop added to route successfully.')
            ->assertJsonPath('data.stop_name', 'Benz Circle')
            ->assertJsonPath('data.address', 'Benz Circle Main Road')
            ->assertJsonPath('data.location', 'Benz Circle Main Road')
            ->assertJsonPath('data.stop_order', 2)
            ->assertJsonPath('data.sequence', 2)
            ->assertJsonPath('data.pickup_available', true)
            ->assertJsonPath('data.drop_available', false);

        $this->postJson('/api/v1/admin/routes/' . $route->id . '/stops', $this->stopPayload())
            ->assertCreated()
            ->assertJsonPath('data.stop_order', 1);

        $this->getJson('/api/v1/admin/routes/' . $route->id . '/stops')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Route stops retrieved successfully.')
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.stop_name', 'Vijayawada Bus Stand')
            ->assertJsonPath('data.0.stop_order', 1)
            ->assertJsonPath('data.1.stop_name', 'Benz Circle')
            ->assertJsonPath('data.1.stop_order', 2)
            ->assertJsonPath('data.1.pickup_available', true)
            ->assertJsonPath('data.1.drop_available', false);

        $this->assertDatabaseHas('stops', [
            'stop_name' => 'Vijayawada Bus Stand',
            'address' => 'Vijayawada',
        ]);
    }

    public function test_admin_can_bulk_add_stops_and_attach_existing_stop(): void
    {
        $route = BusRoute::factory()->create();
        $otherRoute = BusRoute::factory()->create();
        $existingStop = $this->attachStop($otherRoute, 'Shared Stop', 1);
        $this->actingAsRole('Admin');

        $this->postJson('/api/v1/admin/routes/' . $route->id . '/stops', [
            'stops' => [
                [
                    'stop_id' => $existingStop->id,
                    'stop_order' => 1,
                    'pickup_available' => true,
                    'drop_available' => true,
                ],
                [
                    'stop_name' => 'College',
                    'address' => 'College Road',
                    'stop_order' => 2,
                    'pickup_available' => false,
                    'drop_available' => true,
                ],
            ],
        ])->assertCreated()
            ->assertJsonPath('message', 'Stops added to route successfully.')
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.stop_id', $existingStop->id)
            ->assertJsonPath('data.0.stop_order', 1)
            ->assertJsonPath('data.1.stop_name', 'College')
            ->assertJsonPath('data.1.stop_order', 2)
            ->assertJsonPath('data.1.pickup_available', false)
            ->assertJsonPath('data.1.drop_available', true);

        $this->assertDatabaseCount('stops', 2);
        $this->assertDatabaseHas('route_stops', [
            'route_id' => $route->id,
            'stop_id' => $existingStop->id,
            'stop_order' => 1,
        ]);
    }

    public function test_route_stop_creation_validates_duplicates_sequence_and_required_fields(): void
    {
        $route = BusRoute::factory()->create();
        $this->attachStop($route, 'Existing Stop', 1);
        $this->actingAsRole('Admin');

        // Missing required fields.
        $this->postJson('/api/v1/admin/routes/' . $route->id . '/stops', [])
            ->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Validation failed.')
            ->assertJsonStructure(['errors' => ['stop_name', 'stop_order']]);

        // Positive sequence validation.
        $this->postJson('/api/v1/admin/routes/' . $route->id . '/stops', $this->stopPayload([
            'stop_name' => 'Zero Order',
            'stop_order' => 0,
        ]))->assertStatus(422)->assertJsonStructure(['errors' => ['stop_order']]);

        // Duplicate sequence in route.
        $this->postJson('/api/v1/admin/routes/' . $route->id . '/stops', $this->stopPayload([
            'stop_name' => 'Duplicate Order',
            'stop_order' => 1,
        ]))->assertStatus(422)->assertJsonStructure(['errors' => ['stop_order']]);

        // Duplicate stop by name in route.
        $this->postJson('/api/v1/admin/routes/' . $route->id . '/stops', $this->stopPayload([
            'stop_name' => 'existing stop',
            'stop_order' => 2,
        ]))->assertStatus(422)->assertJsonStructure(['errors' => ['stop_name']]);

        // Duplicate stop by id in route.
        $existing = Stop::where('stop_name', 'Existing Stop')->firstOrFail();

        $this->postJson('/api/v1/admin/routes/' . $route->id . '/stops', [
            'stop_id' => $existing->id,
            'stop_order' => 2,
        ])->assertStatus(422)->assertJsonStructure(['errors' => ['stop_id']]);
    }

    public function test_bulk_add_rejects_duplicate_stops_or_orders_inside_payload(): void
    {
        $route = BusRoute::factory()->create();
        $this->actingAsRole('Admin');

        $this->postJson('/api/v1/admin/routes/' . $route->id . '/stops', [
            'stops' => [
                $this->stopPayload(['stop_name' => 'Stop A', 'stop_order' => 1]),
                $this->stopPayload(['stop_name' => 'Stop B', 'stop_order' => 1]),
            ],
        ])->assertStatus(422)
            ->assertJsonStructure(['errors' => ['stops.1.stop_order']]);

        $this->postJson('/api/v1/admin/routes/' . $route->id . '/stops', [
            'stops' => [
                $this->stopPayload(['stop_name' => 'Stop A', 'stop_order' => 1]),
                $this->stopPayload(['stop_name' => 'stop a', 'stop_order' => 2]),
            ],
        ])->assertStatus(422)
            ->assertJsonStructure(['errors' => ['stops.1.stop_name']]);
    }

    public function test_admin_can_update_route_stop_details_and_availability(): void
    {
        $route = BusRoute::factory()->create();
        $stop = $this->attachStop($route, 'Benz Circle', 1, true, true);
        $this->actingAsRole('Admin');

        $this->putJson('/api/v1/admin/routes/' . $route->id . '/stops/' . $stop->id, [
            'stop_name' => 'Benz Circle Updated',
            'location' => 'New Benz Circle Address',
            'stop_order' => 1,
            'pickup_available' => false,
            'drop_available' => true,
        ])->assertOk()
            ->assertJsonPath('message', 'Route stop updated successfully.')
            ->assertJsonPath('data.stop_name', 'Benz Circle Updated')
            ->assertJsonPath('data.address', 'New Benz Circle Address')
            ->assertJsonPath('data.pickup_available', false)
            ->assertJsonPath('data.drop_available', true);

        $this->assertDatabaseHas('stops', [
            'id' => $stop->id,
            'stop_name' => 'Benz Circle Updated',
            'address' => 'New Benz Circle Address',
        ]);
    }

    public function test_rearranging_stop_order_shifts_other_stops_and_keeps_unique_sequence(): void
    {
        $route = BusRoute::factory()->create();
        $stopA = $this->attachStop($route, 'Stop A', 1);
        $stopB = $this->attachStop($route, 'Stop B', 2);
        $stopC = $this->attachStop($route, 'Stop C', 3);
        $this->actingAsRole('Admin');

        // Move Stop A from order 1 to order 3.
        $this->putJson('/api/v1/admin/routes/' . $route->id . '/stops/' . $stopA->id, [
            'stop_order' => 3,
        ])->assertOk()
            ->assertJsonPath('data.stop_id', $stopA->id)
            ->assertJsonPath('data.stop_order', 3);

        $orders = RouteStop::where('route_id', $route->id)
            ->orderBy('stop_order')
            ->pluck('stop_order', 'stop_id')
            ->all();

        $this->assertSame(1, (int) $orders[$stopB->id]);
        $this->assertSame(2, (int) $orders[$stopC->id]);
        $this->assertSame(3, (int) $orders[$stopA->id]);

        // Move Stop C to order 1.
        $this->putJson('/api/v1/admin/routes/' . $route->id . '/stops/' . $stopC->id, [
            'stop_order' => 1,
        ])->assertOk();

        $orders = RouteStop::where('route_id', $route->id)
            ->orderBy('stop_order')
            ->pluck('stop_order', 'stop_id')
            ->all();

        $this->assertSame(1, (int) $orders[$stopC->id]);
        $this->assertSame(2, (int) $orders[$stopB->id]);
        $this->assertSame(3, (int) $orders[$stopA->id]);

        // Requested order beyond current stop count is clamped to the last position.
        $this->putJson('/api/v1/admin/routes/' . $route->id . '/stops/' . $stopC->id, [
            'stop_order' => 99,
        ])->assertOk()
            ->assertJsonPath('data.stop_order', 3);
    }

    public function test_updating_or_removing_stop_not_belonging_to_route_returns_404(): void
    {
        $route = BusRoute::factory()->create();
        $otherRoute = BusRoute::factory()->create();
        $foreignStop = $this->attachStop($otherRoute, 'Foreign Stop', 1);
        $this->actingAsRole('Admin');

        $this->putJson('/api/v1/admin/routes/' . $route->id . '/stops/' . $foreignStop->id, [
            'stop_order' => 1,
        ])->assertStatus(404)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Stop not found on this route.');

        $this->deleteJson('/api/v1/admin/routes/' . $route->id . '/stops/' . $foreignStop->id)
            ->assertStatus(404)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Stop not found on this route.');

        $this->putJson('/api/v1/admin/routes/99999/stops/' . $foreignStop->id, [
            'stop_order' => 1,
        ])->assertStatus(404)
            ->assertJsonPath('message', 'Route not found.');

        $this->getJson('/api/v1/admin/routes/99999/stops')
            ->assertStatus(404)
            ->assertJsonPath('message', 'Route not found.');
    }

    public function test_removing_stop_compacts_remaining_stop_orders(): void
    {
        $route = BusRoute::factory()->create();
        $stopA = $this->attachStop($route, 'Stop A', 1);
        $stopB = $this->attachStop($route, 'Stop B', 2);
        $stopC = $this->attachStop($route, 'Stop C', 3);
        $this->actingAsRole('Admin');

        $this->deleteJson('/api/v1/admin/routes/' . $route->id . '/stops/' . $stopA->id)
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Stop removed from route successfully.');

        $this->assertDatabaseMissing('route_stops', [
            'route_id' => $route->id,
            'stop_id' => $stopA->id,
        ]);

        $this->assertDatabaseHas('route_stops', [
            'route_id' => $route->id,
            'stop_id' => $stopB->id,
            'stop_order' => 1,
        ]);
        $this->assertDatabaseHas('route_stops', [
            'route_id' => $route->id,
            'stop_id' => $stopC->id,
            'stop_order' => 2,
        ]);

        // Stop entity remains reusable separately from the route association.
        $this->assertDatabaseHas('stops', ['id' => $stopA->id]);
    }

    public function test_route_with_invalid_endpoints_cannot_have_stops_added(): void
    {
        $route = BusRoute::factory()->create([
            'start_location' => 'Vijayawada',
            'end_location' => 'Vijayawada',
        ]);
        $this->actingAsRole('Admin');

        $this->postJson('/api/v1/admin/routes/' . $route->id . '/stops', $this->stopPayload())
            ->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Route must have a valid starting point and destination before stops can be added.');
    }
}
