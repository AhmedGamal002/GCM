<?php

namespace Tests\Feature\Trips;

use App\Domain\Trips\Actions\CreateTripByStaffAction;
use App\Domain\Trips\Actions\RejectClientObjectionAction;
use App\Models\Driver;
use App\Models\Trip;
use App\Models\TripEvent;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * PH03 row 18 (2026-12-10, revising د4): when a trip completes without the client's approval, the project
 * representative's saved signature and stamp stand for the client's (ProjectRepresentativeSignature) — copied onto
 * the trip like an approval's snapshot. An image uploaded by staff still wins; without a representative that isn't
 * deactivated and has a saved signature, the upload stays required. The fixture's project representative is the
 * client manager. One actor per test.
 */
class ProjectRepresentativeSignatureTest extends TripTestCase
{
    private function withSavedSignature(bool $stamp = true): void
    {
        $this->clientManager->forceFill([
            'signature_image' => $this->image('rep-sig.png')->store('user-signatures/'.$this->clientManager->id, 'local'),
            'stamp_image' => $stamp ? $this->image('rep-stamp.png')->store('user-stamps/'.$this->clientManager->id, 'local') : null,
        ])->save();
    }

    private function errorsOf(callable $attempt): array
    {
        try {
            $attempt();
        } catch (ValidationException $e) {
            return $e->errors();
        }

        $this->fail('A validation error was expected.');
    }

    private function assertTakenFromRepresentative(Trip $trip): void
    {
        $this->assertSame(Trip::STATUS_COMPLETED, $trip->status);
        $this->assertNotNull($trip->client_signature_path);
        $this->assertNotSame($this->clientManager->fresh()->signature_image, $trip->client_signature_path, 'A copy on the trip, not the account\'s file.');
        Storage::disk('local')->assertExists($trip->client_signature_path);
        $this->assertSame('Client Manager', $trip->client_signer_name);
        $this->assertSame('Client Manager', TripEvent::where('type', TripEvent::CLIENT_SIGNATURE_FROM_REPRESENTATIVE)->sole()->reason);
        $this->assertSame(0, TripEvent::where('type', TripEvent::CLIENT_SIGNATURE_UPLOADED)->count());
    }

    // ── taken from the project's representative ─────────────────────

    public function test_the_final_approval_without_the_client_takes_the_representatives_signature_and_stamp(): void
    {
        $this->withSavedSignature();

        $trip = $this->finalApprove($this->createAwaiting());

        $this->assertTakenFromRepresentative($trip);
        $this->assertNotNull($trip->client_stamp_path);
        Storage::disk('local')->assertExists($trip->client_stamp_path);
    }

    public function test_a_trip_created_completed_takes_it_too(): void
    {
        $this->withSavedSignature();

        $trip = app(CreateTripByStaffAction::class)->execute($this->admin, $this->staffData(['requires_client_approval' => false]), [], [
            'gcm_signature' => $this->image('gcm.png'),
        ]);

        $this->assertTakenFromRepresentative($trip);
    }

    public function test_rejecting_the_objection_takes_it_too(): void
    {
        $this->withSavedSignature();
        $trip = $this->clientReject($this->createAwaiting());

        $trip = app(RejectClientObjectionAction::class)->execute($trip, $this->admin, ['gcm_signature' => $this->image()]);

        $this->assertTakenFromRepresentative($trip);
    }

    public function test_without_a_saved_stamp_the_trip_has_none(): void
    {
        $this->withSavedSignature(stamp: false);

        $trip = $this->finalApprove($this->createAwaiting());

        $this->assertNotNull($trip->client_signature_path);
        $this->assertNull($trip->client_stamp_path);
    }

    public function test_a_later_change_on_the_account_does_not_touch_the_trip(): void
    {
        $this->withSavedSignature();
        $trip = $this->finalApprove($this->createAwaiting());
        $copied = $trip->client_signature_path;

        $this->withSavedSignature();

        $this->assertSame($copied, $trip->fresh()->client_signature_path);
        Storage::disk('local')->assertExists($copied);
    }

