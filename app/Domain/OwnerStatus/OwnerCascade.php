<?php

namespace App\Domain\OwnerStatus;

use App\Models\Asset;
use App\Models\Company;
use App\Models\Contractor;
use App\Models\PersonalAccessToken;
use App\Models\Project;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Client notes PH02, rows 10 and 15 (they replace the old "deactivating changes nothing else" rule): a client company
 * or a contractor is the OWNER of records that go off with it —
 *
 *   company    → its users and its projects (the assets standing in those projects stay exactly as they are);
 *   contractor → its users, drivers (a driver's status is its account's), vehicles and assets — except an asset that
 *                is inside a project, which row 63 forbids deactivating: it stays as it is, and is not offered for new
 *                trips anyway because its contractor is off (TripResourceAvailability).
 *
 * Reactivating the owner brings back only what its deactivation turned off, with the status each had before: that
 * status is kept in `status_before_owner_off` (null = not off because of its owner). What was already off stays off.
 * Trips and purchase orders are never touched.
 *
 * Every write is one UPDATE per kind (a contractor may own thousands of rows), so model events don't run — which is
 * why access is cut here by hand. The tenant scope of the models keeps it inside the tenant.
 */
final class OwnerCascade
{
    public const COLUMN = 'status_before_owner_off';

    /** Call inside the owner's transaction, after locking its row. */
    public static function turnOff(Company|Contractor $owner, User $actor): void
    {
        foreach (self::parts($owner) as [$query, $column]) {
            self::exceptAssetsInProjects($query())->where($column, '!=', 'deactivated')->update([
                // First, while the column still holds the old status: MySQL applies the assignments from left to right.
                self::COLUMN => DB::raw($column),
                $column => 'deactivated',
                'updated_by' => $actor->id,
            ]);
        }

        // Mobile (bearer) sessions end now; web sessions end on each account's next request (EnsureTenant) — the same
        // as deactivating one account (UpdateUserStatusAction).
        PersonalAccessToken::query()
            ->where('tokenable_type', (new User)->getMorphClass())
            ->whereIn('tokenable_id', self::users($owner)->where('users.status', 'deactivated')->select('users.id'))
            ->delete();
    }

    /** Call inside the owner's transaction, after locking its row. */
    public static function bringBack(Company|Contractor $owner, User $actor): void
    {
        foreach (self::parts($owner) as [$query, $column]) {
            $query()->where($column, 'deactivated')->whereNotNull(self::COLUMN)->update([
                $column => DB::raw(self::COLUMN),
                self::COLUMN => null,
                'updated_by' => $actor->id,
            ]);
        }
    }

    /**
     * What the status card tells before saving: how many records go off, how many would come back, and how many
     * assets stay as they are because they are in a project.
     *
     * @return array{turns_off: array<string, int>, brings_back: array<string, int>, assets_in_projects: int}
     */
    public static function impact(Company|Contractor $owner): array
    {
        $off = $back = [];

        foreach (self::parts($owner) as $kind => [$query, $column]) {
            $off[$kind] = self::exceptAssetsInProjects($query())->where($column, '!=', 'deactivated')->count();
            $back[$kind] = $query()->where($column, 'deactivated')->whereNotNull(self::COLUMN)->count();
        }

        $inProjects = $owner instanceof Company
            ? Asset::query()->whereIn('project_id', Project::query()->where('company_id', $owner->id)->select('id'))
            : Asset::query()->where('contractor_id', $owner->id)->whereNotNull('project_id');

        return ['turns_off' => $off, 'brings_back' => $back, 'assets_in_projects' => $inProjects->count()];
    }

    /**
     * The owner's records: kind => [its query, its status column]. A contractor's drivers are a kind of their own only
     * so that the status card counts them apart from its users.
     *
     * @return array<string, array{0: \Closure, 1: string}>
     */
    private static function parts(Company|Contractor $owner): array
    {
        if ($owner instanceof Company) {
            return [
                'users' => [fn () => self::users($owner), 'status'],
                'projects' => [fn () => Project::query()->where('company_id', $owner->id), 'operational_status'],
            ];
        }

        $driver = fn (Builder $r) => $r->where('name', 'driver');

        return [
            'users' => [fn () => self::users($owner)->whereDoesntHave('roles', $driver), 'status'],
            'drivers' => [fn () => self::users($owner)->whereHas('roles', $driver), 'status'],
            'vehicles' => [fn () => Vehicle::query()->where('contractor_id', $owner->id), 'operational_status'],
            'assets' => [fn () => Asset::query()->where('contractor_id', $owner->id), 'operational_status'],
        ];
    }

    /** The owner's accounts. The tenant's system admin can never be deactivated, whatever its row says. */
    private static function users(Company|Contractor $owner): Builder
    {
        return User::query()
            ->where($owner instanceof Company ? 'users.company_id' : 'users.contractor_id', $owner->id)
            ->whereDoesntHave('roles', fn (Builder $r) => $r->where('name', 'system_admin'));
    }

    private static function exceptAssetsInProjects(Builder $query): Builder
    {
        return $query->getModel() instanceof Asset ? $query->whereNull('project_id') : $query;
    }
}
