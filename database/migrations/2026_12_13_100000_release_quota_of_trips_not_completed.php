<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Decision ج1 revised again (2026-12-13, client request): a trip is deducted from its PO only when it is COMPLETED
 * (TripConsumesQuota), no longer when the client approves it. Trips approved by the client but not completed yet were
 * deducted under the previous rule: this gives that back — one `release` row per open `consume` row, pointing at it
 * (`reverses_id`), as ReleaseQuotaAction writes it. The deduction is written again when the trip is completed
 * (CompleteTrip → TripQuota::settle()).
 *
 * Trips still awaiting the client or rejected by them are included too (they should hold nothing since
 * the 2026-12-09 migration release_quota_of_trips_not_approved_by_client; this just makes the migration safe to run on its own).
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
            ->whereIn('trips.status', ['awaiting_client_approval', 'client_approved', 'client_issue'])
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
