<?php

namespace Tests\Feature\Dashboard;

use App\Domain\Notifications\Support\NotificationType;
use App\Domain\Notifications\Support\Notifier;
use App\Models\Asset;
use App\Models\Contractor;
use App\Models\Driver;
use App\Models\MainService;
use App\Models\Project;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderService;
use App\Models\Trip;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Trips\TripTestCase;

/**
 * Part 8.3 — the dashboard API: each role gets only the sections it may see, every number inside the scope of the
 * pages it summarises (a client his projects, a driver his own trips, a contractor user his drivers' and vehicles'
 * trips and his own resources), the figures are right, and the notification list is the caller's own latest ten.
 * One actor per test (the sanctum guard caches the first user).
 */
class DashboardApiTest extends TripTestCase
{
    private function dashboard(User $as): array
    {
        return $this->actingAs($as, 'web')->getJson('/api/v1/dashboard')->assertOk()->json('data');
    }

    private function statuses(array $data): array
    {
        return collect($data['trip_statuses'])->pluck('count', 'status')->all();
    }

    /** One completed, one awaiting, one cancelled trip — in the fixture's project. */
    private function threeTrips(): void
    {
        $this->tripIn(Trip::STATUS_COMPLETED);
        $this->tripIn(Trip::STATUS_AWAITING_CLIENT_APPROVAL);
        $this->tripIn(Trip::STATUS_CANCELLED);
    }

    // ── what each role gets ─────────────────────────────────────────

    public function test_staff_get_every_section(): void
    {
        $data = $this->dashboard($this->admin);

        foreach (['trips_30_days', 'trip_statuses', 'services_share', 'resources', 'purchase_orders', 'notifications', 'can_create_trip'] as $key) {
            $this->assertArrayHasKey($key, $data);
        }
        $this->assertCount(30, $data['trips_30_days']);
        $this->assertCount(5, $data['trip_statuses']);
    }

    public function test_the_auditor_gets_the_purchase_orders_section(): void
    {
        $this->assertArrayHasKey('purchase_orders', $this->dashboard($this->auditor));
    }

    public function test_data_entry_has_no_purchase_orders_section(): void
    {
        $data = $this->dashboard($this->dataEntry);

        $this->assertArrayNotHasKey('purchase_orders', $data);
        $this->assertArrayHasKey('resources', $data);
    }

    public function test_the_clients_project_manager_gets_trips_and_purchase_orders_but_no_resources(): void
    {
        $data = $this->dashboard($this->clientManager);

        $this->assertArrayHasKey('purchase_orders', $data);
        $this->assertArrayNotHasKey('resources', $data);
        $this->assertArrayHasKey('trip_statuses', $data);
    }

    public function test_the_clients_project_auditor_has_no_purchase_orders_either(): void
    {
        $data = $this->dashboard($this->clientAuditor);

        $this->assertArrayNotHasKey('purchase_orders', $data);
        $this->assertArrayNotHasKey('resources', $data);
    }

    public function test_the_driver_gets_his_trips_and_the_create_button_only(): void
    {
        $data = $this->dashboard($this->driver->user);

        $this->assertTrue($data['can_create_trip']);
        $this->assertArrayNotHasKey('resources', $data);
        $this->assertArrayNotHasKey('purchase_orders', $data);
    }

    public function test_only_the_driver_can_create_a_trip_from_the_dashboard(): void
    {
        $this->assertFalse($this->dashboard($this->admin)['can_create_trip']);
    }

    // ── the figures ─────────────────────────────────────────────────

    public function test_the_five_statuses_count_every_trip_and_the_chart_leaves_the_cancelled_out(): void
    {
        $this->threeTrips();

        $data = $this->dashboard($this->admin);

        $this->assertSame(['awaiting_client_approval' => 1, 'client_approved' => 0, 'client_issue' => 0, 'completed' => 1, 'cancelled' => 1], $this->statuses($data));
        $this->assertSame(2, array_sum(array_column($data['trips_30_days'], 'count')), 'the cancelled trip is not on the chart');
    }

