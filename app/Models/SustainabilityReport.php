<?php

namespace App\Models;

use App\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A sustainability report a user asked for (part 8.5), produced in the background by the jobs in
 * App\Domain\Reports\Sustainability\Jobs. Only its owner sees it (SustainabilityReportController looks it up among
 * his own). The file lives on the private disk under `reports/{id}/` and is removed after `reports.keep_days`.
 *
 * Nothing is mass-assigned: the controller and the jobs set each column on purpose.
 */
class SustainabilityReport extends Model
{
    use BelongsToTenant;

    public const QUEUED = 'queued';

    public const RUNNING = 'running';

    public const ASSEMBLING = 'assembling';

    public const READY = 'ready';

    public const FAILED = 'failed';

    public const EXPIRED = 'expired';

    /** Still being produced. */
    public const PENDING = [self::QUEUED, self::RUNNING, self::ASSEMBLING];

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'params' => 'array',
            'documents' => 'array',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** The folder of its parts and file on the private disk. */
    public function folder(): string
    {
        return 'reports/'.$this->tenant_id.'/'.$this->id;
    }

    public function isPending(): bool
    {
        return in_array($this->status, self::PENDING, true);
    }

    /** 0–100: the trips' documents rendered so far (a summary report has none, so it jumps when it is ready). */
    public function progress(): int
    {
        return match (true) {
            $this->status === self::READY => 100,
            $this->status === self::ASSEMBLING => 95,
            $this->trips_total > 0 => (int) min(90, floor($this->trips_done / $this->trips_total * 90)),
            default => $this->status === self::RUNNING ? 5 : 0,
        };
    }

    /** The download's file name: "sustainability-report-2026-11-01_2026-11-30.pdf". */
    public function downloadName(): string
    {
        $period = preg_replace('/[^0-9-]+/', '_', (string) $this->period_label) ?: 'all';

        return ($this->kind === 'summary' ? 'sustainability-summary-report-' : 'sustainability-report-').trim($period, '_').'.pdf';
    }
}
