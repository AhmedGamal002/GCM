<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote')->hourly();

// Mobile (bearer) tokens now expire — see config/sanctum.php; drop the dead rows once a day.
Schedule::command('sanctum:prune-expired --hours=24')->daily();

// One-time codes are useless after minutes; keep the table small (OtpChallenge::prunable() = older than a week).
Schedule::command('model:prune', ['--model' => [\App\Models\OtpChallenge::class]])->daily();

// Contract alerts the calendar caused (a line running low or out with no write) — part 8.2.
Schedule::command('notifications:check-purchase-orders')->dailyAt('01:00');

// Part 8.5 — the background work of the sustainability reports (and of warming a completed trip's documents). Shared
// hosting has no resident queue worker, so the one cron (`schedule:run` every minute) starts one that stops when the
// queue is empty or after `reports.worker_seconds`; a long merge keeps the lock so two never overlap (DEPLOYMENT.md).
Schedule::command('queue:work', [
    '--queue' => 'reports,default',
    '--stop-when-empty' => true,
    '--max-time' => (int) config('reports.worker_seconds', 50),
    '--timeout' => 900,
    '--tries' => 1,
])->everyMinute()->withoutOverlapping(30);

// Finished report files kept `reports.keep_days`; reports stuck for a day marked failed.
Schedule::command('reports:prune')->dailyAt('02:00');

// The monthly e-mail to the client's project managers (interim answer و3: the 1st, 09:00 Riyadh time).
Schedule::command('reports:monthly-reminder')->monthlyOn(1, '09:00')->timezone('Asia/Riyadh');
