<?php

namespace App\Domain\Assets\Actions;

use App\Domain\OwnerStatus\OwnerCascade;
use App\Domain\OwnerStatus\OwnerGuard;
use App\Models\Asset;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * FRD V01.14 role page for Data Entry ("إدارة الموارد: كل الصلاحيات
 * (انشاء / تعديل / تعطيل)") widens this beyond V01.09, which reserved
 * deactivating an asset for System Admin only — data_entry may now
 * deactivate/reactivate too, same as on_maintenance. (V01.14 §1.7.1's
 * own policy paragraph still says "مدير النظام فقط" for this — an
 * internal contradiction in that FRD version; confirmed with the client
 * as their mistake, intent is admin-parity for data_entry here.)
 *
 * FRD V01.14 says deactivating / servicing an asset makes it unavailable
 * for trips ("can't be part of a trip"). Client notes PH02, row 63 add one
 * rule: an asset sitting in a project can't be sent to maintenance or
 * deactivated — take it out of the project first (RemoveAssetFromProjectAction).
 * Read under the row lock, so it can't race an insert into a project.
 *
 * An asset that is off stays off while its contractor is off (OwnerGuard),
 * and a status chosen here is its own from now on: reactivating the
 * contractor no longer changes it.
 */
class UpdateAssetStatusAction
{
    public function execute(Asset $asset, string $status, User $actor): Asset
    {
        return DB::transaction(function () use ($asset, $status, $actor) {
            OwnerGuard::assertMayReactivate($asset, 'operational_status', $status);

            $asset = Asset::whereKey($asset->id)->lockForUpdate()->firstOrFail();

            if ($status !== 'active' && $asset->project_id !== null) {
                throw ValidationException::withMessages([
                    'status' => __('An asset in a project cannot be sent to maintenance or deactivated. Take it out of the project first.'),
                ]);
            }

            // Both are outside $fillable — set explicitly.
            $asset->operational_status = $status;
            $asset->{OwnerCascade::COLUMN} = null;
            $asset->updated_by = $actor->id;
            $asset->save();

            return $asset;
        });
    }
}
