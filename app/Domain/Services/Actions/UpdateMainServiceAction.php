<?php

namespace App\Domain\Services\Actions;

use App\Models\MainService;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Edit a main service (FRD V01.14 §1.9.1, client notes PH02 row 67):
 *  - the name, the additional data and the supported vehicle categories —
 *    always. Earlier trips keep their vehicles: the categories only decide
 *    what new choices are offered;
 *  - the type of service — until the service is used (MainService::isInUse:
 *    an active PO or a trip that wasn't cancelled). Trying to CHANGE it after
 *    that is refused, not dropped: the form may have been open when the first
 *    trip was recorded.
 *
 * Leaving "supplying" also needs every sub-service to have a facility (only a
 * supplying service may go without). Status has its own action.
 */
class UpdateMainServiceAction
{
    /**
     * @param  array<string, mixed>  $data  validated input
     */
    public function execute(MainService $service, array $data, User $actor): MainService
    {
        return DB::transaction(function () use ($service, $data, $actor) {
            // The row lock also holds off a trip or a PO line being added on it (their foreign key needs this row).
            $service = MainService::whereKey($service->id)->lockForUpdate()->firstOrFail();

            $service->name = $data['name'];
            if (array_key_exists('additional_data', $data)) {
                $service->additional_data = $data['additional_data'];
            }

            // service_type is outside $fillable — set explicitly.
            if (array_key_exists('service_type', $data) && $data['service_type'] !== $service->service_type) {
                $this->assertTypeMayChange($service, $data['service_type']);
                $service->service_type = $data['service_type'];
            }

            $service->updated_by = $actor->id;
            $service->save();

            if (array_key_exists('vehicle_category_ids', $data)) {
                $service->vehicleCategories()->sync($data['vehicle_category_ids']);
            }

            return $service->load(['vehicleCategories', 'updatedBy']);
        });
    }

    private function assertTypeMayChange(MainService $service, string $type): void
    {
        if ($service->isInUse()) {
            throw ValidationException::withMessages([
                'service_type' => __('This main service is used in a purchase order or a trip, so its type can no longer be changed.'),
            ]);
        }

        if ($type !== 'supplying' && $service->subServices()->whereDoesntHave('facilities')->exists()) {
            throw ValidationException::withMessages([
                'service_type' => __('Some sub-services under this service have no intermediate facility; add one to each of them first (optional only for supplying services).'),
            ]);
        }
    }
}
