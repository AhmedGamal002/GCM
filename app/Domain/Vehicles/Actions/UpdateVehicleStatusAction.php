<?php

namespace App\Domain\Vehicles\Actions;

use App\Domain\OwnerStatus\OwnerCascade;
use App\Domain\OwnerStatus\OwnerGuard;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Support\Facades\DB;

/**
 * FRD V01.14 role page for Data Entry ("إدارة الموارد: كل الصلاحيات
 * (انشاء / تعديل / تعطيل)") widens this beyond V01.09, which reserved
 * deactivating a vehicle for System Admin only — data_entry may now
 * deactivate/reactivate too, same as on_maintenance. (V01.14 §1.5.1's
 * own policy paragraph still says "مدير النظام فقط" for this — an
 * internal contradiction in that FRD version; confirmed with the client
 * as their mistake, intent is admin-parity for data_entry here.)
 *
 * A vehicle that is off stays off while its contractor is off (OwnerGuard),
 * and a status chosen here is its own from now on: reactivating the
 * contractor no longer changes it.
 */
class UpdateVehicleStatusAction
{
    public function execute(Vehicle $vehicle, string $status, User $actor): Vehicle
    {
        return DB::transaction(function () use ($vehicle, $status, $actor) {
            OwnerGuard::assertMayReactivate($vehicle, 'operational_status', $status);

            $vehicle = Vehicle::whereKey($vehicle->id)->lockForUpdate()->firstOrFail();

            // Both are outside $fillable — set explicitly.
            $vehicle->operational_status = $status;
            $vehicle->{OwnerCascade::COLUMN} = null;
            $vehicle->updated_by = $actor->id;
            $vehicle->save();

            return $vehicle;
        });
    }
}
