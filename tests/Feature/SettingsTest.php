<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SettingsTest extends TestCase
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

    public function test_user_can_update_own_profile(): void
    {
        $response = $this->actingAs($this->owner, 'web')
            ->putJson('/api/v1/auth/profile', [
                'name' => 'Owner Renamed',
                'email' => 'owner@qualityshift.test',
            ]);

        $response->assertStatus(200)
            ->assertJsonPath('data.name', 'Owner Renamed');

        $this->assertDatabaseHas('users', [
            'id' => $this->owner->id,
            'name' => 'Owner Renamed',
        ]);
    }

    public function test_user_can_update_notification_preferences(): void
    {
        $response = $this->actingAs($this->staff, 'web')
            ->putJson('/api/v1/auth/notifications', [
                'email_notifications' => true,
                'security_alerts' => false,
                'document_updates' => true,
            ]);

        $response->assertStatus(200)
            ->assertJsonPath('data.security_alerts', false)
            ->assertJsonPath('data.document_updates', true);
    }

    public function test_owner_can_view_and_update_system_settings(): void
    {
        $viewRes = $this->actingAs($this->owner, 'web')
            ->getJson('/api/v1/settings');

        $viewRes->assertStatus(200);

        $updateRes = $this->actingAs($this->owner, 'web')
            ->putJson('/api/v1/settings', [
                'app_name' => 'QualityShift Enterprise',
                'timezone' => 'America/New_York',
            ]);

        $updateRes->assertStatus(200)
            ->assertJsonPath('data.app_name', 'QualityShift Enterprise');

        $this->assertDatabaseHas('system_settings', [
            'key' => 'app_name',
            'value' => 'QualityShift Enterprise',
        ]);
    }

    public function test_staff_cannot_view_or_update_system_settings(): void
    {
        $viewRes = $this->actingAs($this->staff, 'web')
            ->getJson('/api/v1/settings');

        $viewRes->assertStatus(403);

        $updateRes = $this->actingAs($this->staff, 'web')
            ->putJson('/api/v1/settings', [
                'app_name' => 'Hacked Name',
            ]);

        $updateRes->assertStatus(403);
    }
}
