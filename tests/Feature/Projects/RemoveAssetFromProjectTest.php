<?php

namespace Tests\Feature\Projects;

use App\Models\Asset;
use App\Models\Project;
use App\Models\Tenant;
use App\Models\Trip;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Client notes PH02, row 63: an asset can be taken back out of its project (DELETE /assets/{asset}/project —
 * the same people who insert one), and an asset in a project can't be sent to maintenance or deactivated.
 */
class RemoveAssetFromProjectTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        app()->instance('tenant', Tenant::create(['name' => 'GCM', 'slug' => 'gcm', 'status' => 'active']));

        $this->admin = User::factory()->create();
        $this->admin->assignRole('system_admin');
    }

    private function assetInProject(?Project $project = null): Asset
    {
        $asset = Asset::factory()->container()->create();
        $asset->project_id = ($project ?? Project::factory()->create())->id;
        $asset->save();

        return $asset;
    }

    public function test_the_asset_goes_back_to_the_available_assets(): void
    {
        $asset = $this->assetInProject();

        $this->actingAs($this->admin, 'web')
            ->deleteJson("/api/v1/assets/{$asset->id}/project")
            ->assertOk()
            ->assertJsonPath('data.availability', 'active')
            ->assertJsonPath('data.project', null);

        $asset->refresh();
        $this->assertNull($asset->project_id);
        $this->assertSame('active', $asset->operational_status);
        $this->assertSame($this->admin->id, $asset->updated_by);
    }

    #[DataProvider('managerRoles')]
    public function test_system_admin_and_data_entry_may_remove(string $role): void
    {
        $actor = User::factory()->create();
        $actor->assignRole($role);

        $this->actingAs($actor, 'web')->deleteJson("/api/v1/assets/{$this->assetInProject()->id}/project")->assertOk();
    }

    public static function managerRoles(): array
    {
        return [['system_admin'], ['data_entry']];
    }

    #[DataProvider('otherRoles')]
    public function test_no_other_role_may_remove(string $role): void
    {
        $actor = User::factory()->create();
        $actor->assignRole($role);
        $asset = $this->assetInProject();

        $this->actingAs($actor, 'web')->deleteJson("/api/v1/assets/{$asset->id}/project")->assertForbidden();
        $this->assertNotNull($asset->fresh()->project_id);
    }

    public static function otherRoles(): array
    {
        return [['auditor'], ['driver']];
    }

    public function test_an_asset_that_is_not_in_a_project_is_refused(): void
    {
        $asset = Asset::factory()->create();

        $this->actingAs($this->admin, 'web')
            ->deleteJson("/api/v1/assets/{$asset->id}/project")
            ->assertUnprocessable()
            ->assertJsonValidationErrors('asset');
    }

    public function test_an_asset_an_unfinished_trip_takes_stays_in_its_project(): void
    {
        $project = Project::factory()->create();
        $asset = $this->assetInProject($project);
        $trip = Trip::factory()->forProject($project)->create(['returning_asset_id' => $asset->id]);

        $this->actingAs($this->admin, 'web')
            ->deleteJson("/api/v1/assets/{$asset->id}/project")
            ->assertUnprocessable()
            ->assertJsonValidationErrors('asset');
        $this->assertSame($project->id, $asset->fresh()->project_id);

        // once that trip is cancelled (or completed) it is free to go
        $trip->forceFill(['status' => Trip::STATUS_CANCELLED])->saveQuietly();
        $this->actingAs($this->admin, 'web')->deleteJson("/api/v1/assets/{$asset->id}/project")->assertOk();
    }

    public function test_another_tenants_asset_is_a_404(): void
    {
        $asset = $this->assetInProject();
        app()->instance('tenant', Tenant::create(['name' => 'Other', 'slug' => 'other', 'status' => 'active']));
        $other = User::factory()->create();
        $other->assignRole('system_admin');

        $this->actingAs($other, 'web')->deleteJson("/api/v1/assets/{$asset->id}/project")->assertNotFound();
    }

    /** @return array<string, array{string}> */
    public static function blockedStatuses(): array
    {
        return ['maintenance' => ['on_maintenance'], 'deactivated' => ['deactivated']];
    }

    #[DataProvider('blockedStatuses')]
    public function test_an_asset_in_a_project_cannot_go_to_maintenance_or_be_deactivated(string $status): void
    {
        $asset = $this->assetInProject();

        $this->actingAs($this->admin, 'web')
            ->patchJson("/api/v1/assets/{$asset->id}/status", ['status' => $status])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('status');
        $this->assertSame('active', $asset->fresh()->operational_status);
    }

    public function test_out_of_the_project_the_status_change_goes_through(): void
    {
        $asset = $this->assetInProject();
        $this->actingAs($this->admin, 'web')->deleteJson("/api/v1/assets/{$asset->id}/project")->assertOk();

        $this->actingAs($this->admin, 'web')
            ->patchJson("/api/v1/assets/{$asset->id}/status", ['status' => 'on_maintenance'])
            ->assertOk();
        $this->assertSame('on_maintenance', $asset->fresh()->operational_status);
    }
}
