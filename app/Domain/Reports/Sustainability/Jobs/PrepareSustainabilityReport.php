<?php

namespace App\Domain\Reports\Sustainability\Jobs;

use App\Domain\Reports\Sustainability\SustainabilityPdf;
use App\Domain\Reports\Sustainability\SustainabilityReportContent;
use App\Models\SustainabilityReport;
use Illuminate\Bus\Batch;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Bus;
use Throwable;

/**
 * Step 1 of a sustainability report (part 8.5): works out its content (SustainabilityReportContent), draws its own
 * pages — the cover + summary, and one file per letter — then hands the trips' documents to small jobs that run one
 * after another or side by side (RenderReportDocuments, `reports.documents_per_job` trips each, so every job ends well
 * inside the scheduler's one-minute worker), and the merge to AssembleSustainabilityReport once they are all done.
 *
 * Working files (private disk, `reports/{tenant}/{id}/`): content.json (what the report says and the trips under each
 * letter), front.pdf, letter-N.pdf, and the chunks' docs-N.json (each trip's documents file).
 */
class PrepareSustainabilityReport implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, ReportJob;

    public function __construct(public readonly int $reportId)
    {
        $this->onQueue('reports');
    }

    public function handle(): void
    {
        [$report, $user] = $this->load($this->reportId) ?? [null, null];

        if ($report === null || $report->status !== SustainabilityReport::QUEUED) {
            return;
        }

        $report->forceFill(['status' => SustainabilityReport::RUNNING, 'started_at' => now()])->save();

        $content = SustainabilityReportContent::build($user, $report->params, $report->kind);
        $detailed = $report->kind === SustainabilityReportContent::DETAILED && ! empty($report->documents);
        $trips = $detailed ? SustainabilityReportContent::tripsByLetter($user, $report->params) : [];

        $folder = $report->folder();
        $this->disk()->put("{$folder}/front.pdf", SustainabilityPdf::front($content));

        foreach ($content['figures']['letters'] as $letter) {
            $this->disk()->put("{$folder}/letter-{$letter['number']}.pdf", SustainabilityPdf::letter($content, $letter));
        }

        $this->disk()->put("{$folder}/content.json", json_encode(['content' => $content, 'trips' => $trips], JSON_UNESCAPED_UNICODE));

        $report->forceFill([
            'title' => $content['title'],
            'scope' => mb_substr($content['scope'], 0, 255),
            'period_label' => $content['period_label'],
            'trips_total' => array_sum(array_map('count', $trips)),
        ])->save();

        // The documents in the letters' order, cut into small jobs.
        $ids = array_merge(...array_values(array_map(fn ($l) => $trips[$l['sub_service_id']] ?? [], $content['figures']['letters'])) ?: [[]]);
        $jobs = [];
        foreach (array_chunk($ids, max(1, (int) config('reports.documents_per_job', 25))) as $i => $chunk) {
            $jobs[] = new RenderReportDocuments($report->id, $i, $chunk);
        }

        if ($jobs === []) {
            AssembleSustainabilityReport::dispatch($report->id);

            return;
        }

        $reportId = $report->id;
        Bus::batch($jobs)
            ->name("sustainability-report-{$reportId}")
            ->onQueue('reports')
            ->allowFailures(false)
            ->then(fn (Batch $batch) => AssembleSustainabilityReport::dispatch($reportId))
            ->catch(function (Batch $batch, Throwable $e) use ($reportId) {
                (new AssembleSustainabilityReport($reportId))->failed($e);
            })
            ->dispatch();
    }
}