    public function test_the_chart_covers_the_last_thirty_days_with_the_zero_days_and_today_last(): void
    {
        $this->createAwaiting(['trip_at' => '2026-02-20 09:00']); // "now" is 2026-03-01: 9 days ago
        $this->createAwaiting(['trip_at' => '2025-12-01 09:00']); // far out of the window

        $chart = $this->dashboard($this->admin)['trips_30_days'];

        $this->assertSame('2026-03-01', end($chart)['date']);
        $this->assertSame('2026-01-31', $chart[0]['date']);
        $this->assertSame(1, collect($chart)->firstWhere('date', '2026-02-20')['count']);
        $this->assertSame(1, array_sum(array_column($chart, 'count')));
    }

    public function test_the_services_share_counts_the_approved_trips_only_and_sums_to_a_hundred_percent(): void
    {
        $this->threeTrips();                              // completed (in), awaiting and cancelled (out)
        $this->tripIn(Trip::STATUS_CLIENT_APPROVED);      // in
        $this->tripIn(Trip::STATUS_CLIENT_ISSUE);         // out
        $other = MainService::factory()->create(['name' => 'Water Supply']);
        $this->tripAt('2026-03-01 08:00', Trip::STATUS_AWAITING_CLIENT_APPROVAL, ['main_service_id' => $other->id]);

        $share = $this->dashboard($this->admin)['services_share'];

        $this->assertCount(1, $share, 'a service with no approved trip is not on the donut');
        $this->assertSame('Solid Waste Transport', $share[0]['name']);
        $this->assertSame(2, $share[0]['count']);
        $this->assertEqualsWithDelta(100.0, $share[0]['percent'], 0.01);
    }

    public function test_the_resources_count_by_status(): void
    {
        Vehicle::whereKey($this->vehicle->id)->update(['operational_status' => 'on_maintenance']);
        Asset::whereKey($this->goingAsset->id)->update(['operational_status' => 'deactivated']);

        $resources = $this->dashboard($this->admin)['resources'];

        $this->assertSame(1, $resources['vehicles']['on_maintenance']);
        $this->assertSame(1, $resources['containers']['deactivated']);
        $this->assertSame(1, $resources['containers']['active']);
        $this->assertSame(0, array_sum($resources['tanks']));
        $this->assertSame(1, $resources['drivers']['active']);
    }

    public function test_purchase_orders_are_counted_by_their_items_status(): void
    {
        $this->line->forceFill(['max_trips' => 2, 'alert_percent' => 60])->save();
        $this->finalApprove($this->clientApprove($this->createAwaiting())); // completed: one of two left, under the 60% line

        $data = $this->dashboard($this->admin);

        $this->assertSame(['valid' => 0, 'near_exhaustion' => 1, 'exhausted' => 0], $data['purchase_orders']);
        $this->assertEquals(['count' => 1, 'cost' => 200.0], $data['purchase_orders_cost']['near_exhaustion'], '2 trips × 100');
        $this->assertSame(0, $data['purchase_orders_cost']['valid']['count']);
    }

    public function test_a_deactivated_purchase_order_is_not_counted(): void
    {
        $this->po->forceFill(['operational_status' => 'deactivated'])->save();

        $data = $this->dashboard($this->admin);

        $this->assertSame(['valid' => 0, 'near_exhaustion' => 0, 'exhausted' => 0], $data['purchase_orders']);
        $this->assertEquals(['count' => 0, 'cost' => 0.0], $data['purchase_orders_cost']['total']);
    }

    // ── scopes ──────────────────────────────────────────────────────

    public function test_staff_count_the_trips_of_every_project(): void
    {
        $this->createAwaiting();
        $other = Project::factory()->create();
        Trip::factory()->forProject($other)->create(['driver_id' => $this->driver->id, 'vehicle_id' => $this->vehicle->id, 'main_service_id' => $this->service->id]);

        $this->assertSame(2, array_sum($this->statuses($this->dashboard($this->admin))));
    }

    public function test_a_client_manager_sees_one_project_trip_not_the_other_companys(): void
    {
        $this->createAwaiting();
        $other = Project::factory()->create();
        Trip::factory()->forProject($other)->create(['driver_id' => $this->driver->id, 'vehicle_id' => $this->vehicle->id, 'main_service_id' => $this->service->id]);

        $this->assertSame(1, array_sum($this->statuses($this->dashboard($this->clientManager))));
    }

    public function test_a_driver_counts_only_his_own_trips(): void
    {
        $this->createByDriver();
        $other = Driver::factory()->create();
        $this->makeCompatible($other, $this->vehicle);
        $this->createAwaiting(['driver_id' => $other->id]);

        $this->assertSame(1, array_sum($this->statuses($this->dashboard($this->driver->user))));
    }

