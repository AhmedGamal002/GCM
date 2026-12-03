<?php

namespace App\Models;

use App\Casts\SanitizedRichText;
use App\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * FRD V01.14 §1.9.1 — a main service: a category (non-hazardous waste /
 * hazardous waste / supplying) that groups sub-services and names the
 * vehicle categories able to perform it. It is the building block of a PO.
 *
 * $fillable excludes:
 *  - tenant_id          — stamped by BelongsToTenant
 *  - service_type       — set by the create / update actions; trips and POs
 *                         are built on it, so it locks once the service is used
 *  - operational_status — only ever set through the status action
 *  - updated_by         — set explicitly by the actions
 */
class MainService extends Model
{
    use BelongsToTenant, HasFactory;

    public const TYPES = ['non_hazardous', 'hazardous', 'supplying'];

    protected $fillable = ['name', 'additional_data'];

    public function subServices(): HasMany
    {
        return $this->hasMany(SubService::class);
    }

    /** The vehicle categories able to perform this service (FRD "Supported Vehicles Categories"). */
    public function vehicleCategories(): BelongsToMany
    {
        return $this->belongsToMany(VehicleCategory::class, 'main_service_vehicle_category');
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function isActive(): bool
    {
        return $this->operational_status === 'active';
    }

    /**
     * A supplying service delivers goods, not waste — its sub-services don't
     * have to name an intermediate facility (FRD §1.9.2 note).
     */
    public function isSupplying(): bool
    {
        return $this->service_type === 'supplying';
    }

    /** The PO lines that include this service. */
    public function purchaseOrderServices(): HasMany
    {
        return $this->hasMany(PurchaseOrderService::class);
    }

    /**
     * Whether a PO includes this service — "مرتبطة بـPO" (decision ج5,
     * 2026-11-10): any ACTIVE PO, even one whose dates ended or whose items
     * ran out. A deactivated PO doesn't count, so deactivating the PO lifts
     * the lock (on this service and on its sub-services).
     */
    public function hasPurchaseOrders(): bool
    {
        return $this->purchaseOrderServices()
            ->whereHas('purchaseOrder', fn ($q) => $q->where('operational_status', 'active'))
            ->exists();
    }

    /**
     * Whether any trip that is not cancelled was recorded on this main service (decision ج5: "used" = it appeared in
     * a trip that wasn't cancelled; permanent, like the sub-service's lock).
     */
    public function hasTrips(): bool
    {
        return Trip::query()->where('main_service_id', $this->getKey())->where('status', '!=', Trip::STATUS_CANCELLED)->exists();
    }

    /**
     * "Used": an active PO includes it, or a trip (that wasn't cancelled) was recorded on it. It then can't be
     * deactivated (FRD §1.9.1) nor change its type (client notes PH02, row 67); its name, notes and vehicle
     * categories stay editable.
     */
    public function isInUse(): bool
    {
        return $this->hasPurchaseOrders() || $this->hasTrips();
    }

    protected function casts(): array
    {
        return [
            'additional_data' => SanitizedRichText::class,
        ];
    }
}
