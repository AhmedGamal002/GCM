<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Assets\Actions\InsertAssetIntoProjectAction;
use App\Domain\Assets\Actions\RemoveAssetFromProjectAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Assets\InsertAssetIntoProjectRequest;
use App\Http\Resources\AssetResource;
use App\Models\Asset;
use App\Models\Project;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * FRD V01.14 §1.7.3 "Insert an asset into a project". Looked up by raw id
 * inside the method, after the 'tenant' middleware — same reasoning as
 * ProjectController. Listing a project's assets is just
 * GET /api/v1/assets?project_id=…
 */
class ProjectAssetController extends Controller
{
    public function store(InsertAssetIntoProjectRequest $request, int $project, InsertAssetIntoProjectAction $action)
    {
        $project = Project::findOrFail($project);

        $asset = $action->execute($project, $request->validated('asset_id'), $request->user());

        return AssetResource::make($asset)->response()->setStatusCode(201);
    }

    /**
     * DELETE /assets/{asset}/project — take the asset back out of its project (client notes PH02, row 63).
     * The same people who insert one (AssetPolicy::insertIntoProject); the rules are the action's.
     */
    public function destroy(Request $request, int $asset, RemoveAssetFromProjectAction $action)
    {
        $asset = Asset::findOrFail($asset);

        Gate::authorize('insertIntoProject', Asset::class);

        $asset = $action->execute($asset->id, $request->user());

        return AssetResource::make($asset->load(['capacityCategory', 'compatibleVehicleCategories', 'project', 'updatedBy']));
    }
}