    public function test_a_contractor_user_sees_his_trips_and_his_resources_only(): void
    {
        $contractor = Contractor::factory()->create();
        Driver::whereKey($this->driver->id)->update(['contractor_id' => $contractor->id]);
        Vehicle::whereKey($this->vehicle->id)->update(['affiliation' => 'contractor', 'contractor_id' => $contractor->id]);
        $this->createAwaiting();

        $data = $this->dashboard(User::factory()->contractorUser($contractor)->create());

        $this->assertSame(1, array_sum($this->statuses($data)));
        $this->assertSame(1, $data['resources']['vehicles']['active']);
        $this->assertSame(1, $data['resources']['drivers']['active']);
        $this->assertSame(0, array_sum($data['resources']['containers']), 'the containers are not his');
        $this->assertArrayNotHasKey('purchase_orders', $data);
    }

    public function test_a_contractor_user_of_another_contractor_sees_nothing(): void
    {
        $this->createAwaiting();

        $data = $this->dashboard(User::factory()->contractorUser(Contractor::factory()->create())->create());

        $this->assertSame(0, array_sum($this->statuses($data)));
        $this->assertSame(0, array_sum($data['resources']['vehicles']));
    }

    // ── the client's dashboard (PH03_PLAN.md §3): the new keys ────────

    /**
     * Who gets which of the new keys: the trips ones (today, overall, by status) everyone who sees trips; "today's
     * total" all of them but the driver; the PO cost exactly who gets the PO counts; the asset split who gets resources.
     *
     * @return array<string, array{string, bool, bool, bool}> actor, today_total, purchase_orders_cost, resources
     */
    public static function newKeysByRole(): array
    {
        return [
            'system admin' => ['admin', true, true, true],
            'data entry' => ['dataEntry', true, false, true],
            'auditor' => ['auditor', true, true, true],
            'client project manager' => ['clientManager', true, true, false],
            'client project auditor' => ['clientAuditor', true, false, false],
            'contractor user' => ['contractor', true, false, true],
            'driver' => ['driver', false, false, false],
        ];
    }

    #[DataProvider('newKeysByRole')]
    public function test_each_role_gets_the_new_keys_it_may_see(string $who, bool $todayTotal, bool $poCost, bool $resources): void
    {
        $data = $this->dashboard($this->actor($who));

        $this->assertArrayHasKey('trips_today', $data);
        $this->assertCount(5, $data['trips_today']['statuses']);
        $this->assertArrayHasKey('trips_overall', $data);
        $this->assertSame(Trip::STATUSES, array_keys($data['trips_30_days'][0]['by_status']));

        $this->assertSame($todayTotal, array_key_exists('today_total', $data));
        $this->assertSame($poCost, array_key_exists('purchase_orders_cost', $data));
        $this->assertSame($poCost, array_key_exists('purchase_orders', $data), 'the cost goes with the counts');
        $this->assertSame($resources, array_key_exists('resources', $data));

        if ($resources) {
            $this->assertSame(['active', 'available', 'in_project', 'on_maintenance', 'deactivated'], array_keys($data['resources']['containers']));
            $this->assertSame(['active', 'available', 'in_project', 'on_maintenance', 'deactivated'], array_keys($data['resources']['tanks']));
        }
    }

    public function test_today_is_the_day_of_the_trip_in_the_apps_zone_hour_by_hour(): void
    {
        // "now" is 2026-03-01 10:00
        $this->tripAt('2026-03-01 00:10');
        $this->tripAt('2026-03-01 09:40', Trip::STATUS_CANCELLED);
        $this->tripAt('2026-03-01 23:30', Trip::STATUS_COMPLETED);
        $this->tripAt('2026-02-28 23:30');   // yesterday
        $this->tripAt('2026-03-02 00:00');   // tomorrow

        $data = $this->dashboard($this->admin);

        $this->assertSame('2026-03-01', $data['trips_today']['date']);
        $this->assertSame(3, $data['trips_today']['total']);
        $this->assertSame(['awaiting_client_approval' => 1, 'client_approved' => 0, 'client_issue' => 0, 'completed' => 1, 'cancelled' => 1],
            collect($data['trips_today']['statuses'])->pluck('count', 'status')->all());

        $series = collect($data['today_total']['series']);
        $this->assertSame(3, $data['today_total']['total']);
        $this->assertSame(range(0, 23), $series->pluck('hour')->all(), 'the 24 hours, the zero ones kept');
        $this->assertSame([0 => 1, 9 => 1, 23 => 1], $series->where('count', '>', 0)->pluck('count', 'hour')->all());
        $this->assertSame($data['trips_today']['total'], $series->sum('count'));
    }

