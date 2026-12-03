<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Users\Actions\CreateUserAction;
use App\Domain\Users\Actions\UpdateUserAction;
use App\Domain\Users\Actions\UpdateUserStatusAction;
use App\Domain\Users\Exceptions\CannotDeactivateSystemAdminException;
use App\Domain\Users\Exports\UsersExport;
use App\Http\Controllers\Controller;
use App\Http\Requests\Users\StoreUserRequest;
use App\Http\Requests\Users\UpdateUserRequest;
use App\Http\Requests\Users\UpdateUserStatusRequest;
use App\Http\Resources\UserResource;
use App\Domain\Users\Actions\StoreUserImages;
use App\Models\Project;
use App\Models\User;
use App\Support\PdfExport;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Deliberately NOT implicit route-model binding on every {user} route:
 * Laravel's SubstituteBindings middleware runs as part of the global
 * 'api' middleware group, before this route's own 'tenant' middleware
 * gets a chance to bind app('tenant') — so an implicit User $user
 * parameter would throw TenantContextMissingException on every request,
 * even for a user's own tenant. Looking the model up explicitly inside
 * each action body runs after all middleware, once the tenant is bound.
 *
 * No hard-delete route exists here at all — see ARCHITECTURE.md's "no
 * hard delete" rule. Deactivation goes through `status()` instead, which
 * itself refuses to deactivate a system_admin (UpdateUserStatusAction).
 */
class UserController extends Controller
{
    /**
     * Columns the DataTables-driven list (and any other API caller) may
     * sort by — an explicit allowlist, never the raw `sort_by` value
     * itself, since that would otherwise let a request name an arbitrary
     * column (SQL error at best, information disclosure at worst).
     */
    private const SORTABLE_COLUMNS = ['code', 'name', 'status', 'created_at'];

    public function index(Request $request)
    {
        Gate::authorize('viewAny', User::class);

        $users = $this->filteredQuery($request)
            ->when(
                in_array($request->string('sort_by')->toString(), self::SORTABLE_COLUMNS, true),
                fn ($q) => $q->orderBy($request->string('sort_by')->toString(), $request->string('sort_dir', 'asc')->lower()->toString() === 'desc' ? 'desc' : 'asc'),
                fn ($q) => $q->orderBy('name')
            )
            ->paginate($this->perPage($request));

        return UserResource::collection($users);
    }

    public function store(StoreUserRequest $request, CreateUserAction $action)
    {
        $user = $action->execute($request->validated(), $request->file('photo'), $this->images($request));

        return UserResource::make($user)->response()->setStatusCode(201);
    }

    public function show(int $user)
    {
        // Eager-loads 'driver' too — the Edit page's initial GET uses
        // driver_id (see UserResource) to detect a driver-role user and
        // redirect to the dedicated Drivers edit page instead of showing
        // the (policy-blocked, see UserPolicy::update()) generic form.
        $user = User::with(['driver', 'updatedBy', 'company', 'projects', 'contractor'])->findOrFail($user);

        Gate::authorize('view', $user);

        return UserResource::make($user);
    }

    public function update(UpdateUserRequest $request, int $user, UpdateUserAction $action)
    {
        $user = User::findOrFail($user);

        $user = $action->execute($user, $request->validated(), $request->file('photo'), $this->images($request));

        return UserResource::make($user->load(['driver', 'updatedBy']));
    }

    /**
     * @return array{signature: ?\Illuminate\Http\UploadedFile, stamp: ?\Illuminate\Http\UploadedFile}
     */
    private function images(Request $request): array
    {
        return [
            'signature' => $request->file('signature'),
            'stamp' => $request->file('stamp'),
        ];
    }

    public function status(UpdateUserStatusRequest $request, int $user, UpdateUserStatusAction $action)
    {
        $user = User::findOrFail($user);

        try {
            $user = $action->execute($user, $request->validated('status'), $request->user());
        } catch (CannotDeactivateSystemAdminException $e) {
            abort(422, $e->getMessage());
        }

        return UserResource::make($user->load(['driver', 'updatedBy']));
    }

