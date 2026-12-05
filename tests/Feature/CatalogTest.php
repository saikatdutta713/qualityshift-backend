<?php

namespace Tests\Feature;

use App\Models\CatalogItem;
use App\Models\User;
use Database\Seeders\CatalogItemSeeder;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CatalogTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);
        $this->seed(CatalogItemSeeder::class);
    }

    public function test_authenticated_user_can_list_seeded_catalogs(): void
    {
        $staff = User::factory()->create(['status' => 'active']);
        $staff->assignRole('Staff');

        $response = $this->actingAs($staff, 'web')->getJson('/api/v1/catalogs');
        $response->assertStatus(200);

        $data = $response->json('data');
        $this->assertNotEmpty($data);
        $this->assertTrue(collect($data)->contains('name', 'BRCGS Food Safety'));
        $this->assertTrue(collect($data)->contains('name', 'Fish & Seafood'));
        $this->assertTrue(collect($data)->contains('code', 'HR'));
    }

    public function test_owner_can_create_update_and_delete_catalog_item(): void
    {
        $owner = User::factory()->create(['status' => 'active']);
        $owner->assignRole('Owner');

        $create = $this->actingAs($owner, 'web')->postJson('/api/v1/catalogs', [
            'type' => 'industry',
            'name' => 'Spice & Condiments',
            'code' => 'SPICE',
            'description' => 'Spice processing and packaging plants',
        ]);

        $create->assertStatus(201)
            ->assertJsonPath('data.name', 'Spice & Condiments')
            ->assertJsonPath('data.code', 'SPICE');

        $id = $create->json('data.id');

        $update = $this->actingAs($owner, 'web')->putJson("/api/v1/catalogs/{$id}", [
            'name' => 'Spices & Extracts',
            'code' => 'SPICE',
            'is_active' => false,
        ]);

        $update->assertStatus(200)
            ->assertJsonPath('data.name', 'Spices & Extracts')
            ->assertJsonPath('data.is_active', false);

        $delete = $this->actingAs($owner, 'web')->deleteJson("/api/v1/catalogs/{$id}");
        $delete->assertStatus(200);
        $this->assertSoftDeleted('catalog_items', ['id' => $id]);
    }

    public function test_staff_cannot_create_or_modify_catalog_items(): void
    {
        $staff = User::factory()->create(['status' => 'active']);
        $staff->assignRole('Staff');

        $this->actingAs($staff, 'web')
            ->postJson('/api/v1/catalogs', [
                'type' => 'standard',
                'name' => 'ISO 9001',
            ])
            ->assertStatus(403);

        $item = CatalogItem::first();
        $this->actingAs($staff, 'web')
            ->deleteJson("/api/v1/catalogs/{$item->id}")
            ->assertStatus(403);
    }
}