    public function test_the_30_day_chart_has_every_status_by_day_and_its_count_leaves_the_cancelled_out(): void
    {
        $this->threeTrips();
        $this->tripAt('2026-02-20 09:00', Trip::STATUS_CANCELLED);

        $chart = collect($this->dashboard($this->admin)['trips_30_days']);

        $this->assertSame(['awaiting_client_approval' => 1, 'client_approved' => 0, 'client_issue' => 0, 'completed' => 1, 'cancelled' => 1], $chart->last()['by_status']);
        $this->assertSame(2, $chart->last()['count']);
        $this->assertSame(['awaiting_client_approval' => 0, 'client_approved' => 0, 'client_issue' => 0, 'completed' => 0, 'cancelled' => 1], $chart->firstWhere('date', '2026-02-20')['by_status']);
        $this->assertSame(0, $chart->firstWhere('date', '2026-02-20')['count']);
        $chart->each(fn (array $day) => $this->assertSame(array_sum($day['by_status']) - $day['by_status']['cancelled'], $day['count']));
    }

    public function test_the_overall_card_is_the_completed_share_of_every_trip_cancelled_included(): void
    {
        $this->assertEquals(['total' => 0, 'completed' => 0, 'completed_percent' => 0.0], $this->dashboard($this->admin)['trips_overall']);

        $this->threeTrips();

        $data = $this->dashboard($this->admin);

        $this->assertSame(['total' => 3, 'completed' => 1, 'completed_percent' => 33.3], $data['trips_overall']);
        $this->assertSame(array_sum($this->statuses($data)), $data['trips_overall']['total'], 'the total of the five statuses under it');
    }

    public function test_the_active_assets_split_into_available_and_in_a_project(): void
    {
        // the fixture: the going container is free, the returning one sits in the project
        Asset::factory()->tank()->create(['asset_capacity_category_id' => $this->capacity->id]);

        $resources = $this->dashboard($this->admin)['resources'];

        $this->assertSame(['active' => 2, 'available' => 1, 'in_project' => 1, 'on_maintenance' => 0, 'deactivated' => 0], $resources['containers']);
        $this->assertSame(['active' => 1, 'available' => 1, 'in_project' => 0, 'on_maintenance' => 0, 'deactivated' => 0], $resources['tanks']);
    }

    public function test_a_contractor_user_gets_the_split_of_his_own_assets_only(): void
    {
        $contractor = Contractor::factory()->create();
        $mine = Asset::factory()->container()->create(['affiliation' => 'contractor', 'contractor_id' => $contractor->id, 'asset_capacity_category_id' => $this->capacity->id]);
        $mine->forceFill(['project_id' => $this->project->id])->save();
        Asset::factory()->container()->create(['affiliation' => 'contractor', 'contractor_id' => $contractor->id, 'asset_capacity_category_id' => $this->capacity->id]);

        $containers = $this->dashboard(User::factory()->contractorUser($contractor)->create())['resources']['containers'];

        $this->assertSame(['active' => 2, 'available' => 1, 'in_project' => 1, 'on_maintenance' => 0, 'deactivated' => 0], $containers, 'not the two GCM containers of the fixture');
    }

