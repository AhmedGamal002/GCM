<?php

namespace Tests\Feature\Trips;

use App\Domain\Trips\Actions\UpdateTripAction;
use App\Domain\Trips\Documents\TripDocumentData;
use App\Domain\Trips\Documents\TripDocumentPainter;
use App\Domain\Trips\Documents\TripDocumentNumber;
use App\Domain\Trips\Documents\TripDocumentRenderer;
use App\Domain\Trips\Documents\TripDocuments;
use App\Models\Contractor;
use App\Models\Company;
use App\Models\MainService;
use App\Models\Project;
use App\Models\SubService;
use App\Models\Trip;
use App\Models\TripEvent;
use App\Models\User;
use App\Models\VehicleDocument;
use App\Support\ArabicText;
use Illuminate\Http\UploadedFile;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ReadsPdfDrawing;

/**
 * Part 8.1 — a trip's generated documents (FRD V01.14 §1.14 "الوثائق المولدة تلقائياً"):
 *
 *  - only once the trip is completed (د3), generated on request; the number (one per trip, shared by
 *    DN- and M-, per tenant from 100001 — د2) is reserved when the trip is completed (or on the first
 *    generation, for a trip completed before that) and never changes;
 *  - who opens what (د10 and the plan): staff and the client's accounts both documents, the driver and
 *    the contractor user the delivery note, the combined PDF staff only; another's trip is a 404;
 *  - what they print (the FRD's source columns, د5–د9): the data is checked on TripDocumentData, and
 *    that the client's design prints it, one page a document, on the PDF read back (ReadsPdfDrawing).
 *
 * One actor per test method (the actingAs cache trap, PROJECT_NOTES.md).
 */
class TripDocumentsTest extends TripTestCase
{
    use ReadsPdfDrawing;

    private function read(User $user, string $uri): TestResponse
    {
        return $this->actingAs($user, 'web')->get('/api/v1/'.$uri, ['Accept' => 'application/json']);
    }

    private function completed(array $overrides = []): Trip
    {
        return $this->finalApprove($this->clientApprove($this->createAwaiting($overrides)));
    }

    private function contractorTrip(): array
    {
        $contractor = Contractor::factory()->create();
        $this->vehicle->forceFill(['affiliation' => 'contractor', 'contractor_id' => $contractor->id])->save();

        return [$this->completed(), User::factory()->contractorUser($contractor)->create()];
    }

    // ------------------------------------------------------------ when: completed only, number reserved once

    public function test_there_are_no_documents_before_the_trip_is_completed(): void
    {
        $trip = $this->clientApprove($this->createAwaiting());

        $this->read($this->admin, "trips/{$trip->id}/documents/delivery-note")->assertStatus(409);
        $this->read($this->admin, "trips/{$trip->id}/documents/export")->assertStatus(409);
        $this->assertNull($trip->fresh()->document_number);
    }

    public function test_a_cancelled_trip_has_no_documents_even_if_they_were_generated(): void
    {
        $trip = $this->completed();
        TripDocuments::render($trip, TripDocuments::DELIVERY_NOTE);
        $this->cancel($trip);

        $this->read($this->admin, "trips/{$trip->id}/documents/delivery-note")->assertStatus(409);
        $this->assertSame(TripDocumentNumber::FIRST, $trip->fresh()->document_number, 'a reserved number is never given back');
    }

