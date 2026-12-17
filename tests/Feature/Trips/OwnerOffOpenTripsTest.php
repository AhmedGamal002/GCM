<?php

namespace Tests\Feature\Trips;

use App\Domain\Companies\Actions\UpdateCompanyStatusAction;
use App\Domain\Contractors\Actions\UpdateContractorStatusAction;
use App\Models\Contractor;
use App\Models\Trip;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * Client notes PH02, rows 10 and 15 against the trips: an open trip of a company / contractor that went off is neither
 * changed nor blocked (it is recorded after it happened); only new trips are refused.
 */
class OwnerOffOpenTripsTest extends TripTestCase
{
    private function companyOff(): void
    {
        app(UpdateCompanyStatusAction::class)->execute($this->company, 'deactivated', $this->admin);
    }

    private function contractorOwnsTheTripsResources(): Contractor
    {
        $contractor = Contractor::factory()->create();
        $owner = ['affiliation' => 'contractor', 'contractor_id' => $contractor->id];
        $this->driver->user->update($owner);
        $this->driver->update(['contractor_id' => $contractor->id]);
        $this->vehicle->update($owner);
        $this->goingAsset->update($owner);
        $this->returningAsset->update($owner);

        return $contractor;
    }

    private function contractorOff(Contractor $contractor): void
    {
        app(UpdateContractorStatusAction::class)->execute($contractor, 'deactivated', $this->admin);
    }

    public function test_an_open_trip_of_a_company_that_went_off_stays_and_can_be_finished(): void
    {
        $trip = $this->createAwaiting();

        $this->companyOff();

        $this->assertSame(Trip::STATUS_AWAITING_CLIENT_APPROVAL, $trip->fresh()->status);
        $this->assertSame(0, $this->tripsUsed(), 'Not deducted before the client approves.');

        $trip = $this->finalApprove($trip->fresh(), ['client_signature' => $this->image('c.png'), 'client_signer_name' => 'Site Supervisor'], ['quantity_ton' => 2]);

        $this->assertSame(Trip::STATUS_COMPLETED, $trip->status);
        $this->assertSame(1, $this->tripsUsed(), 'Deducted at completion without the client.');
        // The going container still enters the project it was left in.
        $this->assertSame($this->project->id, $this->goingAsset->fresh()->project_id);
    }

    public function test_it_can_still_be_edited_with_the_approver_it_has(): void
    {
        $trip = $this->createAwaiting(['client_approver_id' => $this->clientManager->id]);

        $this->companyOff();

        // The edit form sends every field, the unchanged approver (whose account is off now) included.
        $this->actingAs($this->admin, 'web')
            ->postJson("/api/v1/trips/{$trip->id}", ['_method' => 'PATCH', 'client_approver_id' => $this->clientManager->id, 'quantity_ton' => 2])
            ->assertOk();

        $this->assertSame($this->clientManager->id, $trip->fresh()->client_approver_id);
    }

    public function test_another_approver_that_is_off_is_still_refused(): void
    {
        $trip = $this->createAwaiting(['client_approver_id' => $this->clientManager->id]);
        $this->companyOff();

        $this->actingAs($this->admin, 'web')
            ->postJson("/api/v1/trips/{$trip->id}", ['_method' => 'PATCH', 'client_approver_id' => $this->clientAuditor->id])
            ->assertStatus(422)->assertJsonValidationErrorFor('client_approver_id');
    }

    public function test_it_can_be_cancelled(): void
    {
        $trip = $this->createAwaiting();
        $this->companyOff();

        $this->assertSame(Trip::STATUS_CANCELLED, $this->cancel($trip->fresh())->status);
    }

    public function test_a_new_trip_for_the_company_is_refused(): void
    {
        $this->companyOff();

        $this->expectException(ValidationException::class);
        $this->createAwaiting();
    }

    public function test_an_open_trip_of_a_contractor_that_went_off_can_be_finished(): void
    {
        $contractor = $this->contractorOwnsTheTripsResources();
        $trip = $this->createAwaiting();

        $this->contractorOff($contractor);

        // The going container was in the pool, so it went off; the returning one sits in the project, so it did not.
        $this->assertSame('deactivated', $this->goingAsset->fresh()->operational_status);
        $this->assertSame('active', $this->returningAsset->fresh()->operational_status);

        $trip = $this->finalApprove($this->clientApprove($trip->fresh()), [], ['quantity_ton' => 2]);

        $this->assertSame(Trip::STATUS_COMPLETED, $trip->status);
        $this->assertSame($this->project->id, $this->goingAsset->fresh()->project_id);
        $this->assertNull($this->returningAsset->fresh()->project_id);

        // It comes back with the contractor although it sits in a project now.
        app(UpdateContractorStatusAction::class)->execute($contractor, 'active', $this->admin);
        $this->assertSame('active', $this->goingAsset->fresh()->operational_status);
        $this->assertSame('active', User::find($this->driver->user_id)->status);
    }
}