    public function test_the_purchase_orders_cost_is_the_po_pages_own_cost(): void
    {
        $this->otherPurchaseOrder(); // 10 × 200 + 10 × 30 ancillary = 2,300, in another company's project

        $data = $this->dashboard($this->admin);
        $cost = $data['purchase_orders_cost'];

        $this->assertSame(__(config('purchase_orders.currency')), $cost['currency']);
        $this->assertEquals(['count' => 2, 'cost' => 11300.0], $cost['total'], '90 × 100 + 2,300');
        $this->assertEquals(['count' => 2, 'cost' => 11300.0], $cost['valid']);
        $this->assertEquals(['count' => 0, 'cost' => 0.0], $cost['exhausted']);
        $this->assertSame($cost['total']['count'], $cost['valid']['count'] + $cost['near_exhaustion']['count'] + $cost['exhausted']['count']);
        $this->assertEqualsWithDelta($cost['total']['cost'], $cost['valid']['cost'] + $cost['near_exhaustion']['cost'] + $cost['exhausted']['cost'], 0.001);
        $this->assertSame(array_sum($data['purchase_orders']), $cost['total']['count']);

        $stats = $this->actingAs($this->admin, 'web')->getJson('/api/v1/purchase-orders/stats')->assertOk()->json('data');
        $this->assertEqualsWithDelta($stats['cost_items_total'], $cost['total']['cost'], 0.001);
        $this->assertSame($stats['purchase_orders'], $cost['total']['count']);
    }

    public function test_a_client_manager_gets_the_cost_of_his_projects_pos_only(): void
    {
        $this->otherPurchaseOrder();

        $cost = $this->dashboard($this->clientManager)['purchase_orders_cost'];

        $this->assertEquals(['count' => 1, 'cost' => 9000.0], $cost['total'], 'the fixture PO only: 90 × 100');

        $stats = $this->actingAs($this->clientManager, 'web')->getJson('/api/v1/purchase-orders/stats')->assertOk()->json('data');
        $this->assertEqualsWithDelta($stats['cost_items_total'], $cost['total']['cost'], 0.001);
    }

    public function test_the_number_of_queries_does_not_grow_with_the_data(): void
    {
        $this->dashboard($this->admin); // warm-up: whatever is read once per process

        $queries = function () {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->dashboard($this->admin);
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };

        $before = $queries();

        foreach (range(1, 4) as $i) {
            $this->tripAt("2026-02-2{$i} 09:00", Trip::STATUS_COMPLETED, ['main_service_id' => MainService::factory()->create()->id]);
            $this->tripAt("2026-03-01 0{$i}:00");
        }
        $this->otherPurchaseOrder();
        Asset::factory()->tank()->count(3)->create(['asset_capacity_category_id' => $this->capacity->id]);

        $this->assertSame($before, $queries());
    }

    /** A trip row straight from the factory (no transition) of the fixture's project, driver, vehicle and service. */
    private function tripAt(string $at, string $status = Trip::STATUS_AWAITING_CLIENT_APPROVAL, array $attributes = []): Trip
    {
        return Trip::factory()->forProject($this->project)->status($status)->create([
            'trip_at' => $at,
            'driver_id' => $this->driver->id,
            'vehicle_id' => $this->vehicle->id,
            'main_service_id' => $this->service->id,
            ...$attributes,
        ]);
    }

    /** An active PO of another company's project: one "trips and ancillary" item, 10 × 200 + 10 × 30 = 2,300. */
    private function otherPurchaseOrder(): PurchaseOrder
    {
        return PurchaseOrder::factory()->forProject(Project::factory()->create())->between('2026-01-01', '2026-05-30')
            ->withLine(['max_trips' => 10, 'trip_cost' => 200, 'quota_method' => PurchaseOrderService::METHOD_TRIPS_AND_ANCILLARY, 'ancillary_cost_per_trip' => 30])
            ->create();
    }

    private function actor(string $who): User
    {
        return match ($who) {
            'driver' => $this->driver->user,
            'contractor' => User::factory()->contractorUser(Contractor::factory()->create())->create(),
            default => $this->{$who},
        };
    }

    // ── notifications ───────────────────────────────────────────────

    public function test_the_notifications_are_the_callers_latest_ten(): void
    {
        foreach (range(1, 12) as $i) {
            Notifier::send($this->tenant->id, NotificationType::TRIP_CANCELLED, collect([$this->admin]), ['code' => "ALN-T{$i}"], subject: "ALN-T{$i}");
        }
        Notifier::send($this->tenant->id, NotificationType::TRIP_CANCELLED, collect([$this->dataEntry]), ['code' => 'ALN-X'], subject: 'ALN-X');

        $rows = $this->dashboard($this->admin)['notifications'];

        $this->assertCount(10, $rows);
        $this->assertSame('ALN-T12', $rows[0]['subject']);
        $this->assertNotContains('ALN-X', array_column($rows, 'subject'));
    }

    public function test_a_guest_gets_401(): void
    {
        $this->getJson('/api/v1/dashboard')->assertUnauthorized();
    }
}
