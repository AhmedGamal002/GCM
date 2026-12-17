<?php

namespace Tests\Feature\Trips;

use App\Domain\PurchaseOrders\Actions\UpdatePurchaseOrderStatusAction;
use App\Domain\PurchaseOrders\Quota\QuotaBalances;
use App\Domain\Trips\Actions\AcceptClientObjectionAction;
use App\Domain\Trips\Actions\CreateTripByStaffAction;
use App\Domain\Trips\Actions\RejectClientObjectionAction;
use App\Domain\Trips\Actions\UpdateTripAction;
use App\Models\Project;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderService;
use App\Models\QuotaLedgerEntry;
use App\Models\Trip;
use Illuminate\Validation\ValidationException;

/**
 * The trip side of the quota ledger: the line and its cost are picked when
 * the trip is created, but it is deducted only when it is COMPLETED (ج1 as
 * revised 2026-12-13 — the client's approval alone deducts nothing, whether
 * or not the client approved first) — even past the balance (ب6), given back
 * on cancel (ج2), re-charged when the date, project, service or PO changes
 * (ب7), and the trip keeps its own cost otherwise (ب3).
 */
class TripQuotaTest extends TripTestCase
{
    /** What GCM adds when it completes a driver's trip (the driver may leave the sub-service and the facility out). */
    private function driverTripCompletion(): array
    {
        return ['sub_service_id' => $this->sub->id, 'intermediate_facility_id' => $this->facility->id];
    }

    /** A staff trip taken through the client's approval and the final approval — deducted, as a completed trip is. */
    private function completed(array $overrides = []): Trip
    {
        return $this->finalApprove($this->clientApprove($this->createAwaiting($overrides)));
    }

    public function test_creating_a_trip_picks_the_line_and_cost_but_deducts_nothing(): void
    {
        $trip = $this->createAwaiting();

        $this->assertSame($this->line->id, $trip->purchase_order_service_id);
        $this->assertTrue($trip->requires_purchase_order);
        $this->assertSame('100.00', $trip->trip_cost);
        $this->assertSame('0.00', $trip->ancillary_cost);
        $this->assertSame(0, QuotaLedgerEntry::count());
        $this->assertSame(0, $this->tripsUsed());
    }

    public function test_the_clients_approval_deducts_nothing(): void
    {
        $this->clientApprove($this->createAwaiting());

        $this->assertSame(0, QuotaLedgerEntry::count());
        $this->assertSame(0, $this->tripsUsed());
    }

    public function test_completing_the_trip_deducts_it_with_its_cost(): void
    {
        $trip = $this->completed();

        $entry = QuotaLedgerEntry::sole();
        $this->assertSame($trip->id, $entry->trip_id);
        $this->assertSame(QuotaLedgerEntry::TYPE_CONSUME, $entry->type);
        $this->assertSame('100.00', $entry->trip_cost_delta);
        $this->assertSame($this->admin->id, $entry->created_by, 'the one who completed it');
        $this->assertSame(1, $this->tripsUsed());
    }

    public function test_the_final_approval_after_the_client_deducts_exactly_once(): void
    {
        $trip = $this->clientApprove($this->createAwaiting());
        $this->assertSame(0, QuotaLedgerEntry::count());

        $this->finalApprove($trip);

        $this->assertSame(1, QuotaLedgerEntry::count());
        $this->assertSame(1, $this->tripsUsed());
    }

    public function test_the_final_approval_without_the_client_deducts_at_completion(): void
    {
        $trip = $this->createAwaiting();
        $this->assertSame(0, $this->tripsUsed());

        $this->finalApprove($trip, $this->completion());

        $this->assertSame(1, QuotaLedgerEntry::count());
        $this->assertSame(1, $this->tripsUsed());
    }

    public function test_a_trip_created_completed_is_deducted_at_once(): void
    {
        app(CreateTripByStaffAction::class)->execute($this->admin, $this->staffData(['requires_client_approval' => false]), [], $this->completion());

        $this->assertSame(1, QuotaLedgerEntry::count());
        $this->assertSame(1, $this->tripsUsed());
    }

    public function test_rejecting_the_clients_objection_deducts_at_completion(): void
    {
        $trip = $this->clientReject($this->createAwaiting());
        $this->assertSame(0, $this->tripsUsed());

        app(RejectClientObjectionAction::class)->execute($trip, $this->admin, $this->completion());

        $this->assertSame(1, $this->tripsUsed());
    }

