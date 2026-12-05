<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class RbacTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);
    }

    public function test_all_four_initial_roles_exist(): void
    {
        $this->assertTrue(Role::where('name', 'Owner')->exists());
        $this->assertTrue(Role::where('name', 'Staff')->exists());
        $this->assertTrue(Role::where('name', 'Client')->exists());
        $this->assertTrue(Role::where('name', 'Auditor')->exists());
    }

    public function test_owner_role_has_administrative_privileges(): void
    {
        $owner = User::factory()->create(['status' => 'active']);
        $owner->assignRole('Owner');

        $this->assertTrue($owner->can('users.create'));
        $this->assertTrue($owner->can('roles.manage'));
        $this->assertTrue($owner->can('clients.create'));
        $this->assertTrue($owner->can('audit-logs.view'));
        $this->assertTrue($owner->can('settings.update'));
    }

    public function test_staff_role_has_operational_privileges_without_admin_access(): void
    {
        $staff = User::factory()->create(['status' => 'active']);
        $staff->assignRole('Staff');

        $this->assertTrue($staff->can('dashboard.view'));
        $this->assertTrue($staff->can('documents.create'));
        $this->assertTrue($staff->can('documents.view'));

        $this->assertFalse($staff->can('users.create'));
        $this->assertFalse($staff->can('roles.manage'));
        $this->assertFalse($staff->can('permissions.manage'));
        $this->assertFalse($staff->can('settings.update'));
    }

    public function test_client_role_is_restricted_to_client_features(): void
    {
        $client = User::factory()->create(['status' => 'active']);
        $client->assignRole('Client');

        $this->assertTrue($client->can('dashboard.view'));
        $this->assertTrue($client->can('documents.view'));
        $this->assertTrue($client->can('documents.upload'));

        $this->assertFalse($client->can('users.view'));
        $this->assertFalse($client->can('roles.view'));
        $this->assertFalse($client->can('clients.create'));
        $this->assertFalse($client->can('audit-logs.view'));
    }

    public function test_auditor_role_has_read_only_compliance_access(): void
    {
        $auditor = User::factory()->create(['status' => 'active']);
        $auditor->assignRole('Auditor');

        $this->assertTrue($auditor->can('dashboard.view'));
        $this->assertTrue($auditor->can('documents.view'));

        $this->assertFalse($auditor->can('audit-logs.view'));
        $this->assertFalse($auditor->can('audit-logs.export'));
        $this->assertFalse($auditor->can('documents.create'));
        $this->assertFalse($auditor->can('documents.upload'));
        $this->assertFalse($auditor->can('users.create'));
        $this->assertFalse($auditor->can('roles.manage'));
    }

    public function test_user_can_have_multiple_roles_with_combined_permissions(): void
    {
        $user = User::factory()->create(['status' => 'active']);
        $user->assignRole(['Staff', 'Client']);

        // Staff grants documents.create
        $this->assertTrue($user->can('documents.create'));
        // Client grants documents.upload
        $this->assertTrue($user->can('documents.upload'));
        // Neither grants settings.update
        $this->assertFalse($user->can('settings.update'));
    }
}
