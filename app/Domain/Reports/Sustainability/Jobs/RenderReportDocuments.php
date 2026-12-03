<?php

namespace App\Domain\Reports\Sustainability\Jobs;

use App\Domain\Reports\Sustainability\TripDocumentCache;
use App\Models\SustainabilityReport;
use App\Models\Trip;
use Illuminate\Bus\Batchable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Step 2 of a detailed sustainability report: makes sure a handful of trips have their report copy of the documents
 * (TripDocumentCache — usually already rendered when the trip completed, so this is quick) and writes down where
 * each one is, in order, for the merge (docs-N.json).
 */
class RenderReportDocuments implements ShouldQueue
{
    use Batchable, Dispatchable, InteractsWithQueue, Queueable, ReportJob;

    /** @param list<int> $tripIds */
    public function __construct(public readonly int $reportId, public readonly int $chunk, public readonly array $tripIds)
    {
        $this->onQueue('reports');
    }

    public function handle(): void
    {
        if ($this->batch()?->cancelled()) {
            return;
        }

        [$report] = $this->load($this->reportId) ?? [null];

        if ($report === null || $report->status !== SustainabilityReport::RUNNING) {
            return;
        }

        $trips = Trip::query()->whereIn('id', $this->tripIds)->get()->keyBy('id');
        $paths = [];

        foreach ($this->tripIds as $id) {
            $trip = $trips->get($id);
            $paths[$id] = $trip?->isCompleted() ? TripDocumentCache::path($trip, $report->documents) : null;
        }

        $this->disk()->put($report->folder()."/docs-{$this->chunk}.json", json_encode($paths));
        SustainabilityReport::query()->withoutGlobalScopes()->whereKey($report->id)->increment('trips_done', count($this->tripIds));
    }
}
