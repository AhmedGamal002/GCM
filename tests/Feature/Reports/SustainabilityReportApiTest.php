<?php

namespace Tests\Feature\Reports;

use App\Domain\Notifications\Support\NotificationType;
use App\Domain\Reports\Sustainability\Jobs\PrepareSustainabilityReport;
use App\Domain\Reports\Sustainability\Mail\MonthlyReportReminderMail;
use App\Models\Driver;
use App\Models\SustainabilityReport;
use App\Models\Trip;
use App\Models\User;
use App\Models\UserNotification;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Trips\TripTestCase;

/**
 * Part 8.5 — the sustainability reports end to end: asked for on the reports page, built by the background jobs
 * (run on the spot in the tests: the sync queue), merged into one numbered PDF, announced in the bell, downloaded by
 * their owner only. Plus who may ask, the limits, the daily clean-up and the monthly e-mail.
 *
 * One actor per test method (the actingAs cache trap, PROJECT_NOTES.md).
 */
class SustainabilityReportApiTest extends TripTestCase
{
    private const NOVEMBER = ['period' => 'custom', 'date_from' => '2026-11-01', 'date_to' => '2026-11-30'];

    private function trips(int $count = 3): void
    {
        for ($i = 1; $i <= $count; $i++) {
            Trip::factory()->forProject($this->project)->create([
                'status' => Trip::STATUS_COMPLETED,
                'main_service_id' => $this->service->id,
                'sub_service_id' => $i % 2 ? $this->sub->id : $this->receiptSub->id,
                'intermediate_facility_id' => $this->facility->id,
                'quantity_ton' => $i,
                'trip_at' => "2026-11-0{$i} 09:00:00",
            ]);
        }
    }

    private function ask(User $user, array $payload): TestResponse
    {
        return $this->actingAs($user, 'web')->postJson('/api/v1/reports/sustainability', array_merge(self::NOVEMBER, $payload));
    }

    private function pdf(SustainabilityReport $report): string
    {
        return Storage::disk('local')->get($report->file_path);
    }

    public function test_the_summary_report_is_built_merged_numbered_and_announced(): void
    {
        $this->trips();

        $this->ask($this->admin, ['kind' => 'summary'])->assertStatus(202)->assertJsonPath('data.kind', 'summary');

        $report = SustainabilityReport::query()->sole();
        $this->assertSame(SustainabilityReport::READY, $report->status);
        $this->assertSame('2026-11-01 to 2026-11-30', $report->period_label);
        $this->assertSame('sustainability-summary-report-2026-11-01_2026-11-30.pdf', basename($report->file_path));

        // Cover + summary (2 pages) + one letter per sub-service (2).
        $this->assertSame(4, $report->pages);
        $pdf = $this->pdf($report);
        $this->assertStringContainsString('(Page 4 of 4) Tj', $pdf);
        $this->assertMatchesRegularExpression('/\/Type \/Outlines .* \/Count 2/', $pdf, 'a bookmark per letter');
        $this->assertSame([basename($report->file_path)], array_map('basename', Storage::disk('local')->files($report->folder())), 'the working files are gone');
        $this->assertNotNull($report->expires_at);

        $note = UserNotification::query()->where('user_id', $this->admin->id)->sole();
        $this->assertSame(NotificationType::REPORT_READY, $note->type);
        $this->assertSame(4, $note->data['pages']);
    }

    public function test_the_detailed_report_carries_each_trips_documents_after_its_letter(): void
    {
        $this->trips();

        $this->ask($this->admin, ['kind' => 'detailed', 'documents' => ['delivery-note', 'waste-manifest']])->assertStatus(202);

        $report = SustainabilityReport::query()->sole();
        $this->assertSame(SustainabilityReport::READY, $report->status);
        $this->assertSame(3, $report->trips_total);
        $this->assertSame(3, $report->trips_done);
        $this->assertSame(4 + 3 * 2, $report->pages, 'the 4 report pages + a delivery note and a manifest per trip');
        $this->assertStringContainsString('(Page 10 of 10) Tj', $this->pdf($report));
        $this->assertSame(['delivery-note', 'waste-manifest'], $report->documents);
    }

