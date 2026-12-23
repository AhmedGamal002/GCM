<?php

namespace Tests\Feature\Settings;

use App\Domain\Otp\OtpScope;
use App\Domain\Otp\OtpService;
use App\Domain\Settings\Support\GeneralSettings;
use App\Models\OtpChallenge;
use App\Models\PlatformAdmin;
use App\Models\Tenant;
use App\Models\TenantSetting;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** How many hours a sign-in lasts — General Settings, system admin only. */
class GeneralSettingsTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/api/v1/settings/general';

    private Tenant $tenant;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        config(['session.sign_in_minutes' => 1440]);
        $this->seed(RoleSeeder::class);
        $this->tenant = Tenant::create(['name' => 'GCM', 'slug' => 'gcm', 'status' => 'active']);
        app()->instance('tenant', $this->tenant);
        $this->admin = User::factory()->create(['email' => 'admin@example.com', 'password' => bcrypt('secret-password')])->assignRole('system_admin');
    }

    private function signIn(): void
    {
        $this->withHeader('Referer', config('app.url'))
            ->postJson('/api/v1/auth/login', ['email' => 'admin@example.com', 'password' => 'secret-password'])->assertOk();
    }

    private function save(array $data = [])
    {
        return $this->patchJson(self::URL, [...['sign_in_hours' => 24], ...$data]);
    }

    public function test_nothing_is_set_at_first_and_the_server_default_is_shown_in_hours(): void
    {
        $this->actingAs($this->admin, 'web')->getJson(self::URL)->assertOk()
            ->assertExactJson(['data' => ['sign_in_hours' => 24]]);
    }

    public function test_the_system_admin_saves_it(): void
    {
        $this->actingAs($this->admin, 'web');

        $this->save(['sign_in_hours' => '8'])->assertOk()->assertExactJson(['data' => ['sign_in_hours' => 8]]);
        $this->getJson(self::URL)->assertJsonPath('data.sign_in_hours', 8);
        $this->assertSame(1, TenantSetting::count());
    }

    #[DataProvider('refused')]
    public function test_a_wrong_value_is_refused_under_its_field(array $data, string $field): void
    {
        $this->actingAs($this->admin, 'web');
        $this->save($data)->assertUnprocessable()->assertJsonValidationErrors($field);
        $this->assertSame(0, TenantSetting::count());
    }

    public static function refused(): array
    {
        return [
            'no hours' => [['sign_in_hours' => ''], 'sign_in_hours'],
            'zero hours' => [['sign_in_hours' => 0], 'sign_in_hours'],
            'more than a week' => [['sign_in_hours' => 169], 'sign_in_hours'],
            'part of an hour' => [['sign_in_hours' => 1.5], 'sign_in_hours'],
        ];
    }

    #[DataProvider('otherRoles')]
    public function test_nobody_else_reads_or_changes_it(string $role): void
    {
        $this->actingAs(User::factory()->create()->assignRole($role), 'web');

        $this->getJson(self::URL)->assertForbidden();
        $this->save()->assertForbidden();
        $this->assertSame(0, TenantSetting::count());
    }

    public static function otherRoles(): array
    {
        return array_map(fn (string $r) => [$r], ['data_entry', 'auditor', 'driver', 'contractor_user', 'client_project_manager', 'client_project_auditor']);
    }

    public function test_the_page_has_the_field(): void
    {
        $this->actingAs($this->admin, 'web')->get('/app/settings')->assertOk()
            ->assertSee('id="sign_in_hours"', false);
    }

    public function test_the_sign_in_ends_after_the_hours_set_whatever_is_done_meanwhile(): void
    {
        $this->signIn();
        $this->save(['sign_in_hours' => 2])->assertOk();

        $this->travel(119)->minutes();
        $this->getJson('/api/v1/me')->assertOk();
        $this->travel(2)->minutes();
        $this->getJson('/api/v1/me')->assertUnauthorized()->assertJsonPath('code', 'session_ended');
    }

    public function test_a_longer_sign_in_lasts_beyond_a_day_without_being_used(): void
    {
        $this->signIn();
        $this->save(['sign_in_hours' => 168])->assertOk();

        $this->travel(167)->hours(); // not a single request meanwhile
        $this->getJson('/api/v1/me')->assertOk();
        $this->travel(61)->minutes();
        $this->getJson('/api/v1/me')->assertUnauthorized();
    }

    public function test_the_session_is_kept_at_least_as_long_as_the_longest_sign_in(): void
    {
        $this->assertGreaterThanOrEqual(168 * 60, config('session.lifetime'));
    }

    public function test_a_shorter_duration_ends_older_sign_ins_at_once(): void
    {
        $this->signIn();
        $this->travel(5)->hours();
        $this->save(['sign_in_hours' => 4])->assertOk();

        $this->getJson('/api/v1/me')->assertUnauthorized()->assertJsonPath('code', 'session_ended');
    }

    public function test_the_pages_count_down_to_the_new_end(): void
    {
        $this->signIn();
        $this->save(['sign_in_hours' => 3])->assertOk();

        $this->assertSame(1, preg_match('/gcmSignInEndsIn = (\d+);/', $this->get('/dashboard')->assertOk()->getContent(), $m));
        $this->assertEqualsWithDelta(3 * 3600, (int) $m[1], 5);
    }

    public function test_the_verification_code_stays_accepted_for_the_same_time(): void
    {
        TenantSetting::create(['key' => 'sign_in_hours', 'value' => '48']);
        $request = Request::create('/');
        OtpChallenge::forceCreate([
            'tenant_id' => $this->tenant->id, 'user_id' => $this->admin->id, 'scope' => OtpScope::of($request->setUserResolver(fn () => $this->admin)),
            'code_hash' => str_repeat('a', 64), 'expires_at' => now()->addMinutes(10), 'verified_at' => now(), 'last_sent_at' => now(),
        ]);

        $this->travel(47)->hours();
        $this->assertTrue(app(OtpService::class)->isVerified($this->admin, $request));
        $this->travel(2)->hours();
        $this->assertFalse(app(OtpService::class)->isVerified($this->admin, $request));
    }

    public function test_one_tenants_settings_do_not_reach_another(): void
    {
        $this->actingAs($this->admin, 'web');
        $this->save(['sign_in_hours' => 5])->assertOk();

        $other = Tenant::create(['name' => 'Other', 'slug' => 'other', 'status' => 'active']);
        $settings = app(GeneralSettings::class);
        $this->assertSame(1440, $settings->signInMinutes($other->id));
        $this->assertSame(300, $settings->signInMinutes($this->tenant->id));
    }

    public function test_the_super_admin_is_still_signed_out_after_a_day_without_use(): void
    {
        PlatformAdmin::create(['name' => 'Super Admin', 'email' => 'super@product.test', 'password' => bcrypt('secret-password')]);
        $login = fn () => $this->post('/platform/login', ['email' => 'super@product.test', 'password' => 'secret-password'])->assertRedirect(route('platform.dashboard'));

        $login();
        $this->travel(20)->hours();
        $this->get('/platform/dashboard')->assertOk();
        $this->travel(20)->hours(); // used in between, so still in
        $this->get('/platform/dashboard')->assertOk();
        $this->travel(25)->hours();
        $this->get('/platform/dashboard')->assertRedirect(route('platform.login'));
        $this->assertGuest('platform');

        $login();
        $this->get('/platform/dashboard')->assertOk();
    }
}
