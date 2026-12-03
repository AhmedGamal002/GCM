<?php

namespace Tests\Feature\Trips;

use App\Domain\Trips\Actions\UpdateTripAction;
use App\Models\Asset;
use App\Models\AssetCapacityCategory;
use App\Models\IntermediateFacility;
use App\Models\MainService;
use App\Models\SubService;
use App\Models\Trip;
use App\Models\Vehicle;
use App\Models\VehicleCategory;
use Illuminate\Validation\ValidationException;

/**
 * Client notes PH02 rows 52, 67 and 72: what stays editable on an asset capacity, a main service and a
 * sub-service — everything until it is used, then only the parts the client named.
 */
class EditUnlockTest extends TripTestCase
{
    private function noActivePo(): void
    {
        $this->po->forceFill(['operational_status' => 'deactivated'])->save();
    }

    private function patchAs(string $uri, array $data)
    {
        return $this->actingAs($this->admin, 'web')->patchJson("/api/v1/{$uri}", $data);
    }

    private function capacityPayload(array $overrides = []): array
    {
        return [...['name' => '14 m3', 'applies_to' => 'container', 'capacity_cbm' => 14, 'capacity_ton' => 4.5], ...$overrides];
    }

    // ------------------------------------------------------------ row 52: asset capacity

    public function test_a_capacity_is_fully_editable_until_a_trip_uses_it_even_with_assets_filed_under_it(): void
    {
        $this->actingAs($this->admin, 'web')->getJson("/api/v1/asset-capacity-categories/{$this->capacity->id}")
            ->assertOk()->assertJsonPath('data.in_use', false);

        $this->patchAs("asset-capacity-categories/{$this->capacity->id}", $this->capacityPayload(['applies_to' => 'both']))
            ->assertOk()
            ->assertJsonPath('data.name', '14 m3')
            ->assertJsonPath('data.applies_to', 'both')
            ->assertJsonPath('data.capacity_cbm', '14.00')
            ->assertJsonPath('data.capacity_ton', '4.50');
    }

    public function test_an_asset_used_in_a_trip_locks_its_capacity_but_not_the_name_and_notes(): void
    {
        $this->createAwaiting();

        $this->actingAs($this->admin, 'web')->getJson("/api/v1/asset-capacity-categories/{$this->capacity->id}")
            ->assertOk()->assertJsonPath('data.in_use', true);

        $this->patchAs("asset-capacity-categories/{$this->capacity->id}", $this->capacityPayload(['applies_to' => 'both']))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['applies_to', 'capacity_cbm', 'capacity_ton']);
        $this->assertSame('12 m3', $this->capacity->fresh()->name, 'a refused edit changes nothing at all');

