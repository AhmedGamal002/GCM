<?php

namespace Tests\Feature\Assets;

use App\Models\AssetCapacityCategory;
use App\Models\Tenant;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AssetCapacityCategoryManagementTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private User $admin;

    private User $dataEntry;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);

        $this->tenant = Tenant::create(['name' => 'GCM', 'slug' => 'gcm', 'status' => 'active']);
        app()->instance('tenant', $this->tenant);

        $this->admin = User::factory()->create(['email' => 'admin@gcm.test']);
        $this->admin->assignRole('system_admin');

        $this->dataEntry = User::factory()->create(['email' => 'de@gcm.test']);
        $this->dataEntry->assignRole('data_entry');
    }

    public function test_create_a_capacity_category(): void
    {
        $response = $this->actingAs($this->admin, 'web')->postJson('/api/v1/asset-capacity-categories', [
            'name' => 'Roll-on/off',
            'applies_to' => 'container',
            'capacity_cbm' => 20,
            'capacity_ton' => 8,
            'additional_data' => 'big skip',
        ]);

        $response->assertCreated()->assertJsonPath('data.name', 'Roll-on/off');

        $category = AssetCapacityCategory::firstOrFail();
        $this->assertSame('container', $category->applies_to);
        $this->assertSame($this->admin->id, $category->updated_by);
    }

    public function test_both_capacity_units_are_required(): void
    {
        $this->actingAs($this->admin, 'web')->postJson('/api/v1/asset-capacity-categories', [
            'name' => 'Missing units',
            'applies_to' => 'both',
        ])->assertStatus(422)->assertJsonValidationErrors(['capacity_cbm', 'capacity_ton']);
    }

    /** Once it is used in a trip the capacity and the type lock: Trips/EditUnlockTest. */
    public function test_every_field_of_an_unused_capacity_is_editable(): void
    {
        $category = AssetCapacityCategory::factory()->create([
            'name' => 'Old name',
            'applies_to' => 'container',
            'capacity_cbm' => 10,
            'capacity_ton' => 3.5,
            'additional_data' => 'old notes',
        ]);

        $this->actingAs($this->dataEntry, 'web')->patchJson("/api/v1/asset-capacity-categories/{$category->id}", [
            'name' => 'New name',
            'additional_data' => 'new notes',
            'applies_to' => 'tank',
            'capacity_cbm' => 20,
            'capacity_ton' => 7,
        ])->assertOk();

        $category->refresh();
        $this->assertSame(['New name', 'new notes', 'tank', '20.00', '7.00'], [
            $category->name, $category->additional_data, $category->applies_to, $category->capacity_cbm, $category->capacity_ton,
        ]);
        $this->assertSame($this->dataEntry->id, $category->updated_by);
    }

    public function test_the_edited_capacities_must_be_positive(): void
    {
        $category = AssetCapacityCategory::factory()->create();

        $this->actingAs($this->admin, 'web')
            ->patchJson("/api/v1/asset-capacity-categories/{$category->id}", ['name' => 'X', 'capacity_cbm' => 0, 'capacity_ton' => '', 'applies_to' => 'boat'])
            ->assertStatus(422)->assertJsonValidationErrors(['capacity_cbm', 'capacity_ton', 'applies_to']);
    }

    public function test_an_empty_quill_editor_is_stored_as_null_on_create_and_edit(): void
    {
        $id = $this->actingAs($this->admin, 'web')->postJson('/api/v1/asset-capacity-categories', [
            'name' => 'Rich notes',
            'applies_to' => 'both',
            'capacity_cbm' => 5,
            'capacity_ton' => 2,
            'additional_data' => '<p><br></p>',
        ])->assertCreated()->json('data.id');

        $this->assertNull(AssetCapacityCategory::findOrFail($id)->additional_data);

        $this->actingAs($this->admin, 'web')
            ->patchJson("/api/v1/asset-capacity-categories/{$id}", ['name' => 'Rich notes', 'additional_data' => '<p>real</p>'])
            ->assertOk();
        $this->assertSame('<p>real</p>', AssetCapacityCategory::findOrFail($id)->additional_data);

        $this->actingAs($this->admin, 'web')
            ->patchJson("/api/v1/asset-capacity-categories/{$id}", ['name' => 'Rich notes', 'additional_data' => '<p><br></p>'])
            ->assertOk();
        $this->assertNull(AssetCapacityCategory::findOrFail($id)->additional_data);
    }

    public function test_a_name_only_edit_keeps_the_notes_and_an_empty_value_clears_them(): void
    {
        $category = AssetCapacityCategory::factory()->create(['additional_data' => 'keep me']);

        $this->actingAs($this->admin, 'web')
            ->patchJson("/api/v1/asset-capacity-categories/{$category->id}", ['name' => 'Renamed'])
            ->assertOk();
        $this->assertSame('keep me', $category->refresh()->additional_data);

        $this->actingAs($this->admin, 'web')
            ->patchJson("/api/v1/asset-capacity-categories/{$category->id}", ['name' => 'Renamed', 'additional_data' => ''])
            ->assertOk();
        $this->assertNull($category->refresh()->additional_data);
    }

    public function test_index_filters_by_applies_to_and_for_type(): void
    {
        AssetCapacityCategory::factory()->create(['name' => 'C only', 'applies_to' => 'container']);
        AssetCapacityCategory::factory()->create(['name' => 'T only', 'applies_to' => 'tank']);
        AssetCapacityCategory::factory()->create(['name' => 'Both', 'applies_to' => 'both']);

        $exact = $this->actingAs($this->admin, 'web')
            ->getJson('/api/v1/asset-capacity-categories?applies_to=tank')
            ->assertOk()->json('data.*.name');
        $this->assertSame(['T only'], $exact);

        // for_type=container should include container + both
        $forType = $this->actingAs($this->admin, 'web')
            ->getJson('/api/v1/asset-capacity-categories?for_type=container')
            ->assertOk()->json('data.*.name');
        sort($forType);
        $this->assertSame(['Both', 'C only'], $forType);
    }

    public function test_there_is_no_delete_route(): void
    {
        $category = AssetCapacityCategory::factory()->create();

        $this->actingAs($this->admin, 'web')
            ->deleteJson("/api/v1/asset-capacity-categories/{$category->id}")
            ->assertStatus(405);
    }
}
