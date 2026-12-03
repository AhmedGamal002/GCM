<?php

namespace App\Domain\OwnerStatus;

use App\Models\Company;
use App\Models\Contractor;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

/**
 * The other half of OwnerCascade: while a company / contractor is off, nothing under it is reactivated on its own, and
 * nothing is created under it or moved to it.
 *
 * Call inside the write's transaction, BEFORE locking the record itself (owner first, the order the cascade uses). The
 * owner's row is read with a shared lock, so the write waits for a deactivation that is running and then sees it — a
 * plain read would see the older snapshot on MySQL and leave an active record under an owner that is off. The form
 * requests already refuse an owner that is off; this only closes the moment between that check and the save.
 */
final class OwnerGuard
{
    /** The company / contractor a record is about to be created under, or moved to. Null = GCM's own. */
    public static function assertActive(?int $companyId = null, ?int $contractorId = null): void
    {
        if (self::isOff(Company::class, $companyId)) {
            throw ValidationException::withMessages(['company_id' => __('This client company is deactivated.')]);
        }

        if (self::isOff(Contractor::class, $contractorId)) {
            throw ValidationException::withMessages(['contractor_id' => __('This contractor is deactivated — choose an active contractor.')]);
        }
    }

    /**
     * A record that is off can't be given any other status while its owner is off (the same as a sub-service under a
     * deactivated main service): reactivating the owner brings it back.
     */
    public static function assertMayReactivate(Model $record, string $statusColumn, string $newStatus): void
    {
        if ($newStatus === 'deactivated') {
            return;
        }

        $message = match (true) {
            self::isOff(Company::class, $record->getAttribute('company_id')) => __('Its client company is deactivated. Reactivate the company first.'),
            self::isOff(Contractor::class, $record->getAttribute('contractor_id')) => __('Its contractor is deactivated. Reactivate the contractor first.'),
            default => null,
        };

        // The status is read again, locked: the model in hand may be older than a deactivation that just ran. A record
        // that is on although its owner is off (an asset in a project) may still change between its other statuses.
        if ($message !== null && $record->newQuery()->whereKey($record->getKey())->lockForUpdate()->value($statusColumn) === 'deactivated') {
            throw ValidationException::withMessages(['status' => $message]);
        }
    }

    /** @param  class-string<Company|Contractor>  $class */
    private static function isOff(string $class, ?int $id): bool
    {
        return $id !== null
            && $class::query()->whereKey($id)->sharedLock()->value('operational_status') === 'deactivated';
    }
}
