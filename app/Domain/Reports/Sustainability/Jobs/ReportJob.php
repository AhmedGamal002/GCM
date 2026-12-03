<?php

namespace App\Domain\Reports\Sustainability\Jobs;

use App\Models\SustainabilityReport;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * What the sustainability report's background jobs share: the report row and its owner, looked up with the tenant
 * bound (a queued job has no request, so BelongsToTenant needs it set), and the report's working folder on the
 * private disk. A failure marks the report failed (the page shows it) instead of leaving it "in progress" forever.
 */
trait ReportJob
{
    public int $timeout = 900;

    public int $tries = 1;

    /** @return array{0: SustainabilityReport, 1: User}|null null when the report or its owner is gone */
    protected function load(int $reportId): ?array
    {
        $report = SustainabilityReport::query()->withoutGlobalScopes()->find($reportId);
        $tenant = $report === null ? null : Tenant::query()->find($report->tenant_id);

        if ($tenant === null) {
            return null;
        }

        app()->instance('tenant', $tenant);
        $user = User::query()->find($report->user_id);

        return $user === null ? null : [$report, $user];
    }

    protected function disk()
    {
        return Storage::disk('local');
    }

    public function failed(?Throwable $e): void
    {
        $report = SustainabilityReport::query()->withoutGlobalScopes()->find($this->reportId);

        if ($report !== null && $report->isPending()) {
            $report->forceFill(['status' => SustainabilityReport::FAILED, 'error' => 'generation_failed', 'finished_at' => now()])->save();
        }

        if ($e !== null) {
            report($e);
        }
    }
}
