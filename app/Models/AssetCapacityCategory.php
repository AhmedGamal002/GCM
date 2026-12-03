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
 * FRD §1.7.2 — a capacity band an asset (container / tank) is filed
 * under, carrying BOTH the cubic-metre (CBM) and tonne (TON) equivalents
 * together (not a choice of one unit). Everything is editable until it is
 * used (isInUse); from then on only the name and the notes are, because the
 * capacity and `applies_to` ripple into trips (client notes PH02, row 52).
 *
 * `tenant_id` and `updated_by` are deliberately outside $fillable —
 * stamped by BelongsToTenant / set explicitly in the actions.
 */
class AssetCapacityCategory extends Model
{
    use BelongsToTenant, HasFactory;

    protected $fillable = ['name', 'applies_to', 'capacity_cbm', 'capacity_ton', 'additional_data'];

    protected function casts(): array
    {
        return [
        'additional_data' => SanitizedRichText::class,
            'capacity_cbm' => 'decimal:2',
            'capacity_ton' => 'decimal:2',
        ];
    }

    public function assets(): HasMany
    {
        return $this->hasMany(Asset::class);
    }

    /** Sub-services that list this capacity as compatible (FRD §1.9.2). */
    public function subServices(): BelongsToMany
    {
        return $this->belongsToMany(SubService::class, 'sub_service_asset_capacity');
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /** Vehicles whose embedded container has this capacity. */
    public function embeddedVehicles(): HasMany
    {
        return $this->hasMany(Vehicle::class, 'embedded_asset_capacity_category_id');
    }

    /**
     * "Used" (decision ج5): a vehicle (its embedded container) or an asset of this capacity appeared in a trip that
     * wasn't cancelled. FRD §1.7.2 "طالما استخدمت مرة واحدة", client notes PH02 row 52.
     */
    public function isInUse(): bool
    {
        $assets = fn ($q) => $q->select('id')->from('assets')->where('asset_capacity_category_id', $this->getKey());

        return Trip::query()
            ->where('status', '!=', Trip::STATUS_CANCELLED)
            ->where(fn ($q) => $q
                ->whereIn('vehicle_id', fn ($v) => $v->select('id')->from('vehicles')->where('embedded_asset_capacity_category_id', $this->getKey()))
                ->orWhereIn('going_asset_id', $assets)
                ->orWhereIn('returning_asset_id', $assets))
            ->exists();
    }

    /**
     * The types ('container' / 'tank') something already filed under this capacity needs it to fit — its assets, the
     * vehicles and vehicle-category defaults with it embedded, and the sub-services that list it.
     *
     * @return list<string>
     */
    public function typesInNeed(): array
    {
        return collect()
            ->merge($this->assets()->distinct()->pluck('asset_type'))
            ->merge($this->embeddedVehicles()->distinct()->pluck('embedded_container_type'))
            ->merge(VehicleCategory::where('default_embedded_asset_capacity_category_id', $this->getKey())->pluck('default_embedded_container_type'))
            ->merge($this->subServices()->distinct()->pluck('asset_type'))
            ->filter()->unique()->values()->all();
    }

    /**
     * Whether this capacity can be given to something of the given type —
     * an asset, or a vehicle's embedded container. `both` matches either.
     */
    public function fitsType(string $assetType): bool
    {
        return $this->applies_to === 'both' || $this->applies_to === $assetType;
    }
}