    public function test_the_delivery_note_opens_inline_with_the_number_reserved_at_completion(): void
    {
        $trip = $this->completed();
        $this->assertSame(100001, $trip->fresh()->document_number, 'reserved when the trip completed, before any document is opened');

        $response = $this->read($this->admin, "trips/{$trip->id}/documents/delivery-note")->assertOk();

        $this->assertSame('application/pdf', $response->headers->get('Content-Type'));
        $this->assertSame('inline; filename="DN-100001.pdf"', $response->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('%PDF', $response->getContent());
        $this->assertSame(100001, $trip->fresh()->document_number);
    }

    public function test_every_way_to_completion_reserves_the_number_in_the_order_trips_complete(): void
    {
        $approvedLater = $this->clientApprove($this->createAwaiting());

        // Created already completed (no client approval).
        $direct = app(\App\Domain\Trips\Actions\CreateTripByStaffAction::class)
            ->execute($this->admin, $this->staffData(['requires_client_approval' => false]), [], $this->completion());
        // The client's objection rejected — completes the trip.
        $objected = app(\App\Domain\Trips\Actions\RejectClientObjectionAction::class)
            ->execute($this->clientReject($this->createAwaiting()), $this->admin, $this->completion());
        // Final approval straight from "awaiting", without the client.
        $withoutClient = $this->finalApprove($this->createAwaiting(), $this->completion());
        $this->finalApprove($approvedLater);

        $this->assertSame(100001, $direct->fresh()->document_number);
        $this->assertSame(100002, $objected->fresh()->document_number);
        $this->assertSame(100003, $withoutClient->fresh()->document_number);
        $this->assertSame(100004, $approvedLater->fresh()->document_number, 'the order of completion, not of creation');
    }

    public function test_a_trip_completed_before_the_change_gets_its_number_on_the_first_generation(): void
    {
        $completed = $this->completed(); // 100001, at completion

        $otherProject = Project::factory()->for(Company::factory()->create(['prefix' => 'BRK']))->create();
        $older = Trip::factory()->forProject($otherProject)->create(['status' => Trip::STATUS_COMPLETED]);
        $this->assertNull($older->document_number);

        $this->assertSame(100002, TripDocumentNumber::reserve($older), 'one sequence across companies');
        $this->assertSame(100002, TripDocumentNumber::reserve($older->fresh()), 'a second generation keeps the number');
        $this->assertSame(100001, TripDocumentNumber::reserve($completed->fresh()));

        $older->refresh();
        $this->assertSame('DN-100002', TripDocuments::code($older, TripDocuments::DELIVERY_NOTE));
        $this->assertSame('M-100002', TripDocuments::code($older, TripDocuments::WASTE_MANIFEST));
    }

    public function test_completed_trips_without_a_number_are_numbered_by_the_migration_in_completion_order(): void
    {
        $numbered = $this->completed(); // 100001
        $later = Trip::factory()->create(['status' => Trip::STATUS_COMPLETED, 'completed_at' => now()->subDay()]);
        $earlier = Trip::factory()->create(['status' => Trip::STATUS_COMPLETED, 'completed_at' => now()->subDays(3)]);
        $cancelled = Trip::factory()->create(['status' => Trip::STATUS_CANCELLED]);
        $awaiting = $this->createAwaiting();

        (require database_path('migrations/2026_11_26_110000_reserve_document_numbers_of_completed_trips.php'))->up();

        $this->assertSame(100001, $numbered->fresh()->document_number, 'a number already taken is kept');
        $this->assertSame(100002, $earlier->fresh()->document_number);
        $this->assertSame(100003, $later->fresh()->document_number);
        $this->assertNull($cancelled->fresh()->document_number);
        $this->assertNull($awaiting->fresh()->document_number);
    }

    public function test_reserving_the_number_is_not_an_edit_and_an_edit_cannot_change_it(): void
    {
        $trip = Trip::factory()->create(['status' => Trip::STATUS_COMPLETED]); // completed before numbers were reserved at completion
        $updatedAt = $trip->fresh()->updated_at;
        $events = TripEvent::where('trip_id', $trip->id)->count();

        $this->travel(5)->minutes();
        TripDocumentNumber::reserve($trip);

        $this->assertEquals($updatedAt, $trip->fresh()->updated_at);
        $this->assertSame($events, TripEvent::where('trip_id', $trip->id)->count());

        $fresh = $trip->fresh();
        $fresh->document_number = 999;
        $fresh->save();
        $this->assertSame(100001, $trip->fresh()->document_number);
    }

    public function test_the_number_runs_per_tenant(): void
    {
        // Another tenant's trip with a high number doesn't move ours.
        $other = Trip::factory()->create();
        $otherTenant = \App\Models\Tenant::create(['name' => 'Other', 'slug' => 'other', 'status' => 'active']);
        app()->instance('tenant', $this->tenant);
        \Illuminate\Support\Facades\DB::table('trips')->where('id', $other->id)->update(['tenant_id' => $otherTenant->id, 'document_number' => 500000]);

        $this->assertSame(100001, TripDocumentNumber::reserve($this->completed()));
    }

    // ------------------------------------------------------------ who opens what

    /** @return array<string, array{string, int, int, int}> role => [delivery note, manifest, export] status */
    public static function staffAndClients(): array
    {
        return [
            'system admin' => ['admin', 200, 200, 200],
            'data entry' => ['dataEntry', 200, 200, 200],
            'auditor' => ['auditor', 200, 200, 200],
            'client project manager' => ['clientManager', 200, 200, 403],
            'client project auditor' => ['clientAuditor', 200, 200, 403],
        ];
    }

    #[DataProvider('staffAndClients')]
    public function test_staff_and_the_client_open_both_documents_and_only_staff_export_them(string $who, int $note, int $manifest, int $export): void
    {
        $trip = $this->completed();
        $user = $this->{$who};

        $this->read($user, "trips/{$trip->id}/documents/delivery-note")->assertStatus($note);
        $this->read($user, "trips/{$trip->id}/documents/waste-manifest")->assertStatus($manifest);
        $this->read($user, "trips/{$trip->id}/documents/export")->assertStatus($export);
    }

    public function test_the_driver_opens_the_delivery_note_of_their_trip_only(): void
    {
        $trip = $this->completed();
        $driver = $this->driver->user;

        $this->read($driver, "trips/{$trip->id}/documents/delivery-note")->assertOk();
        $this->read($driver, "trips/{$trip->id}/documents/waste-manifest")->assertForbidden();
        $this->read($driver, "trips/{$trip->id}/documents/export")->assertForbidden();
    }

    public function test_another_driver_does_not_find_the_trip(): void
    {
        $trip = $this->completed();
        $other = \App\Models\Driver::factory()->create();

        $this->read($other->user, "trips/{$trip->id}/documents/delivery-note")->assertNotFound();
    }

    public function test_the_contractor_user_opens_the_delivery_note_of_a_trip_with_its_vehicle(): void
    {
        [$trip, $user] = $this->contractorTrip();

        $this->read($user, "trips/{$trip->id}/documents/delivery-note")->assertOk();
        $this->read($user, "trips/{$trip->id}/documents/waste-manifest")->assertForbidden();
        $this->read($user, "trips/{$trip->id}/documents/export")->assertForbidden();
    }

    public function test_another_contractor_user_does_not_find_the_trip(): void
    {
        $trip = $this->completed();
        $user = User::factory()->contractorUser(Contractor::factory()->create())->create();

        $this->read($user, "trips/{$trip->id}/documents/delivery-note")->assertNotFound();
    }

    public function test_a_client_of_another_company_does_not_find_the_trip(): void
    {
        $trip = $this->completed();
        $other = User::factory()->client(Company::factory()->create(['prefix' => 'OTH']), 'client_project_manager')->create();

        $this->read($other, "trips/{$trip->id}/documents/delivery-note")->assertNotFound();
    }

    public function test_the_combined_pdf_is_a_download_named_after_the_trip(): void
    {
        $trip = $this->completed();

        $response = $this->read($this->admin, "trips/{$trip->id}/documents/export")->assertOk();

        $this->assertSame('attachment; filename="ALN-T0001-documents.pdf"', $response->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('%PDF', $response->getContent());
    }

    public function test_an_account_on_vacation_previews_but_does_not_export(): void
    {
        $trip = $this->completed();
        $this->auditor->forceFill(['status' => 'on_vacation'])->save();

        $this->read($this->auditor, "trips/{$trip->id}/documents/delivery-note")->assertOk();
        $this->read($this->auditor, "trips/{$trip->id}/documents/export")->assertForbidden();
    }

    public function test_an_unknown_document_kind_is_a_404(): void
    {
        $trip = $this->completed();

        $this->read($this->admin, "trips/{$trip->id}/documents/recycle-receipt")->assertNotFound();
    }

    // ------------------------------------------------------------ the trip resource points at them

    public function test_the_details_list_the_documents_each_role_may_open(): void
    {
        $trip = $this->completed();
        TripDocumentNumber::reserve($trip);

        $documents = $this->read($this->admin, "trips/{$trip->id}")->assertOk()->json('data.documents');

        $this->assertSame('DN-100001', $documents['delivery_note']['number']);
        $this->assertSame('M-100001', $documents['waste_manifest']['number']);
        $this->assertStringEndsWith("/api/v1/trips/{$trip->id}/documents/delivery-note", $documents['delivery_note']['url']);
        $this->assertStringEndsWith("/api/v1/trips/{$trip->id}/documents/export", $documents['export_url']);
    }

    public function test_the_client_sees_both_documents_without_the_export(): void
    {
        $trip = $this->completed();

        $documents = $this->read($this->clientAuditor, "trips/{$trip->id}")->assertOk()->json('data.documents');

        $this->assertSame(['delivery_note', 'waste_manifest', 'export_url', 'preview'], array_keys($documents));
        $this->assertSame('DN-100001', $documents['delivery_note']['number'], 'reserved at completion, before anyone opens it');
        $this->assertNull($documents['export_url']);
        $this->assertSame([], $documents['preview'], 'a completed trip has the real documents, not a preview');
    }

    public function test_an_unfinished_trip_lists_no_documents_only_their_previews(): void
    {
        $trip = $this->createAwaiting();

        $documents = $this->read($this->admin, "trips/{$trip->id}")->assertOk()->json('data.documents');

        $this->assertSame(['export_url', 'preview'], array_keys($documents));
        $this->assertNull($documents['export_url']);
        $this->assertSame(['delivery_note', 'waste_manifest'], array_keys($documents['preview']));
        $this->assertStringEndsWith("/api/v1/trips/{$trip->id}/documents/delivery-note/preview", $documents['preview']['delivery_note']);
    }

    // ------------------------------------------------------------ the layout preview (client request 2026-12-13)

    public function test_the_preview_opens_inline_before_completion_and_reserves_no_number(): void
    {
        $trip = $this->clientApprove($this->createAwaiting());

        foreach (['delivery-note', 'waste-manifest'] as $kind) {
            $response = $this->read($this->admin, "trips/{$trip->id}/documents/{$kind}/preview")->assertOk();

            $this->assertSame('application/pdf', $response->headers->get('Content-Type'));
            $this->assertSame('inline; filename="'.$trip->code.'-'.$kind.'-preview.pdf"', $response->headers->get('Content-Disposition'));
            $this->assertStringStartsWith('%PDF', $response->getContent());
        }

        $this->assertNull($trip->fresh()->document_number, 'previewing must never reserve the document number');
    }

    public function test_the_preview_keeps_the_trips_data_but_blanks_numbers_names_signatures_and_stamps(): void
    {
        $this->admin->forceFill(['name' => 'Gamal Admin', 'phone' => '+966500000001'])->save();
        $trip = $this->completed();
        $trip->forceFill(['recycle_receipt_number' => 'RR-77'])->save();

        $doc = TripDocumentData::forPreview($trip->fresh());

        $this->assertTrue($doc['preview']);
        $this->assertSame($trip->code, $doc['trip_code']);
        $this->assertNotNull($doc['company']);
        $this->assertNotNull($doc['project']);
        $this->assertNotNull($doc['vehicle']);
        $this->assertNull($doc['delivery_note_number']);
        $this->assertNull($doc['waste_manifest_number']);
        $this->assertSame(['name' => null, 'signature' => null, 'stamp' => null], $doc['client']);
        $this->assertSame(['name' => null, 'signature' => null, 'stamp' => null], $doc['gcm']);
        $this->assertSame(['number' => null, 'image' => null], $doc['receipt']);
    }

    public function test_a_completed_or_cancelled_trip_has_no_preview(): void
    {
        $completed = $this->completed();
        $this->read($this->admin, "trips/{$completed->id}/documents/delivery-note/preview")->assertStatus(409);

        $cancelled = $this->cancel($this->createAwaiting());
        $this->read($this->admin, "trips/{$cancelled->id}/documents/delivery-note/preview")->assertStatus(409);
    }

    public function test_a_supplying_trip_previews_the_delivery_note_only(): void
    {
        $water = MainService::factory()->create(['name' => 'Water supply', 'service_type' => 'supplying']);
        $sweet = SubService::factory()->forService($water)->create(['name' => 'Sweet water']);
        $this->makeCompatible($this->driver, $this->vehicle, $water);
        $sweet->capacities()->syncWithoutDetaching([$this->capacity->id]);

        $trip = $this->createAwaiting([
            'main_service_id' => $water->id, 'sub_service_id' => $sweet->id, 'intermediate_facility_id' => null,
            'requires_purchase_order' => false, 'purchase_order_id' => null, 'trip_cost' => 80,
        ]);

        $this->read($this->admin, "trips/{$trip->id}/documents/delivery-note/preview")->assertOk();
        $this->read($this->admin, "trips/{$trip->id}/documents/waste-manifest/preview")->assertNotFound();
    }

    #[DataProvider('staffAndClients')]
    public function test_staff_and_the_client_preview_both_documents_but_the_export_stays_staff_only(string $who, int $note, int $manifest, int $export): void
    {
        $trip = $this->createAwaiting();
        $user = $this->{$who};

        $this->read($user, "trips/{$trip->id}/documents/delivery-note/preview")->assertStatus($note);
        $this->read($user, "trips/{$trip->id}/documents/waste-manifest/preview")->assertStatus($manifest);
    }

    public function test_the_driver_previews_the_delivery_note_of_their_trip_only(): void
    {
        $trip = $this->createAwaiting();
        $driver = $this->driver->user;

        $this->read($driver, "trips/{$trip->id}/documents/delivery-note/preview")->assertOk();
        $this->read($driver, "trips/{$trip->id}/documents/waste-manifest/preview")->assertForbidden();
    }

    public function test_another_drivers_or_companys_account_does_not_find_the_trip_to_preview(): void
    {
        $trip = $this->createAwaiting();
        $other = \App\Models\Driver::factory()->create();

        $this->read($other->user, "trips/{$trip->id}/documents/delivery-note/preview")->assertNotFound();
        $this->read(
            User::factory()->client(Company::factory()->create(['prefix' => 'OTH']), 'client_project_manager')->create(),
            "trips/{$trip->id}/documents/delivery-note/preview"
        )->assertNotFound();
    }

    public function test_the_trip_details_of_the_driver_point_at_the_delivery_note_preview_only(): void
    {
        $trip = $this->createAwaiting();

        $preview = $this->read($this->driver->user, "trips/{$trip->id}")->assertOk()->json('data.documents.preview');

        $this->assertSame(['delivery_note'], array_keys($preview));
    }

    public function test_the_trip_details_of_the_client_point_at_both_previews(): void
    {
        $trip = $this->createAwaiting();

        $preview = $this->read($this->clientManager, "trips/{$trip->id}")->assertOk()->json('data.documents.preview');

        $this->assertSame(['delivery_note', 'waste_manifest'], array_keys($preview));
    }

    // ------------------------------------------------------------ a supplying trip: delivery note only

    public function test_a_supplying_trip_has_a_delivery_note_but_no_waste_manifest(): void
    {
        $water = MainService::factory()->create(['name' => 'Water supply', 'service_type' => 'supplying']);
        $sweet = SubService::factory()->forService($water)->create(['name' => 'Sweet water']);
        $this->makeCompatible($this->driver, $this->vehicle, $water);
        $sweet->capacities()->syncWithoutDetaching([$this->capacity->id]);

        $trip = $this->completed([
            'main_service_id' => $water->id, 'sub_service_id' => $sweet->id, 'intermediate_facility_id' => null,
            'requires_purchase_order' => false, 'purchase_order_id' => null, 'trip_cost' => 80,
        ]);

        $this->assertSame([TripDocuments::DELIVERY_NOTE], TripDocuments::available($trip));
        $this->read($this->admin, "trips/{$trip->id}/documents/waste-manifest")->assertNotFound();
        $this->read($this->admin, "trips/{$trip->id}/documents/delivery-note")->assertOk();

        $doc = TripDocumentData::for($trip->fresh());
        $this->assertNull($doc['waste_manifest_number']);
        $this->assertSame([['label' => 'Sweet water', 'checked' => true]], $doc['services']['supplying']);
    }

    // ------------------------------------------------------------ what they print

    public function test_the_documents_print_the_trip_and_its_representatives(): void
    {
        $this->admin->forceFill(['name' => 'Gamal Admin', 'phone' => '+966500000001'])->save();
        $trip = $this->completed(['additional_data' => '<p>Food <strong>waste</strong></p><p>Second line</p>']);
        TripDocumentNumber::reserve($trip);

        $doc = TripDocumentData::for($trip->fresh());

        $this->assertSame('DN-100001', $doc['delivery_note_number']);
        $this->assertSame('M-100001', $doc['waste_manifest_number']);
        $this->assertSame('Al Nakheel', $doc['company']);
        $this->assertSame('Riyadh Hotel', $doc['project']);
        $this->assertSame('2026-03-01', $doc['date']);
        $this->assertSame('Driver One', $doc['driver']);
        $this->assertSame($trip->driver->user->phone, $doc['driver_phone']);
        $this->assertSame('ABC 1234', $doc['vehicle']);
        $this->assertSame('Riyadh Landfill', $doc['facility']);
        $this->assertSame("Food waste\nSecond line", $doc['remarks']);

        // د5: GCM's representative = who gave the final approval, signature snapshot.
        $this->assertSame('Gamal Admin', $doc['gcm']['name']);
        $this->assertStringStartsWith('data:image/png;base64,', $doc['gcm']['signature']);

        // د6: the client's signature snapshotted at the approval.
        $this->assertSame('Client Manager', $doc['client']['name']);
        $this->assertStringStartsWith('data:image/png;base64,', $doc['client']['signature']);
    }

    public function test_the_lists_print_every_active_item_with_the_trips_marked(): void
    {
        $hazardous = MainService::factory()->create(['name' => 'Hazardous', 'service_type' => 'hazardous']);
        SubService::factory()->forService($hazardous)->create(['name' => 'Oils']);
        SubService::factory()->forService($hazardous)->create(['name' => 'Retired', 'operational_status' => 'deactivated']);
        \App\Models\AssetCapacityCategory::factory()->create(['name' => '4 m3', 'capacity_cbm' => 4, 'capacity_ton' => 1.25]);
        $this->sub->forceFill(['skip_color_code' => 'yellow_food'])->save();

        $trip = $this->completed();
        $doc = TripDocumentData::for($trip->fresh());

        $this->assertSame([
            ['label' => 'Cardboard collection', 'checked' => false],
            ['label' => 'General collection', 'checked' => true],
        ], $doc['services']['non_hazardous']);
        $this->assertSame([['label' => 'Oils', 'checked' => false]], $doc['services']['hazardous'], 'deactivated ones are left out');
        $this->assertSame([], $doc['services']['supplying']);
        $this->assertSame([['label' => '4 m3', 'checked' => false], ['label' => '12 m3', 'checked' => true]], $doc['capacities'], 'every capacity, smallest first, the trip container\'s marked');

        $colors = collect($doc['colors']);
        $this->assertCount(count(SubService::SKIP_COLORS), $colors);
        $this->assertSame(['Yellow — Food'], $colors->where('checked', true)->pluck('label')->all());
    }

    public function test_the_trips_own_sub_service_stays_listed_after_it_is_deactivated(): void
    {
        $trip = $this->completed();
        $this->sub->forceFill(['operational_status' => 'deactivated'])->save();

        $labels = collect(TripDocumentData::for($trip->fresh())['services']['non_hazardous']);

        $this->assertTrue($labels->contains(['label' => 'General collection', 'checked' => true]));
    }

    public function test_the_permit_is_the_entry_permit_valid_on_the_trip_date(): void
    {
        $permit = fn (string $number, string $validTo) => VehicleDocument::create([
            'vehicle_id' => $this->vehicle->id, 'type' => 'entry_permit', 'document_number' => $number, 'valid_to' => $validTo,
        ]);
        $permit('EXPIRED-1', '2026-02-28');
        $permit('VALID-1', '2026-06-30');
        $permit('VALID-LATEST', '2026-12-31');

        $trip = $this->completed();

        $this->assertSame('VALID-LATEST', TripDocumentData::for($trip->fresh())['permit']);
    }

    public function test_there_is_no_permit_when_none_is_valid_on_the_trip_date(): void
    {
        VehicleDocument::create(['vehicle_id' => $this->vehicle->id, 'type' => 'entry_permit', 'document_number' => 'OLD', 'valid_to' => '2026-01-31']);
        VehicleDocument::create(['vehicle_id' => $this->vehicle->id, 'type' => 'insurance', 'document_number' => 'INS', 'valid_to' => '2026-12-31']);

        $this->assertNull(TripDocumentData::for($this->completed()->fresh())['permit']);
    }

    public function test_editing_a_completed_trip_updates_its_documents_but_not_their_number(): void
    {
        $trip = $this->completed();
        TripDocumentNumber::reserve($trip);

        app(UpdateTripAction::class)->execute($trip->fresh(), $this->admin, ['trip_at' => '2026-03-02 08:00']);

        $doc = TripDocumentData::for($trip->fresh());
        $this->assertSame('2026-03-02', $doc['date']);
        $this->assertSame('DN-100001', $doc['delivery_note_number']);
    }

    // ------------------------------------------------------------ the combined PDF: DN → M → receipt

    public function test_the_combined_pdf_adds_the_recycle_receipt_photo_last_when_there_is_one(): void
    {
        $trip = $this->clientApprove($this->createAwaiting(['sub_service_id' => $this->receiptSub->id]));
        $trip = app(\App\Domain\Trips\Actions\FinalApproveTripAction::class)->execute($trip, $this->admin, ['gcm_signature' => $this->image('gcm.png')], ['recycle_receipt_number' => 'INV-131004461423'], ['recycle_receipt' => UploadedFile::fake()->image('receipt.jpg', 300, 600)]);
        $kinds = [...TripDocuments::available($trip), TripDocuments::RECYCLE_RECEIPT];

        $pages = TripDocumentRenderer::pages($trip->fresh(), $kinds);
        $this->assertSame([TripDocuments::DELIVERY_NOTE, TripDocuments::WASTE_MANIFEST, TripDocuments::RECYCLE_RECEIPT], $pages['kinds']);
        $this->assertSame('INV-131004461423', $pages['doc']['receipt']['number']);

        $drawn = $this->drawing(TripDocumentPainter::render([$pages]));
        $this->assertCount(3, $drawn, 'one page each');
        foreach (['SERVICE DELIVERY NOTE', 'WASTE MANAGEMENT MANIFEST', 'RECYCLE RECEIPT'] as $i => $title) {
            $this->assertContains($title, array_column($drawn[$i]['texts'], 'text'));
        }
        $this->assertContains('INV-131004461423', array_column($drawn[2]['texts'], 'text'));
    }

    public function test_the_combined_pdf_leaves_out_a_missing_receipt(): void
    {
        $trip = $this->completed();

        $pages = TripDocumentRenderer::pages($trip, [...TripDocuments::available($trip), TripDocuments::RECYCLE_RECEIPT]);

        $this->assertSame([TripDocuments::DELIVERY_NOTE, TripDocuments::WASTE_MANIFEST], $pages['kinds']);
    }

    // ------------------------------------------------------------ the client's design: one page a document

    /** The trip's data with lists of these lengths. */
    private function docWith(int $nonHazardous, int $hazardous, array $overrides = []): array
    {
        $items = fn (int $count, string $name) => array_map(fn (int $i) => ['label' => sprintf('%s %03d', $name, $i), 'checked' => false], range(1, $count));
        $doc = TripDocumentData::for($this->completed());
        $doc['services']['non_hazardous'] = $items($nonHazardous, 'Stream');
        $doc['services']['hazardous'] = $items($hazardous, 'Hazard');

        return array_replace($doc, $overrides);
    }

    private function draw(array $doc, string ...$kinds): string
    {
        return TripDocumentPainter::render([['doc' => $doc, 'kinds' => $kinds]]);
    }

    /** @return array<string, array{0: int, 1: int}> */
    public static function listLengths(): array
    {
        return ['a few services' => [6, 3], 'dozens' => [40, 15], 'over a hundred' => [90, 40]];
    }

    #[DataProvider('listLengths')]
    public function test_each_document_prints_on_one_page_with_every_service(int $nonHazardous, int $hazardous): void
    {
        $doc = $this->docWith($nonHazardous, $hazardous);

        foreach ([TripDocuments::DELIVERY_NOTE, TripDocuments::WASTE_MANIFEST] as $kind) {
            $pdf = $this->draw($doc, $kind);
            $this->assertSame(1, $this->pageCount($pdf), $kind);

            $printed = $this->printed($pdf);
            foreach ([...$doc['services']['non_hazardous'], ...$doc['services']['hazardous']] as $item) {
                $this->assertCount(1, array_keys($printed, $item['label'], true), "{$kind}: {$item['label']}");
            }
        }
    }

    public function test_hundreds_of_services_go_on_to_continued_pages_and_none_is_left_out(): void
    {
        $doc = $this->docWith(700, 30, ['remarks' => str_repeat('A very long note about this trip. ', 300)]);

        foreach ([TripDocuments::DELIVERY_NOTE, TripDocuments::WASTE_MANIFEST] as $kind) {
            $pdf = $this->draw($doc, $kind);
            $this->assertGreaterThan(1, $this->pageCount($pdf));

            $printed = $this->printed($pdf);
            foreach ($doc['services']['non_hazardous'] as $item) {
                $this->assertCount(1, array_keys($printed, $item['label'], true), "{$kind}: {$item['label']}");
            }
        }

        $words = substr_count(implode(' ', $this->printed($this->draw($doc, TripDocuments::DELIVERY_NOTE))), 'trip');
        $this->assertSame(300, $words, 'the whole note is printed');
    }

    public function test_nothing_is_drawn_outside_the_page(): void
    {
        foreach ([[6, 3], [90, 40], [700, 30]] as [$a, $b]) {
            foreach ($this->drawing($this->draw($this->docWith($a, $b), TripDocuments::DELIVERY_NOTE, TripDocuments::WASTE_MANIFEST)) as $page) {
                $this->assertGreaterThan(20, min(array_column($page['texts'], 'y')), 'above the line the report numbers its pages on');
                $this->assertLessThan(842, max(array_column($page['texts'], 'y')));
            }
        }
    }

    public function test_the_documents_print_the_trip_in_the_clients_design(): void
    {
        $trip = $this->completed()->fresh();
        $trip->driver->user->forceFill(['phone' => '+966500000009'])->save();
        $doc = TripDocumentData::for($trip);
        [$note, $manifest] = array_map(fn ($page) => array_column($page['texts'], 'text'), $this->drawing($this->draw($doc, TripDocuments::DELIVERY_NOTE, TripDocuments::WASTE_MANIFEST)));

        foreach (['GCM Waste Management', 'SERVICE DELIVERY NOTE', 'DN-100001', $trip->code, 'M-100001', $doc['company'], $doc['project'], $doc['date'], $doc['driver'], 'HAULER REPRESENTATIVE', 'CONTRACTOR REPRESENTATIVE', $doc['gcm']['name'], $doc['client']['name']] as $text) {
            $this->assertContains($text, $note);
        }
        foreach (['WASTE MANAGEMENT MANIFEST', 'M-100001', 'GENERATOR', 'TRANSPORTER', 'RECEIVER', $doc['company'], $doc['project'], $doc['date'], $doc['driver'], '+966500000009', $doc['client']['name'], 'General collection'] as $text) {
            $this->assertContains($text, $manifest);
        }
        $this->assertNotContains($doc['gcm']['name'], $manifest, 'the transporter is represented by the driver');
        $this->assertCount(2, array_keys($manifest, $doc['facility'], true), 'the facility is its own owner / operator');
    }

    public function test_the_preview_says_so_in_place_of_the_number(): void
    {
        $trip = $this->createAwaiting();

        foreach ([TripDocuments::DELIVERY_NOTE, TripDocuments::WASTE_MANIFEST] as $kind) {
            $printed = $this->printed(TripDocumentRenderer::pdf($trip, [$kind], preview: true));

            $this->assertContains('PREVIEW ONLY — not final document', $printed);
            $this->assertEmpty(preg_grep('/^(DN|M)-\d/', $printed));
        }
    }

    public function test_a_name_longer_than_its_cell_is_wrapped_then_shortened(): void
    {
        $doc = $this->docWith(3, 1);
        $doc['services']['hazardous'] = [['label' => 'Contaminated soil and sludge from the old tank', 'checked' => false], ['label' => str_repeat('Contaminated material ', 20), 'checked' => false]];
        $printed = $this->printed($this->draw($doc, TripDocuments::WASTE_MANIFEST));

        $this->assertStringContainsString('Contaminated soil and sludge from the old tank', implode(' ', $printed), 'on two lines, whole');
        $this->assertCount(1, preg_grep('/…$/u', $printed));
    }

    public function test_the_recycle_receipt_upload_must_be_a_photo(): void
    {
        $response = $this->actingAs($this->admin, 'web')->post('/api/v1/trips', [
            ...$this->staffData(),
            'recycle_receipt' => UploadedFile::fake()->create('receipt.pdf', 20, 'application/pdf'),
        ], ['Accept' => 'application/json']);

        $response->assertStatus(422)->assertJsonValidationErrors('recycle_receipt');
    }

    public function test_the_text_is_printed_as_typed_and_arabic_is_shaped(): void
    {
        $this->company->forceFill(['name' => 'شركة <b>النخيل</b>'])->save();
        $printed = $this->printed(TripDocumentRenderer::pdf($this->completed()->fresh(), [TripDocuments::DELIVERY_NOTE]));

        $this->assertContains(ArabicText::plainIsolated(ArabicText::forPdf('شركة <b>النخيل</b>')), $printed);
        $this->assertEmpty(preg_grep('/شركة/u', $printed), 'raw Arabic would print unjoined — it goes through ArabicText::forPdf');
    }

    public function test_the_barcode_carries_the_trips_number(): void
    {
        // "ALN" in Code 128 B: start, A = 33, L = 44, N = 46, check = (104 + 33 + 2·44 + 3·46) mod 103 = 54, stop.
        $this->assertSame('2112141113231321311133213111232331112', implode('', \App\Support\Pdf\Code128::widths('ALN')));
        $this->assertSame(11 * 11 + 13, array_sum(\App\Support\Pdf\Code128::widths('ALN-T0001')), 'start, 9 characters, check: 11 modules each; stop: 13');
    }

    /** A tall signature or stamp must never cover the representative's name (client note 2026-12-17). */
    #[DataProvider('signatureShapes')]
    public function test_the_signature_and_stamp_never_cover_the_text_around_them(int $width, int $height): void
    {
        $image = 'data:image/png;base64,'.base64_encode(UploadedFile::fake()->image('s.png', $width, $height)->getContent());
        $person = ['name' => 'Ahmed Gamal', 'signature' => $image, 'stamp' => $image];
        $doc = $this->docWith(3, 1, ['client' => $person, 'gcm' => $person]);

        [$note, $manifest] = $this->drawing($this->draw($doc, TripDocuments::DELIVERY_NOTE, TripDocuments::WASTE_MANIFEST));
        $at = fn (array $page, string $text) => array_values(array_filter($page['texts'], fn ($t) => $t['text'] === $text))[0]['y'];
        $signs = fn (array $page) => array_slice($page['images'], 2); // after the watermark and the logo

        $this->assertCount(4, $signs($note));
        foreach ($signs($note) as $sign) {
            $this->assertGreaterThan($at($note, 'Ahmed Gamal') + 5, $sign['y'], 'over the name');
            $this->assertLessThan($at($note, 'Stream 003'), $sign['y'] + $sign['h'], 'under the lists');
        }

        $this->assertCount(4, $signs($manifest));
        foreach ($signs($manifest) as $i => $sign) {
            [$above, $below] = $i < 2 ? ['Authorized Representative', 'TRANSPORTER'] : ['Vehicle No.', 'Discrepancy Indication Space'];
            $this->assertLessThan($at($manifest, $above), $sign['y'] + $sign['h']);
            if ($i >= 2) {
                $this->assertGreaterThan($at($manifest, $below) + 5, $sign['y']);
            } else {
                $this->assertGreaterThan($at($manifest, 'Waste Transporter – Representative') + 5, $sign['y']);
            }
        }

        // The stamp stands beside the signature, not over it (product owner, 2026-12-23).
        foreach ([$signs($note), $signs($manifest)] as [$one, $oneStamp, $two, $twoStamp]) {
            $this->assertGreaterThan($one['x'] + $one['w'], $oneStamp['x']);
            $this->assertGreaterThan($two['x'] + $two['w'], $twoStamp['x']);
        }
    }

    public static function signatureShapes(): array
    {
        return ['wide' => [600, 150], 'square' => [400, 400], 'tall' => [200, 500], 'small' => [40, 20]];
    }
}
