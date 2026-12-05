<?php

namespace Tests\Feature;

use App\Models\ClientOrganization;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ClientIsolationTest extends TestCase
{
    use RefreshDatabase;

    protected User $owner;
    protected ClientOrganization $orgA;
    protected ClientOrganization $orgB;
    protected User $clientUserA;
    protected User $clientUserB;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);

        $this->owner = User::where('email', 'owner@qualityshift.test')->first();

        $this->orgA = ClientOrganization::create([
            'name' => 'Acme Corporation',
            'code' => 'acme-corp',
            'status' => 'active',
            'contact_email' => 'contact@acme.test',
        ]);

        $this->orgB = ClientOrganization::create([
            'name' => 'Beta Industries',
            'code' => 'beta-ind',
            'status' => 'active',
            'contact_email' => 'contact@beta.test',
        ]);

        $this->clientUserA = User::factory()->create([
            'status' => 'active',
            'client_organization_id' => $this->orgA->id,
        ]);
        $this->clientUserA->assignRole('Client');

        $this->clientUserB = User::factory()->create([
            'status' => 'active',
            'client_organization_id' => $this->orgB->id,
        ]);
        $this->clientUserB->assignRole('Client');
    }

    public function test_owner_can_list_and_create_client_organizations(): void
    {
        $response = $this->actingAs($this->owner, 'web')
            ->postJson('/api/v1/clients', [
                'name' => 'Gamma Logistics',
                'code' => 'gamma-logistics',
                'status' => 'active',
            ]);

        $response->assertStatus(201)
            ->assertJsonPath('data.code', 'gamma-logistics');

        $this->assertDatabaseHas('client_organizations', ['code' => 'gamma-logistics']);
    }

    public function test_client_user_can_view_their_own_organization(): void
    {
        $response = $this->actingAs($this->clientUserA, 'web')
            ->getJson("/api/v1/clients/{$this->orgA->id}");

        $response->assertStatus(200)
            ->assertJsonPath('data.id', $this->orgA->id)
            ->assertJsonPath('data.name', 'Acme Corporation');
    }

    public function test_client_user_cannot_access_another_organization_tenant_isolation(): void
    {
        // Client A attempts to access Organization B
        $response = $this->actingAs($this->clientUserA, 'web')
            ->getJson("/api/v1/clients/{$this->orgB->id}");

        $response->assertStatus(403);
    }

    public function test_client_user_cannot_update_another_organization(): void
    {
        $response = $this->actingAs($this->clientUserA, 'web')
            ->putJson("/api/v1/clients/{$this->orgB->id}", [
                'name' => 'Hacked Organization Name',
                'code' => 'beta-ind',
            ]);

        $response->assertStatus(403);
        $this->assertEquals('Beta Industries', $this->orgB->fresh()->name);
    }

    public function test_client_user_cannot_list_all_client_organizations(): void
    {
        $response = $this->actingAs($this->clientUserA, 'web')
            ->getJson('/api/v1/clients');

        $response->assertStatus(403);
    }

    public function test_owner_can_create_and_update_client_with_full_profile_fields(): void
    {
        $owner = \App\Models\User::factory()->create(['status' => 'active']);
        $owner->assignRole('Owner');

        $createResponse = $this->actingAs($owner, 'web')
            ->postJson('/api/v1/clients', [
                'name' => 'Snow World Marine Exports',
                'code' => 'SWME-01',
                'contact_email' => 'qa@snowworld.test',
                'contact_phone' => '+91 9876543210',
                'address' => 'Plot 12, Industrial Estate, Kochi',
                'industry' => 'Fish & Seafood',
                'standards' => ['BRCGS Food Safety', 'ASC Farm'],
                'doc_prefix' => 'SWME',
                'default_issue_no' => '01',
                'default_rev_no' => '00',
                'prepared_by_title' => 'QA Executive',
                'incharge_title' => 'QA Manager',
                'approved_by_title' => 'Plant Head',
                'director_title' => 'Managing Director',
                'payment_status' => 'paid',
                'renewal_date' => '2027-11-30',
                'lapse_behavior' => 'read_only',
            ]);

        $createResponse->assertStatus(201)
            ->assertJsonPath('data.industry', 'Fish & Seafood')
            ->assertJsonPath('data.doc_prefix', 'SWME')
            ->assertJsonPath('data.payment_status', 'paid')
            ->assertJsonPath('data.standards.0', 'BRCGS Food Safety');

        $clientId = $createResponse->json('data.id');

        $updateResponse = $this->actingAs($owner, 'web')
            ->putJson("/api/v1/clients/{$clientId}", [
                'name' => 'Snow World Marine Exports Pvt Ltd',
                'code' => 'SWME-01',
                'lapse_behavior' => 'locked',
                'standards' => ['BRCGS Food Safety', 'FSSC 22000'],
            ]);

        $updateResponse->assertStatus(200)
            ->assertJsonPath('data.lapse_behavior', 'locked')
            ->assertJsonPath('data.standards.1', 'FSSC 22000');

        $draftResponse = $this->actingAs($owner, 'web')
            ->postJson('/api/v1/clients', [
                'name' => 'Draft Dairy Co',
                'code' => 'DDC',
                'status' => 'draft',
            ]);

        $draftResponse->assertStatus(201)
            ->assertJsonPath('data.status', 'draft');

        $checkTaken = $this->actingAs($owner, 'web')
            ->getJson('/api/v1/clients/check-code?code=DDC');
        $checkTaken->assertStatus(200)
            ->assertJsonPath('available', false)
            ->assertJsonPath('suggested_code', 'DDC-02');

        $checkFree = $this->actingAs($owner, 'web')
            ->getJson('/api/v1/clients/check-code?code=UNIQUE-99');
        $checkFree->assertStatus(200)
            ->assertJsonPath('available', true)
            ->assertJsonPath('suggested_code', 'UNIQUE-99');
    }

    public function test_staff_only_sees_assigned_clients(): void
    {
        $staff = User::factory()->create(['status' => 'active']);
        $staff->assignRole('Staff');
        $staff->assignedClients()->sync([$this->orgA->id]);

        $listResponse = $this->actingAs($staff, 'web')->getJson('/api/v1/clients');
        $listResponse->assertStatus(200);
        $ids = collect($listResponse->json('data'))->pluck('id')->all();

        $this->assertContains($this->orgA->id, $ids);
        $this->assertNotContains($this->orgB->id, $ids);

        $this->actingAs($staff, 'web')->getJson("/api/v1/clients/{$this->orgA->id}")->assertStatus(200);
        $this->actingAs($staff, 'web')->getJson("/api/v1/clients/{$this->orgB->id}")->assertStatus(403);
    }
}
