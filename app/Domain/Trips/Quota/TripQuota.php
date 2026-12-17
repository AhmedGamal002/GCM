<?php

namespace App\Domain\Trips\Quota;

use App\Domain\PurchaseOrders\Quota\DeductQuotaAction;
use App\Domain\PurchaseOrders\Quota\ReleaseQuotaAction;
use App\Models\PurchaseOrderService;
use App\Models\QuotaLedgerEntry;
use App\Models\Trip;
use App\Models\User;

/**
 * The trip side of the quota ledger (6.1):
 *
 *  - a COMPLETED trip charged to a PO line (TripConsumesQuota, ج1 as revised
 *    2026-12-13) holds ONE consume row of +1 trip and its own costs — written
 *    when it is completed (CompleteTrip → settle()), even if that turns the
 *    line's balance negative (ب6). The line and the costs are picked when the
 *    trip is created; a trip awaiting the client, rejected by them or only
 *    approved by them holds nothing;
 *  - cancelling gives it back (a release row) — "as if it never was";
 *  - changing the trip's date, project, main service or PO line gives the
 *    old consumption back and charges again with the line's CURRENT costs
 *    (decision ب7: two new rows, never an edit of the old one). Any other
 *    edit keeps the trip's costs as they were (ب3: a later change of the
 *    PO's cost applies to later trips only).
 *
 * A trip "without PO" writes nothing: its costs are entered by hand.
 */
final class TripQuota
{
    /** Fields whose change re-charges the trip (ب7), plus the line itself. */
    public const RECHARGE_ON = ['trip_at', 'project_id', 'main_service_id', 'purchase_order_service_id'];

    public function __construct(
        private readonly DeductQuotaAction $deduct,
        private readonly ReleaseQuotaAction $release,
    ) {}

    /** The costs a trip charged to `$line` carries: the line's trip cost, and its ancillary cost when the line counts one. */
    public static function costsOf(PurchaseOrderService $line): array
    {
        return [
            'trip_cost' => round((float) $line->trip_cost, 2),
            'ancillary_cost' => $line->tracksAncillary() ? round((float) $line->ancillary_cost_per_trip, 2) : 0.0,
        ];
    }

    /** Puts the line's current costs on the trip (not saved). */
    public static function priceFrom(Trip $trip, PurchaseOrderService $line): void
    {
        $costs = self::costsOf($line);
        $trip->purchase_order_service_id = $line->id;
        $trip->trip_cost = $costs['trip_cost'];
        $trip->ancillary_cost = $costs['ancillary_cost'];
    }

    /** Whether the changes on `$trip` (dirty, not yet saved) call for a re-charge. */
    public static function needsRecharge(Trip $trip): bool
    {
        return $trip->isDirty(self::RECHARGE_ON);
    }

    /** Writes the trip's consumption if it should hold one (it must hold none yet — see settle()). */
    public function charge(Trip $trip, User $actor): void
    {
        if (! TripConsumesQuota::trip($trip) || $trip->purchase_order_service_id === null) {
            return;
        }

        $line = PurchaseOrderService::findOrFail($trip->purchase_order_service_id);

        $this->deduct->execute($line, $trip->id, (float) $trip->trip_cost, (float) $trip->ancillary_cost, $actor);
    }

    /** Gives back whatever the trip holds (idempotent). */
    public function release(Trip $trip, User $actor): int
    {
        return $this->release->execute($trip->id, $actor);
    }

    /**
     * Brings the ledger in line with the trip's status: charges a trip that should hold its quota and holds
     * none (the client's approval, or completion without it), gives back one that shouldn't. Call after the
     * status is saved, on the locked row (today only CompleteTrip calls it).
     */
    public function settle(Trip $trip, User $actor): void
    {
        if (! TripConsumesQuota::trip($trip)) {
            $this->release($trip, $actor);

            return;
        }

        if (! QuotaLedgerEntry::openConsumptionsOf($trip->id)->exists()) {
            $this->charge($trip, $actor);
        }
    }

    /** Release, then charge again as the trip now stands (ب7). */
    public function recharge(Trip $trip, User $actor): void
    {
        $this->release($trip, $actor);
        $this->charge($trip, $actor);
    }
}
