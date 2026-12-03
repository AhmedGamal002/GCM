<?php

namespace App\Domain\Companies\Actions;

use App\Domain\OwnerStatus\OwnerCascade;
use App\Models\Company;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * FRD V01.14 §1.11.4: deactivating / re-activating a client company is
 * (System Admin / Data Entry).
 *
 * Client notes PH02, row 10: it takes its users and its projects with it,
 * and reactivating brings back what it turned off — the whole rule is in
 * OwnerCascade. (The FRD is silent, so nothing used to cascade.)
 */
class UpdateCompanyStatusAction
{
    public function execute(Company $company, string $status, User $actor): Company
    {
        return DB::transaction(function () use ($company, $status, $actor) {
            $company = Company::whereKey($company->id)->lockForUpdate()->firstOrFail();

            // operational_status is outside $fillable — set explicitly.
            $company->operational_status = $status;
            $company->updated_by = $actor->id;
            $company->save();

            $status === 'deactivated'
                ? OwnerCascade::turnOff($company, $actor)
                : OwnerCascade::bringBack($company, $actor);

            return $company;
        });
    }
}
