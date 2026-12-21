<?php

namespace Tests\Feature;

use App\Domain\Companies\Exports\CompaniesExport;
use App\Domain\Projects\Exports\ProjectsExport;
use App\Models\Company;
use App\Models\Project;
use App\Models\Tenant;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Maatwebsite\Excel\Facades\Excel;
use Tests\TestCase;

/** The companies and projects files carry the same users count as the lists. */
class ExportUsersCountTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        $this->app->instance('tenant', Tenant::create(['name' => 'GCM', 'slug' => 'gcm', 'status' => 'active']));

        $company = Company::factory()->create();
        Project::factory()->create(['company_id' => $company->id]);
        User::factory()->count(2)->client($company, 'client_project_manager', true)->create();

        $this->actingAs(tap(User::factory()->create())->assignRole('system_admin'), 'web');
    }

    public function test_the_excel_files_carry_the_users_count(): void
    {
        Excel::fake();

        $this->get('/api/v1/companies/export')->assertOk();
        Excel::assertDownloaded('client-companies.xlsx', fn (CompaniesExport $e) => $e->map($e->collection()->sole())[5] === 2);

        $this->get('/api/v1/projects/export')->assertOk();
        Excel::assertDownloaded('projects.xlsx', fn (ProjectsExport $e) => $e->map($e->collection()->sole())[5] === 2);
    }

    public function test_the_lists_show_the_same_number(): void
    {
        $this->getJson('/api/v1/companies')->assertOk()->assertJsonPath('data.0.users_count', 2);
        $this->getJson('/api/v1/projects')->assertOk()->assertJsonPath('data.0.users_count', 2);
    }

    public function test_the_pdf_templates_print_it(): void
    {
        $company = Company::withCount(['projects', 'users'])->sole();
        $project = Project::query()->withUsersCount()->withCount('purchaseOrders')->with('company')->sole();

        $this->assertStringContainsString('>2<', preg_replace('/\s+/', '', view('tenant.companies.export-pdf', ['companies' => collect([$company])])->render()));
        $this->assertStringContainsString('>2<', preg_replace('/\s+/', '', view('tenant.projects.export-pdf', ['projects' => collect([$project])])->render()));
    }
}
