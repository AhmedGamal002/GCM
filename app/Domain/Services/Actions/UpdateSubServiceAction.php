<?php

namespace App\Domain\Services\Actions;

use App\Models\MainService;
use App\Models\SubService;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Edit a sub-service (FRD V01.14 §1.9.2, client notes PH02 row 72):
 *  - always: the name, the skip colour code, the additional data, the
 *    facilities and "requires recycle receipt";
 *  - the capacities: any change until it is used, then only ADDING more;
 *  - the main service and the asset type: until it is used.
 *
 * "Used" = SubService::isLocked. Trying to change a locked part is refused,
 * not dropped: the form may have been open when the first trip was recorded.
 * Earlier trips keep what they were recorded with (TripEditor re-checks a
 * completed trip only for what the edit itself changes). Status has its own
 * action.
 */
class UpdateSubServiceAction
{
    private const FREE_FIELDS = ['skip_color_code', 'additional_data', 'requires_recycle_receipt'];

    /**
     * @param  array<string, mixed>  $data  validated input
     */
    public function execute(SubService $sub, array $data, User $actor): SubService
    {
        return DB::transaction(function () use ($sub, $data, $actor) {
            // The row locks also hold off a trip or a PO line being added on them (their foreign keys need these rows).
            MainService::whereKey($sub->main_service_id)->lockForUpdate()->first();
            $sub = SubService::whereKey($sub->id)->lockForUpdate()->firstOrFail();

            $this->assertLockedPartsKept($sub, $data);

            $sub->name = $data['name'];
            foreach (self::FREE_FIELDS as $field) {
                if (array_key_exists($field, $data)) {
                    $sub->{$field} = $data[$field];
                }
            }
            if (array_key_exists('asset_type', $data)) {
                $sub->asset_type = $data['asset_type'];
            }
            if (array_key_exists('main_service_id', $data) && (int) $data['main_service_id'] !== $sub->main_service_id) {
                // Outside $fillable — set explicitly. It left the main service that turned it off, if one did.
                $sub->main_service_id = (int) $data['main_service_id'];
                $sub->deactivated_with_main = false;
                $sub->unsetRelation('mainService');
            }
            $sub->updated_by = $actor->id;
            $sub->save();

            if (array_key_exists('capacity_ids', $data)) {
                $sub->capacities()->sync($data['capacity_ids']);
            }
            if (array_key_exists('facility_ids', $data)) {
                $sub->facilities()->sync($data['facility_ids'] ?? []);
            }

            return $sub->load(['mainService', 'capacities', 'facilities', 'updatedBy']);
        });
    }

    /** @param  array<string, mixed>  $data */
    private function assertLockedPartsKept(SubService $sub, array $data): void
    {
        if (! $sub->isLocked()) {
            return;
        }

        $errors = [];

        if (array_key_exists('main_service_id', $data) && (int) $data['main_service_id'] !== $sub->main_service_id) {
            $errors['main_service_id'] = __('This sub-service is used in a trip or its main service is in a purchase order, so this can no longer be changed.');
        }
        if (array_key_exists('asset_type', $data) && $data['asset_type'] !== $sub->asset_type) {
            $errors['asset_type'] = __('This sub-service is used in a trip or its main service is in a purchase order, so this can no longer be changed.');
        }
        if (array_key_exists('capacity_ids', $data)) {
            // IDs compared as ints — a real HTML form sends them as strings.
            $current = $sub->capacities()->pluck('asset_capacity_categories.id')->map(fn ($id) => (int) $id)->all();
            if (array_diff($current, array_map('intval', $data['capacity_ids'])) !== []) {
                $errors['capacity_ids'] = __('This sub-service is used, so capacities can be added to it but not removed.');
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }
}
