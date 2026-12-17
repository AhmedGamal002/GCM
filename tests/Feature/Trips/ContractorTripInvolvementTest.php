<?php

namespace Tests\Feature\Trips;

use App\Domain\Notifications\Support\NotificationType;
use App\Models\Asset;
use App\Models\Contractor;
use App\Models\Driver;
use App\Models\Trip;
use App\Models\User;
use App\Models\UserNotification;

/**
 * PH03 row 7 (2026-12-10, revising ج19): a contractor's trips are the ones its driver, vehicle, going or returning
 * container/tank took part in — Trip::scopeInvolvingContractor. Besides what a contractor user sees
 * (ContractorTripApiTest, TripVisibilityTest), the same rule drives the `contractor_id` filter of the trips list and
 * the reports, the contractor details page's figures and trips table, and who is notified. One actor per test.
 */
class ContractorTripInvolvementTest extends TripTestCase
{
    private Contractor $contractor;

    protected function setUp(): void
    {
        parent::setUp();

        $this->contractor = Contractor::factory()->create(['name' => 'Desert Haulage']);
    }

    private function hisAsset(int $assetId): void
    {
        Asset::whereKey($assetId)->update(['affiliation' => 'contractor', 'contractor_id' => $this->contractor->id]);
    }

    /** @return list<int> */
    private function listed(string $uri): array
    {
        return collect($this->actingAs($this->admin, 'web')->getJson('/api/v1/'.$uri)->assertOk()->json('data'))->pluck('id')->sort()->values()->all();
    }

    public function test_the_trips_list_filter_counts_its_containers(): void
    {
        $trip = $this->createAwaiting();
        $this->createAwaiting(); // another pair of containers, GCM's
        $this->hisAsset($trip->returning_asset_id);

        $this->assertSame([$trip->id], $this->listed("trips?contractor_id={$this->contractor->id}"));
    }

    public function test_the_reports_filter_counts_its_containers(): void
    {
        $trip = $this->createAwaiting();
        $this->hisAsset($trip->going_asset_id);

        $codes = collect($this->actingAs($this->admin, 'web')->getJson("/api/v1/reports/trips-summary?contractor_id={$this->contractor->id}")
            ->assertOk()->json('data'))->pluck('code')->all();

        $this->assertSame([$trip->code], $codes);
    }

    public function test_the_details_page_counts_each_trip_it_took_part_in_once_and_not_the_cancelled(): void
    {
        // both containers of one trip are his: one trip
        $both = $this->createAwaiting();
        $this->hisAsset($both->going_asset_id);
        $this->hisAsset($both->returning_asset_id);

        // his driver on another
        $driver = Driver::factory()->create();
        $this->makeCompatible($driver, $this->vehicle);
        $this->createAwaiting(['driver_id' => $driver->id]);
        Driver::whereKey($driver->id)->update(['contractor_id' => $this->contractor->id]);

        // a cancelled one with his container, and one that isn't his at all
        $cancelled = $this->createAwaiting();
        $this->hisAsset($cancelled->going_asset_id);
        $this->cancel($cancelled);
        $this->createAwaiting();

        $this->actingAs($this->admin, 'web')->getJson("/api/v1/contractors/{$this->contractor->id}")->assertOk()
            ->assertJsonPath('data.trip_stats.trips', 2);
    }

    public function test_a_list_row_has_no_trip_figures(): void
    {
        $row = collect($this->actingAs($this->admin, 'web')->getJson('/api/v1/contractors')->assertOk()->json('data'))
            ->firstWhere('id', $this->contractor->id);

        $this->assertArrayNotHasKey('trip_stats', $row);
    }

    public function test_the_details_page_shows_its_trips_table(): void
    {
        $this->withoutVite();

        $this->actingAs($this->admin, 'web')->get("/app/contractor/view/{$this->contractor->id}")->assertOk()
            ->assertSee('id="et-table"', false)
            ->assertSee('kind: "contractor"', false)
            ->assertSee('id="cv-stat-trips"', false);
    }

    public function test_the_contractor_users_of_a_container_are_notified(): void
    {
        $user = User::factory()->contractorUser($this->contractor)->create();
        $this->hisAsset($this->goingAsset->id);

        $trip = $this->createAwaiting();
        $this->assertSame($this->goingAsset->id, $trip->going_asset_id);

        $this->assertTrue(UserNotification::query()->withoutGlobalScopes()
            ->where('user_id', $user->id)->where('type', NotificationType::TRIP_CREATED)->exists());
        $this->assertSame(Trip::STATUS_AWAITING_CLIENT_APPROVAL, $trip->status);
    }
}
