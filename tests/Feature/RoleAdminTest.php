<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class RoleAdminTest extends TestCase
{
    use RefreshDatabase;

    protected User $owner;
    protected User $staff;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);

        $this->owner = User::where('email', 'owner@qualityshift.test')->first();

        $this->staff = User::factory()->create(['status' => 'active']);
        $this->staff->assignRole('Staff');
    }

    public function test_owner_can_list_roles_and_permissions(): void
    {
        $response = $this->actingAs($this->owner, 'web')
            ->getJson('/api/v1/roles');

        $response->assertStatus(200)
            ->assertJsonStructure(['data' => [['id', 'name', 'permissions_count']]]);
    }

    public function test_owner_can_create_custom_role(): void
    {
        $response = $this->actingAs($this->owner, 'web')
            ->postJson('/api/v1/roles', [
                'name' => 'CustomReviewer',
                'permissions' => ['dashboard.view', 'documents.view'],
            ]);

        $response->assertStatus(201)
            ->assertJsonPath('data.name', 'CustomReviewer');

        $this->assertDatabaseHas('roles', ['name' => 'CustomReviewer']);
    }

    public function test_system_roles_cannot_be_deleted(): void
    {
        $ownerRole = Role::where('name', 'Owner')->first();

        $response = $this->actingAs($this->owner, 'web')
            ->deleteJson("/api/v1/roles/{$ownerRole->id}");

        $response->assertStatus(422)
            ->assertJsonPath('message', 'Default system roles cannot be deleted.');

        $this->assertDatabaseHas('roles', ['name' => 'Owner']);
    }

    public function test_system_roles_cannot_be_renamed(): void
    {
        $staffRole = Role::where('name', 'Staff')->first();

        $response = $this->actingAs($this->owner, 'web')
            ->putJson("/api/v1/roles/{$staffRole->id}", [
                'name' => 'RenamedStaff',
            ]);

        $response->assertStatus(422)
            ->assertJsonPath('message', 'System roles cannot be renamed.');
    }

    public function test_owner_critical_permissions_cannot_be_stripped(): void
    {
        $ownerRole = Role::where('name', 'Owner')->first();

        $response = $this->actingAs($this->owner, 'web')
            ->putJson("/api/v1/roles/{$ownerRole->id}/permissions", [
                'permissions' => ['dashboard.view'], // missing critical roles.manage, etc.
            ]);

        $response->assertStatus(422);
    }

    public function test_staff_cannot_manage_roles(): void
    {
        $response = $this->actingAs($this->staff, 'web')
            ->getJson('/api/v1/roles');

        $response->assertStatus(403);
    }

    public function test_dashboard_summary_returns_tailored_metrics_for_owner(): void
    {
        $response = $this->actingAs($this->owner, 'web')
            ->getJson('/api/v1/dashboard/summary');

        $response->assertStatus(200)
            ->assertJsonPath('data.role', 'Owner')
            ->assertJsonStructure(['data' => ['metrics' => ['total_users', 'total_clients', 'total_roles']]]);
    }
}
