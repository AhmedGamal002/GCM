<?php

namespace App\Domain\Reports\Sustainability;

use App\Domain\Reports\ReportFilters;
use App\Domain\Trips\Documents\TripDocuments;
use App\Domain\Trips\Support\WasteQuantityConverter;
use App\Models\Company;
use App\Models\Project;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

/**
 * What a sustainability report says (FRD V01.14 "تقرير الاستدامة", part 8.5): the cover, the general summary, one
 * letter per sub-service and — for the detailed report — the trips whose documents follow each letter.
 *
 * Built from the report's PARAMETERS (the nine filters of ReportFilters + the kind + the documents to include), not
 * from a live request: the report is produced in the background, so a relative period ("this month") is turned into
 * dates when it is asked for (freeze()) and the report covers what the user saw. The trips are always the ones the
 * user may see (ReportFilters on top of Trip::scopeVisibleTo).
 */
final class SustainabilityReportContent
{
    public const DETAILED = 'detailed';

    public const SUMMARY = 'summary';

    public const KINDS = [self::DETAILED, self::SUMMARY];

    /** The documents a detailed report may include under each letter (FRD "اختيارات اصدار التقرير"). */
    public const DOCUMENTS = [TripDocuments::DELIVERY_NOTE, TripDocuments::WASTE_MANIFEST, TripDocuments::RECYCLE_RECEIPT];

    /** The filters a report keeps (ReportFilters' nine — the status one is left out: the report is completed trips only). */
    public const FILTERS = ['company_id', 'project_id', 'sub_service_id', 'vehicle_id', 'driver_id', 'contractor_id', 'facility_id'];

    /**
     * The request's filters with the period turned into dates, plus whether it is one calendar month (the summary's
     * weekly table and "most transported week" — FRD "في حال التقرير الشهري").
     *
     * @return array<string, mixed>
     */
    public static function freeze(Request $request): array
    {
        [$from, $to] = ReportFilters::range($request);
        $params = ['period' => 'custom', 'date_from' => $from?->toDateString(), 'date_to' => $to?->toDateString()];

        foreach (self::FILTERS as $key) {
            if ($request->filled($key)) {
                $params[$key] = (int) $request->input($key);
            }
        }

        $params['monthly'] = $from !== null && $to !== null && $from->isSameMonth($to) && $from->day === 1
            && ($request->string('period')->toString() === 'month' || $to->isSameDay($to->endOfMonth()));

        return $params;
    }

    /**
     * Everything the report prints, for `$user`.
     *
     * @param  array<string, mixed>  $params  freeze()'s output
     * @return array<string, mixed>
     */
    public static function build(User $user, array $params, string $kind): array
    {
        $period = new Request($params);
        $anyTime = new Request(array_diff_key($params, array_flip(['date_from', 'date_to'])));

        $periodTrips = ReportFilters::query($user, $period);
        $figures = SustainabilityFigures::compute($periodTrips, ReportFilters::query($user, $anyTime), (bool) ($params['monthly'] ?? false));

        [$from, $to] = self::dates($params, $periodTrips);
        $periodLabel = $from === null ? 'All time' : ($from === $to ? $from : "{$from} to {$to}");

        return [
            'kind' => $kind,
            'title' => $kind === self::DETAILED ? 'Sustainability Report' : 'Sustainability Summary Report',
            'scope' => self::scope($user, $params),
            'period_label' => $periodLabel,
            'date_from' => $from,
            'date_to' => $to,
            'issued_at' => CarbonImmutable::now()->format('Y-m-d H:i'),
            'exported_by' => $user->name,
            'services_covered' => array_column($figures['letters'], 'name'),
            'figures' => $figures,
            'weeks' => self::weekLabels($from),
            'target' => (int) config('reports.diversion_target', 85),
            'factor' => rtrim(rtrim(number_format(WasteQuantityConverter::factor(), 4), '0'), '.'),
        ];
    }

    /**
     * The trips under each letter (sub-service id => trip ids), oldest first — for the detailed report's documents.
     *
     * @param  array<string, mixed>  $params
     * @return array<int, list<int>>
     */
    public static function tripsByLetter(User $user, array $params): array
    {
        $rows = SustainabilityFigures::eligible(ReportFilters::query($user, new Request($params)))
            ->orderBy('trips.trip_at')->orderBy('trips.id')
            ->select('trips.id', 'ss.id as sub_id')
            ->cursor();

        $by = [];
        foreach ($rows as $row) {
            $by[(int) $row->sub_id][] = (int) $row->id;
        }

        return $by;
    }

    /** @return array{0: ?string, 1: ?string} the period's dates; an open-ended range shows the trips' own first and last date */
    private static function dates(array $params, $periodTrips): array
    {
        $from = $params['date_from'] ?? null;
        $to = $params['date_to'] ?? null;

        if ($from === null || $to === null) {
            $span = SustainabilityFigures::eligible($periodTrips)->selectRaw('MIN(DATE(trips.trip_at)) as first, MAX(DATE(trips.trip_at)) as last')->first();
            $from ??= $span?->first;
            $to ??= $span?->last;
        }

        return [$from, $to];
    }

    /**
     * The cover's "client company or project — all projects when all" (FRD). Names are read only among what the user
     * may see: a client sending another company's id gets his own scope, never its name.
     */
    private static function scope(User $user, array $params): string
    {
        $project = isset($params['project_id']) ? Project::query()->visibleTo($user)->with('company:id,name')->find($params['project_id']) : null;

        if ($project !== null) {
            return trim(($project->company?->name ?? '').' — '.$project->name, ' —');
        }

        $visible = fn ($id) => $id === null ? null : Company::query()
            ->whereIn('id', Project::query()->visibleTo($user)->select('company_id'))
            ->find($id);

        // A client's scope is always his own company (an id of another one names nothing).
        $company = $visible($params['company_id'] ?? null) ?? ($user->isClient() ? $visible($user->company_id) : null);

        return $company === null ? 'All clients — all projects' : $company->name.' — All projects';
    }

    /** @return list<string> "Week 1 (1–7)" … "Week 5 (29–31)" for the month of `$from` */
    private static function weekLabels(?string $from): array
    {
        $last = $from === null ? 31 : CarbonImmutable::parse($from)->daysInMonth;

        return ['Week 1 (1–7)', 'Week 2 (8–14)', 'Week 3 (15–21)', 'Week 4 (22–28)', 'Week 5 (29–'.$last.')'];
    }
}
