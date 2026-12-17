<?php

namespace Tests\Feature\Trips;

use App\Models\Company;
use App\Models\Project;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderService;
use App\Models\Trip;
use App\Models\User;

/**
 * PH03 (the 12-12 sheet) rows 5, 7, 10, 11, 12 — the trips table of a client company's, a project's, a main / sub service's and a
 * PO's details page (tenant/trips/_entity-trips + trip/entity-trips.js, the same table as the vehicle's / driver's /
 * contractor's), and the trips list's `purchase_order_id` filter behind the PO's: only for whoever may open that PO
 * (PurchaseOrderPolicy::view), or data entry — who sees every trip but no PO — would learn which trip is on which
 * PO. One actor per test.
 */
class EntityTripsTablesTest extends TripTestCase
{
    // ── the pages ───────────────────────────────────────────────────

    public function test_every_details_page_carries_its_trips_table_for_the_admin(): void
    {
        $this->withoutVite();
        $this->actingAs($this->admin, 'web');

        foreach ($this->pages() as $kind => [$url, $param]) {
            $this->get($url)->assertOk()
                ->assertSee('id="et-table"', false)
                ->assertSee('kind: "'.$kind.'"', false)
                ->assertSee('fixedParam: "'.$param.'"', false)
                ->assertSee('app\/trip\/view', false);
        }
    }

    public function test_a_page_leaves_out_the_columns_and_pickers_it_already_fixes(): void
    {
        $this->withoutVite();
        $this->actingAs($this->admin, 'web');
        $pages = $this->pages();

        // a company's: no client column or picker; its projects are the project picker's
        $this->get($pages['company'][0])->assertOk()
            ->assertSee('columns: {"driver":true,"vehicle":true,"client":false,"project":true}', false)
            ->assertSee('pickers: ["project","driver","service"]', false)
            ->assertDontSee('id="et-company"', false);

        // a project's and a PO's: neither the client nor the project
        foreach (['project', 'purchase_order'] as $kind) {
            $this->get($pages[$kind][0])->assertOk()
                ->assertSee('columns: {"driver":true,"vehicle":true,"client":false,"project":false}', false)
                ->assertSee('pickers: ["driver","service"]', false)
                ->assertDontSee('id="et-project"', false);
        }

        // a service's: every column, no service picker
        foreach (['main_service', 'sub_service'] as $kind) {
            $this->get($pages[$kind][0])->assertOk()
                ->assertSee('columns: {"driver":true,"vehicle":true,"client":true,"project":true}', false)
                ->assertSee('pickers: ["company","project","driver"]', false)
                ->assertDontSee('id="et-service"', false);
        }
    }

    public function test_data_entry_gets_the_tables_of_the_pages_he_opens(): void
    {
        $this->withoutVite();
        $this->actingAs($this->dataEntry, 'web');
        $pages = $this->pages();

        foreach (['company', 'project', 'main_service', 'sub_service'] as $kind) {
            $this->get($pages[$kind][0])->assertOk()->assertSee('kind: "'.$kind.'"', false)->assertSee('id="et-driver"', false);
        }
        // the PO's page isn't his (no PO access at all)
        $this->get($pages['purchase_order'][0])->assertForbidden();
    }

    public function test_the_auditor_gets_the_po_pages_table_with_its_pickers(): void
    {
        $this->withoutVite();
        $this->actingAs($this->auditor, 'web');

        $this->get($this->pages()['purchase_order'][0])->assertOk()
            ->assertSee('kind: "purchase_order"', false)
            ->assertSee('id="et-driver"', false)
            ->assertSee('id="et-service"', false);
    }

    public function test_a_client_manager_on_a_po_page_gets_his_own_trip_pages_and_no_pickers(): void
    {
        $this->withoutVite();
        $this->actingAs($this->clientManager, 'web');

        $this->get($this->pages()['purchase_order'][0])->assertOk()
            ->assertSee('kind: "purchase_order"', false)
            ->assertSee('client-trip\/view', false)
            ->assertDontSee('app\/trip\/view', false)
            ->assertSee('pickers: []', false)
            ->assertDontSee('id="et-driver"', false);
    }

    // ── the purchase_order_id filter ────────────────────────────────

