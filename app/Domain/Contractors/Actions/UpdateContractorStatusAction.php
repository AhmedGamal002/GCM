<?php

namespace App\Domain\Contractors\Actions;

use App\Domain\OwnerStatus\OwnerCascade;
use App\Models\Contractor;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * FRD V01.14 §1.10.4: deactivating / re-activating a contractor is
 * (System Admin / Data Entry).
 *
 * Client notes PH02, row 15: it takes its users, drivers, vehicles and assets with it,
 * and reactivating brings back what it turned off — the whole rule is in
 * OwnerCascade. (The FRD is silent, so nothing used to cascade.)
 */
class UpdateContractorStatusAction
{
    public function execute(Contractor $contractor, string $status, User $actor): Contractor
    {
        return DB::transaction(function () use ($contractor, $status, $actor) {
            $contractor = Contractor::whereKey($contractor->id)->lockForUpdate()->firstOrFail();

            // operational_status is outside $fillable — set explicitly.
            $contractor->operational_status = $status;
            $contractor->updated_by = $actor->id;
            $contractor->save();

            $status === 'deactivated'
                ? OwnerCascade::turnOff($contractor, $actor)
                : OwnerCascade::bringBack($contractor, $actor);

            return $contractor;
        });
    }
}
