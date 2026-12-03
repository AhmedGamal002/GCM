<?php

namespace App\Http\Resources;

use App\Models\SustainabilityReport;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A sustainability report as its owner sees it on the reports page: what it covers, where it is, and — once ready —
 * its size, pages and download link. The filters it was asked with stay on the server.
 *
 * @mixin SustainabilityReport
 */
class SustainabilityReportResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $ready = $this->status === SustainabilityReport::READY;

        return [
            'id' => $this->id,
            'kind' => $this->kind,
            'kind_label' => $this->kind === 'summary' ? __('Sustainability summary report') : __('Sustainability report'),
            'documents' => $this->documents ?? [],
            'scope' => $this->scope,
            'period_label' => $this->period_label,
            'status' => $this->status,
            'status_label' => __(match ($this->status) {
                SustainabilityReport::QUEUED => 'Waiting to start',
                SustainabilityReport::RUNNING => 'Preparing',
                SustainabilityReport::ASSEMBLING => 'Putting the file together',
                SustainabilityReport::READY => 'Ready',
                SustainabilityReport::FAILED => 'Failed — ask for it again',
                default => 'Expired',
            }),
            'progress' => $this->progress(),
            'trips_total' => $this->trips_total,
            'trips_done' => min($this->trips_done, $this->trips_total),
            'pages' => $this->pages,
            'file_size' => $this->file_size,
            'created_at' => $this->created_at,
            'finished_at' => $this->finished_at,
            'expires_at' => $this->expires_at,
            'download_url' => $ready ? url('/api/v1/reports/sustainability/'.$this->id.'/export') : null,
        ];
    }
}