    /**
     * A client or GCM staff account's signature / stamp (private disk). Visible to the
     * account's owner and to whoever may view accounts (system_admin /
     * data_entry / auditor); anyone else gets 403.
     */
    public function downloadImage(Request $request, int $user, string $type)
    {
        abort_unless(array_key_exists($type, StoreUserImages::COLUMNS), 404);

        $user = User::findOrFail($user);

        abort_unless($request->user()->id === $user->id || $request->user()->can('view', $user), 403);

        $path = $user->{StoreUserImages::COLUMNS[$type]};

        abort_if($path === null, 404);

        return Storage::disk('local')->response($path);
    }

    public function export(Request $request)
    {
        Gate::authorize('viewAny', User::class);

        $query = $this->filteredQuery($request)->orderBy('name');

        // A big list is streamed in chunks (see PdfExport::downloadQuery) instead of loaded whole.
        if ($request->query('format', 'xlsx') === 'pdf') {
            return PdfExport::downloadQuery('tenant.users.export-pdf', 'users', $query, 'users.pdf');
        }

        return Excel::download(new UsersExport($query->get()), 'users.xlsx');
    }

    /**
     * The list's filters (dropdowns + search box), shared by index() and
     * export() so an export always contains exactly the rows the user sees
     * on screen — they used to be two copies that drifted apart (export
     * ignored the search box and any filter the UI didn't forward).
     */
    private function filteredQuery(Request $request): Builder
    {
        return User::query()
            // 'roles' is eager-loaded too — UserResource::getRoleNames()
            // otherwise lazy-loads it per row (Spatie's HasRoles trait
            // calls loadMissing('roles')), an N+1 query per user on both
            // the paginated list and the (unpaginated) export. Same
            // reasoning for 'driver' — UserResource::driver_id touches it.
            // 'projects' feeds the list's Projects column (a client account's specific projects).
            ->with(['tenant', 'roles', 'driver', 'company', 'contractor', 'projects:projects.id,projects.code,projects.name'])
            // This is "manage other users", not self-service — the
            // caller's own row is never listed here, whatever their role.
            // Editing yourself goes through /api/v1/me (ProfileController) instead.
            ->where('id', '!=', $request->user()->id)
            ->visibleTo($request->user())
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')))
            ->when($request->filled('affiliation'), fn ($q) => $q->where('affiliation', $request->string('affiliation')))
            ->when($request->filled('contractor_id'), fn ($q) => $q->where('contractor_id', $request->integer('contractor_id')))
            ->when($request->filled('company_id'), fn ($q) => $q->where('company_id', $request->integer('company_id')))
            // The accounts that can see one project (FRD §1.4): its company's
            // accounts that hold "all projects" plus the ones assigned to it —
            // feeds the project representative picker.
            ->when($request->filled('project_id'), function ($q) use ($request) {
                $project = Project::find($request->integer('project_id'));

                return $project === null
                    ? $q->whereRaw('0 = 1')
                    : $q->where('company_id', $project->company_id)
                        ->where(fn ($w) => $w->where('all_projects', true)
                            ->orWhereHas('projects', fn ($p) => $p->whereKey($project->id)));
            })
            ->when($request->filled('role'), fn ($q) => $q->role($request->string('role')->toString()))
            ->when($request->filled('search'), function ($q) use ($request) {
                // The list column shown first is `code` (see
                // SORTABLE_COLUMNS's docblock and the Vehicles plate-search
                // bug in ARCHITECTURE.md §6) — a search box that can't find
                // a row by the value visibly sitting in its own first
                // column is the same class of bug, so it's included here.
                $search = $request->string('search')->toString();
                $q->where(fn ($q2) => $q2->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('code', 'like', "%{$search}%"));
            });
    }
}