    public function test_the_po_filter_keeps_the_trips_on_that_pos_items_only(): void
    {
        [$onPo, $withoutPo, $onOther] = $this->threeTrips();

        $this->actingAs($this->admin, 'web');

        $this->assertSame([$onPo->id], array_column($this->getJson("/api/v1/trips?purchase_order_id={$this->po->id}")->assertOk()->json('data'), 'id'));
        $this->assertSame([$onOther->id], array_column($this->getJson("/api/v1/trips?purchase_order_id={$onOther->purchaseOrderService->purchase_order_id}")->assertOk()->json('data'), 'id'));
        $this->assertCount(3, $this->getJson('/api/v1/trips')->assertOk()->json('data'));
    }

    public function test_a_cancelled_trip_stays_in_its_pos_table(): void
    {
        $trip = $this->createAwaiting();
        $this->cancel($trip);

        $this->actingAs($this->auditor, 'web');

        $rows = $this->getJson("/api/v1/trips?purchase_order_id={$this->po->id}")->assertOk()->json('data');
        $this->assertSame([[$trip->id, Trip::STATUS_CANCELLED]], array_map(fn ($r) => [$r['id'], $r['status']], $rows));
    }

    public function test_data_entry_may_not_ask_which_trips_are_on_a_po(): void
    {
        $this->createAwaiting();

        $this->actingAs($this->dataEntry, 'web');

        $this->getJson("/api/v1/trips?purchase_order_id={$this->po->id}")->assertForbidden();
        $this->get("/api/v1/trips/export?format=xlsx&purchase_order_id={$this->po->id}")->assertForbidden();
        // the rest of the list is still his
        $this->getJson('/api/v1/trips')->assertOk();
    }

    public function test_a_client_manager_may_filter_by_his_own_pos_only(): void
    {
        [$onPo, , $onOther] = $this->threeTrips();

        $this->actingAs($this->clientManager, 'web');

        $this->assertSame([$onPo->id], array_column($this->getJson("/api/v1/trips?purchase_order_id={$this->po->id}")->assertOk()->json('data'), 'id'));
        // another client's PO: not even an empty list
        $this->getJson("/api/v1/trips?purchase_order_id={$onOther->purchaseOrderService->purchase_order_id}")->assertForbidden();
    }

    public function test_a_client_manager_of_some_projects_may_not_ask_about_another_projects_po(): void
    {
        $this->createAwaiting();
        $second = Project::factory()->for($this->company)->create();
        $manager = User::factory()->client($this->company, 'client_project_manager', false)->create();
        $manager->projects()->attach($second);

        $this->actingAs($manager, 'web');

        $this->getJson("/api/v1/trips?purchase_order_id={$this->po->id}")->assertForbidden();
    }

    public function test_an_unknown_po_is_refused_like_one_he_may_not_see(): void
    {
        $this->actingAs($this->admin, 'web');

        $this->getJson('/api/v1/trips?purchase_order_id=999999')->assertForbidden();
    }

    // ── helpers ────────────────────────────────────────────────────

    /** @return array<string, array{0: string, 1: string}> kind => [the page, the param it fixes] */
    private function pages(): array
    {
        return [
            'company' => ["/app/company/view/{$this->company->id}", 'company_id'],
            'project' => ["/app/project/view/{$this->project->id}", 'project_id'],
            'main_service' => ["/app/main-service/view/{$this->service->id}", 'main_service_id'],
            'sub_service' => ["/app/sub-service/view/{$this->sub->id}", 'sub_service_id'],
            'purchase_order' => ["/app/po/view/{$this->po->id}", 'purchase_order_id'],
        ];
    }

    /**
     * A trip on the fixture's PO, one of the same project without a PO, and one on another client's PO.
     *
     * @return array{0: Trip, 1: Trip, 2: Trip}
     */
    private function threeTrips(): array
    {
        $onPo = $this->createAwaiting();
        $withoutPo = Trip::factory()->create(['project_id' => $this->project->id, 'trip_at' => '2026-02-20 10:00']);

        $otherProject = Project::factory()->for(Company::factory()->create(['prefix' => 'OTH']))->create();
        $otherLine = PurchaseOrderService::factory()->create([
            'purchase_order_id' => PurchaseOrder::factory()->forProject($otherProject)->create()->id,
        ]);
        $onOther = Trip::factory()->create([
            'project_id' => $otherProject->id,
            'trip_at' => '2026-02-21 10:00',
            'requires_purchase_order' => true,
            'main_service_id' => $otherLine->main_service_id,
            'purchase_order_service_id' => $otherLine->id,
        ]);

        return [$onPo, $withoutPo, $onOther];
    }
}