    public function test_the_completion_deducts_the_cost_picked_at_creation(): void
    {
        $trip = $this->clientApprove($this->createAwaiting());
        $this->line->forceFill(['trip_cost' => 150])->save(); // the PO's cost changes later (ب3)

        $this->finalApprove($trip);

        $this->assertSame(100.0, QuotaBalances::for($this->line)->tripCostUsed);
    }

    public function test_an_ancillary_line_charges_its_ancillary_cost_too(): void
    {
        $this->line->forceFill(['quota_method' => 'trips_and_ancillary', 'ancillary_cost_per_trip' => 30])->save();

        $trip = $this->completed();

        $this->assertSame('30.00', $trip->ancillary_cost);
        $this->assertSame(30.0, QuotaBalances::for($this->line)->ancillaryUsed);
    }

    public function test_a_trip_is_charged_even_past_the_balance(): void
    {
        $this->line->forceFill(['max_trips' => 1])->save();

        $this->completed();
        $this->completed();

        $balance = QuotaBalances::for($this->line);
        $this->assertSame(-1, $balance->tripsRemaining());
        $this->assertSame(2, Trip::count());
    }

    public function test_only_completed_trips_hold_the_quota(): void
    {
        $this->tripIn(Trip::STATUS_AWAITING_CLIENT_APPROVAL);
        $this->tripIn(Trip::STATUS_CLIENT_ISSUE);
        $this->tripIn(Trip::STATUS_CLIENT_APPROVED);
        $this->assertSame(0, $this->tripsUsed(), 'Awaiting, rejected or only approved by the client: nothing deducted.');

        $this->tripIn(Trip::STATUS_COMPLETED);
        $this->assertSame(1, $this->tripsUsed());

        $this->tripIn(Trip::STATUS_CANCELLED);
        $this->assertSame(1, $this->tripsUsed());
    }

    public function test_cancelling_releases_and_a_second_cancel_is_refused(): void
    {
        $trip = $this->completed();
        $this->cancel($trip);

        $this->assertSame(0, $this->tripsUsed());
        $this->assertSame(2, QuotaLedgerEntry::count());

        $this->expectException(\App\Domain\Trips\Exceptions\TripTransitionNotAllowedException::class);
        $this->cancel($trip);
    }

    public function test_cancelling_a_trip_awaiting_or_approved_by_the_client_writes_nothing(): void
    {
        $this->cancel($this->createAwaiting());
        $this->cancel($this->clientApprove($this->createAwaiting()));

        $this->assertSame(0, QuotaLedgerEntry::count());
    }

    public function test_cancelling_after_the_final_approval_gives_the_quota_back(): void
    {
        $trip = $this->tripIn(Trip::STATUS_COMPLETED);
        $this->assertSame(1, $this->tripsUsed());

        $this->cancel($trip);

        $this->assertSame(0, $this->tripsUsed());
        $this->assertSame(0.0, QuotaBalances::for($this->line)->tripCostUsed);
    }

    // ------------------------------------------------------------ ب3 / ب7

    public function test_an_edit_that_touches_neither_date_project_service_nor_po_keeps_the_cost(): void
    {
        $trip = $this->completed();
        $this->line->forceFill(['trip_cost' => 150])->save(); // the PO's cost changes later (ب3)

        $trip = app(UpdateTripAction::class)->execute($trip, $this->admin, ['quantity_ton' => 2, 'delivery_note_number' => 'DN-77']);

        $this->assertSame('100.00', $trip->trip_cost);
        $this->assertSame(1, QuotaLedgerEntry::count(), 'No re-charge for a plain edit.');
    }

    public function test_a_new_date_releases_and_charges_again_at_the_lines_current_cost(): void
    {
        $trip = $this->completed();
        $this->line->forceFill(['trip_cost' => 150])->save();

        $trip = app(UpdateTripAction::class)->execute($trip, $this->admin, ['trip_at' => '2026-02-20 08:00']);

        $this->assertSame('150.00', $trip->trip_cost);
        $this->assertSame(['consume', 'release', 'consume'], QuotaLedgerEntry::orderBy('id')->pluck('type')->all());
        $this->assertSame(1, $this->tripsUsed());
        $this->assertSame(150.0, QuotaBalances::for($this->line)->tripCostUsed);
    }

