<?php

namespace Tests\Feature\Contractors;

use App\Domain\OwnerStatus\OwnerCascade;
use App\Domain\OwnerStatus\OwnerGuard;
use App\Models\Asset;
use App\Models\Contractor;
use App\Models\Driver;
use App\Models\Project;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Vehicle;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Client notes PH02, row 15: deactivating a contractor turns off its users, drivers, vehicles and assets
 * (OwnerCascade) — except an asset that is inside a project (row 63). Reactivating brings back what it turned off, as
 * it was.
 */
class ContractorStatusCascadeTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private User $admin;

    private Contractor $contractor;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        $this->tenant = Tenant::create(['name' => 'GCM', 'slug' => 'gcm', 'status' => 'active']);
        app()->instance('tenant', $this->tenant);

        $this->admin = User::factory()->create();
        $this->admin->assignRole('system_admin');
        $this->contractor = Contractor::factory()->create();
    }

    private function setStatus(string $status, ?Contractor $contractor = null, ?User $actor = null)
    {
        $id = ($contractor ?? $this->contractor)->id;

        return $this->actingAs($actor ?? $this->admin, 'web')->patchJson("/api/v1/contractors/{$id}/status", ['status' => $status]);
    }

    private function user(string $status = 'active', ?Contractor $contractor = null): User
    {
        return User::factory()->contractorUser($contractor ?? $this->contractor)->create(['status' => $status]);
    }

    private function driver(string $status = 'active', ?Contractor $contractor = null): Driver
    {
        $driver = Driver::factory()->forContractor($contractor ?? $this->contractor)->create();
        $driver->user->forceFill(['status' => $status])->save();

        return $driver;
    }

    private function vehicle(string $status = 'active', ?Contractor $contractor = null): Vehicle
    {
        $vehicle = Vehicle::factory()->create(['affiliation' => 'contractor', 'contractor_id' => ($contractor ?? $this->contractor)->id]);
        $vehicle->forceFill(['operational_status' => $status])->save();

        return $vehicle;
    }

    private function asset(string $status = 'active', ?Contractor $contractor = null, ?Project $in = null): Asset
    {
        $asset = Asset::factory()->container()->create(['affiliation' => 'contractor', 'contractor_id' => ($contractor ?? $this->contractor)->id]);
        $asset->forceFill(['operational_status' => $status, 'project_id' => $in?->id])->save();

        return $asset;
    }

    // ------------------------------------------------------------ off

    public function test_deactivating_a_contractor_turns_off_everything_it_owns(): void
    {
        $user = $this->user();
        $driver = $this->driver();
        $vehicle = $this->vehicle();
        $asset = $this->asset();

        $this->setStatus('deactivated')->assertOk()->assertJsonPath('data.operational_status', 'deactivated');

        $this->assertSame('deactivated', $user->fresh()->status);
        $this->assertSame('deactivated', $driver->user->fresh()->status);
        $this->assertSame('deactivated', $vehicle->fresh()->operational_status);
        $this->assertSame('deactivated', $asset->fresh()->operational_status);
        $this->assertSame($this->admin->id, $vehicle->fresh()->updated_by);
    }

    public function test_an_asset_inside_a_project_stays_as_it_is(): void
    {
        $project = Project::factory()->create();
        $inProject = $this->asset(in: $project);

        $this->setStatus('deactivated')->assertOk();

        $this->assertSame('active', $inProject->fresh()->operational_status);
        $this->assertSame($project->id, $inProject->fresh()->project_id);
        $this->assertNull($inProject->fresh()->getAttribute(OwnerCascade::COLUMN));
        $this->assertFalse(\App\Domain\Trips\Options\TripResourceAvailability::isAssetAvailable($inProject->fresh()));

        // It can be taken out by hand, and is still not offered for trips.
        $this->actingAs($this->admin, 'web')->deleteJson("/api/v1/assets/{$inProject->id}/project")->assertOk();
        $this->assertFalse(\App\Domain\Trips\Options\TripResourceAvailability::isAssetAvailable($inProject->fresh()));

        $this->setStatus('active')->assertOk();
        $this->assertTrue(\App\Domain\Trips\Options\TripResourceAvailability::isAssetAvailable($inProject->fresh()));
    }

    public function test_a_deactivated_driver_and_user_lose_access_at_once(): void
    {
        $driver = $this->driver();
        $user = $this->user();
        $driver->user->createToken('mobile');
        $user->createToken('mobile');

        $this->setStatus('deactivated')->assertOk();

        $this->assertSame(0, $driver->user->tokens()->count());
        $this->assertSame(0, $user->tokens()->count());
        $this->actingAs($driver->user->fresh(), 'web')->getJson('/api/v1/trips')
            ->assertUnauthorized()->assertJsonPath('code', 'account_deactivated');
    }

    public function test_the_representative_is_kept(): void
    {
        $user = $this->user();
        $this->contractor->forceFill(['representative_id' => $user->id])->save();

        $this->setStatus('deactivated')->assertOk()->assertJsonPath('data.representative.id', $user->id);
        $this->setStatus('active')->assertOk()->assertJsonPath('data.representative.id', $user->id);
    }

    // ------------------------------------------------------------ and back

    public function test_reactivating_brings_back_what_it_turned_off_with_the_status_it_had(): void
    {
        $vacationDriver = $this->driver('on_vacation');
        $driverOffBefore = $this->driver('deactivated');
        $user = $this->user();
        $maintenance = $this->vehicle('on_maintenance');
        $vehicleOffBefore = $this->vehicle('deactivated');
        $assetInMaintenance = $this->asset('on_maintenance');
        $asset = $this->asset();
        $assetOffBefore = $this->asset('deactivated');

        $this->setStatus('deactivated')->assertOk();
        $this->assertSame('deactivated', $maintenance->fresh()->operational_status);
        $this->setStatus('active')->assertOk();

        $this->assertSame('on_vacation', $vacationDriver->user->fresh()->status);
        $this->assertSame('deactivated', $driverOffBefore->user->fresh()->status);
        $this->assertSame('active', $user->fresh()->status);
        $this->assertSame('on_maintenance', $maintenance->fresh()->operational_status);
        $this->assertSame('deactivated', $vehicleOffBefore->fresh()->operational_status);
        $this->assertSame('on_maintenance', $assetInMaintenance->fresh()->operational_status);
        $this->assertSame('active', $asset->fresh()->operational_status);
        $this->assertSame('deactivated', $assetOffBefore->fresh()->operational_status);
    }

    public function test_a_status_chosen_by_hand_is_not_changed_by_the_reactivation(): void
    {
        $driver = $this->driver();
        $vehicle = $this->vehicle();
        $asset = $this->asset();

        $this->setStatus('deactivated')->assertOk();

        foreach (["users/{$driver->user_id}", "vehicles/{$vehicle->id}", "assets/{$asset->id}"] as $path) {
            $this->actingAs($this->admin, 'web')->patchJson("/api/v1/{$path}/status", ['status' => 'deactivated'])->assertOk();
        }

        $this->setStatus('active')->assertOk();

        $this->assertSame('deactivated', $driver->user->fresh()->status);
        $this->assertSame('deactivated', $vehicle->fresh()->operational_status);
        $this->assertSame('deactivated', $asset->fresh()->operational_status);
    }

    public function test_a_vehicle_moved_away_is_not_brought_back_by_its_old_or_its_new_contractor(): void
    {
        $vehicle = $this->vehicle();
        $other = Contractor::factory()->create();

        $this->setStatus('deactivated')->assertOk();
        $vehicle->fresh()->update(['contractor_id' => $other->id]);

        $this->setStatus('active')->assertOk();
        $this->setStatus('deactivated', $other)->assertOk();
        $this->setStatus('active', $other)->assertOk();

        $this->assertSame('deactivated', $vehicle->fresh()->operational_status);
    }

    // ------------------------------------------------------------ while the contractor is off

    public function test_nothing_of_it_is_reactivated_on_its_own_while_the_contractor_is_off(): void
    {
        $user = $this->user();
        $driver = $this->driver();
        $vehicle = $this->vehicle();
        $asset = $this->asset();
        $this->setStatus('deactivated')->assertOk();

        foreach ([
            ["users/{$user->id}", 'on_vacation'],
            ["users/{$driver->user_id}", 'active'],
            ["vehicles/{$vehicle->id}", 'active'],
            ["vehicles/{$vehicle->id}", 'on_maintenance'],
            ["assets/{$asset->id}", 'active'],
            ["assets/{$asset->id}", 'on_maintenance'],
        ] as [$path, $status]) {
            $this->actingAs($this->admin, 'web')->patchJson("/api/v1/{$path}/status", ['status' => $status])
                ->assertStatus(422)->assertJsonValidationErrorFor('status');
        }

        $this->setStatus('active')->assertOk();
        $this->actingAs($this->admin, 'web')->patchJson("/api/v1/vehicles/{$vehicle->id}/status", ['status' => 'on_maintenance'])->assertOk();
    }

    public function test_one_moved_to_gcm_can_be_reactivated(): void
    {
        $vehicle = $this->vehicle();
        $this->setStatus('deactivated')->assertOk();
        $vehicle->fresh()->update(['affiliation' => 'gcm', 'contractor_id' => null]);

        $this->actingAs($this->admin, 'web')->patchJson("/api/v1/vehicles/{$vehicle->id}/status", ['status' => 'active'])->assertOk();

        $this->assertSame('active', $vehicle->fresh()->operational_status);
    }

    public function test_nothing_is_created_under_a_contractor_that_is_off(): void
    {
        $this->setStatus('deactivated')->assertOk();

        foreach (['drivers', 'vehicles', 'assets', 'contractor-users'] as $path) {
            $this->actingAs($this->admin, 'web')
                ->postJson("/api/v1/{$path}", ['affiliation' => 'contractor', 'contractor_id' => $this->contractor->id])
                ->assertStatus(422)->assertJsonValidationErrorFor('contractor_id');
        }

        // Even when the contractor went off between the request's check and the save.
        $this->expectException(ValidationException::class);
        DB::transaction(fn () => OwnerGuard::assertActive(contractorId: $this->contractor->id));
    }

    // ------------------------------------------------------------ nobody else

    public function test_gcm_and_other_contractors_are_not_touched(): void
    {
        $other = Contractor::factory()->create();
        $records = [$this->user(contractor: $other), $this->driver(contractor: $other)->user, Driver::factory()->create()->user];
        $resources = [$this->vehicle(contractor: $other), $this->asset(contractor: $other), Vehicle::factory()->create(), Asset::factory()->container()->create()];

        $this->setStatus('deactivated')->assertOk();

        foreach ($records as $user) {
            $this->assertSame('active', $user->fresh()->status);
        }
        foreach ($resources as $resource) {
            $this->assertSame('active', $resource->fresh()->operational_status);
        }
    }

    public function test_another_tenant_is_not_touched(): void
    {
        // Rows that (wrongly) point at this contractor from another tenant: the tenant scope must still hold them off.
        $user = $this->user();
        $vehicle = $this->vehicle();
        $asset = $this->asset();
        $foreign = Tenant::create(['name' => 'Other', 'slug' => 'other', 'status' => 'active']);
        foreach (['users' => $user, 'vehicles' => $vehicle, 'assets' => $asset] as $table => $row) {
            DB::table($table)->where('id', $row->id)->update(['tenant_id' => $foreign->id]);
        }

        $this->setStatus('deactivated')->assertOk();

        $this->assertSame('active', DB::table('users')->where('id', $user->id)->value('status'));
        $this->assertSame('active', DB::table('vehicles')->where('id', $vehicle->id)->value('operational_status'));
        $this->assertSame('active', DB::table('assets')->where('id', $asset->id)->value('operational_status'));
    }

    public function test_the_system_admin_is_never_turned_off(): void
    {
        DB::table('users')->where('id', $this->admin->id)->update(['contractor_id' => $this->contractor->id]);

        $this->setStatus('deactivated')->assertOk();

        $this->assertSame('active', $this->admin->fresh()->status);
    }

    // ------------------------------------------------------------ who, and what the status card says

    public function test_data_entry_may_do_it_too(): void
    {
        $dataEntry = User::factory()->create();
        $dataEntry->assignRole('data_entry');
        $vehicle = $this->vehicle();

        $this->setStatus('deactivated', actor: $dataEntry)->assertOk();

        $this->assertSame('deactivated', $vehicle->fresh()->operational_status);
    }

    #[DataProvider('otherRoles')]
    public function test_no_other_role_may(string $role): void
    {
        $actor = User::factory()->create();
        $actor->assignRole($role);
        $vehicle = $this->vehicle();

        $this->setStatus('deactivated', actor: $actor)->assertForbidden();

        $this->assertSame('active', $vehicle->fresh()->operational_status);
    }

    public static function otherRoles(): array
    {
        return [['auditor'], ['driver'], ['client_project_manager'], ['client_project_auditor'], ['contractor_user']];
    }

    public function test_the_status_card_gets_the_numbers(): void
    {
        $this->user();
        $this->driver();
        $this->driver('on_vacation');
        $this->vehicle('on_maintenance');
        $this->vehicle('deactivated');
        $this->asset();
        $this->asset(in: Project::factory()->create());

        $this->actingAs($this->admin, 'web')->getJson("/api/v1/contractors/{$this->contractor->id}")->assertOk()
            ->assertJsonPath('data.status_impact.turns_off', ['users' => 1, 'drivers' => 2, 'vehicles' => 1, 'assets' => 1])
            ->assertJsonPath('data.status_impact.assets_in_projects', 1);

        $this->setStatus('deactivated')->assertOk()
            ->assertJsonPath('data.status_impact.turns_off', ['users' => 0, 'drivers' => 0, 'vehicles' => 0, 'assets' => 0])
            ->assertJsonPath('data.status_impact.brings_back', ['users' => 1, 'drivers' => 2, 'vehicles' => 1, 'assets' => 1]);

        $this->actingAs($this->admin, 'web')->getJson('/api/v1/contractors')->assertOk()->assertJsonMissingPath('data.0.status_impact');
    }

    public function test_the_edit_page_explains_it(): void
    {
        $this->withoutVite();

        $this->actingAs($this->admin, 'web')->get("/app/contractor/edit/{$this->contractor->id}")->assertOk()
            ->assertSee('cs-impact')
            ->assertSee('Deactivating a contractor also deactivates its users and drivers');
    }
}
