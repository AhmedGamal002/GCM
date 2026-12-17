<?php

namespace Tests\Feature\Trips;

use App\Domain\Trips\Actions\CreateTripByStaffAction;
use App\Domain\Trips\Actions\FinalApproveTripAction;
use App\Domain\Trips\Actions\RejectClientObjectionAction;
use App\Domain\Trips\Actions\UpdateTripAction;
use App\Domain\Trips\Documents\TripDocumentData;
use App\Models\Company;
use App\Models\OtpChallenge;
use App\Models\Tenant;
use App\Models\Trip;
use App\Models\TripEvent;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Client notes PH03 row 15 (product owner, 2026-12-14 — revises د5): a completed trip carries the name, signature and
 * stamp of the two people CHOSEN on the form, whoever submits it (TripSigners, TripSignatures); `completed_by` and the
 * history keep who really did it; the form reads the chosen person's saved images through a route of its own that
 * opens them only while that person is a choice of the form. One actor per test method (the actingAs cache trap).
 */
class TripRepresentativesTest extends TripTestCase
{
    /** Gives the account a saved signature (and stamp), each image of its own size so a copy can be told apart. */
    private function withImages(User $user, int $width, bool $stamp = true): User
    {
        $image = fn (string $name, int $height) => UploadedFile::fake()->image($name, $width, $height);

        $user->forceFill([
            'signature_image' => $image('sig.png', 30)->store('user-signatures/'.$user->id, 'local'),
            'stamp_image' => $stamp ? $image('stamp.png', 50)->store('user-stamps/'.$user->id, 'local') : null,
        ])->save();

        return $user;
    }

    /** "WxH" of an image on the private disk. */
    private function dimensions(?string $path): ?string
    {
        if ($path === null) {
            return null;
        }

        [$w, $h] = getimagesizefromstring(Storage::disk('local')->get($path));

        return "{$w}x{$h}";
    }

