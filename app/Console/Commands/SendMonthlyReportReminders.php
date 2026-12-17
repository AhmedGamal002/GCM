<?php

namespace App\Console\Commands;

use App\Domain\Reports\Sustainability\Mail\MonthlyReportReminderMail;
use App\Domain\Reports\Sustainability\SustainabilityFigures;
use App\Models\Tenant;
use App\Models\Trip;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * The monthly e-mail (FRD V01.14 "ايميل شهري", part 8.5) — run on the 1st at 09:00 Riyadh time by the scheduler.
 * Interim answers (و3) until the client replies: every ACTIVE client project manager; only when the trips he sees
 * had completed waste trips last month (none → no e-mail); a reminder with a link to the reports page set to last
 * month, nothing generated or attached. One failed address doesn't stop the others.
 */
class SendMonthlyReportReminders extends Command
{
    protected $signature = 'reports:monthly-reminder {--month= : YYYY-MM (default: last month)}';

    protected $description = 'E-mail client project managers that last month\'s sustainability report is ready';

    public function handle(): int
    {
        $month = $this->option('month')
            ? CarbonImmutable::createFromFormat('Y-m-d', $this->option('month').'-01')->startOfMonth()
            : CarbonImmutable::now()->subMonthNoOverflow()->startOfMonth();
        $from = $month->toDateString();
        $to = $month->endOfMonth()->toDateString();
        $sent = 0;

        Tenant::query()->each(function (Tenant $tenant) use ($month, $from, $to, &$sent) {
            app()->instance('tenant', $tenant);

            User::query()->role('client_project_manager')->where('status', 'active')->each(function (User $manager) use ($month, $from, $to, &$sent) {
                $trips = SustainabilityFigures::eligible(
                    Trip::query()->visibleTo($manager)
                        ->where('trips.trip_at', '>=', $from.' 00:00:00')
                        ->where('trips.trip_at', '<=', $to.' 23:59:59')
                )->count();

                if ($trips === 0) {
                    return;
                }

                $url = url('/app/reports?'.http_build_query(['period' => 'custom', 'date_from' => $from, 'date_to' => $to]).'#sustainability');

                try {
                    Mail::to($manager->email)->send(
                        // The month in the e-mail's own language ("نوفمبر 2026" in an Arabic one).
                        (new MonthlyReportReminderMail($manager, $month->copy()->locale(config('app.locale'))->translatedFormat('F Y'), $trips, $url))->locale(config('app.locale'))
                    );
                    $sent++;
                } catch (Throwable $e) {
                    report($e);
                }
            });
        });

        $this->info("Monthly report reminders sent: {$sent}");

        return self::SUCCESS;
    }
}