    public function test_the_owner_downloads_it(): void
    {
        $this->trips(1);
        $this->ask($this->admin, ['kind' => 'summary']);
        $report = SustainabilityReport::query()->sole();

        $this->actingAs($this->admin, 'web')->getJson('/api/v1/reports/sustainability')
            ->assertOk()
            ->assertJsonPath('data.0.status', 'ready')
            ->assertJsonPath('data.0.progress', 100)
            ->assertJsonPath('data.0.download_url', url("/api/v1/reports/sustainability/{$report->id}/export"));

        $response = $this->get("/api/v1/reports/sustainability/{$report->id}/export")->assertOk();
        $this->assertSame('application/pdf', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('sustainability-summary-report-2026-11-01_2026-11-30.pdf', $response->headers->get('Content-Disposition'));
    }

    public function test_nobody_else_sees_or_downloads_it(): void
    {
        // The admin's report, written straight to the table (a second actingAs in one test reads the first user).
        Storage::disk('local')->put('reports/admin.pdf', '%PDF-1.7');
        $report = new SustainabilityReport;
        $report->forceFill([
            'user_id' => $this->admin->id, 'kind' => 'summary', 'params' => self::NOVEMBER, 'status' => SustainabilityReport::READY,
            'file_path' => 'reports/admin.pdf', 'period_label' => '2026-11-01 to 2026-11-30',
        ])->save();

        $this->actingAs($this->dataEntry, 'web');
        $this->getJson('/api/v1/reports/sustainability')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson("/api/v1/reports/sustainability/{$report->id}")->assertNotFound();
        $this->getJson("/api/v1/reports/sustainability/{$report->id}/export")->assertNotFound();
    }

    public function test_the_clients_project_manager_asks_for_his_projects(): void
    {
        $this->trips(1);

        $this->ask($this->clientManager, ['kind' => 'summary'])->assertStatus(202);

        $this->assertSame('Al Nakheel — All projects', SustainabilityReport::query()->sole()->scope);
    }

    /** @return array<string, array{string}> */
    public static function withoutTheReport(): array
    {
        return ['client project auditor (Excel only)' => ['clientAuditor'], 'driver' => ['driverUser'], 'contractor user' => ['contractorUser']];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('withoutTheReport')]
    public function test_who_may_not_ask_for_it(string $who): void
    {
        $user = match ($who) {
            'clientAuditor' => $this->clientAuditor,
            'driverUser' => Driver::factory()->create()->user,
            'contractorUser' => User::factory()->contractorUser(\App\Models\Contractor::factory()->create())->create(),
        };

        $this->ask($user, ['kind' => 'summary'])->assertForbidden();
        $this->actingAs($user, 'web')->getJson('/api/v1/reports/sustainability')->assertForbidden();
        $this->assertSame(0, SustainabilityReport::query()->count());
    }

    public function test_what_it_needs(): void
    {
        $this->ask($this->admin, ['kind' => 'yearly'])->assertJsonValidationErrors('kind');
        $this->ask($this->admin, ['kind' => 'detailed'])->assertJsonValidationErrors('documents');
        $this->ask($this->admin, ['kind' => 'detailed', 'documents' => ['invoice']])->assertJsonValidationErrors('documents.0');
        $this->assertSame(0, SustainabilityReport::query()->count());
    }

    public function test_a_user_waits_for_his_reports_before_asking_more(): void
    {
        Queue::fake([PrepareSustainabilityReport::class]);

        $this->ask($this->admin, ['kind' => 'summary'])->assertStatus(202);
        $this->ask($this->admin, ['kind' => 'summary'])->assertStatus(202);
        $this->ask($this->admin, ['kind' => 'summary'])->assertJsonValidationErrors('kind');

        $this->assertSame(2, SustainabilityReport::query()->count());
        $this->assertSame([0, 0], SustainabilityReport::query()->get()->map->progress()->all());
    }

    public function test_the_daily_clean_up(): void
    {
        $this->trips(1);
        $this->ask($this->admin, ['kind' => 'summary']);
        $ready = SustainabilityReport::query()->sole();
        $stuck = $ready->replicate()->forceFill(['status' => SustainabilityReport::RUNNING, 'file_path' => null]);
        $stuck->save();
        SustainabilityReport::query()->whereKey($stuck->id)->update(['created_at' => now()->subDays(2)]);

        $this->travel(8)->days();
        $this->artisan('reports:prune')->assertSuccessful();

        $this->assertSame(SustainabilityReport::EXPIRED, $ready->fresh()->status);
        $this->assertFalse(Storage::disk('local')->exists($ready->file_path));
        $this->assertSame(SustainabilityReport::FAILED, $stuck->fresh()->status);
    }

    public function test_the_monthly_email_goes_to_project_managers_with_trips_last_month(): void
    {
        Mail::fake();
        $this->trips(2);
        $idle = User::factory()->client(\App\Models\Company::factory()->create(['prefix' => 'IDL']), 'client_project_manager')->create();

        $this->travelTo('2026-12-01 09:00:00');
        $this->artisan('reports:monthly-reminder')->assertSuccessful();

        Mail::assertSent(MonthlyReportReminderMail::class, fn ($mail) => $mail->hasTo($this->clientManager->email)
            && $mail->trips === 2
            && $mail->month === 'November 2026'
            && str_contains($mail->url, 'date_from=2026-11-01') && str_contains($mail->url, 'date_to=2026-11-30'));
        Mail::assertNotSent(MonthlyReportReminderMail::class, fn ($mail) => $mail->hasTo($idle->email));
        Mail::assertNotSent(MonthlyReportReminderMail::class, fn ($mail) => $mail->hasTo($this->clientAuditor->email));
    }

    public function test_the_monthly_email_goes_out_through_the_tenants_own_mailbox(): void
    {
        $this->trips(1);
        $server = new \Tests\Support\FakeSmtpServer;
        app(\App\Domain\Settings\Actions\UpdateMailSettingsAction::class)->execute([
            'host' => '127.0.0.1', 'port' => $server->port, 'encryption' => 'none', 'username' => null,
            'from_address' => 'reports@example.com', 'from_name' => 'GCM Mail',
        ], $this->admin);
        // A second tenant with nothing saved is walked after it, and must not inherit the mailbox.
        \App\Models\Tenant::create(['name' => 'Other', 'slug' => 'other', 'status' => 'active']);

        $this->travelTo('2026-12-01 09:00:00');
        app()->forgetInstance('tenant');
        $this->artisan('reports:monthly-reminder')->assertSuccessful();

        $this->assertSame([[$this->clientManager->email]], array_column($server->messages(), 'to'));
        $this->assertSame('reports@example.com', $server->messages()[0]['from']);

        app('mail.manager')->forgetMailers();
        $server->stop();
    }
}