    private function colleague(string $name = 'Colleague'): User
    {
        $user = $this->staff('data_entry', strtolower($name).'@gcm.test');
        $user->forceFill(['name' => $name, 'phone' => '0551112222'])->save();

        return $user;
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

    private function complete(Trip $trip, User $by, array $completion = [], array $data = []): Trip
    {
        return app(FinalApproveTripAction::class)->execute($trip->fresh(), $by, $completion, $data);
    }

    private function event(Trip $trip, string $type): ?TripEvent
    {
        return TripEvent::where('trip_id', $trip->id)->where('type', $type)->first();
    }

    private function ask(User $user, string $uri, array $params = []): TestResponse
    {
        return $this->actingAs($user, 'web')->getJson('/api/v1/trips/options/'.$uri.'?'.http_build_query($params));
    }

    // ------------------------------------------------------------ GCM: the chosen person signs

    public function test_the_chosen_colleagues_saved_signature_and_stamp_go_on_the_trip_and_its_documents(): void
    {
        $this->withImages($this->admin, 100);
        $colleague = $this->withImages($this->colleague(), 200);
        $trip = $this->clientApprove($this->createAwaiting());

        $trip = $this->complete($trip, $this->admin, ['use_saved_gcm_signature' => true], ['gcm_approver_id' => $colleague->id]);

        $this->assertSame('200x30', $this->dimensions($trip->gcm_signature_path), 'The colleague\'s, not the signed-in user\'s.');
        $this->assertSame('200x50', $this->dimensions($trip->gcm_stamp_path));
        $this->assertNotSame($colleague->signature_image, $trip->gcm_signature_path, 'A copy, not the account\'s file.');
        $this->assertSame($colleague->id, $trip->gcm_signer_id);
        $this->assertSame($this->admin->id, $trip->completed_by, 'Who really completed it.');

        $printed = TripDocumentData::for($trip->fresh())['gcm'];
        $this->assertSame(['Colleague', '0551112222'], [$printed['name'], $printed['phone']]);
        $this->assertSame(base64_encode(Storage::disk('local')->get($colleague->signature_image)), explode(',', $printed['signature'])[1]);
        $this->assertSame(base64_encode(Storage::disk('local')->get($colleague->stamp_image)), explode(',', $printed['stamp'])[1]);

        $event = $this->event($trip, TripEvent::GCM_SIGNATURE_FROM_CHOSEN);
        $this->assertSame([$this->admin->id, 'Colleague'], [(int) $event->actor_id, $event->reason]);
        $this->assertSame($this->admin->id, (int) $this->event($trip, TripEvent::FINAL_APPROVED)->actor_id);
    }

    public function test_choosing_yourself_signs_with_your_own_and_adds_nothing_to_the_history(): void
    {
        $this->withImages($this->dataEntry, 100);
        $trip = $this->clientApprove($this->createAwaiting());

        $trip = $this->complete($trip, $this->dataEntry, ['use_saved_gcm_signature' => true], ['gcm_approver_id' => $this->dataEntry->id]);

        $this->assertSame('100x30', $this->dimensions($trip->gcm_signature_path));
        $this->assertSame($this->dataEntry->id, $trip->gcm_signer_id);
        $this->assertNull($this->event($trip, TripEvent::GCM_SIGNATURE_FROM_CHOSEN));
        $this->assertNull($this->event($trip, TripEvent::GCM_SIGNATURE_ADDED_FOR));
    }

    public function test_with_nobody_chosen_whoever_completes_the_trip_signs(): void
    {
        $this->withImages($this->dataEntry, 100);
        $trip = $this->clientApprove($this->createByDriver(['sub_service_id' => $this->sub->id]));
        $this->assertNull($trip->gcm_approver_id);

        $trip = $this->complete($trip, $this->dataEntry, ['use_saved_gcm_signature' => true], ['intermediate_facility_id' => $this->facility->id]);

        $this->assertSame($this->dataEntry->id, $trip->gcm_signer_id);
        $this->assertSame('100x30', $this->dimensions($trip->gcm_signature_path));
    }

    public function test_a_colleague_without_a_saved_signature_needs_one_given_now(): void
    {
        $this->withImages($this->admin, 100);
        $colleague = $this->colleague();
        $trip = $this->clientApprove($this->createAwaiting(['gcm_approver_id' => $colleague->id]));

        foreach ([[], ['use_saved_gcm_signature' => true]] as $completion) {
            $errors = $this->errorsOf(fn () => $this->complete($trip, $this->admin, $completion));
            $this->assertStringContainsString('Colleague', $errors['gcm_signature'][0]);
        }

        $trip = $this->complete($trip, $this->admin, [
            'gcm_signature' => UploadedFile::fake()->image('signed.jpg', 300, 31),
            'gcm_stamp' => UploadedFile::fake()->image('stamp.png', 300, 51),
            'save_gcm_signature' => true,
        ]);

        $this->assertSame(['300x31', '300x51'], [$this->dimensions($trip->gcm_signature_path), $this->dimensions($trip->gcm_stamp_path)]);
        $this->assertSame($colleague->id, $trip->gcm_signer_id);
        $this->assertSame('Colleague', $this->event($trip, TripEvent::GCM_SIGNATURE_ADDED_FOR)->reason);
        $this->assertNull($colleague->fresh()->signature_image, '"Save it in my profile" never writes to somebody else\'s account.');
        $this->assertSame('100x30', $this->dimensions($this->admin->fresh()->signature_image), 'Nor to the acting user\'s when somebody else signs.');
    }

    public function test_an_uploaded_stamp_wins_and_without_one_the_chosen_persons_saved_stamp_is_used(): void
    {
        $colleague = $this->withImages($this->colleague(), 200);
        $first = $this->clientApprove($this->createAwaiting(['gcm_approver_id' => $colleague->id]));
        $first = $this->complete($first, $this->admin, ['use_saved_gcm_signature' => true, 'gcm_stamp' => UploadedFile::fake()->image('s.png', 300, 51)]);
        $this->assertSame('300x51', $this->dimensions($first->gcm_stamp_path));

        $second = $this->clientApprove($this->createAwaiting(['gcm_approver_id' => $colleague->id]));
        $second = $this->complete($second, $this->admin, ['gcm_signature' => UploadedFile::fake()->image('other.png', 300, 31)]);
        $this->assertSame(['300x31', '200x50'], [$this->dimensions($second->gcm_signature_path), $this->dimensions($second->gcm_stamp_path)]);
    }

    public function test_a_later_change_on_the_chosen_account_does_not_touch_the_trip(): void
    {
        $colleague = $this->withImages($this->colleague(), 200);
        $trip = $this->complete($this->clientApprove($this->createAwaiting(['gcm_approver_id' => $colleague->id])), $this->admin, ['use_saved_gcm_signature' => true]);

        $this->withImages($colleague, 400);
        app(UpdateTripAction::class)->execute($trip->fresh(), $this->admin, ['gcm_approver_id' => $this->admin->id]);

        $trip = $trip->fresh();
        $this->assertSame('200x30', $this->dimensions($trip->gcm_signature_path));
        $this->assertSame('Colleague', TripDocumentData::for($trip)['gcm']['name'], 'A completed trip keeps who signed it, whoever is chosen on it later.');
    }

    // ------------------------------------------------------------ the two other completing steps

    public function test_creating_a_completed_trip_uses_both_chosen_people(): void
    {
        $colleague = $this->withImages($this->colleague(), 200);
        $this->withImages($this->clientManager, 100);
        $this->withImages($this->clientAuditor, 150);

        $trip = app(CreateTripByStaffAction::class)->execute($this->dataEntry, $this->staffData([
            'requires_client_approval' => false,
            'gcm_approver_id' => $colleague->id,
            'client_approver_id' => $this->clientAuditor->id,
        ]), [], ['use_saved_gcm_signature' => true]);

        $this->assertSame(Trip::STATUS_COMPLETED, $trip->status);
        $this->assertSame(['200x30', '200x50'], [$this->dimensions($trip->gcm_signature_path), $this->dimensions($trip->gcm_stamp_path)]);
        $this->assertSame(['150x30', '150x50'], [$this->dimensions($trip->client_signature_path), $this->dimensions($trip->client_stamp_path)], 'The chosen auditor\'s, not the project representative\'s.');

        $printed = TripDocumentData::for($trip->fresh());
        $this->assertSame(['Colleague', 'Client Auditor'], [$printed['gcm']['name'], $printed['client']['name']]);
        $this->assertSame('Client Auditor', $this->event($trip, TripEvent::CLIENT_SIGNATURE_FROM_CHOSEN)->reason);
        $this->assertNull($this->event($trip, TripEvent::CLIENT_SIGNATURE_FROM_REPRESENTATIVE));
    }

    public function test_rejecting_the_objection_uses_both_chosen_people(): void
    {
        $colleague = $this->withImages($this->colleague(), 200);
        $this->withImages($this->clientAuditor, 150, stamp: false);
        $trip = $this->clientReject($this->createAwaiting());

        $trip = app(RejectClientObjectionAction::class)->execute($trip, $this->admin, ['use_saved_gcm_signature' => true],
            ['gcm_approver_id' => $colleague->id, 'client_approver_id' => $this->clientAuditor->id]);

        $this->assertSame([$colleague->id, $this->admin->id], [$trip->gcm_signer_id, $trip->completed_by]);
        $this->assertSame(['150x30', null], [$this->dimensions($trip->client_signature_path), $this->dimensions($trip->client_stamp_path)]);
        $this->assertSame('Client Auditor', $trip->client_signer_name);
    }

    // ------------------------------------------------------------ the client's side

    public function test_the_chosen_client_without_a_saved_signature_needs_an_upload_even_if_the_projects_representative_has_one(): void
    {
        $this->withImages($this->clientManager, 100);
        $this->clientAuditor->forceFill(['stamp_image' => UploadedFile::fake()->image('s.png', 150, 50)->store('user-stamps/x', 'local')])->save();
        $trip = $this->createAwaiting(['client_approver_id' => $this->clientAuditor->id]);

        $this->assertArrayHasKey('client_signature', $this->errorsOf(fn () => $this->finalApprove($trip->fresh())));

        $trip = $this->finalApprove($trip->fresh(), ['client_signature' => UploadedFile::fake()->image('paper.png', 300, 31)]);

        $this->assertSame('Client Auditor', $trip->client_signer_name, 'The uploaded image stands for the person chosen.');
        $this->assertSame(['300x31', '150x50'], [$this->dimensions($trip->client_signature_path), $this->dimensions($trip->client_stamp_path)]);
        $this->assertNull($this->clientAuditor->fresh()->signature_image, 'Never put on the client\'s account.');
    }

    public function test_the_signature_the_client_gave_by_approving_is_never_replaced(): void
    {
        $this->withImages($this->clientManager, 100);
        $trip = $this->clientApprove($this->createAwaiting());
        $signed = [$trip->client_signature_path, $trip->client_stamp_path];
        $this->withImages($this->clientAuditor, 150);

        $trip = $this->finalApprove($trip, ['client_signature' => $this->image(), 'client_stamp' => $this->image(), 'client_signer_name' => 'Someone']);

        $this->assertSame($signed, [$trip->client_signature_path, $trip->client_stamp_path]);
        $this->assertSame('Client Manager', $trip->client_signer_name);
    }

    /** Product owner, 2026-12-17: whoever approved is the client's representative, and nobody changes it. */
    public function test_the_client_who_approved_becomes_the_representative_and_cannot_be_changed(): void
    {
        $trip = $this->clientApprove($this->createAwaiting(['client_approver_id' => $this->clientManager->id]), [], $this->clientAuditor);
        $this->assertSame($this->clientAuditor->id, $trip->client_approver_id, 'The one who approved, not the one chosen before.');

        foreach ([$this->clientManager->id, null] as $other) {
            $edit = fn () => app(UpdateTripAction::class)->execute($trip->fresh(), $this->admin, ['client_approver_id' => $other]);
            $this->assertArrayHasKey('client_approver_id', $this->errorsOf($edit));
            $this->assertArrayHasKey('client_approver_id', $this->errorsOf(fn () => $this->finalApprove($trip->fresh(), [], ['client_approver_id' => $other])));
        }

        $trip = $this->finalApprove($trip->fresh());
        $this->assertSame([$this->clientAuditor->id, 'Client Auditor'], [$trip->client_approver_id, $trip->client_signer_name]);
        $this->assertArrayHasKey('client_approver_id', $this->errorsOf(fn () => app(UpdateTripAction::class)->execute($trip->fresh(), $this->admin, ['client_approver_id' => $this->clientManager->id])), 'Nor once completed.');
    }

    public function test_an_approved_trip_is_still_edited_and_an_older_one_takes_the_person_who_approved(): void
    {
        $trip = $this->clientApprove($this->createAwaiting(), [], $this->clientAuditor);
        $trip->forceFill(['client_approver_id' => $this->clientManager->id])->save(); // as approved before the rule
        $this->clientAuditor->forceFill(['status' => 'deactivated'])->save();

        $trip = app(UpdateTripAction::class)->execute($trip->fresh(), $this->admin, ['quantity_ton' => 2, 'client_approver_id' => $this->clientManager->id]);

        $this->assertSame([2.0, $this->clientAuditor->id], [(float) $trip->quantity_ton, $trip->client_approver_id]);
    }

    public function test_the_images_of_a_client_who_lost_the_project_are_not_used(): void
    {
        $this->withImages($this->clientAuditor, 150);
        $trip = $this->createAwaiting(['client_approver_id' => $this->clientAuditor->id]);
        $this->clientAuditor->forceFill(['all_projects' => false])->save();

        $this->assertArrayHasKey('client_signature', $this->errorsOf(fn () => $this->finalApprove($trip->fresh())));
    }

    // ------------------------------------------------------------ who may be chosen

    public function test_data_entry_cannot_choose_the_system_admin_but_keeps_the_one_already_on_the_trip(): void
    {
        $this->withImages($this->admin, 100);
        $this->assertArrayHasKey('gcm_approver_id', $this->errorsOf(
            fn () => app(CreateTripByStaffAction::class)->execute($this->dataEntry, $this->staffData(['gcm_approver_id' => $this->admin->id])),
        ));

        $trip = $this->clientApprove($this->createAwaiting()); // the admin created it: he is its representative
        $trip = $this->complete($trip, $this->dataEntry, ['use_saved_gcm_signature' => true], ['gcm_approver_id' => $this->admin->id]);

        $this->assertSame([$this->admin->id, $this->dataEntry->id], [$trip->gcm_signer_id, $trip->completed_by]);
    }

    public function test_a_representative_who_went_off_must_be_replaced_before_completing(): void
    {
        $colleague = $this->withImages($this->colleague(), 200);
        $trip = $this->clientApprove($this->createAwaiting(['gcm_approver_id' => $colleague->id]));
        $colleague->forceFill(['status' => 'deactivated'])->save();

        $this->assertArrayHasKey('gcm_approver_id', $this->errorsOf(fn () => $this->complete($trip, $this->admin, ['use_saved_gcm_signature' => true])));
        $this->assertSame(Trip::STATUS_CLIENT_APPROVED, $trip->fresh()->status);
    }

    #[DataProvider('wrongRepresentatives')]
    public function test_a_wrong_representative_is_refused(string $field, string $who): void
    {
        $id = match ($who) {
            'auditor' => $this->auditor->id,
            'driver' => $this->driver->user_id,
            'client' => $this->clientManager->id,
            'another company' => User::factory()->client(Company::factory()->create(['prefix' => 'OTH']), 'client_project_manager')->create()->id,
            'staff' => $this->admin->id,
            'another tenant' => $this->outsider()->id,
        };

        $this->assertArrayHasKey($field, $this->errorsOf(fn () => $this->createAwaiting([$field => $id])));
    }

    public static function wrongRepresentatives(): array
    {
        return [
            'GCM: the auditor' => ['gcm_approver_id', 'auditor'],
            'GCM: a driver' => ['gcm_approver_id', 'driver'],
            'GCM: a client' => ['gcm_approver_id', 'client'],
            'GCM: another tenant' => ['gcm_approver_id', 'another tenant'],
            'the client: staff' => ['client_approver_id', 'staff'],
            'the client: another company' => ['client_approver_id', 'another company'],
        ];
    }

    /** A system admin of another tenant, with saved images. */
    private function outsider(): User
    {
        $other = Tenant::create(['name' => 'Other', 'slug' => 'other', 'status' => 'active']);
        app()->instance('tenant', $other);
        $user = $this->withImages($this->staff('system_admin', 'admin@other.test'), 500);
        app()->instance('tenant', $this->tenant);

        return $user;
    }

    // ------------------------------------------------------------ what the form is told, and the images

    public function test_the_form_is_shown_the_chosen_colleagues_saved_images(): void
    {
        $colleague = $this->withImages($this->colleague(), 200);

        $signer = $this->ask($this->dataEntry, 'gcm-signature', ['gcm_approver_id' => $colleague->id])->assertOk()->json('data.signer');

        $this->assertSame([$colleague->id, 'Colleague', false], [$signer['id'], $signer['name'], $signer['is_me']]);

        $image = $this->get($signer['signature_url'])->assertOk();
        $this->assertStringContainsString('no-store', $image->headers->get('Cache-Control'));
        $this->assertSame([200, 30], array_slice(getimagesizefromstring($image->streamedContent()), 0, 2));
        $this->get($signer['stamp_url'])->assertOk();
    }

    public function test_with_nobody_chosen_the_form_is_shown_the_signed_in_user(): void
    {
        $this->withImages($this->dataEntry, 100, stamp: false);

        $signer = $this->ask($this->dataEntry, 'gcm-signature')->assertOk()->json('data.signer');

        $this->assertSame([$this->dataEntry->id, true, null], [$signer['id'], $signer['is_me'], $signer['stamp_url']]);
        $this->get($signer['signature_url'])->assertOk();
    }

    public function test_a_person_without_saved_images_has_no_urls(): void
    {
        $colleague = $this->colleague();

        $this->ask($this->admin, 'gcm-signature', ['gcm_approver_id' => $colleague->id])->assertOk()
            ->assertJsonPath('data.signer.signature_url', null)->assertJsonPath('data.signer.stamp_url', null);
        $this->ask($this->admin, 'gcm-signature/signature', ['gcm_approver_id' => $colleague->id])->assertNotFound();
    }

    public function test_the_system_admins_images_stay_closed_to_data_entry(): void
    {
        $this->withImages($this->admin, 100);
        $params = ['gcm_approver_id' => $this->admin->id];

        $this->ask($this->dataEntry, 'gcm-signature', $params)->assertStatus(422)->assertJsonValidationErrors('gcm_approver_id');
        $this->ask($this->dataEntry, 'gcm-signature/signature', $params)->assertStatus(422);
        $this->ask($this->dataEntry, 'gcm-signature/stamp', $params)->assertStatus(422);
        $this->assertNotContains($this->admin->id, collect($this->ask($this->dataEntry, 'gcm-approvers')->assertOk()->json('data'))->pluck('id')->all());
        $this->getJson("/api/v1/users/{$this->admin->id}/images/signature")->assertForbidden();
    }

    public function test_the_system_admins_images_open_for_the_open_trip_he_is_on_and_close_with_it(): void
    {
        $this->withImages($this->admin, 100);
        $trip = $this->clientApprove($this->createAwaiting());
        $elsewhere = $this->createAwaiting(['gcm_approver_id' => $this->dataEntry->id]);
        $params = ['gcm_approver_id' => $this->admin->id, 'trip_id' => $trip->id];

        $this->ask($this->dataEntry, 'gcm-signature', $params)->assertOk()->assertJsonPath('data.signer.id', $this->admin->id);
        $this->ask($this->dataEntry, 'gcm-signature/signature', $params)->assertOk();
        $this->ask($this->dataEntry, 'gcm-signature/signature', [...$params, 'trip_id' => $elsewhere->id])->assertStatus(422);

        $this->complete($trip, $this->dataEntry, ['use_saved_gcm_signature' => true]);
        $this->ask($this->dataEntry, 'gcm-signature/signature', $params)->assertStatus(422);
    }

    public function test_the_chosen_clients_images_are_shown_for_a_project_they_see_only(): void
    {
        $this->withImages($this->clientAuditor, 150);
        $params = ['project_id' => $this->project->id, 'client_approver_id' => $this->clientAuditor->id];

        $person = $this->ask($this->dataEntry, 'client-signature', $params)->assertOk()->json('data.representative');
        $this->assertSame('Client Auditor', $person['name']);
        $this->get($person['signature_url'])->assertOk();
        $this->get($person['stamp_url'])->assertOk();

        $this->clientAuditor->forceFill(['all_projects' => false])->save();
        $this->getJson($person['signature_url'])->assertStatus(422);
    }

    public function test_a_chosen_client_without_a_saved_signature_is_named_without_urls(): void
    {
        $this->withImages($this->clientManager, 100);

        $this->ask($this->admin, 'client-signature', ['project_id' => $this->project->id, 'client_approver_id' => $this->clientAuditor->id])->assertOk()
            ->assertJsonPath('data.representative.name', 'Client Auditor')
            ->assertJsonPath('data.representative.signature_url', null);
    }

    #[DataProvider('notFormRoles')]
    public function test_only_whoever_fills_the_staff_form_reads_the_images(string $who): void
    {
        $this->withImages($this->admin, 100);
        $this->withImages($this->clientManager, 100);
        $user = match ($who) {
            'driver' => $this->driver->user,
            'contractor' => User::factory()->contractorUser()->create(),
            default => $this->{$who},
        };

        $this->ask($user, 'gcm-signature')->assertForbidden();
        $this->ask($user, 'gcm-signature/signature', ['gcm_approver_id' => $this->admin->id])->assertForbidden();
        $this->ask($user, 'client-signature/signature', ['project_id' => $this->project->id])->assertForbidden();
    }

    public static function notFormRoles(): array
    {
        return ['auditor' => ['auditor'], 'driver' => ['driver'], 'client' => ['clientManager'], 'contractor' => ['contractor']];
    }

    public function test_a_guest_reads_nothing(): void
    {
        $this->getJson('/api/v1/trips/options/gcm-signature/signature')->assertUnauthorized();
    }

    public function test_another_tenants_account_is_not_a_choice(): void
    {
        $outsider = $this->outsider();

        $this->ask($this->admin, 'gcm-signature/signature', ['gcm_approver_id' => $outsider->id])->assertStatus(422);
        $this->ask($this->admin, 'gcm-signature', ['gcm_approver_id' => $outsider->id])->assertStatus(422);
    }

    // ------------------------------------------------------------ over HTTP

    public function test_the_final_approval_sends_the_chosen_person_and_an_uploaded_stamp(): void
    {
        $colleague = $this->withImages($this->colleague(), 200, stamp: false);
        $trip = $this->clientApprove($this->createAwaiting());
        $this->verified($this->dataEntry);

        $this->actingAs($this->dataEntry, 'web')->post("/api/v1/trips/{$trip->id}/final-approve", [
            'gcm_approver_id' => (string) $colleague->id,
            'use_saved_gcm_signature' => '1',
            'gcm_stamp' => UploadedFile::fake()->image('stamp.png', 300, 51),
        ], ['Accept' => 'application/json'])->assertOk()
            ->assertJsonPath('data.status', 'completed')
            ->assertJsonPath('data.gcm_signer.name', 'Colleague')
            ->assertJsonPath('data.completed_by.id', $this->dataEntry->id);

        $this->assertSame('300x51', $this->dimensions($trip->fresh()->gcm_stamp_path));
    }

    public function test_the_final_approval_still_needs_the_code(): void
    {
        $colleague = $this->withImages($this->colleague(), 200);
        $trip = $this->clientApprove($this->createAwaiting());

        $this->actingAs($this->dataEntry, 'web')
            ->postJson("/api/v1/trips/{$trip->id}/final-approve", ['gcm_approver_id' => $colleague->id, 'use_saved_gcm_signature' => true])
            ->assertForbidden();
        $this->assertSame(Trip::STATUS_CLIENT_APPROVED, $trip->fresh()->status);
    }

    public function test_an_uploaded_signature_or_stamp_must_really_be_an_image(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'sig');
        file_put_contents($path, '<html><script>alert(1)</script></html>');
        $fake = fn () => new UploadedFile($path, 'signature.png', 'image/png', null, true);
        $data = array_map(fn ($v) => is_bool($v) ? ($v ? '1' : '0') : $v, $this->staffData(['requires_client_approval' => false, 'quantity_ton' => '3.75']));

        $this->actingAs($this->admin, 'web')->post('/api/v1/trips', [...$data, 'gcm_signature' => $fake(), 'gcm_stamp' => $fake(), 'client_stamp' => $fake()], ['Accept' => 'application/json'])
            ->assertStatus(422)->assertJsonValidationErrors(['gcm_signature', 'gcm_stamp', 'client_stamp']);

        $this->post('/api/v1/trips', [...$data, 'gcm_stamp' => UploadedFile::fake()->image('big.png')->size(3000)], ['Accept' => 'application/json'])
            ->assertStatus(422)->assertJsonValidationErrors('gcm_stamp');
        unlink($path);
    }

