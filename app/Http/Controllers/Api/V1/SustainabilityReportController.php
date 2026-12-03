<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Reports\ReportAccess;
use App\Domain\Reports\Sustainability\Jobs\PrepareSustainabilityReport;
use App\Domain\Reports\Sustainability\SustainabilityReportContent;
use App\Http\Controllers\Controller;
use App\Http\Resources\SustainabilityReportResource;
use App\Models\SustainabilityReport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The sustainability reports (FRD V01.14 "تقرير الاستدامة" + "التقرير المختصر", part 8.5). A report is ASKED for
 * (with the reports page's filters) and produced in the background — a detailed one holds every trip's documents,
 * thousands of pages — then downloaded as one PDF. Who: ReportAccess::seesCharts (staff and the client's project
 * manager; the client's project auditor has the Excel only). Each user sees and downloads only his own reports.
 */
class SustainabilityReportController extends Controller
{
    /** The user's latest reports, newest first (the page polls this while one is in progress). */
    public function index(Request $request): JsonResponse
    {
        abort_unless(ReportAccess::seesCharts($request->user()), 403);

        $reports = SustainabilityReport::query()
            ->where('user_id', $request->user()->id)
            ->latest('id')
            ->limit(20)
            ->get();

        return response()->json(['data' => SustainabilityReportResource::collection($reports)]);
    }

    /** Asks for a report: the filters are frozen now (a relative period becomes dates) and the work is queued. */
    public function store(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless(ReportAccess::seesCharts($user), 403);

        $data = $request->validate([
            'kind' => ['required', Rule::in(SustainabilityReportContent::KINDS)],
            'documents' => ['array', Rule::requiredIf(fn () => $request->input('kind') === SustainabilityReportContent::DETAILED), 'min:1'],
            'documents.*' => ['string', Rule::in(SustainabilityReportContent::DOCUMENTS)],
        ]);

        $pending = SustainabilityReport::query()
            ->where('user_id', $user->id)
            ->whereIn('status', SustainabilityReport::PENDING)
            ->count();

        if ($pending >= (int) config('reports.max_pending_per_user', 2)) {
            throw ValidationException::withMessages(['kind' => __('You already have reports being prepared. Wait for them to finish, then ask again.')]);
        }

        $report = new SustainabilityReport;
        $report->forceFill([
            'user_id' => $user->id,
            'kind' => $data['kind'],
            'params' => SustainabilityReportContent::freeze($request),
            'documents' => $data['kind'] === SustainabilityReportContent::DETAILED
                ? array_values(array_intersect(SustainabilityReportContent::DOCUMENTS, $data['documents']))
                : null,
            'status' => SustainabilityReport::QUEUED,
        ])->save();

        PrepareSustainabilityReport::dispatch($report->id);

        return (new SustainabilityReportResource($report->refresh()))->response()->setStatusCode(202);
    }

    public function show(Request $request, int $report): JsonResponse
    {
        return response()->json(['data' => new SustainabilityReportResource($this->find($request, $report))]);
    }

    /** The finished file (an `/export` path: an account on vacation can't, and the export rate limit applies). */
    public function export(Request $request, int $report): StreamedResponse
    {
        $found = $this->find($request, $report);
        $disk = Storage::disk('local');

        abort_unless($found->status === SustainabilityReport::READY && $found->file_path !== null && $disk->exists($found->file_path), 404);

        return $disk->download($found->file_path, $found->downloadName(), ['Content-Type' => 'application/pdf']);
    }

    /** One of the user's own reports — anyone else's is a 404. */
    private function find(Request $request, int $id): SustainabilityReport
    {
        abort_unless(ReportAccess::seesCharts($request->user()), 403);

        return SustainabilityReport::query()
            ->where('user_id', $request->user()->id)
            ->findOrFail($id);
    }
}
