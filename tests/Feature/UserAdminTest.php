<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UserAdminTest extends TestCase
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

    public function test_owner_can_list_users(): void
    {
        $response = $this->actingAs($this->owner, 'web')
            ->getJson('/api/v1/users');

        $response->assertStatus(200)
            ->assertJsonStructure(['data' => [['id', 'name', 'email', 'status', 'roles']]]);
    }

    public function test_owner_can_create_a_new_user_and_audit_log_is_recorded(): void
    {
        $response = $this->actingAs($this->owner, 'web')
            ->postJson('/api/v1/users', [
                'name' => 'John Doe',
                'email' => 'john.doe@example.com',
                'password' => 'Password123!',
                'status' => 'active',
                'roles' => ['Staff'],
            ]);

        $response->assertStatus(201)
            ->assertJsonPath('data.email', 'john.doe@example.com')
            ->assertJsonPath('data.roles.0', 'Staff');

        $this->assertDatabaseHas('users', ['email' => 'john.doe@example.com']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'user.create']);
    }

    public function test_staff_cannot_create_a_user(): void
    {
        $response = $this->actingAs($this->staff, 'web')
            ->postJson('/api/v1/users', [
                'name' => 'Hacker User',
                'email' => 'hacker@example.com',
                'password' => 'Password123!',
            ]);

        $response->assertStatus(403);
        $this->assertDatabaseMissing('users', ['email' => 'hacker@example.com']);
    }

    public function test_owner_cannot_deactivate_themselves(): void
    {
        $response = $this->actingAs($this->owner, 'web')
            ->putJson("/api/v1/users/{$this->owner->id}/status", [
                'status' => 'inactive',
            ]);

        $response->assertStatus(403);
        $this->assertEquals('active', $this->owner->fresh()->status);
    }

    public function test_owner_can_deactivate_another_user(): void
    {
        $response = $this->actingAs($this->owner, 'web')
            ->putJson("/api/v1/users/{$this->staff->id}/status", [
                'status' => 'inactive',
            ]);

        $response->assertStatus(200);
        $this->assertEquals('inactive', $this->staff->fresh()->status);
        $this->assertDatabaseHas('audit_logs', ['action' => 'user.status_update']);
    }

    public function test_owner_cannot_delete_their_own_account(): void
    {
        $response = $this->actingAs($this->owner, 'web')
            ->deleteJson("/api/v1/users/{$this->owner->id}");

        $response->assertStatus(403);
        $this->assertNotNull($this->owner->fresh());
    }

    public function test_owner_can_soft_delete_another_user(): void
    {
        $response = $this->actingAs($this->owner, 'web')
            ->deleteJson("/api/v1/users/{$this->staff->id}");

        $response->assertStatus(200);
        $this->assertSoftDeleted('users', ['id' => $this->staff->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'user.delete']);
    }

    public function test_owner_can_assign_roles_to_user(): void
    {
        $response = $this->actingAs($this->owner, 'web')
            ->putJson("/api/v1/users/{$this->staff->id}/roles", [
                'roles' => ['Owner'],
            ]);

        $response->assertStatus(200)
            ->assertJsonPath('data.roles.0', 'Owner');

        $this->assertTrue($this->staff->fresh()->hasRole('Owner'));
        $this->assertFalse($this->staff->fresh()->hasRole('Staff'));
    }

    public function test_client_organization_is_limited_to_two_client_users(): void
    {
        $clientOrg = \App\Models\ClientOrganization::create([
            'name' => 'Limit Test Seafoods',
            'code' => 'LTS-01',
            'status' => 'active',
        ]);

        for ($i = 1; $i <= 2; $i++) {
            $this->actingAs($this->owner, 'web')
                ->postJson('/api/v1/users', [
                    'name' => "Client User {$i}",
                    'email' => "client{$i}@lts.test",
                    'password' => 'Password123!',
                    'client_organization_id' => $clientOrg->id,
                    'roles' => ['Client'],
                ])
                ->assertStatus(201);
        }

        $third = $this->actingAs($this->owner, 'web')
            ->postJson('/api/v1/users', [
                'name' => 'Client User 3',
                'email' => 'client3@lts.test',
                'password' => 'Password123!',
                'client_organization_id' => $clientOrg->id,
                'roles' => ['Client'],
            ]);

        $third->assertStatus(422);
    }

    public function test_expired_auditor_cannot_access_protected_routes(): void
    {
        $clientOrg = \App\Models\ClientOrganization::create([
            'name' => 'Audit Target Corp',
            'code' => 'ATC-01',
            'status' => 'active',
        ]);

        $auditor = User::factory()->create([
            'status' => 'active',
            'client_organization_id' => $clientOrg->id,
            'access_expires_at' => now()->subDay(),
        ]);
        $auditor->assignRole('Auditor');

        $this->actingAs($auditor, 'web')
            ->getJson('/api/v1/auth/me')
            ->assertStatus(403);
    }
}
