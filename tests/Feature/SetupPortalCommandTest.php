<?php

namespace Tests\Feature;

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SetupPortalCommandTest extends TestCase
{
    use RefreshDatabase;

    private array $options = ['--company' => 'Global Clear Mission', '--name' => 'Portal Admin', '--email' => 'admin@example.com', '--phone' => '+966500000000'];

    public function test_it_prepares_a_new_installation_in_production(): void
    {
        $this->app['env'] = 'production';

        $this->artisan('portal:setup', [...$this->options, '--password' => 'A-strong-pass-1', '--no-interaction' => true])->assertSuccessful();

        $tenant = Tenant::sole();
        $admin = User::withoutGlobalScopes()->sole();
        $this->assertSame([$tenant->id, 'admin@example.com', 'active'], [$admin->tenant_id, $admin->email, $admin->status]);
        $this->assertTrue($admin->hasRole('system_admin'));
        $this->assertSame(7, Role::count());

        $this->postJson('/api/v1/auth/login', ['email' => 'admin@example.com', 'password' => 'A-strong-pass-1'])->assertOk();
    }

    public function test_a_password_is_created_and_printed_when_none_is_given(): void
    {
        $this->assertSame(0, Artisan::call('portal:setup', [...$this->options, '--no-interaction' => true]));

        $this->assertSame(1, preg_match('/Password: (\S+)/', Artisan::output(), $m));
        $this->assertTrue(Hash::check($m[1], User::withoutGlobalScopes()->sole()->password));
    }

    public function test_it_runs_once(): void
    {
        $this->artisan('portal:setup', [...$this->options, '--no-interaction' => true])->assertSuccessful();
        $this->artisan('portal:setup', [...$this->options, '--email' => 'other@example.com', '--no-interaction' => true])->assertFailed();

        $this->assertSame(1, User::withoutGlobalScopes()->count());
    }

    public function test_missing_details_create_nothing(): void
    {
        $this->artisan('portal:setup', ['--no-interaction' => true])->assertFailed();

        $this->assertSame([0, 0], [Tenant::count(), User::withoutGlobalScopes()->count()]);
    }
}
