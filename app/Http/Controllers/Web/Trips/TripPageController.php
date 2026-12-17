<?php

namespace App\Http\Controllers\Web\Trips;

use App\Http\Controllers\Controller;
use App\Models\Asset;
use App\Models\AssetCapacityCategory;
use App\Models\Company;
use App\Models\Driver;
use App\Models\IntermediateFacility;
use App\Models\MainService;
use App\Models\Project;
use App\Models\PurchaseOrder;
use App\Models\SubService;
use App\Models\Trip;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Blade shells of GCM's trip pages (FRD V01.14 §1.14, part 7.4): the list with its counters and filters, the
 * create / edit forms, and the details with the history. The client's own pages are ClientTripController (7.5).
 * Every page reads and writes through /api/v1/trips…; the Gate calls here are the UX guard (a 403 page instead
 * of an empty one), the API's policy and actions are the enforcement.
 *
 *  - list / view   System Admin, Data Entry and the Auditor (view only)
 *  - add / edit    System Admin and Data Entry (`can:create` on the route)
 */
class TripPageController extends Controller
{
    public function list()
    {
        $this->staffOnly();

        return view('tenant.trips.list', ['canManage' => Gate::allows('create', Trip::class)]);
    }

    public function add()
    {
        return view('tenant.trips.add');
    }

    public function view(Request $request, int $trip)
    {
        $this->staffOnly();

        $trip = $this->visible($request, $trip);

        return view('tenant.trips.view', [
            'trip' => $trip,
            'canManage' => Gate::allows('create', Trip::class),
            'links' => self::detailsLinks(),
            'userLinks' => self::userLinks($trip),
        ]);
    }

    /**
     * Client notes PH03 row 20: the details pages a name in the trip's Details links to — null where the viewer may not
     * open that page, so it stays plain text (Data Entry has no access to the POs at all). The capacity policy has no
     * viewAny and looks at the role only, hence the empty model.
     *
     * @return array<string, string|null>
     */
    private static function detailsLinks(): array
    {
        $pages = [
            'driver' => [Driver::class, '/app/driver/view'],
            'vehicle' => [Vehicle::class, '/app/vehicle/view'],
            'asset' => [Asset::class, '/app/asset/view'],
            'company' => [Company::class, '/app/company/view'],
            'project' => [Project::class, '/app/project/view'],
            'purchase_order' => [PurchaseOrder::class, '/app/po/view'],
            'main_service' => [MainService::class, '/app/main-service/view'],
            'sub_service' => [SubService::class, '/app/sub-service/view'],
            'facility' => [IntermediateFacility::class, '/app/facility/view'],
        ];

        $links = array_map(fn (array $page) => Gate::allows('viewAny', $page[0]) ? url($page[1]) : null, $pages);
        $links['capacity'] = Gate::allows('view', new AssetCapacityCategory) ? url('/app/asset-category/view') : null;

        return $links;
    }

    /**
     * The people in the trip's Details (the project's field officer, the two default approvers, who completed it and who
     * signed it for GCM): the url of each one's account page, or null. Asked per account, not per page: Data Entry may open every account but the System Admin's.
     *
     * @return array<string, string|null>
     */
    private static function userLinks(Trip $trip): array
    {
        $people = [
            'representative' => $trip->project?->representative,
            'client_approver' => $trip->clientApprover,
            'gcm_approver' => $trip->gcmApprover,
            'completed_by' => $trip->completedBy,
            'gcm_signer' => $trip->gcmSigner,
        ];

        return array_map(fn (?User $user) => $user !== null && Gate::allows('view', $user) ? route('app-user-view', $user->id) : null, $people);
    }

    public function edit(Request $request, int $trip)
    {
        return view('tenant.trips.edit', ['trip' => $this->visible($request, $trip)]);
    }

    /** GCM's staff only — the client has its own pages (a client account is sent to a 403 here, like the API's staff lists). */
    private function staffOnly(): void
    {
        abort_unless(request()->user()->hasAnyRole(Trip::STAFF_VIEW_ROLES), 403);
    }

    private function visible(Request $request, int $id): Trip
    {
        return Trip::query()->visibleTo($request->user())->findOrFail($id);
    }
}
