<?php

namespace App\Domain\Assets\Actions;

use App\Domain\Trips\Options\TripResourceAvailability;
use App\Models\Asset;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Taking an asset back out of its project by hand (client notes PH02, row 63 — the FRD only defines
 * inserting one, §1.7.3, and the trips move containers on completion, ج3 / TripAssetMovement). The
 * asset goes back to the pool of available assets; its own status is untouched.
 *
 * Refused while an unfinished trip takes the asset as its going or returning container: that trip's
 * completion moves the asset itself, and a manual move in between would leave the two disagreeing.
 * Both checks are re-read under the asset's row lock, the same as InsertAssetIntoProjectAction.
 */
class RemoveAssetFromProjectAction
{
    public function execute(int $assetId, User $actor): Asset
    {
        return DB::transaction(function () use ($assetId, $actor) {
            $asset = Asset::whereKey($assetId)->lockForUpdate()->firstOrFail();

            if ($asset->project_id === null) {
                throw ValidationException::withMessages([
                    'asset' => __('This asset is not in a project.'),
                ]);
            }

            if (TripResourceAvailability::isHeldByOpenTrip($asset)) {
                throw ValidationException::withMessages([
                    'asset' => __('This asset is on a trip that is not completed yet; it leaves the project when that trip is completed or cancelled.'),
                ]);
            }

            // project_id is outside $fillable — set explicitly.
            $asset->project_id = null;
            $asset->updated_by = $actor->id;
            $asset->save();

            return $asset;
        });
    }
}
