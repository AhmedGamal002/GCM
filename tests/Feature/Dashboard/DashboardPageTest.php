<?php

namespace Tests\Feature\Dashboard;

use App\Models\Contractor;
use App\Models\User;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Trips\TripTestCase;

/**
 * The dashboard page (Blade shell, part 8.3 redesigned by the client's PH03 spec «GCM_dashboard_all_roles»): every
 * signed-in tenant user opens it with the blocks the API fills (row 1 welcome · today's total · slider, row 2 the two
 * trip cards, row 3 contracts · services, row 4 notifications — which of them show is the API's call), the driver (and
 * only the driver) gets the "Add a new trip" button with its illustration, a contractor user's resource slides say
 * "across your company", and a guest is sent to login. The top bar's date carries its icon and class on every page.
 */
class DashboardPageTest extends TripTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    private function user(string $who): User
    {
        return match ($who) {
            'admin' => $this->admin,
            'dataEntry' => $this->dataEntry,
            'auditor' => $this->auditor,
            'client' => $this->clientManager,
            'clientAuditor' => $this->clientAuditor,
            'driver' => $this->driver->user,
            'contractor' => User::factory()->contractorUser(Contractor::factory()->create())->create(),
        };
    }

    #[DataProvider('everyone')]
    public function test_every_role_opens_the_dashboard_with_its_blocks(string $who): void
    {
        $response = $this->actingAs($this->user($who), 'web')->get('/dashboard')->assertOk()
            ->assertSee('dashboardConfig', false);

        foreach (['db-welcome-col', 'db-today-col', 'db-slides', 'db-trips-chart', 'db-overall-gauge', 'db-overall-statuses', 'db-po-statuses', 'db-services-chart', 'db-notifications'] as $id) {
            $response->assertSee('id="'.$id.'"', false);
        }
        $response->assertSee(route('pages-account-settings-account'), false);
    }

    public static function everyone(): array
    {
        return [
            'system admin' => ['admin'], 'data entry' => ['dataEntry'], 'auditor' => ['auditor'], 'client manager' => ['client'],
            'client auditor' => ['clientAuditor'], 'driver' => ['driver'], 'contractor user' => ['contractor'],
        ];
    }

    public function test_the_slider_illustrations_are_in_place(): void
    {
        foreach (['trips', 'drivers', 'vehicles', 'containers', 'tanks', 'contracts', 'add-trip'] as $name) {
            $this->assertFileExists(public_path('assets/img/dashboard/'.$name.'.png'));
        }

        $this->actingAs($this->admin, 'web')->get('/dashboard')->assertOk()
            ->assertSee(json_encode(asset('assets/img/dashboard/trips.png')), false) // inside window.dashboardConfig
            ->assertSee(asset('assets/img/dashboard/contracts.png'), false);
    }

    public function test_only_the_driver_gets_the_add_trip_button(): void
    {
        $this->actingAs($this->driver->user, 'web')->get('/dashboard')->assertOk()
            ->assertSee(route('app-driver-trip-add'), false)
            ->assertSee(asset('assets/img/dashboard/add-trip.png'), false);
    }

    public function test_staff_do_not_get_the_add_trip_button_of_the_driver(): void
    {
        $this->actingAs($this->admin, 'web')->get('/dashboard')->assertOk()
            ->assertDontSee(route('app-driver-trip-add'), false)
            ->assertDontSee(asset('assets/img/dashboard/add-trip.png'), false);
    }

    public function test_a_contractor_user_reads_his_resources_as_his_company_s(): void
    {
        app()->setLocale('ar');

        $this->actingAs($this->user('contractor'), 'web')->withSession(['locale' => 'ar'])->get('/dashboard')->assertOk()
            ->assertSee(json_encode(__('Across your company')), false)
            ->assertDontSee(json_encode(__('Across the system')), false);
    }

    public function test_staff_read_their_resources_across_the_system(): void
    {
        app()->setLocale('ar');

        $this->actingAs($this->admin, 'web')->withSession(['locale' => 'ar'])->get('/dashboard')->assertOk()
            ->assertSee(json_encode(__('Across the system')), false)
            ->assertDontSee(json_encode(__('Across your company')), false);
    }

    public function test_the_welcome_card_and_the_account_menu_show_the_role_as_people_read_it(): void
    {
        app()->setLocale('ar');

        $html = $this->actingAs($this->driver->user, 'web')->withSession(['locale' => 'ar'])->get('/dashboard')->assertOk()->getContent();

        $this->assertStringContainsString(__('Welcome back').' '.e($this->driver->user->name), $html);
        $this->assertStringContainsString(__('Driver'), $html);
        $this->assertStringNotContainsString('driver &mdash;', $html);
        $this->assertDoesNotMatchRegularExpression('/>\s*driver\s*</', $html, 'the raw role name shows in the account menu');
    }

    public function test_the_top_bar_date_carries_its_icon_and_style(): void
    {
        $html = $this->actingAs($this->admin, 'web')->get('/dashboard')->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/class="gcm-navbar-datetime[^"]*"><i class="ti ti-calendar-time"[^>]*><\/i><span id="navbar-datetime"><\/span>/', $html);
        $this->assertDoesNotMatchRegularExpression('/id="navbar-datetime"[^>]*text-muted/', $html);
    }

    public function test_a_guest_is_sent_to_login(): void
    {
        $this->get('/dashboard')->assertRedirect();
    }
}
