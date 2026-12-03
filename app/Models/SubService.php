<?php

namespace App\Models;

use App\Casts\SanitizedRichText;
use App\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * FRD V01.14 §1.9.2 — a sub-service: what a trip actually delivers to a
 * client. It belongs to one main service, handles one asset type
 * (container / tank), fits a set of asset capacities, sends its waste to a
 * set of intermediate facilities, and may carry a skip colour code and a
 * "requires recycle receipt" flag that trips enforce.
 *
 * $fillable excludes:
 *  - tenant_id          — stamped by BelongsToTenant
 *  - main_service_id    — set by the create / update actions; locked once the sub-service is used
 *  - operational_status — only ever set through the status actions
 *  - deactivated_with_main — true while it is off only because its main service was
 *                         deactivated, so reactivating the main service brings it back
 *                         (UpdateMainServiceStatusAction); any status change of its own clears it
 *  - updated_by         — set explicitly by the actions
 */
class SubService extends Model
{
    use BelongsToTenant, HasFactory;

    public const ASSET_TYPES = ['container', 'tank'];

    /**
     * FRD "Skip Color Code" — a fixed list ("phase 0" component).
     * slug => [English label (also the lang key), swatch colour].
     */
    public const SKIP_COLORS = [
        'designated_yard' => ['Designated Yard', null],
        'white_paper' => ['White — Paper', '#ffffff'],
        'brown_cardboard' => ['Brown — Cardboard', '#8b5a2b'],
        'light_blue_wood' => ['Light Blue — Wood', '#8ecae6'],
        'gray_plastic' => ['Gray — Plastic', '#8d99ae'],
        'red_metal_scrap' => ['Red — Metal Scrap', '#d62828'],
        'black_hazardous' => ['Black — Hazardous', '#111111'],
        'green_general' => ['Green — General', '#2a9d8f'],
        'yellow_food' => ['Yellow — Food', '#ffc300'],
        'light_concrete' => ['Light — Concrete', '#dcd6c8'],
        'green_glass' => ['Green — Glass', '#2d6a4f'],
    ];

    protected $fillable = ['name', 'asset_type', 'requires_recycle_receipt', 'skip_color_code', 'additional_data'];

    protected function casts(): array
    {
        return [
        'additional_data' => SanitizedRichText::class,
            'requires_recycle_receipt' => 'boolean',
            'deactivated_with_main' => 'boolean',
        ];
    }

    public function mainService(): BelongsTo
    {
        return $this->belongsTo(MainService::class);
    }

    /** FRD "Compatible Assets Type & Capacity". */
    public function capacities(): BelongsToMany
    {
        return $this->belongsToMany(AssetCapacityCategory::class, 'sub_service_asset_capacity');
    }

    /** FRD "Waste disposal & recycle facilities". */
    public function facilities(): BelongsToMany
    {
        return $this->belongsToMany(IntermediateFacility::class, 'sub_service_facility');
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
     * Whether any trip uses this sub-service (decision ج5, 2026-11-10: the lock is permanent — once a trip that is
     * not cancelled is tied to it, it stays locked even after the trip completes; a cancelled trip doesn't count).
     * The name is kept from when only a running trip locked it.
     */
    public function hasOngoingTrips(): bool
    {
        return Trip::query()->where('sub_service_id', $this->getKey())->where('status', '!=', Trip::STATUS_CANCELLED)->exists();
    }

    /**
     * "Used": a trip that wasn't cancelled is tied to it, or its main service is in a PO. It then can't be
     * deactivated (FRD §1.9.2), and only part of it stays editable (UpdateSubServiceAction; client notes PH02, row 72).
     */
    public function isLocked(): bool
    {
        return $this->hasOngoingTrips() || $this->mainService->hasPurchaseOrders();
    }

    public static function skipColorLabel(?string $slug): ?string
    {
        return $slug === null ? null : __(self::SKIP_COLORS[$slug][0] ?? $slug);
    }
}
