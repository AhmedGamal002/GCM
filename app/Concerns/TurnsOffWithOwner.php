<?php

namespace App\Concerns;

use App\Domain\OwnerStatus\OwnerCascade;

/**
 * A record that goes off with the company / contractor it belongs to (OwnerCascade). The mark it carries is about ONE
 * owner, and about a status nobody has chosen since. So a change of either through the model clears it, and the next
 * reactivation of an owner leaves the record as it is. (The cascade itself writes with bulk updates, which don't fire
 * this event.)
 */
trait TurnsOffWithOwner
{
    public static function bootTurnsOffWithOwner(): void
    {
        static::updating(function ($model) {
            if ($model->isDirty(['status', 'operational_status', 'company_id', 'contractor_id'])) {
                $model->{OwnerCascade::COLUMN} = null;
            }
        });
    }
}
