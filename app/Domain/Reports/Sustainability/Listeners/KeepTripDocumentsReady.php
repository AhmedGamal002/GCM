<?php

namespace App\Domain\Reports\Sustainability\Listeners;

use App\Domain\Reports\Sustainability\Jobs\WarmTripDocuments;
use App\Domain\Reports\Sustainability\TripDocumentCache;
use App\Domain\Trips\Events\TripEventRecorded;
use App\Models\Trip;
use Throwable;

/**
 * Keeps the report copy of a trip's documents (TripDocumentCache) in step with the trip: any change to a completed
 * trip queues a fresh render (the cache key notices what changed; an unchanged trip renders nothing), and a cancelled
 * trip's copies are removed. Like the notifications listener it runs after the commit and never fails the action.
 */
class KeepTripDocumentsReady
{
    public function handle(TripEventRecorded $recorded): void
    {
        try {
            $trip = $recorded->event->trip()->withoutGlobalScopes()->first();

            if ($trip === null) {
                return;
            }

            if ($trip->status === Trip::STATUS_CANCELLED) {
                TripDocumentCache::forget($trip);
            } elseif ($trip->isCompleted() && config('reports.warm_documents')) {
                WarmTripDocuments::dispatch((int) $trip->tenant_id, (int) $trip->id);
            }
        } catch (Throwable $e) {
            report($e);
        }
    }
}
