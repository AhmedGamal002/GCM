<?php

namespace App\Domain\Projects\Actions;

use App\Domain\OwnerStatus\OwnerCascade;
use App\Domain\OwnerStatus\OwnerGuard;
use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * FRD V01.14 §1.12.4: deactivating / re-activating a project is (System
 * Admin / Data Entry).
 *
 * The FRD attaches no consequence to it beyond the status: deactivating a
 * project changes nothing in the assets currently in it. It is simply no
 * longer offered for new work — see the "insert an asset into a project" page.
 *
 * The other way round, deactivating the COMPANY turns its projects off
 * (client notes PH02, row 10 — OwnerCascade). A project that is off stays off
 * while its company is off (OwnerGuard), and a status chosen here is its own
 * from now on: reactivating the company no longer changes it.
 */
class UpdateProjectStatusAction
{
    public function execute(Project $project, string $status, User $actor): Project
    {
        return DB::transaction(function () use ($project, $status, $actor) {
            OwnerGuard::assertMayReactivate($project, 'operational_status', $status);

            $project = Project::whereKey($project->id)->lockForUpdate()->firstOrFail();

            // Both are outside $fillable — set explicitly.
            $project->operational_status = $status;
            $project->{OwnerCascade::COLUMN} = null;
            $project->updated_by = $actor->id;
            $project->save();

            return $project->load(['company', 'representative', 'updatedBy']);
        });
    }
}
