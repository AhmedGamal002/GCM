<?php

namespace App\Domain\Assets\Actions;

use App\Models\AssetCapacityCategory;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Edit a capacity (FRD §1.7.2 "لا يمكن تعديل السعة او النوعية طالما استخدمت
 * مرة واحدة"; client notes PH02, row 52):
 *  - the name and the additional data — always;
 *  - `applies_to` and the two capacities — until it is used
 *    (AssetCapacityCategory::isInUse). Trying to CHANGE one of them after
 *    that is refused rather than silently dropped: the form may have been
 *    open when the first trip was recorded.
 *
 * Even before it is used, `applies_to` must still fit what is already filed
 * under the capacity. No delete, no deactivate.
 */
class UpdateAssetCapacityCategoryAction
{
    private const LOCKED_FIELDS = ['applies_to', 'capacity_cbm', 'capacity_ton'];

    /**
     * @param  array<string, mixed>  $data  validated input
     */
    public function execute(AssetCapacityCategory $category, array $data, User $actor): AssetCapacityCategory
    {
        return DB::transaction(function () use ($category, $data, $actor) {
            $category = AssetCapacityCategory::whereKey($category->id)->lockForUpdate()->firstOrFail();

            $category->name = $data['name'];
            foreach ([...self::LOCKED_FIELDS, 'additional_data'] as $field) {
                // Only touched when sent, so a name-only request never wipes anything.
                if (array_key_exists($field, $data)) {
                    $category->{$field} = $data[$field];
                }
            }

            $changed = array_values(array_filter(self::LOCKED_FIELDS, fn ($field) => $category->isDirty($field)));

            if ($changed !== [] && $category->isInUse()) {
                throw ValidationException::withMessages(array_fill_keys(
                    $changed,
                    __('This capacity was used in a trip, so this can no longer be changed.')
                ));
            }

            if (in_array('applies_to', $changed, true)) {
                foreach ($category->typesInNeed() as $type) {
                    if (! $category->fitsType($type)) {
                        throw ValidationException::withMessages([
                            'applies_to' => __('Assets, vehicles or sub-services of another type already use this capacity.'),
                        ]);
                    }
                }
            }

            $category->updated_by = $actor->id;
            $category->save();

            return $category->load('updatedBy');
        });
    }
}
