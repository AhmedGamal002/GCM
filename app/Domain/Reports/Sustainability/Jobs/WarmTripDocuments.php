<?php

namespace App\Domain\Reports\Sustainability\Jobs;

use App\Domain\Reports\Sustainability\TripDocumentCache;
use App\Models\Tenant;
use App\Models\Trip;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Renders a completed trip's report copy of its documents (TripDocumentCache) in the background, so the sustainability
 * report later only merges ready files. One job per trip at a time (several edits in a row render once).
 */
class WarmTripDocuments implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;

    public int $uniqueFor = 600;

    public function __construct(public readonly int $tenantId, public readonly int $tripId) {}

    public function uniqueId(): string
    {
        return $this->tenantId.':'.$this->tripId;
    }

    public function handle(): void
    {
        $tenant = Tenant::query()->find($this->tenantId);

        if ($tenant === null) {
            return;
        }

        app()->instance('tenant', $tenant);
        $trip = Trip::query()->find($this->tripId);

        if ($trip?->isCompleted()) {
            TripDocumentCache::path($trip, TripDocumentCache::KINDS);
        }
    }
}
