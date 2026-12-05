<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\User;
use App\Services\AuditLogService;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuditLogTest extends TestCase
{
    use RefreshDatabase;

    protected User $owner;
    protected User $auditor;
    protected User $staff;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);

        $this->owner = User::where('email', 'owner@qualityshift.test')->first();

        $this->auditor = User::factory()->create(['status' => 'active']);
        $this->auditor->assignRole('Auditor');

        $this->staff = User::factory()->create(['status' => 'active']);
        $this->staff->assignRole('Staff');

        // Create dummy audit logs
        AuditLogService::log('user.create', $this->staff, ['name' => $this->staff->name]);
    }

    public function test_owner_can_view_audit_logs(): void
    {
        $response = $this->actingAs($this->owner, 'web')
            ->getJson('/api/v1/audit-logs');

        $response->assertStatus(200)
            ->assertJsonStructure(['data' => [['id', 'action', 'created_at']]]);
    }

    public function test_auditor_cannot_view_platform_audit_logs(): void
    {
        $response = $this->actingAs($this->auditor, 'web')
            ->getJson('/api/v1/audit-logs');

        $response->assertStatus(403);
    }

    public function test_auditor_cannot_export_platform_audit_logs(): void
    {
        $response = $this->actingAs($this->auditor, 'web')
            ->getJson('/api/v1/audit-logs/export');

        $response->assertStatus(403);
    }

    public function test_staff_cannot_view_audit_logs(): void
    {
        $response = $this->actingAs($this->staff, 'web')
            ->getJson('/api/v1/audit-logs');

        $response->assertStatus(403);
    }

    public function test_sensitive_passwords_are_never_logged_in_audit_metadata(): void
    {
        $log = AuditLogService::log('auth.test_action', null, [
            'username' => 'alice',
            'password' => 'SuperSecret123!',
            'nested' => [
                'token' => 'abc-123',
                'public_data' => 'hello',
            ],
        ]);

        $this->assertEquals('[REDACTED]', $log->metadata['password']);
        $this->assertEquals('[REDACTED]', $log->metadata['nested']['token']);
        $this->assertEquals('hello', $log->metadata['nested']['public_data']);
    }
}
