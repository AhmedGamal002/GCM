<?php

namespace App\Domain\Reports\Sustainability;

use App\Domain\Trips\Support\WasteQuantityConverter;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Every number of the sustainability report (FRD V01.14 "تقرير الاستدامة", part 8.5), computed in SQL so a year of
 * trips costs a handful of grouped queries — never a loop over trips.
 *
 * The trips: the report's filtered trips (ReportFilters), completed only, with a sub-service, and not of a supplying
 * service (ج11: a supply trip carries no waste). A cancelled trip is never in (ج2).
 *
 * The rules (the FRD + the interim answers of the client questionnaire, هـ2–هـ5, until the client replies):
 *  - a trip's quantity in tonnes = its tonnes, else its m³ × WasteQuantityConverter::factor() (ج10);
 *  - recycled = quantity × the recycling efficiency of the trip's facility; no facility, or no efficiency = 0%
 *    (هـ4: every facility counts as a recycling one, at its own efficiency); landfilled = the rest;
 *  - a trip is a "recycled trip" when its facility's efficiency is over 0, else a "landfilled trip" (هـ4 option أ);
 *  - solid waste = the sub-services whose asset type is a container, sewage = a tank (FRD), sewage also in m³;
 *  - the totals in kg (the FRD's summary and table), the letters in tonnes; the diversion rate over all of it;
 *  - "top" sub-service by quantity, busiest day by number of trips on a date, the month's weeks are days 1–7, 8–14,
 *    15–21, 22–28, 29–end; a tie goes to the earliest (هـ2, هـ5);
 *  - vehicles, drivers and facilities counted once each.
 */
final class SustainabilityFigures
{
    /**
     * @param  Builder  $period  the report's trips in its period (ReportFilters — this class adds the rest)
     * @param  Builder  $anyTime  the same filters without the period: the services table lists every sub-service the
     *                            scope ever had ("سواء في هذه الفترة او في أي وقت"), with this period's quantities
     * @param  bool  $monthly  the report covers one calendar month: the services table by week and the top week
     * @return array<string, mixed>
     */
    public static function compute(Builder $period, Builder $anyTime, bool $monthly): array
    {
        $ton = self::tonSql();
        $cbm = self::cbmSql();
        $eff = 'COALESCE(rf.recycling_efficiency, 0)';

        $subs = self::eligible($period)
            ->selectRaw("ss.id, ss.name, ss.asset_type, COUNT(*) as trips, SUM({$ton}) as tons, SUM({$cbm}) as cbm,
                SUM(CASE WHEN {$eff} > 0 THEN 1 ELSE 0 END) as recycled_trips, SUM({$ton} * {$eff} / 100) as recycled_tons,
                MIN(trips.trip_at) as first_at")
            ->groupBy('ss.id', 'ss.name', 'ss.asset_type')
            ->get();

        $facilities = self::eligible($period)
            ->whereNotNull('rf.id')
            ->select('ss.id as sub_id', 'rf.name')->distinct()
            ->orderBy('rf.name')
            ->get()->groupBy('sub_id');

        $days = self::eligible($period)
            ->selectRaw("ss.id as sub_id, DATE(trips.trip_at) as day, COUNT(*) as trips, SUM({$ton}) as tons")
            ->groupBy('ss.id', 'day')
            ->get();

        $distinct = self::eligible($period)
            ->selectRaw('COUNT(DISTINCT trips.vehicle_id) as vehicles, COUNT(DISTINCT trips.driver_id) as drivers, COUNT(DISTINCT rf.id) as facilities')
            ->first();

        $letters = $subs
            ->map(fn ($s) => self::letter($s, $facilities->get($s->id)?->pluck('name')->all() ?? []))
            ->sort(fn ($a, $b) => [$b['tons'], $a['name']] <=> [$a['tons'], $b['name']])
            ->values()
            ->map(fn ($letter, $i) => ['number' => $i + 1, ...$letter])
            ->all();

        $totalTons = array_sum(array_column($letters, 'tons'));
        $recycledTons = array_sum(array_column($letters, 'recycled_tons'));
        $solid = array_filter($letters, fn ($l) => $l['asset_type'] === 'container');
        $sewage = array_filter($letters, fn ($l) => $l['asset_type'] === 'tank');

        return [
            'total_kg' => self::kg($totalTons),
            'solid_kg' => self::kg(array_sum(array_column($solid, 'tons'))),
            'sewage_cbm' => WasteQuantityConverter::round(array_sum(array_column($sewage, 'cbm'))),
            'trips' => (int) $subs->sum('trips'),
            'vehicles' => (int) ($distinct->vehicles ?? 0),
            'drivers' => (int) ($distinct->drivers ?? 0),
            'facilities' => (int) ($distinct->facilities ?? 0),
            'recycled_kg' => self::kg($recycledTons),
            'landfilled_kg' => self::kg($totalTons - $recycledTons),
            'diversion_rate' => self::rate($recycledTons, $totalTons),
            'top_sub_service' => self::topSubService($subs),
            'busiest_day' => self::busiestDay($days),
            'top_week' => $monthly ? self::topWeek($days) : null,
            'services' => self::servicesTable($anyTime, $subs, $days, $monthly),
            'letters' => $letters,
        ];
    }

    /** The report's trips that count: completed, with a sub-service, not supplying; with the sub-service and the facility joined. */
    public static function eligible(Builder $trips): \Illuminate\Database\Query\Builder
    {
        return (clone $trips)
            ->where('trips.status', 'completed')
            ->join('sub_services as ss', 'ss.id', '=', 'trips.sub_service_id')
            ->join('main_services as rms', 'rms.id', '=', 'trips.main_service_id')
            ->where('rms.service_type', '!=', 'supplying')
            ->leftJoin('intermediate_facilities as rf', 'rf.id', '=', 'trips.intermediate_facility_id')
            ->toBase();
    }

    /** The month's week a day falls in: 1–7 → 1, 8–14 → 2, 15–21 → 3, 22–28 → 4, 29–31 → 5 (هـ2). */
    public static function weekOfMonth(string $date): int
    {
        return min(5, intdiv((int) substr($date, 8, 2) - 1, 7) + 1);
    }

    private static function tonSql(): string
    {
        $factor = WasteQuantityConverter::factor();

        return "COALESCE(trips.quantity_ton, trips.quantity_cbm * {$factor}, 0)";
    }

    private static function cbmSql(): string
    {
        $factor = WasteQuantityConverter::factor();

        return "COALESCE(trips.quantity_cbm, trips.quantity_ton / {$factor}, 0)";
    }

    /** @param list<string> $facilities */
    private static function letter(object $s, array $facilities): array
    {
        $tons = WasteQuantityConverter::round((float) $s->tons);
        $recycled = WasteQuantityConverter::round((float) $s->recycled_tons);
        $trips = (int) $s->trips;

        return [
            'sub_service_id' => (int) $s->id,
            'name' => $s->name,
            'asset_type' => $s->asset_type,
            'tons' => $tons,
            'cbm' => WasteQuantityConverter::round((float) $s->cbm),
            'trips' => $trips,
            'recycled_trips' => (int) $s->recycled_trips,
            'landfilled_trips' => $trips - (int) $s->recycled_trips,
            'recycled_tons' => $recycled,
            'landfilled_tons' => WasteQuantityConverter::round($tons - $recycled),
            'diversion_rate' => self::rate($recycled, $tons),
            'facilities' => $facilities,
        ];
    }

    private static function topSubService($subs): ?array
    {
        $top = $subs->sort(fn ($a, $b) => [(float) $b->tons, $a->first_at] <=> [(float) $a->tons, $b->first_at])->first();

        return $top === null ? null : ['name' => $top->name, 'kg' => self::kg((float) $top->tons)];
    }

    private static function busiestDay($days): ?array
    {
        $byDay = [];
        foreach ($days as $d) {
            $byDay[$d->day] = ($byDay[$d->day] ?? 0) + (int) $d->trips;
        }

        if ($byDay === []) {
            return null;
        }

        ksort($byDay);
        $max = max($byDay);

        return ['date' => array_search($max, $byDay, true), 'trips' => $max];
    }

    private static function topWeek($days): ?array
    {
        $weeks = [];
        foreach ($days as $d) {
            $w = self::weekOfMonth($d->day);
            $weeks[$w] = ($weeks[$w] ?? 0) + (float) $d->tons;
        }

        if ($weeks === []) {
            return null;
        }

        ksort($weeks);
        $max = max($weeks);

        return ['week' => array_search($max, $weeks, true), 'kg' => self::kg($max)];
    }

    /**
     * Every sub-service the scope has ever had (completed trips, any date) with this period's kg — by week for a
     * monthly report — and the totals row.
     */
    private static function servicesTable(Builder $anyTime, $subs, $days, bool $monthly): array
    {
        $names = self::eligible($anyTime)->select('ss.id', 'ss.name')->distinct()->orderBy('ss.name')->get();
        $period = $subs->keyBy('id');
        $rows = [];

        foreach ($names as $s) {
            $weeks = array_fill(1, 5, 0.0);

            if ($monthly) {
                foreach ($days->where('sub_id', $s->id) as $d) {
                    $weeks[self::weekOfMonth($d->day)] += (float) $d->tons;
                }
            }

            $rows[] = [
                'name' => $s->name,
                'weeks' => $monthly ? array_map(fn ($t) => self::kg($t), array_values($weeks)) : null,
                'kg' => self::kg((float) ($period->get($s->id)?->tons ?? 0)),
            ];
        }

        $totals = [
            'weeks' => $monthly ? array_map(fn ($i) => array_sum(array_map(fn ($r) => $r['weeks'][$i], $rows)), range(0, 4)) : null,
            'kg' => array_sum(array_column($rows, 'kg')),
        ];

        return ['monthly' => $monthly, 'rows' => $rows, 'totals' => $totals];
    }

    private static function kg(float $tons): int
    {
        return (int) round($tons * 1000);
    }

    /** A percentage with one decimal; 0 when nothing was moved. */
    private static function rate(float $part, float $whole): float
    {
        return $whole > 0 ? round($part / $whole * 100, 1) : 0.0;
    }
}