    private function verified(User $user): void
    {
        OtpChallenge::create([
            'user_id' => $user->id, 'scope' => 'user:'.$user->id, 'code_hash' => str_repeat('a', 64), 'attempts' => 0,
            'last_sent_at' => now(), 'expires_at' => now()->addMinutes(10), 'verified_at' => now(),
        ]);
    }

    // ------------------------------------------------------------ trips completed before the change

    public function test_the_migration_keeps_old_completed_trips_printing_who_completed_them(): void
    {
        $this->dataEntry->forceFill(['name' => 'Old Completer', 'phone' => '0550000000'])->save();
        $this->withImages($this->dataEntry, 100);
        $trip = $this->clientApprove($this->createAwaiting());
        $open = $this->createAwaiting();
        $trip = $this->complete($trip, $this->dataEntry, ['use_saved_gcm_signature' => true], ['gcm_approver_id' => $this->dataEntry->id]);
        $before = TripDocumentData::fingerprint($trip->fresh());

        // As it was before the change: no signer column filled — and an old trip's default approver was often not who
        // completed it (he must not start printing now).
        DB::table('trips')->where('id', $trip->id)->update(['gcm_signer_id' => null, 'gcm_approver_id' => $this->admin->id]);

        (require database_path('migrations/2026_12_14_100000_add_gcm_signer_to_trips.php'))->up();

        $this->assertSame($this->dataEntry->id, (int) $trip->fresh()->gcm_signer_id);
        $this->assertNull($open->fresh()->gcm_signer_id);
        $this->assertSame('Old Completer', TripDocumentData::for($trip->fresh())['gcm']['name']);
        $this->assertSame($before, TripDocumentData::fingerprint($trip->fresh()), 'Every printed value is the same.');
    }
}
