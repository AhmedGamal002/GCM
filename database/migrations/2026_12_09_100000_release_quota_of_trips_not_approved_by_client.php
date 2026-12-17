<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Decision ج1 revised (2026-12-09): a trip is deducted from its PO when the client approves it (or when it is completed
 * without them), no longer the moment it is created (TripConsumesQuota). Trips still awaiting the client's approval or
 * rejected by them were deducted under the old rule: this gives that back — one `release` row per open `consume` row,
 * pointing at it (`reverses_id`), as ReleaseQuotaAction writes it. The deduction is written again when the client
 * approves the trip or it is completed (TripQuota::settle()).
 *
 * Plain queries rather than ReleaseQuotaAction: a migration runs without a bound tenant or user. The lines' alert
 * notifications catch up with the daily `notifications:check-purchase-orders`. Nothing is undone on rollback — the
 * ledger is append-only.
 */
return new class extends Migration
{
    public function up(): void
    {
        $open = DB::table('quota_ledger_entries as c')
            ->join('trips', 'trips.id', '=', 'c.trip_id')
            ->whereIn('trips.status', ['awaiting_client_approval', 'client_issue'])
            ->where('c.type', 'consume')
            ->whereNotExists(fn ($q) => $q->from('quota_ledger_entries as r')->whereColumn('r.reverses_id', 'c.id'))
            ->orderBy('c.id')
            ->select('c.*')
            ->get();

        DB::transaction(function () use ($open) {
            $now = now();

            foreach ($open as $consume) {
                DB::table('quota_ledger_entries')->insert([
                    'tenant_id' => $consume->tenant_id,
                    'purchase_order_service_id' => $consume->purchase_order_service_id,
                    'trip_id' => $consume->trip_id,
                    'type' => 'release',
                    'trips_delta' => -$consume->trips_delta,
                    'trip_cost_delta' => -(float) $consume->trip_cost_delta,
                    'ancillary_cost_delta' => -(float) $consume->ancillary_cost_delta,
                    'reverses_id' => $consume->id,
                    'occurred_at' => $now,
                    'created_by' => null,
                    'created_at' => $now,
                ]);
            }
        });
    }

    public function down(): void
    {
        // The ledger is append-only (QuotaLedgerEntry): nothing is taken back.
    }
};
