<?php

namespace App\Domain\Reports\Sustainability\Jobs;

use App\Domain\Notifications\Support\NotificationType;
use App\Domain\Notifications\Support\Notifier;
use App\Domain\Reports\Sustainability\TripDocumentCache;
use App\Models\SustainabilityReport;
use App\Models\Trip;
use App\Support\Pdf\StreamingPdfMerger;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Collection;

/**
 * Step 3 of a sustainability report: merges its parts into ONE file (StreamingPdfMerger — constant memory, any page
 * count): the cover + summary, then each letter followed by its trips' documents, every page numbered "Page n of N"
 * and a bookmark per letter. Then the working files go, the report is ready for `reports.keep_days` days, and its
 * owner gets a notification.
 */
class AssembleSustainabilityReport implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, ReportJob;

    public function __construct(public readonly int $reportId)
    {
        $this->onQueue('reports');
    }

    public function handle(): void
    {
        [$report] = $this->load($this->reportId) ?? [null];

        if ($report === null || $report->status !== SustainabilityReport::RUNNING) {
            return;
        }

        $report->forceFill(['status' => SustainabilityReport::ASSEMBLING])->save();

        $disk = $this->disk();
        $folder = $report->folder();
        $saved = json_decode($disk->get("{$folder}/content.json"), true);
        $content = $saved['content'];
        $documents = $this->documentPaths($folder);

        $parts = [['path' => $disk->path("{$folder}/front.pdf")]];

        foreach ($content['figures']['letters'] as $letter) {
            $parts[] = ['path' => $disk->path("{$folder}/letter-{$letter['number']}.pdf"), 'bookmark' => "Letter {$letter['number']} — {$letter['name']}"];

            foreach ($saved['trips'][$letter['sub_service_id']] ?? [] as $tripId) {
                $path = $this->documentsOf((int) $tripId, $documents->get($tripId), $report->documents ?? []);

                if ($path !== null) {
                    $parts[] = ['path' => $path];
                }
            }
        }

        $file = "{$folder}/".$report->downloadName();
        $pages = StreamingPdfMerger::merge($parts, $disk->path($file), [
            'title' => $content['title'].' — '.$content['period_label'],
            'label_y' => 6,
        ]);

        foreach ($disk->files($folder) as $working) {
            if ($working !== $file) {
                $disk->delete($working);
            }
        }

        $report->forceFill([
            'status' => SustainabilityReport::READY,
            'pages' => $pages,
            'file_path' => $file,
            'file_size' => $disk->size($file),
            'finished_at' => now(),
            'expires_at' => now()->addDays((int) config('reports.keep_days', 7)),
        ])->save();

        Notifier::send((int) $report->tenant_id, NotificationType::REPORT_READY, new Collection([$report->user]), [
            'title' => $content['title'], 'period' => $content['period_label'], 'pages' => $pages,
        ], subject: $content['title']);
    }

    /** trip id => its documents file, as the render jobs wrote them down. */
    private function documentPaths(string $folder): Collection
    {
        $paths = [];
        foreach ($this->disk()->files($folder) as $file) {
            if (preg_match('/\/docs-\d+\.json$/', $file)) {
                $paths += json_decode($this->disk()->get($file), true) ?: [];
            }
        }

        return new Collection($paths);
    }

    /**
     * The file recorded for the trip — or, if the trip changed since (its old copy was replaced), the current one.
     *
     * @param  list<string>  $kinds
     */
    private function documentsOf(int $tripId, ?string $recorded, array $kinds): ?string
    {
        if ($recorded !== null && is_file($recorded)) {
            return $recorded;
        }

        $trip = Trip::query()->find($tripId);

        return $trip?->isCompleted() ? TripDocumentCache::path($trip, $kinds) : null;
    }
}