        // the same values sent back are not a change
        $this->patchAs("asset-capacity-categories/{$this->capacity->id}", [
            'name' => 'Renamed', 'additional_data' => '<p>note</p>', 'applies_to' => 'container', 'capacity_cbm' => '12', 'capacity_ton' => '3.75',
        ])->assertOk()->assertJsonPath('data.name', 'Renamed');
    }

    public function test_the_embedded_container_of_a_vehicle_used_in_a_trip_locks_its_capacity(): void
    {
        $capacity = AssetCapacityCategory::factory()->tank()->create(['capacity_cbm' => 20]);
        $vehicle = Vehicle::factory()->create([
            'has_embedded_container' => true, 'embedded_container_type' => 'tank', 'embedded_asset_capacity_category_id' => $capacity->id,
        ]);
        $this->assertFalse($capacity->isInUse(), 'a vehicle that made no trip does not lock it');

        $trip = Trip::factory()->create(['vehicle_id' => $vehicle->id]);
        $this->assertTrue($capacity->isInUse());

        $trip->forceFill(['status' => Trip::STATUS_CANCELLED])->saveQuietly();
        $this->assertFalse($capacity->isInUse(), 'a cancelled trip does not count');
    }

    public function test_the_type_of_an_unused_capacity_must_still_fit_what_is_filed_under_it(): void
    {
        $capacity = AssetCapacityCategory::factory()->create(['applies_to' => 'both']);
        Asset::factory()->container()->create(['asset_capacity_category_id' => $capacity->id]);

        $this->patchAs("asset-capacity-categories/{$capacity->id}", $this->capacityPayload(['applies_to' => 'tank']))
            ->assertStatus(422)->assertJsonValidationErrors('applies_to');
        $this->patchAs("asset-capacity-categories/{$capacity->id}", $this->capacityPayload(['applies_to' => 'container']))
            ->assertOk()->assertJsonPath('data.applies_to', 'container');
    }

    public function test_an_embedded_vehicle_and_a_sub_service_also_hold_the_type(): void
    {
        foreach (['vehicle', 'sub', 'category'] as $holder) {
            $capacity = AssetCapacityCategory::factory()->create(['applies_to' => 'both']);
            match ($holder) {
                'vehicle' => Vehicle::factory()->create(['has_embedded_container' => true, 'embedded_container_type' => 'tank', 'embedded_asset_capacity_category_id' => $capacity->id]),
                'sub' => SubService::factory()->forService($this->service)->create(['asset_type' => 'tank'])->capacities()->attach($capacity),
                'category' => VehicleCategory::query()->first()->forceFill([
                    'default_embedded_container_type' => 'tank', 'default_embedded_asset_capacity_category_id' => $capacity->id,
                ])->save(),
            };

            $this->assertSame(['tank'], $capacity->typesInNeed(), $holder);
        }
    }

    // ------------------------------------------------------------ row 67: main service

    public function test_an_unused_main_service_is_fully_editable(): void
    {
        $this->noActivePo();
        $categories = VehicleCategory::query()->limit(2)->pluck('id')->all();

        $this->patchAs("main-services/{$this->service->id}", [
            'name' => 'Renamed', 'service_type' => 'hazardous', 'vehicle_category_ids' => $categories, 'additional_data' => '<p>x</p>',
        ])->assertOk()
            ->assertJsonPath('data.name', 'Renamed')
            ->assertJsonPath('data.service_type', 'hazardous')
            ->assertJsonCount(2, 'data.vehicle_categories')
            ->assertJsonPath('data.in_use', false);
    }

    public function test_a_main_service_used_in_a_trip_keeps_its_type_but_the_rest_is_editable(): void
    {
        $this->createAwaiting();
        $this->noActivePo();
        $categories = VehicleCategory::query()->limit(3)->pluck('id')->all();

        $this->patchAs("main-services/{$this->service->id}", ['name' => 'Renamed', 'service_type' => 'hazardous'])
            ->assertStatus(422)->assertJsonValidationErrors('service_type');
        $this->assertSame('Solid Waste Transport', $this->service->fresh()->name);

        $this->patchAs("main-services/{$this->service->id}", [
            'name' => 'Renamed', 'service_type' => 'non_hazardous', 'vehicle_category_ids' => $categories, 'additional_data' => '<p>x</p>',
        ])->assertOk()
            ->assertJsonPath('data.name', 'Renamed')
            ->assertJsonCount(3, 'data.vehicle_categories')
            ->assertJsonPath('data.in_use', true);
    }

    public function test_a_main_service_in_an_active_po_is_treated_as_used(): void
    {
        $this->patchAs("main-services/{$this->service->id}", ['name' => 'Renamed', 'service_type' => 'hazardous'])
            ->assertStatus(422)->assertJsonValidationErrors('service_type');
        $this->patchAs("main-services/{$this->service->id}", ['name' => 'Renamed'])->assertOk();
    }

    public function test_leaving_supplying_needs_a_facility_on_every_sub_service(): void
    {
        $supplying = MainService::factory()->ofType('supplying')->create();
        $sub = SubService::factory()->forService($supplying)->create();

        $this->patchAs("main-services/{$supplying->id}", ['name' => 'X', 'service_type' => 'hazardous'])
            ->assertStatus(422)->assertJsonValidationErrors('service_type');

        $sub->facilities()->attach($this->facility);
        $this->patchAs("main-services/{$supplying->id}", ['name' => 'X', 'service_type' => 'hazardous'])->assertOk();
    }

    public function test_a_main_service_needs_at_least_one_vehicle_category_and_only_its_own_tenants(): void
    {
        $this->patchAs("main-services/{$this->service->id}", ['name' => 'X', 'vehicle_category_ids' => []])
            ->assertStatus(422)->assertJsonValidationErrors('vehicle_category_ids');
        $this->patchAs("main-services/{$this->service->id}", ['name' => 'X', 'vehicle_category_ids' => [999999]])
            ->assertStatus(422)->assertJsonValidationErrors('vehicle_category_ids.0');
    }

    // ------------------------------------------------------------ row 72: sub-service

    public function test_an_unused_sub_service_is_fully_editable(): void
    {
        $this->noActivePo();
        $other = MainService::factory()->create();
        $tank = AssetCapacityCategory::factory()->tank()->create();
        $facility = IntermediateFacility::factory()->create();

        $this->patchAs("sub-services/{$this->sub->id}", [
            'name' => 'Moved',
            'main_service_id' => (string) $other->id, // a real form sends strings
            'asset_type' => 'tank',
            'capacity_ids' => [(string) $tank->id],
            'facility_ids' => [(string) $facility->id],
            'requires_recycle_receipt' => true,
        ])->assertOk()
            ->assertJsonPath('data.main_service_id', $other->id)
            ->assertJsonPath('data.main_service.id', $other->id)
            ->assertJsonPath('data.asset_type', 'tank')
            ->assertJsonPath('data.capacities.0.id', $tank->id)
            ->assertJsonPath('data.facilities.0.id', $facility->id)
            ->assertJsonPath('data.requires_recycle_receipt', true)
            ->assertJsonPath('data.locked', false);
    }

    public function test_a_used_sub_service_keeps_its_main_service_and_type(): void
    {
        $this->createAwaiting();
        $other = MainService::factory()->create();

        $this->patchAs("sub-services/{$this->sub->id}", ['name' => 'X', 'main_service_id' => $other->id])
            ->assertStatus(422)->assertJsonValidationErrors('main_service_id');

        $both = AssetCapacityCategory::factory()->create(['applies_to' => 'both']);
        $this->patchAs("sub-services/{$this->sub->id}", ['name' => 'X', 'asset_type' => 'tank', 'capacity_ids' => [$both->id]])
            ->assertStatus(422)->assertJsonValidationErrors(['asset_type', 'capacity_ids']);

        $this->assertSame('General collection', $this->sub->fresh()->name);
    }

    public function test_capacities_can_be_added_to_a_used_sub_service_but_not_removed(): void
    {
        $this->createAwaiting();
        $extra = AssetCapacityCategory::factory()->container()->create();

        $this->patchAs("sub-services/{$this->sub->id}", ['name' => 'X', 'capacity_ids' => [$extra->id]])
            ->assertStatus(422)->assertJsonValidationErrors('capacity_ids');

        $this->patchAs("sub-services/{$this->sub->id}", ['name' => 'X', 'capacity_ids' => [(string) $this->capacity->id, (string) $extra->id]])
            ->assertOk()->assertJsonCount(2, 'data.capacities');
    }

    public function test_a_capacity_of_another_type_linked_before_does_not_block_the_edit_but_a_new_one_is_refused(): void
    {
        $this->createAwaiting();
        $tank = AssetCapacityCategory::factory()->tank()->create();
        $this->sub->capacities()->attach($tank);
        $linked = [$this->capacity->id, $tank->id];

        $this->patchAs("sub-services/{$this->sub->id}", ['name' => 'X', 'asset_type' => 'container', 'capacity_ids' => $linked])->assertOk();

        $another = AssetCapacityCategory::factory()->tank()->create();
        $this->patchAs("sub-services/{$this->sub->id}", ['name' => 'X', 'capacity_ids' => [...$linked, $another->id]])
            ->assertStatus(422)->assertJsonValidationErrors('capacity_ids');
    }

    public function test_the_facilities_and_the_receipt_stay_editable_on_a_used_sub_service(): void
    {
        $this->createAwaiting();
        $recycler = IntermediateFacility::factory()->recycling()->create();

        $this->patchAs("sub-services/{$this->sub->id}", [
            'name' => 'X',
            // sent back unchanged by the form
            'main_service_id' => $this->service->id, 'asset_type' => $this->sub->asset_type, 'capacity_ids' => [$this->capacity->id],
            'facility_ids' => [$recycler->id], 'requires_recycle_receipt' => true,
        ])->assertOk()
            ->assertJsonCount(1, 'data.facilities')
            ->assertJsonPath('data.facilities.0.id', $recycler->id)
            ->assertJsonPath('data.requires_recycle_receipt', true)
            ->assertJsonPath('data.locked', true);
    }

    public function test_the_last_facility_cannot_be_removed_unless_the_service_is_supplying(): void
    {
        $this->patchAs("sub-services/{$this->sub->id}", ['name' => 'X', 'facility_ids' => []])
            ->assertStatus(422)->assertJsonValidationErrors('facility_ids');
    }

    public function test_a_deactivated_facility_can_stay_but_not_be_added(): void
    {
        $this->facility->forceFill(['operational_status' => 'deactivated'])->save();
        $off = IntermediateFacility::factory()->create();
        $off->forceFill(['operational_status' => 'deactivated'])->save();

        $this->patchAs("sub-services/{$this->sub->id}", ['name' => 'X', 'facility_ids' => [$this->facility->id]])->assertOk();
        $this->patchAs("sub-services/{$this->sub->id}", ['name' => 'X', 'facility_ids' => [$this->facility->id, $off->id]])
            ->assertStatus(422)->assertJsonValidationErrors('facility_ids');
    }

    public function test_a_sub_service_cannot_move_under_a_deactivated_main_service_or_a_taken_name(): void
    {
        $this->noActivePo();
        $off = MainService::factory()->deactivated()->create();
        $this->patchAs("sub-services/{$this->sub->id}", ['name' => 'X', 'main_service_id' => $off->id])
            ->assertStatus(422)->assertJsonValidationErrors('main_service_id');

        $other = MainService::factory()->create();
        SubService::factory()->forService($other)->create(['name' => 'Taken']);
        $this->patchAs("sub-services/{$this->sub->id}", ['name' => 'Taken', 'main_service_id' => $other->id])
            ->assertStatus(422)->assertJsonValidationErrors('name');
    }

    public function test_a_supplying_sub_service_without_facilities_cannot_move_to_a_waste_service(): void
    {
        $supplying = MainService::factory()->ofType('supplying')->create();
        $sub = SubService::factory()->forService($supplying)->create();
        $waste = MainService::factory()->create();

        $this->patchAs("sub-services/{$sub->id}", ['name' => 'X', 'main_service_id' => $waste->id])
            ->assertStatus(422)->assertJsonValidationErrors('facility_ids');
    }

    public function test_a_cancelled_trip_leaves_everything_editable(): void
    {
        $this->cancel($this->createAwaiting());
        $this->noActivePo();

        $this->assertFalse($this->capacity->isInUse());
        $this->assertFalse($this->service->isInUse());
        $this->assertFalse($this->sub->isLocked());
    }

    // ------------------------------------------------------------ an old completed trip stays editable

    public function test_a_receipt_asked_for_later_does_not_block_editing_an_old_completed_trip(): void
    {
        $trip = $this->tripIn(Trip::STATUS_COMPLETED);
        $this->patchAs("sub-services/{$this->sub->id}", ['name' => 'X', 'requires_recycle_receipt' => true])->assertOk();

        $trip = app(UpdateTripAction::class)->execute($trip->fresh(), $this->admin, ['quantity_ton' => 1]);
        $this->assertEqualsWithDelta(1, (float) $trip->quantity_ton, 0.001);
    }

    public function test_a_facility_taken_off_later_does_not_block_it_either_but_choosing_it_again_is_refused(): void
    {
        $trip = $this->tripIn(Trip::STATUS_COMPLETED);
        $new = IntermediateFacility::factory()->create();
        $this->patchAs("sub-services/{$this->sub->id}", ['name' => 'X', 'facility_ids' => [$new->id]])->assertOk();

        app(UpdateTripAction::class)->execute($trip->fresh(), $this->admin, ['quantity_ton' => 1]);
        $this->assertSame($this->facility->id, $trip->fresh()->intermediate_facility_id);

        $unlinked = IntermediateFacility::factory()->create();
        $this->expectException(ValidationException::class);
        app(UpdateTripAction::class)->execute($trip->fresh(), $this->admin, ['intermediate_facility_id' => $unlinked->id]);
    }

    public function test_moving_a_completed_trip_to_a_sub_service_that_needs_a_receipt_still_asks_for_it(): void
    {
        $trip = $this->tripIn(Trip::STATUS_COMPLETED);

        $this->expectException(ValidationException::class);
        app(UpdateTripAction::class)->execute($trip->fresh(), $this->admin, ['sub_service_id' => $this->receiptSub->id]);
    }

    public function test_the_moved_trip_is_not_excused_by_what_its_old_sub_service_was_missing(): void
    {
        $trip = $this->tripIn(Trip::STATUS_COMPLETED);
        $this->patchAs("sub-services/{$this->sub->id}", ['name' => 'X', 'requires_recycle_receipt' => true])->assertOk();

        $this->expectException(ValidationException::class);
        app(UpdateTripAction::class)->execute($trip->fresh(), $this->admin, ['sub_service_id' => $this->receiptSub->id]);
    }

    public function test_a_receipt_the_trip_already_has_cannot_be_dropped(): void
    {
        $trip = $this->tripIn(Trip::STATUS_COMPLETED);
        $trip->forceFill(['recycle_receipt_number' => 'R-1', 'recycle_receipt_path' => 'trips/r.png'])->saveQuietly();
        $this->patchAs("sub-services/{$this->sub->id}", ['name' => 'X', 'requires_recycle_receipt' => true])->assertOk();

        $this->expectException(ValidationException::class);
        app(UpdateTripAction::class)->execute($trip->fresh(), $this->admin, ['recycle_receipt_number' => null]);
    }
}
