<?php

namespace App\Console\Commands;

use App\Models\SustainabilityReport;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * Daily clean-up of the sustainability reports (part 8.5): a ready report's file is removed after `reports.keep_days`
 * (the row stays, marked expired), and a report stuck in progress for a day — its worker died — is marked failed
 * with its working files removed, so the owner can ask again.
 */
class PruneSustainabilityReports extends Command
{
    protected $signature = 'reports:prune';

    protected $description = 'Remove expired sustainability report files and give up on stuck ones';

    public function handle(): int
    {
        $disk = Storage::disk('local');
        $expired = 0;
        $stuck = 0;

        SustainabilityReport::query()->withoutGlobalScopes()
            ->where('status', SustainabilityReport::READY)
            ->where('expires_at', '<', now())
            ->each(function (SustainabilityReport $report) use ($disk, &$expired) {
                $disk->deleteDirectory($report->folder());
                $report->forceFill(['status' => SustainabilityReport::EXPIRED, 'file_path' => null])->save();
                $expired++;
            });

        SustainabilityReport::query()->withoutGlobalScopes()
            ->whereIn('status', SustainabilityReport::PENDING)
            ->where('created_at', '<', now()->subDay())
            ->each(function (SustainabilityReport $report) use ($disk, &$stuck) {
                $disk->deleteDirectory($report->folder());
                $report->forceFill(['status' => SustainabilityReport::FAILED, 'error' => 'timed_out', 'finished_at' => now()])->save();
                $stuck++;
            });

        $this->info("Expired: {$expired}, stuck: {$stuck}");

        return self::SUCCESS;
    }
}
