<?php

namespace App\Domain\Dashboard;

use App\Domain\PurchaseOrders\Quota\PurchaseOrderStatus;
use App\Domain\PurchaseOrders\Support\PurchaseOrderCost;
use App\Domain\PurchaseOrders\Support\PurchaseOrderStatusSql;
use App\Http\Resources\NotificationResource;
use App\Models\Asset;
use App\Models\Driver;
use App\Models\MainService;
use App\Models\Project;
use App\Models\PurchaseOrder;
use App\Models\Trip;
use App\Models\User;
use App\Models\UserNotification;
use App\Models\Vehicle;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * The figures of the dashboard (FRD V01.14 "لوحة التحكم", part 8.3, and the client's dashboard spec of 2026-12 —
 * PH03_PLAN.md §2–§3), for ONE user and within what he may see — every section is built from the same scopes the
 * pages behind it use, so a number on the dashboard can never show more than the list it summarises:
 *
 *  - trips (today's card and hourly line, the 30-day chart by status, the five statuses and the overall card, the
 *    share of each main service): `Trip::scopeVisibleTo` — GCM staff all, a client his projects, a driver his own,
 *    a contractor user those his drivers, vehicles or containers took part in;
 *  - resources (drivers, vehicles, containers, tanks by status; the active assets split into available / in a
 *    project): GCM staff all, a contractor user his contractor's (`VisibleToContractorAccount`); the client and the
 *    driver have no such section;
 *  - purchase orders (in force / about to run out / exhausted — their number and their cost): whoever may open the
 *    PO page (`viewAny`) — the System Admin and the Auditor all, a client's project manager those of his projects;
 *  - the latest ten notifications of the user himself.
 *
 * A section the user may not see is simply absent from the answer (the page draws what it gets). The one section
 * shown by role rather than by permission: "today's total" (with its hourly line) is for everyone who sees trips but
 * the driver (the client's spec). Readings (PH03_PLAN.md §8), each in one function:
 *  - "today" is the day of the trip (`trip_at`, in the app's zone — the trip is recorded after it happens), not the
 *    day it was entered (ق0ج), and its hours are the hours of `trip_at` (ق0);
 *  - a cancelled trip counts in the status figures (as its own one) and on the 30-day chart by status (ق1, the
 *    client's picture), but not in the chart's old `count` nor in the services share;
 *  - the services share counts the APPROVED trips only: approved by the client, or completed (ق0و — APPROVED);
 *  - "completed" on the overall card is the completed status over the card's own total, cancelled included (ق0ب);
 *  - "about to run out" and "exhausted" use each item's own alert percent and the decided meaning of "exhausted"
 *    (ب8, ق0د) through PurchaseOrderStatusSql, not the FRD's fixed 20%; only ACTIVE POs count; a PO's cost is the
 *    sum of its items' maximums (PurchaseOrderCost, ب10).
 */
class DashboardStats
{
    public const DAYS = 30;

    /**
     * The trips of the services share (ق0و): "على مستوى الرحلات المعتمدة" = approved by the client, or completed
     * (whether the client approved it first or not). Decided as the trips holding a PO quota, but those became the
     * completed ones only (TripConsumesQuota, 2026-12-13), so the list stands here on its own.
     */
    public const APPROVED_STATUSES = [Trip::STATUS_CLIENT_APPROVED, Trip::STATUS_COMPLETED];

    public function for(User $user, Request $request): array
    {
        $sections = [];

        if ($user->can('viewAny', Trip::class)) {
            $statuses = $this->tripStatuses($user);
            $today = $this->today($user);

            $sections['trips_today'] = $today['trips'];

            // Everyone who sees trips but the driver (the spec draws his welcome card wide instead).
            if (! $user->hasRole('driver')) {
                $sections['today_total'] = $today['total'];
            }

            $sections['trips_30_days'] = $this->tripsByDay($user);
            $sections['trip_statuses'] = $statuses;
            $sections['trips_overall'] = $this->overall($statuses);
            $sections['services_share'] = $this->servicesShare($user);
        }

        if ($user->hasAnyRole(['system_admin', 'data_entry', 'auditor']) || $user->isContractorUser()) {
            $sections['resources'] = $this->resources($user);
        }

        if ($user->can('viewAny', PurchaseOrder::class)) {
            [$sections['purchase_orders'], $sections['purchase_orders_cost']] = $this->purchaseOrders($user);
        }

        $sections['notifications'] = NotificationResource::collection(
            UserNotification::query()->forUser($user)->orderByDesc('id')->limit(10)->get()
        )->resolve($request);

        // The driver creates his trips from here (FRD §1.14: "من خلال لوحة التحكم في حساب السائق").
        $sections['can_create_trip'] = $user->can('createAsDriver', Trip::class);

        return $sections;
    }

    /**
     * Today's trips (ق0ج: the day of the trip in the app's zone) — the slider's card (total + the five statuses) and
     * the "today's total" card (total + the 24 hours, the zero hours kept). One read: a day is a few hundred trips.
     *
     * @return array{trips: array{date: string, total: int, statuses: list<array{status: string, label: string, count: int}>},
     *               total: array{total: int, series: list<array{hour: int, count: int}>}}
     */
    private function today(User $user): array
    {
        $start = CarbonImmutable::now()->startOfDay();

        $trips = Trip::query()->visibleTo($user)
            ->where('trips.trip_at', '>=', $start)
            ->where('trips.trip_at', '<', $start->addDay())
            ->toBase()
            ->get(['trips.status', 'trips.trip_at']);

        $byHour = $trips->countBy(fn ($trip) => CarbonImmutable::parse($trip->trip_at)->hour);

        return [
            'trips' => [
                'date' => $start->toDateString(),
                'total' => $trips->count(),
                'statuses' => $this->statusList($trips->countBy('status')),
            ],
            'total' => [
                'total' => $trips->count(),
                'series' => collect(range(0, 23))->map(fn (int $hour) => ['hour' => $hour, 'count' => (int) ($byHour[$hour] ?? 0)])->all(),
            ],
        ];
    }

    /**
     * Trips of the last 30 days (today included) by the day of the trip, zero days kept so the chart has no gaps:
     * `by_status` has all five (the cancelled too — ق1), `count` the not-cancelled ones (as before).
     *
     * @return list<array{date: string, count: int, by_status: array<string, int>}>
     */
    private function tripsByDay(User $user): array
    {
        $from = CarbonImmutable::now()->startOfDay()->subDays(self::DAYS - 1);

        // grouped by the expressions themselves, not the aliases (MySQL resolves a name that is also a column to the column)
        $rows = Trip::query()->visibleTo($user)
            ->where('trips.trip_at', '>=', $from)
            ->toBase()
            ->selectRaw('DATE(trips.trip_at) AS day, trips.status AS status, COUNT(*) AS n')
            ->groupByRaw('DATE(trips.trip_at), trips.status')
            ->get()
            ->groupBy('day');

        return collect(range(0, self::DAYS - 1))->map(function (int $i) use ($from, $rows) {
            $date = $from->addDays($i)->toDateString();
            $counts = collect($rows[$date] ?? [])->pluck('n', 'status');
            $byStatus = collect(Trip::STATUSES)->mapWithKeys(fn (string $status) => [$status => (int) ($counts[$status] ?? 0)])->all();

            return [
                'date' => $date,
                'count' => array_sum($byStatus) - $byStatus[Trip::STATUS_CANCELLED],
                'by_status' => $byStatus,
            ];
        })->all();
    }

    /** @return list<array{status: string, label: string, count: int}> */
    private function tripStatuses(User $user): array
    {
        return $this->statusList(Trip::query()->visibleTo($user)->toBase()
            ->selectRaw('trips.status AS status, COUNT(*) AS n')->groupBy('trips.status')->pluck('n', 'status'));
    }

    /**
     * The five statuses in Trip::STATUSES order with their labels, the zero ones kept.
     *
     * @param  Collection<string, int>  $counts  status => trips
     * @return list<array{status: string, label: string, count: int}>
     */
    private function statusList(Collection $counts): array
    {
        return collect(Trip::STATUSES)->map(fn (string $status) => [
            'status' => $status,
            'label' => Trip::statusLabel($status),
            'count' => (int) ($counts[$status] ?? 0),
        ])->all();
    }

    /**
     * The overall card (ق0ب): every trip the user sees — the sum of the five statuses under it, cancelled included —
     * and the completed ones' percent of that same total.
     *
     * @param  list<array{status: string, label: string, count: int}>  $statuses
     * @return array{total: int, completed: int, completed_percent: float}
     */
    private function overall(array $statuses): array
    {
        $counts = array_column($statuses, 'count', 'status');
        $total = array_sum($counts);
        $completed = $counts[Trip::STATUS_COMPLETED] ?? 0;

        return [
            'total' => $total,
            'completed' => $completed,
            'completed_percent' => $total > 0 ? round($completed * 100 / $total, 1) : 0.0,
        ];
    }

    /**
     * How the main services share the APPROVED trips (the donut, ق0و): each service's trips and its percent of all.
     *
     * @return list<array{id: int, name: string, count: int, percent: float}>
     */
    private function servicesShare(User $user): array
    {
        $counts = Trip::query()->visibleTo($user)
            ->whereIn('trips.status', self::APPROVED_STATUSES)
            ->toBase()
            ->selectRaw('trips.main_service_id AS service, COUNT(*) AS n')
            ->groupBy('trips.main_service_id')
            ->pluck('n', 'service');

        $total = (int) $counts->sum();
        $names = MainService::query()->whereIn('id', $counts->keys())->pluck('name', 'id');

        return $counts->map(fn ($n, $id) => [
            'id' => (int) $id,
            'name' => (string) ($names[$id] ?? ''),
            'count' => (int) $n,
            'percent' => $total > 0 ? round($n * 100 / $total, 1) : 0.0,
        ])->sortByDesc('count')->values()->all();
    }

    /**
     * Drivers by account status (active / on vacation / deactivated), vehicles and the two kinds of asset by their
     * status (active / on maintenance / deactivated) — within the viewer's scope. The active assets are split as
     * well (ق2, the assets' own `availability`): `available` (in no project) + `in_project` = `active`.
     */
    private function resources(User $user): array
    {
        // grouped by the column itself, not the alias (MySQL resolves a name that is also a column to the column)
        $byStatus = fn (Builder $query, string $column) => $query->toBase()->selectRaw("{$column} AS status, COUNT(*) AS n")->groupBy($column)->pluck('n', 'status');
        $zero = fn (array $keys, $counts) => collect($keys)->mapWithKeys(fn ($k) => [$k => (int) ($counts[$k] ?? 0)])->all();

        $driverUsers = User::query()->whereIn('users.id', Driver::query()->visibleTo($user)->select('drivers.user_id'));
        $lifecycle = ['active', 'on_maintenance', 'deactivated'];

        return [
            'drivers' => $zero(['active', 'on_vacation', 'deactivated'], $byStatus($driverUsers, 'users.status')),
            'vehicles' => $zero($lifecycle, $byStatus(Vehicle::query()->visibleTo($user), 'vehicles.operational_status')),
            'containers' => $this->assets($user, 'container'),
            'tanks' => $this->assets($user, 'tank'),
        ];
    }

    /** @return array{active: int, available: int, in_project: int, on_maintenance: int, deactivated: int} */
    private function assets(User $user, string $type): array
    {
        $inProject = 'CASE WHEN assets.project_id IS NULL THEN 0 ELSE 1 END';

        $rows = Asset::query()->visibleTo($user)->where('assets.asset_type', $type)
            ->toBase()
            ->selectRaw("assets.operational_status AS status, {$inProject} AS in_project, COUNT(*) AS n")
            ->groupByRaw("assets.operational_status, {$inProject}")
            ->get();

        $count = fn (string $status, ?int $inProject = null) => (int) $rows
            ->filter(fn ($row) => $row->status === $status && ($inProject === null || (int) $row->in_project === $inProject))
            ->sum('n');

        return [
            'active' => $count('active'),
            'available' => $count('active', 0),
            'in_project' => $count('active', 1),
            'on_maintenance' => $count('on_maintenance'),
            'deactivated' => $count('deactivated'),
        ];
    }

    /**
     * Active POs by their items status — the SQL twin of PurchaseOrderStatus (as the PO list's own filter does) — as
     * counts (the old `purchase_orders`) and as counts with their cost (`purchase_orders_cost`, the PO card of the
     * client's spec: ق0د). The three statuses split every PO (one with no item is valid), so they add up to the total.
     *
     * @return array{0: array{valid: int, near_exhaustion: int, exhausted: int}, 1: array<string, mixed>}
     */
    private function purchaseOrders(User $user): array
    {
        // the PO page's own scope (PurchaseOrderController): the System Admin and the Auditor all, a client his projects
        $orders = fn () => PurchaseOrder::query()->where('purchase_orders.operational_status', 'active')
            ->when(! $user->hasAnyRole(['system_admin', 'auditor']), fn ($q) => $q->whereIn('purchase_orders.project_id', Project::query()->visibleTo($user)->select('projects.id')));

        $figures = collect(PurchaseOrderStatus::STATUSES)->mapWithKeys(function (string $status) use ($orders) {
            $ofStatus = PurchaseOrderStatusSql::filter($orders(), $status);

            return [$status => ['count' => (clone $ofStatus)->count(), 'cost' => PurchaseOrderCost::of($ofStatus)['total']]];
        });

        $cost = [
            'currency' => __(config('purchase_orders.currency')),
            'total' => ['count' => (int) $figures->sum('count'), 'cost' => PurchaseOrderCost::of($orders())['total']],
        ] + $figures->all();

        return [$figures->map(fn (array $figure) => $figure['count'])->all(), $cost];
    }
}
