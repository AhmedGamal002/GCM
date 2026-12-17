<?php

namespace App\Domain\PurchaseOrders\Support;

use App\Models\PurchaseOrderService;
use Illuminate\Database\Eloquent\Builder;

/**
 * The cost of a set of POs — the one place for the formula, used by the PO page's cards (PurchaseOrderController::stats)
 * and the dashboard's PO card (DashboardStats): the sum of the MAXIMUMS of their items (ب10), i.e. per item
 * `max_trips × trip_cost`, plus `max_trips × ancillary_cost_per_trip` when the item is "trips and ancillary". Not what
 * was spent: what the POs allow.
 */
final class PurchaseOrderCost
{
    /**
     * @param  Builder  $orders  a query over purchase_orders (already scoped and filtered by the caller)
     * @return array{trips: float, ancillary: float, total: float}
     */
    public static function of(Builder $orders): array
    {
        $money = PurchaseOrderService::query()
            ->whereIn('purchase_order_id', (clone $orders)->select('purchase_orders.id'))
            ->selectRaw('SUM(max_trips * trip_cost) AS trips_total')
            ->selectRaw("SUM(CASE WHEN quota_method = 'trips_and_ancillary' THEN max_trips * ancillary_cost_per_trip ELSE 0 END) AS ancillary_total")
            ->toBase()
            ->first();

        $trips = round((float) ($money->trips_total ?? 0), 2);
        $ancillary = round((float) ($money->ancillary_total ?? 0), 2);

        return ['trips' => $trips, 'ancillary' => $ancillary, 'total' => round($trips + $ancillary, 2)];
    }
}
