<?php

namespace Tests\Feature\Users;

use App\Domain\Users\Exports\UsersExport;
use App\Models\Company;
use App\Models\Contractor;
use App\Models\Project;
use App\Models\Tenant;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Maatwebsite\Excel\Facades\Excel;
use Tests\TestCase;

/**
 * Client notes PH02, row 25 (users list): a Projects column, contractor and project filters (the export
 * follows both), the unused checkbox column gone, and Edit going straight to each account's own form.
 */
class UserListClientNotesTest extends TestCase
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

    public function test_a_client_account_lists_its_projects_or_all_projects(): void
    {
        $company = Company::factory()->create();
        $tower = Project::factory()->create(['company_id' => $company->id, 'name' => 'Tower']);
        $all = User::factory()->client($company, 'client_project_manager', true)->create(['name' => 'All Of Them']);
        $some = User::factory()->client($company, 'client_project_auditor', false)->create(['name' => 'Only Tower']);
        $some->projects()->attach($tower->id);

        $rows = collect($this->actingAs($this->admin, 'web')->getJson('/api/v1/users?per_page=50')->assertOk()->json('data'))->keyBy('name');

        $this->assertSame('all', $rows['All Of Them']['projects_scope']);
        $this->assertSame('specific', $rows['Only Tower']['projects_scope']);
        $this->assertSame(['Tower'], array_column($rows['Only Tower']['projects'], 'name'));
    }

    public function test_the_contractor_filter_keeps_that_contractors_people(): void
    {
        $contractor = Contractor::factory()->create();
        User::factory()->contractorUser($contractor)->create(['name' => 'Ours']);
        User::factory()->contractorUser()->create(['name' => 'Theirs']);

        $names = $this->actingAs($this->admin, 'web')->getJson("/api/v1/users?contractor_id={$contractor->id}")->json('data.*.name');
        $this->assertSame(['Ours'], $names);
    }

    public function test_the_project_filter_keeps_the_accounts_that_see_that_project(): void
    {
        $company = Company::factory()->create();
        $tower = Project::factory()->create(['company_id' => $company->id]);
        $mall = Project::factory()->create(['company_id' => $company->id]);
        User::factory()->client($company, 'client_project_manager', true)->create(['name' => 'Everything']);
        User::factory()->client($company, 'client_project_auditor', false)->create(['name' => 'Tower Only'])->projects()->attach($tower->id);
        User::factory()->client($company, 'client_project_auditor', false)->create(['name' => 'Mall Only'])->projects()->attach($mall->id);

        $names = $this->actingAs($this->admin, 'web')->getJson("/api/v1/users?project_id={$tower->id}&sort_by=name")->json('data.*.name');
        $this->assertSame(['Everything', 'Tower Only'], $names);
    }

    public function test_the_export_has_the_projects_column_and_follows_the_new_filters(): void
    {
        Excel::fake();
        $contractor = Contractor::factory()->create();
        User::factory()->contractorUser($contractor)->create(['name' => 'Ours']);
        User::factory()->contractorUser()->create(['name' => 'Theirs']);
        $company = Company::factory()->create();
        User::factory()->client($company, 'client_project_manager', true)->create(['name' => 'Client']);

        $this->actingAs($this->admin, 'web')->get("/api/v1/users/export?format=xlsx&contractor_id={$contractor->id}")->assertOk();
        Excel::assertDownloaded('users.xlsx', function (UsersExport $export) {
            $this->assertContains('Projects', $export->headings());

            return $export->collection()->pluck('name')->all() === ['Ours'];
        });

        $client = User::where('name', 'Client')->first();
        $this->assertSame([__('All projects')], $client->load('projects')->projectsForList());
        $this->assertSame([], User::where('name', 'Ours')->first()->projectsForList());
    }

    public function test_the_list_page_has_no_checkbox_column_and_direct_edit_links(): void
    {
        $this->withoutVite();

        $this->actingAs($this->admin, 'web')->get('/app/user/list')->assertOk()
            ->assertSee('user_contractor', false)
            ->assertSee('user_project', false)
            ->assertSee('driver_edit_url_base', false)
            ->assertSee('client_edit_url_base', false)
            ->assertSee('contractor_user_edit_url_base', false);

        $script = file_get_contents(resource_path('assets/js/app-user-list.js'));
        $this->assertStringNotContainsString('dt-checkboxes', $script);
    }
}