    public function test_moving_the_trip_to_another_po_moves_its_quota(): void
    {
        $trip = $this->completed();
        $other = PurchaseOrder::factory()->forProject($this->project)->between('2026-06-01', '2026-12-31')->create(['number' => 'ALN-1300']);
        $otherLine = PurchaseOrderService::factory()->create(['purchase_order_id' => $other->id, 'main_service_id' => $this->service->id, 'trip_cost' => 80]);

        $trip = app(UpdateTripAction::class)->execute($trip, $this->admin, ['purchase_order_id' => $other->id]);

        $this->assertSame($otherLine->id, $trip->purchase_order_service_id);
        $this->assertSame('80.00', $trip->trip_cost);
        $this->assertSame(0, $this->tripsUsed());
        $this->assertSame(1, $this->tripsUsed($otherLine));
    }

    public function test_a_new_project_needs_a_po_of_that_project_and_moves_the_quota(): void
    {
        $trip = $this->completed();
        $second = Project::factory()->for($this->company)->create(['name' => 'Jeddah Mall']);
        $secondPo = PurchaseOrder::factory()->forProject($second)->between('2026-01-01', '2026-12-31')->create(['number' => 'ALN-1400']);
        $secondLine = PurchaseOrderService::factory()->create(['purchase_order_id' => $secondPo->id, 'main_service_id' => $this->service->id, 'trip_cost' => 90]);

        try {
            app(UpdateTripAction::class)->execute($trip, $this->admin, ['project_id' => $second->id, 'returning_asset_id' => null]);
            $this->fail('The old PO belongs to the old project: a new one must be chosen.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('purchase_order_id', $e->errors());
        }

        $trip = app(UpdateTripAction::class)->execute($trip->fresh(), $this->admin, [
            'project_id' => $second->id, 'purchase_order_id' => $secondPo->id, 'returning_asset_id' => null,
        ]);

        $this->assertSame($second->id, $trip->project_id);
        $this->assertSame(0, $this->tripsUsed());
        $this->assertSame(1, $this->tripsUsed($secondLine));
        $this->assertSame('90.00', $trip->trip_cost);
    }

    public function test_a_po_of_another_project_or_without_the_service_or_deactivated_is_refused(): void
    {
        $foreignPo = PurchaseOrder::factory()->forProject(Project::factory()->for($this->company)->create())->create();
        PurchaseOrderService::factory()->create(['purchase_order_id' => $foreignPo->id, 'main_service_id' => $this->service->id]);
        $noService = PurchaseOrder::factory()->forProject($this->project)->between('2026-06-01', '2026-12-31')->create();
        PurchaseOrderService::factory()->create(['purchase_order_id' => $noService->id]);
        $inactive = PurchaseOrder::factory()->forProject($this->project)->between('2027-01-01', '2027-06-30')->create(['operational_status' => 'deactivated']);
        PurchaseOrderService::factory()->create(['purchase_order_id' => $inactive->id, 'main_service_id' => $this->service->id]);

        foreach ([$foreignPo->id, $noService->id, $inactive->id, 999999] as $poId) {
            try {
                $this->createAwaiting(['purchase_order_id' => $poId]);
                $this->fail("PO {$poId} must be refused.");
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('purchase_order_id', $e->errors());
            }
        }

        $this->assertSame(0, Trip::count());
        $this->assertSame(0, QuotaLedgerEntry::count());
    }

    public function test_a_trip_on_a_po_deactivated_later_stays_editable_and_approvable(): void
    {
        $trip = $this->tripIn(Trip::STATUS_CLIENT_APPROVED);
        app(UpdatePurchaseOrderStatusAction::class)->execute($this->po, 'deactivated', $this->admin);

        $trip = app(UpdateTripAction::class)->execute($trip, $this->admin, ['quantity_ton' => 3]);
        $trip = $this->finalApprove($trip);

        $this->assertSame(Trip::STATUS_COMPLETED, $trip->status);
        $this->assertSame($this->line->id, $trip->purchase_order_service_id);
    }

    // ------------------------------------------------------------ without PO

    public function test_a_trip_without_po_takes_a_hand_entered_cost_and_writes_no_ledger_row(): void
    {
        $trip = $this->createAwaiting(['requires_purchase_order' => false, 'purchase_order_id' => null, 'trip_cost' => 75.5, 'ancillary_cost' => 10]);

        $this->assertNull($trip->purchase_order_service_id);
        $this->assertFalse($trip->requires_purchase_order);
        $this->assertSame('75.50', $trip->trip_cost);
        $this->assertSame('10.00', $trip->ancillary_cost);
        $this->assertSame(0, QuotaLedgerEntry::count());
    }

    public function test_a_project_without_po_for_the_service_must_be_marked_as_not_needing_one(): void
    {
        $this->po->forceFill(['operational_status' => 'deactivated'])->save();

        try {
            $this->createAwaiting(['purchase_order_id' => null]);
            $this->fail('No PO for the service: the trip must be marked "doesn\'t need a PO".');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('requires_purchase_order', $e->errors());
        }
    }

    public function test_switching_a_trip_to_without_po_releases_and_back_charges(): void
    {
        $trip = $this->completed();

        $trip = app(UpdateTripAction::class)->execute($trip, $this->admin, ['requires_purchase_order' => false, 'trip_cost' => 60]);
        $this->assertNull($trip->purchase_order_service_id);
        $this->assertSame('60.00', $trip->trip_cost);
        $this->assertSame(0, $this->tripsUsed());

        $trip = app(UpdateTripAction::class)->execute($trip, $this->admin, ['requires_purchase_order' => true, 'purchase_order_id' => $this->po->id]);
        $this->assertSame('100.00', $trip->trip_cost);
        $this->assertSame(1, $this->tripsUsed());
    }

    public function test_negative_costs_are_refused(): void
    {
        $this->expectException(ValidationException::class);
        $this->createAwaiting(['requires_purchase_order' => false, 'trip_cost' => -5]);
    }

    // ------------------------------------------------------------ the driver's trip

    public function test_a_drivers_trip_is_charged_to_the_newest_po_with_balance(): void
    {
        $newer = PurchaseOrder::factory()->forProject($this->project)->between('2026-02-01', '2026-08-31')->create(['number' => 'ALN-1300']);
        $newerLine = PurchaseOrderService::factory()->create(['purchase_order_id' => $newer->id, 'main_service_id' => $this->service->id, 'max_trips' => 1, 'trip_cost' => 70]);

        $first = $this->createByDriver();
        $this->assertSame($newerLine->id, $first->purchase_order_service_id);
        $this->assertSame('70.00', $first->trip_cost);

        // Not completed yet, so the newer PO still has its trip: the next one goes there too.
        $this->assertSame($newerLine->id, $this->createByDriver()->purchase_order_service_id);

        // The client's approval alone holds nothing either.
        $this->clientApprove($first);
        $this->assertSame($newerLine->id, $this->createByDriver()->purchase_order_service_id);

        // Once it is completed, the newer PO has no trips left: the next one goes to the older PO that still has balance.
        $this->finalApprove($first->fresh(), [], $this->driverTripCompletion());
        $second = $this->createByDriver();
        $this->assertSame($this->line->id, $second->purchase_order_service_id);
    }

    public function test_when_every_po_ran_out_the_driver_trip_still_goes_to_the_newest(): void
    {
        $this->line->forceFill(['max_trips' => 1])->save();
        $this->finalApprove($this->clientApprove($this->createByDriver()), [], $this->driverTripCompletion());

        $trip = $this->finalApprove($this->clientApprove($this->createByDriver()), [], $this->driverTripCompletion());

        $this->assertSame($this->line->id, $trip->purchase_order_service_id);
        $this->assertSame(-1, QuotaBalances::for($this->line)->tripsRemaining());
    }

    public function test_a_drivers_trip_on_a_project_without_po_is_without_po_and_has_no_cost_yet(): void
    {
        $this->po->forceFill(['operational_status' => 'deactivated'])->save();

        $trip = $this->createByDriver();

        $this->assertNull($trip->purchase_order_service_id);
        $this->assertFalse($trip->requires_purchase_order);
        $this->assertNull($trip->trip_cost);
        $this->assertSame(0, QuotaLedgerEntry::count());
    }

    public function test_a_rejected_trip_is_deducted_only_once_it_is_completed_after_the_objection(): void
    {
        $trip = $this->clientReject($this->createAwaiting());
        $this->assertSame(0, $this->tripsUsed());

        $trip = app(AcceptClientObjectionAction::class)->execute($trip, $this->admin, ['quantity_ton' => 2]);
        $this->assertSame(0, $this->tripsUsed());

        $trip = $this->clientApprove($trip);
        $this->assertSame(0, $this->tripsUsed(), 'the client\'s approval alone deducts nothing');

        $this->finalApprove($trip);
        $this->assertSame(1, $this->tripsUsed());
    }

    public function test_the_2026_12_09_migration_gives_back_what_open_trips_took_under_the_old_rule(): void
    {
        $deduct = app(\App\Domain\PurchaseOrders\Quota\DeductQuotaAction::class);
        $awaiting = $this->createAwaiting();
        $rejected = $this->clientReject($this->createAwaiting());
        $approved = $this->clientApprove($this->createAwaiting());

        // Deducted at creation (as before 2026-12-09) and at approval (as until 2026-12-13).
        foreach ([$awaiting, $rejected, $approved] as $trip) {
            $deduct->execute($this->line, $trip->id, 100, 0, $this->admin);
        }
        $this->assertSame(3, $this->tripsUsed());

        $migration = require database_path('migrations/2026_12_09_100000_release_quota_of_trips_not_approved_by_client.php');
        $migration->up();
        $migration->up(); // nothing left open the second time

        $this->assertSame(1, $this->tripsUsed());
        $this->assertSame(0, QuotaLedgerEntry::openConsumptionsOf($awaiting->id)->count());
        $this->assertSame(0, QuotaLedgerEntry::openConsumptionsOf($rejected->id)->count());
        $this->assertSame(1, QuotaLedgerEntry::openConsumptionsOf($approved->id)->count(), 'that migration left the approved trips alone');
        $this->assertSame(5, QuotaLedgerEntry::count());
    }

    public function test_the_2026_12_13_migration_gives_back_what_approved_trips_took_and_keeps_the_completed_ones(): void
    {
        $deduct = app(\App\Domain\PurchaseOrders\Quota\DeductQuotaAction::class);
        $awaiting = $this->createAwaiting();
        $approved = $this->clientApprove($this->createAwaiting());
        $completed = $this->completed();
        $cancelled = $this->cancel($this->createAwaiting());

        // What the rule until 2026-12-13 held: the approved trip (and, defensively, an awaiting one).
        foreach ([$awaiting, $approved] as $trip) {
            $deduct->execute($this->line, $trip->id, 100, 0, $this->admin);
        }
        $this->assertSame(3, $this->tripsUsed());

        $migration = require database_path('migrations/2026_12_13_100000_release_quota_of_trips_not_completed.php');
        $migration->up();
        $migration->up(); // nothing left open the second time

        $this->assertSame(1, $this->tripsUsed());
        $this->assertSame(0, QuotaLedgerEntry::openConsumptionsOf($awaiting->id)->count());
        $this->assertSame(0, QuotaLedgerEntry::openConsumptionsOf($approved->id)->count());
        $this->assertSame(1, QuotaLedgerEntry::openConsumptionsOf($completed->id)->count());
        $this->assertSame(0, QuotaLedgerEntry::openConsumptionsOf($cancelled->id)->count());

        // The final approval later deducts the approved trip once.
        $this->finalApprove($approved->fresh());
        $this->assertSame(2, $this->tripsUsed());
    }

    public function test_editing_a_trip_awaiting_or_approved_by_the_client_on_a_new_date_writes_nothing(): void
    {
        $awaiting = $this->createAwaiting();
        $approved = $this->clientApprove($this->createAwaiting());

        app(UpdateTripAction::class)->execute($awaiting, $this->admin, ['trip_at' => '2026-02-20 08:00']);
        app(UpdateTripAction::class)->execute($approved, $this->admin, ['trip_at' => '2026-02-20 08:00']);

        $this->assertSame(0, QuotaLedgerEntry::count());
    }

    public function test_a_failed_create_leaves_no_trip_no_ledger_row_and_no_file(): void
    {
        try {
            app(CreateTripByStaffAction::class)->execute(
                $this->admin,
                $this->staffData(['requires_client_approval' => false]),
                ['delivery_note' => $this->image('dn.png')],
                ['gcm_signature' => $this->image()], // no client signature → completion fails
            );
            $this->fail('Completion without the client\'s signature must fail.');
        } catch (ValidationException) {
        }

        $this->assertSame(0, Trip::count());
        $this->assertSame(0, QuotaLedgerEntry::count());
        $this->assertSame([], \Illuminate\Support\Facades\Storage::disk('local')->allFiles());
    }
}
