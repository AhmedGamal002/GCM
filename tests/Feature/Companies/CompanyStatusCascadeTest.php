<?php

namespace Tests\Feature\Companies;

use App\Domain\OwnerStatus\OwnerCascade;
use App\Domain\OwnerStatus\OwnerGuard;
use App\Models\Asset;
use App\Models\Company;
use App\Models\Project;
use App\Models\PurchaseOrder;
use App\Models\Tenant;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Client notes PH02, row 10: deactivating a client company turns off its users and projects (OwnerCascade); the assets
 * inside the projects stay. Reactivating brings back what it turned off, as it was.
 */
class CompanyStatusCascadeTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private User $admin;

    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        $this->tenant = Tenant::create(['name' => 'GCM', 'slug' => 'gcm', 'status' => 'active']);
        app()->instance('tenant', $this->tenant);

        $this->admin = User::factory()->create();
        $this->admin->assignRole('system_admin');
        $this->company = Company::factory()->create();
    }

    private function setStatus(string $status, ?Company $company = null, ?User $actor = null)
    {
        $id = ($company ?? $this->company)->id;

        return $this->actingAs($actor ?? $this->admin, 'web')->patchJson("/api/v1/companies/{$id}/status", ['status' => $status]);
    }

    private function client(string $status = 'active', ?Company $company = null, string $role = 'client_project_manager'): User
    {
        return User::factory()->client($company ?? $this->company, $role)->create(['status' => $status]);
    }

    private function project(string $status = 'active', ?Company $company = null): Project
    {
        $project = Project::factory()->for($company ?? $this->company)->create();
        $project->forceFill(['operational_status' => $status])->save();

        return $project;
    }

    // ------------------------------------------------------------ off

    public function test_deactivating_a_company_turns_off_its_users_and_projects(): void
    {
        $manager = $this->client();
        $auditor = $this->client('on_vacation', role: 'client_project_auditor');
        $project = $this->project();

        $this->setStatus('deactivated')->assertOk()->assertJsonPath('data.operational_status', 'deactivated');

        $this->assertSame('deactivated', $manager->fresh()->status);
        $this->assertSame('deactivated', $auditor->fresh()->status);
        $this->assertSame('deactivated', $project->fresh()->operational_status);
        $this->assertSame($this->admin->id, $manager->fresh()->updated_by);
        $this->assertSame($this->admin->id, $project->fresh()->updated_by);
    }

    public function test_the_assets_inside_the_projects_stay_as_they_are(): void
    {
        $project = $this->project();
        $asset = Asset::factory()->container()->create();
        $asset->forceFill(['project_id' => $project->id])->save();

        $this->setStatus('deactivated')->assertOk();

        $this->assertSame('active', $asset->fresh()->operational_status);
        $this->assertSame($project->id, $asset->fresh()->project_id);

        // … until someone takes it out by hand.
        $this->actingAs($this->admin, 'web')->deleteJson("/api/v1/assets/{$asset->id}/project")->assertOk();
        $this->assertNull($asset->fresh()->project_id);
    }

    public function test_the_purchase_orders_are_not_touched(): void
    {
        $po = PurchaseOrder::factory()->forProject($this->project())->create();

        $this->setStatus('deactivated')->assertOk();

        $this->assertSame('active', $po->fresh()->operational_status);
    }

    public function test_a_deactivated_user_loses_access_at_once(): void
    {
        $user = $this->client();
        $user->createToken('mobile');

        $this->setStatus('deactivated')->assertOk();

        $this->assertSame(0, $user->tokens()->count());
        // Its open web session ends on its next request (EnsureTenant).
        $this->actingAs($user->fresh(), 'web')->getJson('/api/v1/trips')
            ->assertUnauthorized()->assertJsonPath('code', 'account_deactivated');
    }

    public function test_tokens_of_everybody_else_survive(): void
    {
        $other = $this->client(company: Company::factory()->create());
        $other->createToken('mobile');
        $this->admin->createToken('mobile');

        $this->setStatus('deactivated')->assertOk();

        $this->assertSame(1, $other->tokens()->count());
        $this->assertSame(1, $this->admin->tokens()->count());
    }

    public function test_the_representatives_are_kept(): void
    {
        $user = $this->client();
        $project = $this->project();
        $this->company->forceFill(['representative_id' => $user->id])->save();
        $project->forceFill(['representative_id' => $user->id])->save();

        $this->setStatus('deactivated')->assertOk()->assertJsonPath('data.representative.id', $user->id);
        $this->setStatus('active')->assertOk()->assertJsonPath('data.representative.id', $user->id);

        $this->assertSame($user->id, $project->fresh()->representative_id);
    }

    // ------------------------------------------------------------ and back

    public function test_reactivating_brings_back_what_it_turned_off_with_the_status_it_had(): void
    {
        $active = $this->client();
        $vacation = $this->client('on_vacation');
        $offBefore = $this->client('deactivated');
        $project = $this->project();
        $projectOffBefore = $this->project('deactivated');

        $this->setStatus('deactivated')->assertOk();
        $this->setStatus('active')->assertOk();

        $this->assertSame('active', $active->fresh()->status);
        $this->assertSame('on_vacation', $vacation->fresh()->status);
        $this->assertSame('deactivated', $offBefore->fresh()->status);
        $this->assertSame('active', $project->fresh()->operational_status);
        $this->assertSame('deactivated', $projectOffBefore->fresh()->operational_status);

        foreach ([$active, $vacation, $offBefore, $project, $projectOffBefore] as $record) {
            $this->assertNull($record->fresh()->getAttribute(OwnerCascade::COLUMN));
        }
    }

    public function test_saving_deactivated_twice_keeps_the_first_status(): void
    {
        $vacation = $this->client('on_vacation');

        $this->setStatus('deactivated')->assertOk();
        $this->setStatus('deactivated')->assertOk();
        $this->setStatus('active')->assertOk();

        $this->assertSame('on_vacation', $vacation->fresh()->status);
    }

    public function test_a_status_chosen_by_hand_is_not_changed_by_the_reactivation(): void
    {
        $user = $this->client();
        $project = $this->project();

        $this->setStatus('deactivated')->assertOk();

        // "Deactivated" again, but by hand this time: it is the record's own from now on.
        $this->actingAs($this->admin, 'web')->patchJson("/api/v1/users/{$user->id}/status", ['status' => 'deactivated'])->assertOk();
        $this->actingAs($this->admin, 'web')->patchJson("/api/v1/projects/{$project->id}/status", ['status' => 'deactivated'])->assertOk();

        $this->setStatus('active')->assertOk();

        $this->assertSame('deactivated', $user->fresh()->status);
        $this->assertSame('deactivated', $project->fresh()->operational_status);
    }

    public function test_an_ordinary_edit_while_off_does_not_lose_the_mark(): void
    {
        $user = $this->client();

        $this->setStatus('deactivated')->assertOk();
        $user->fresh()->update(['name' => 'New Name']);
        $this->setStatus('active')->assertOk();

        $this->assertSame('active', $user->fresh()->status);
    }

    public function test_a_user_moved_to_another_company_is_not_brought_back_by_either(): void
    {
        $user = $this->client();
        $other = Company::factory()->create();

        $this->setStatus('deactivated')->assertOk();
        $user->fresh()->forceFill(['company_id' => $other->id])->save();

        $this->setStatus('active')->assertOk();
        $this->setStatus('deactivated', $other)->assertOk();
        $this->setStatus('active', $other)->assertOk();

        $this->assertSame('deactivated', $user->fresh()->status);
    }

    // ------------------------------------------------------------ while the company is off

    public function test_nothing_under_it_is_reactivated_on_its_own_while_the_company_is_off(): void
    {
        $user = $this->client();
        $project = $this->project();
        $this->setStatus('deactivated')->assertOk();

        foreach (['active', 'on_vacation'] as $status) {
            $this->actingAs($this->admin, 'web')->patchJson("/api/v1/users/{$user->id}/status", ['status' => $status])
                ->assertStatus(422)->assertJsonValidationErrorFor('status');
        }

        $this->actingAs($this->admin, 'web')->patchJson("/api/v1/projects/{$project->id}/status", ['status' => 'active'])
            ->assertStatus(422)->assertJsonValidationErrorFor('status');

        $this->assertSame('deactivated', $user->fresh()->status);
        $this->assertSame('deactivated', $project->fresh()->operational_status);
        // The refused attempts cost nothing: both still come back with the company.
        $this->setStatus('active')->assertOk();
        $this->assertSame('active', $user->fresh()->status);
        $this->assertSame('active', $project->fresh()->operational_status);
    }

    public function test_nothing_is_created_under_a_company_that_is_off(): void
    {
        $this->setStatus('deactivated')->assertOk();

        $this->actingAs($this->admin, 'web')->postJson('/api/v1/projects', ['company_id' => $this->company->id])
            ->assertStatus(422)->assertJsonValidationErrorFor('company_id');
        $this->actingAs($this->admin, 'web')->postJson('/api/v1/client-users', ['company_id' => $this->company->id])
            ->assertStatus(422)->assertJsonValidationErrorFor('company_id');

        // Even when the company went off between the request's check and the save.
        $this->expectException(ValidationException::class);
        DB::transaction(fn () => OwnerGuard::assertActive(companyId: $this->company->id));
    }

    // ------------------------------------------------------------ nobody else

    public function test_other_companies_and_gcm_staff_are_not_touched(): void
    {
        $other = Company::factory()->create();
        $otherUser = $this->client(company: $other);
        $otherProject = $this->project(company: $other);
        $staff = User::factory()->create();
        $staff->assignRole('data_entry');

        $this->setStatus('deactivated')->assertOk();

        $this->assertSame('active', $otherUser->fresh()->status);
        $this->assertSame('active', $otherProject->fresh()->operational_status);
        $this->assertSame('active', $staff->fresh()->status);
        $this->assertSame('active', $this->admin->fresh()->status);
    }

    public function test_another_tenant_is_not_touched(): void
    {
        // A row that (wrongly) points at this company from another tenant: the tenant scope must still hold it off.
        $foreign = $this->client();
        $foreignTenant = Tenant::create(['name' => 'Other', 'slug' => 'other', 'status' => 'active']);
        DB::table('users')->where('id', $foreign->id)->update(['tenant_id' => $foreignTenant->id]);

        $this->setStatus('deactivated')->assertOk();

        $this->assertSame('active', DB::table('users')->where('id', $foreign->id)->value('status'));
    }

    public function test_another_tenants_company_is_not_found(): void
    {
        $foreignTenant = Tenant::create(['name' => 'Other', 'slug' => 'other', 'status' => 'active']);
        app()->instance('tenant', $foreignTenant);
        $foreign = Company::factory()->create();
        $user = $this->client(company: $foreign);
        app()->instance('tenant', $this->tenant);

        $this->setStatus('deactivated', $foreign)->assertNotFound();

        $this->assertSame('active', DB::table('users')->where('id', $user->id)->value('status'));
    }

    public function test_the_system_admin_is_never_turned_off(): void
    {
        DB::table('users')->where('id', $this->admin->id)->update(['company_id' => $this->company->id]);

        $this->setStatus('deactivated')->assertOk()->assertJsonPath('data.status_impact.turns_off.users', 0);

        $this->assertSame('active', $this->admin->fresh()->status);
    }

    // ------------------------------------------------------------ who, and what the status card says

    public function test_data_entry_may_do_it_too(): void
    {
        $dataEntry = User::factory()->create();
        $dataEntry->assignRole('data_entry');
        $user = $this->client();

        $this->setStatus('deactivated', actor: $dataEntry)->assertOk();

        $this->assertSame('deactivated', $user->fresh()->status);
    }

    #[DataProvider('otherRoles')]
    public function test_no_other_role_may(string $role): void
    {
        $actor = User::factory()->create();
        $actor->assignRole($role);
        $user = $this->client();

        $this->setStatus('deactivated', actor: $actor)->assertForbidden();

        $this->assertSame('active', $user->fresh()->status);
    }

    public static function otherRoles(): array
    {
        return [['auditor'], ['driver'], ['client_project_manager'], ['client_project_auditor'], ['contractor_user']];
    }

    public function test_the_status_card_gets_the_numbers(): void
    {
        $this->client();
        $this->client('on_vacation');
        $this->client('deactivated');
        $project = $this->project();
        $this->project('deactivated');
        Asset::factory()->container()->create()->forceFill(['project_id' => $project->id])->save();

        $this->actingAs($this->admin, 'web')->getJson("/api/v1/companies/{$this->company->id}")->assertOk()
            ->assertJsonPath('data.status_impact.turns_off', ['users' => 2, 'projects' => 1])
            ->assertJsonPath('data.status_impact.brings_back', ['users' => 0, 'projects' => 0])
            ->assertJsonPath('data.status_impact.assets_in_projects', 1);

        $this->setStatus('deactivated')->assertOk()
            ->assertJsonPath('data.status_impact.turns_off', ['users' => 0, 'projects' => 0])
            ->assertJsonPath('data.status_impact.brings_back', ['users' => 2, 'projects' => 1]);

        // Not in a list row: it would cost queries for every row.
        $this->actingAs($this->admin, 'web')->getJson('/api/v1/companies')->assertOk()->assertJsonMissingPath('data.0.status_impact');
    }

    public function test_the_edit_page_explains_it(): void
    {
        $this->withoutVite();

        $this->actingAs($this->admin, 'web')->get("/app/company/edit/{$this->company->id}")->assertOk()
            ->assertSee('cs-impact')
            ->assertSee('Deactivating a company also deactivates its users');
    }

    public function test_it_takes_the_same_number_of_queries_for_many_records(): void
    {
        $count = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            app(\App\Domain\Companies\Actions\UpdateCompanyStatusAction::class)->execute($this->company, 'deactivated', $this->admin);

            return count(DB::getQueryLog());
        };

        $count(); // the company itself goes off here, so both counted runs below change only what is under it
        $none = $count();
        for ($i = 0; $i < 5; $i++) {
            $this->client();
            $this->project();
        }

        $this->assertSame($none, $count());
    }
}