    // ── what wins, and when an upload is still needed ───────────────

    public function test_an_uploaded_image_wins_over_the_representatives(): void
    {
        $this->withSavedSignature();

        $trip = $this->finalApprove($this->createAwaiting(), ['client_signature' => $this->image('signed-paper.png'), 'client_signer_name' => 'Site Supervisor']);

        $this->assertSame('Site Supervisor', $trip->client_signer_name);
        $this->assertNull($trip->client_stamp_path, 'The representative\'s stamp doesn\'t go with someone else\'s signature.');
        $this->assertSame(1, TripEvent::where('type', TripEvent::CLIENT_SIGNATURE_UPLOADED)->count());
        $this->assertSame(0, TripEvent::where('type', TripEvent::CLIENT_SIGNATURE_FROM_REPRESENTATIVE)->count());
    }

    public function test_the_clients_own_approval_keeps_their_signature(): void
    {
        $this->withSavedSignature();
        $approved = $this->clientApprove($this->createAwaiting());
        $signed = $approved->client_signature_path;

        $trip = $this->finalApprove($approved);

        $this->assertSame($signed, $trip->client_signature_path);
        $this->assertSame(0, TripEvent::where('type', TripEvent::CLIENT_SIGNATURE_FROM_REPRESENTATIVE)->count());
    }

    public function test_an_upload_is_needed_when_the_representative_has_no_saved_signature(): void
    {
        $trip = $this->createAwaiting();

        $this->assertArrayHasKey('client_signature', $this->errorsOf(fn () => $this->finalApprove($trip)));
    }

    public function test_an_upload_is_needed_when_the_project_has_no_representative(): void
    {
        $this->withSavedSignature();
        $this->project->forceFill(['representative_id' => null])->save();
        $trip = $this->createAwaiting();

        $this->assertArrayHasKey('client_signature', $this->errorsOf(fn () => $this->finalApprove($trip)));
    }

    public function test_an_upload_is_needed_when_the_representative_is_deactivated(): void
    {
        $this->withSavedSignature();
        $trip = $this->createAwaiting();
        $this->clientManager->forceFill(['status' => 'deactivated'])->save();

        $this->assertArrayHasKey('client_signature', $this->errorsOf(fn () => $this->finalApprove($trip->fresh())));
    }

    // ── what the staff form is told ─────────────────────────────────

    public function test_the_form_is_told_whose_signature_will_be_used(): void
    {
        $this->withSavedSignature();

        $this->actingAs($this->dataEntry, 'web')->getJson("/api/v1/trips/options/client-signature?project_id={$this->project->id}")->assertOk()
            ->assertJsonPath('data.representative.id', $this->clientManager->id)
            ->assertJsonPath('data.representative.name', 'Client Manager')
            ->assertJsonPath('data.representative.signature_url', route('api.trips.options.signature-image', ['side' => 'client', 'type' => 'signature', 'project_id' => $this->project->id]))
            ->assertJsonPath('data.representative.stamp_url', route('api.trips.options.signature-image', ['side' => 'client', 'type' => 'stamp', 'project_id' => $this->project->id]));
    }

    public function test_the_form_is_told_none_without_a_saved_signature(): void
    {
        $this->actingAs($this->admin, 'web')->getJson("/api/v1/trips/options/client-signature?project_id={$this->project->id}")->assertOk()
            ->assertJsonPath('data.representative', null);
    }

    public function test_the_project_is_required(): void
    {
        $this->actingAs($this->admin, 'web')->getJson('/api/v1/trips/options/client-signature')->assertJsonValidationErrors('project_id');
    }

    public function test_the_auditor_is_not_told(): void
    {
        $this->actingAs($this->auditor, 'web')->getJson("/api/v1/trips/options/client-signature?project_id={$this->project->id}")->assertForbidden();
    }

    public function test_the_driver_is_not_told(): void
    {
        $this->actingAs(Driver::query()->findOrFail($this->driver->id)->user, 'web')
            ->getJson("/api/v1/trips/options/client-signature?project_id={$this->project->id}")->assertForbidden();
    }
}
