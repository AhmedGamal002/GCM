<?php

namespace Tests\Feature\Trips;

use App\Models\MainService;
use App\Models\Project;
use App\Models\SubService;
use App\Models\Trip;
use App\Models\User;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Part 7.4 — GCM's trip pages (Blade shells: list, add, details, edit). System Admin and Data Entry manage, the
 * Auditor views; the client has its own pages (7.5), the driver none yet. A trip a user can't see is a 404, like
 * on the API. One actor per test (the sanctum guard caches the first user).
 */
class TripPagesTest extends TripTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    // ── the list ────────────────────────────────────────────────────

    #[DataProvider('staffRoles')]
    public function test_staff_open_the_list(string $property, bool $canManage): void
    {
        $this->actingAs($this->{$property}, 'web');

        $this->get('/app/trip/list')
            ->assertOk()
            ->assertSee('tripListTranslations', false)
            ->assertSee('can_manage: '.($canManage ? 'true' : 'false'), false)
            ->assertSee('data-stat="cancelled"', false);
    }

    public static function staffRoles(): array
    {
        return [
            'system admin' => ['admin', true],
            'data entry' => ['dataEntry', true],
            'auditor' => ['auditor', false],
        ];
    }

    public function test_the_client_has_no_staff_list(): void
    {
        $this->actingAs($this->clientManager, 'web')->get('/app/trip/list')->assertForbidden();
    }

    public function test_the_driver_has_no_staff_list(): void
    {
        $this->actingAs($this->driver->user, 'web')->get('/app/trip/list')->assertForbidden();
    }

    public function test_a_guest_is_sent_to_login(): void
    {
        $this->get('/app/trip/list')->assertRedirect('/login');
    }

    // ── add / edit: managers only ───────────────────────────────────

    #[DataProvider('managers')]
    public function test_managers_open_the_add_and_edit_forms(string $property): void
    {
        $trip = $this->createAwaiting();
        $this->actingAs($this->{$property}, 'web');

        $this->get('/app/trip/add')->assertOk()->assertSee('tripFormConfig', false)->assertSee('id="tripForm"', false);
        $this->get("/app/trip/edit/{$trip->id}")->assertOk()->assertSee($trip->code)->assertSee('mode: "edit"', false);
    }

    public static function managers(): array
    {
        return ['system admin' => ['admin'], 'data entry' => ['dataEntry']];
    }

    public function test_the_auditor_cannot_open_the_forms(): void
    {
        $trip = $this->createAwaiting();
        $this->actingAs($this->auditor, 'web');

        $this->get('/app/trip/add')->assertForbidden();
        $this->get("/app/trip/edit/{$trip->id}")->assertForbidden();
    }

    public function test_the_client_cannot_open_the_forms(): void
    {
        $trip = $this->createAwaiting();
        $this->actingAs($this->clientManager, 'web');

        $this->get('/app/trip/add')->assertForbidden();
        $this->get("/app/trip/edit/{$trip->id}")->assertForbidden();
    }

    // ── details ─────────────────────────────────────────────────────

    public function test_staff_open_the_details_of_a_trip(): void
    {
        $trip = $this->createAwaiting();

        $this->actingAs($this->auditor, 'web')
            ->get("/app/trip/view/{$trip->id}")
            ->assertOk()
            ->assertSee($trip->code)
            ->assertSee('tripViewConfig', false)
            ->assertSee('canManage: false', false);
    }

    public function test_a_manager_gets_the_manage_flag_on_the_details(): void
    {
        $trip = $this->createAwaiting();

        $this->actingAs($this->dataEntry, 'web')->get("/app/trip/view/{$trip->id}")->assertOk()->assertSee('canManage: true', false);
    }

    public function test_the_client_cannot_open_the_staff_details(): void
    {
        $trip = $this->createAwaiting();

        $this->actingAs($this->clientManager, 'web')->get("/app/trip/view/{$trip->id}")->assertForbidden();
    }

    public function test_an_unknown_trip_is_a_404(): void
    {
        $this->actingAs($this->admin, 'web');

        $this->get('/app/trip/view/999999')->assertNotFound();
        $this->get('/app/trip/edit/999999')->assertNotFound();
    }

    public function test_a_trip_of_another_tenant_is_a_404(): void
    {
        $trip = $this->createAwaiting();

        $other = \App\Models\Tenant::create(['name' => 'Other', 'slug' => 'other', 'status' => 'active']);
        app()->instance('tenant', $other);
        $theirAdmin = User::factory()->create();
        $theirAdmin->assignRole('system_admin');

        $this->actingAs($theirAdmin, 'web')->get("/app/trip/view/{$trip->id}")->assertNotFound();
    }

    // ── the menu ────────────────────────────────────────────────────

    public function test_the_menu_shows_trips_with_add_for_managers_only(): void
    {
        $this->actingAs($this->admin, 'web')->get('/app/trip/list')
            ->assertSee('app/trip/list', false)
            ->assertSee('app/trip/add', false);
    }

    public function test_the_auditor_sees_the_trips_list_but_not_add_in_the_menu(): void
    {
        $this->actingAs($this->auditor, 'web')->get('/app/trip/list')
            ->assertSee('app/trip/list', false)
            ->assertDontSee('app/trip/add', false);
    }

    public function test_the_client_menu_keeps_its_own_trips_entry_only(): void
    {
        $this->actingAs($this->clientManager, 'web')->get('/app/client-trip/list')
            ->assertSee('app/client-trip/list', false)
            ->assertDontSee('app/trip/list', false)
            ->assertDontSee('app/trip/add', false);
    }

    // ── the wording the scripts read ────────────────────────────────

    public function test_the_forms_wording_is_in_both_languages(): void
    {
        $keys = [
            'Basic data', 'Quantity, costs & facility', 'Representatives & signatures', 'Create a new trip', 'Add Trip',
            'Cancelled trips', 'Trip history', 'Remind the client to approve', 'Cancel the trip', 'Final approval of the trip',
            'Accept the client\'s objection', 'Reject the client\'s objection', 'Purchase orders that include the service',
            'All purchase orders of the project', 'The project has no purchase orders.', 'Does not include this service',
            'In force', 'Not in force', 'Who approves the trip finally for GCM', 'Who represents the client', 'Operational stamp (optional)',
        ];
        $ar = json_decode(file_get_contents(lang_path('ar.json')), true);

        foreach ($keys as $key) {
            $this->assertArrayHasKey($key, $ar, "ar.json lacks: $key");
            $this->assertNotSame($key, $ar[$key], "ar.json has the English text for: $key");
        }
    }

    public function test_the_client_is_turned_away_from_the_staff_pages_before_the_trip_is_looked_up(): void
    {
        $other = Project::factory()->for($this->company)->create();
        $trip = Trip::factory()->forProject($other)->create();

        // The staff pages never serve a client: 403 before the trip is even looked up.
        $this->actingAs($this->clientAuditor, 'web')->get("/app/trip/view/{$trip->id}")->assertForbidden();
    }
    // ── the vehicle type ────────────────────────────────────────────

    public function test_the_vehicle_type_is_plain_text_in_the_form_and_a_row_under_the_vehicle_in_the_details(): void
    {
        $trip = $this->createAwaiting();
        $this->actingAs($this->admin, 'web');

        // automatic fields are text, not read-only inputs that look editable
        $form = $this->get('/app/trip/add')->assertOk()->getContent();
        $this->assertStringContainsString('id="tf-vehicle_type"', $form);
        $this->assertDoesNotMatchRegularExpression('/<input[^>]*id="tf-(vehicle_type|vehicle_capacity|returning_capacity)"/', $form);

        // the details list the type right after the vehicle
        $details = $this->get("/app/trip/view/{$trip->id}")->assertOk()->getContent();
        $this->assertLessThan(strpos($details, 'data-row="vehicle_type"'), strpos($details, 'data-row="vehicle"'));
        $this->assertLessThan(strpos($details, 'data-row="going"'), strpos($details, 'data-row="vehicle_type"'));
    }
    public function test_the_details_page_has_the_documents_card_and_its_export_button(): void
    {
        $trip = $this->createAwaiting();

        $html = $this->actingAs($this->admin, 'web')->get("/app/trip/view/{$trip->id}")->assertOk()->getContent();

        $this->assertStringContainsString('id="tv-generated-card"', $html);
        $this->assertStringContainsString('id="tv-export-documents"', $html);
    }

    public function test_the_staff_form_types_the_location_and_uploads_the_photo_without_the_gps_or_the_camera(): void
    {
        $this->actingAs($this->admin, 'web');
        $form = $this->get('/app/trip/add')->assertOk()->getContent();

        // the admin is not at the site: a text box for the link / coordinates, a plain file input for the photo
        $this->assertMatchesRegularExpression('/<input[^>]*id="tf-location_url"(?![^>]*readonly)/', $form);
        $this->assertMatchesRegularExpression('/<input[^>]*type="file"[^>]*id="tf-live_photo"[^>]*accept="\.jpg,\.jpeg,\.png"/', $form);
        $this->assertStringNotContainsString('id="tf-get-location"', $form);
        $this->assertStringNotContainsString('id="tf-take-photo"', $form);
    }

    public function test_other_attachments_is_the_last_upload_right_before_the_additional_data(): void
    {
        $form = $this->actingAs($this->admin, 'web')->get('/app/trip/add')->assertOk()->getContent();

        $position = fn (string $field) => strpos($form, 'data-field="'.$field.'"');

        $this->assertLessThan($position('other_attachment'), $position('recycle_receipt'));
        $this->assertLessThan($position('additional_data'), $position('other_attachment'));
    }

    // ── the order of the form (client notes PH03 row 14) ────────────

    /** date → company → project → driver → vehicle → main service → sub-service → client approval? → needs a PO? → the PO → the rest */
    public function test_the_add_form_asks_in_the_new_order(): void
    {
        $form = $this->actingAs($this->admin, 'web')->get('/app/trip/add')->assertOk()->getContent();

        $this->assertFieldOrder($form, ['trip_at', 'company_id', 'project_id', 'driver_id', 'vehicle_id', 'main_service_id', 'sub_service_id',
            'requires_client_approval', 'requires_purchase_order', 'purchase_order_id', 'going_asset_id', 'returning_asset_id', 'location_url',
            'live_photo', 'quantity_ton', 'additional_data', 'gcm_approver_id', 'gcm_signature', 'gcm_stamp', 'client_approver_id', 'client_signature', 'client_stamp']);
    }

    public function test_the_edit_form_asks_in_the_new_order(): void
    {
        $trip = $this->createAwaiting();
        $form = $this->actingAs($this->dataEntry, 'web')->get("/app/trip/edit/{$trip->id}")->assertOk()->getContent();

        $this->assertFieldOrder($form, ['trip_at', 'company_id', 'project_id', 'driver_id', 'vehicle_id', 'main_service_id', 'sub_service_id',
            'requires_purchase_order', 'purchase_order_id', 'going_asset_id', 'additional_data', 'gcm_approver_id', 'client_approver_id']);
        $this->assertStringNotContainsString('data-field="requires_client_approval"', $form, 'Asked on create only.');
    }

    public function test_the_po_select_has_the_list_of_every_po_of_the_project_under_it(): void
    {
        $form = $this->actingAs($this->admin, 'web')->get('/app/trip/add')->assertOk()->getContent();

        $select = strpos($form, 'id="tf-purchase_order_id"');
        $this->assertNotFalse($select);
        $this->assertGreaterThan($select, strpos($form, 'id="tf-project-pos-list"'), 'The project\'s POs are listed under the select.');
        $this->assertStringContainsString('not_covering:', $form);
    }

    /** PH03 row 15: no approvers in the middle; one last card with the two people — GCM's signature drawn or uploaded, the client's uploaded only. */
    public function test_the_last_card_holds_the_two_representatives_with_their_signatures(): void
    {
        $form = $this->actingAs($this->dataEntry, 'web')->get('/app/trip/add')->assertOk()->getContent();

        $card = strpos($form, 'id="tf-signatures-card"');
        $this->assertNotFalse($card);

        foreach (['gcm', 'client'] as $side) {
            $this->assertSame(1, substr_count($form, 'id="tf-'.$side.'_approver_id"'));
            $this->assertGreaterThan($card, strpos($form, 'id="tf-'.$side.'_approver_id"'));
            // closed until the step completes the trip (app-trip-form.js opens them)
            $this->assertMatchesRegularExpression('/class="[^"]*d-none[^"]*" id="tf-'.$side.'-signing"/', $form);

            foreach (['signature', 'stamp'] as $upload) {
                $this->assertMatchesRegularExpression('/<input type="file"[^>]*name="'.$side.'_'.$upload.'"[^>]*accept="\.png,\.jpg,\.jpeg"/', $form);
            }
        }

        $this->assertStringNotContainsString('class="card ', substr($form, $card, strpos($form, 'id="tf-actions"') - $card), 'It is the last card of the form.');
        $this->assertStringContainsString('id="tf-gcm-pad"', $form);
        $this->assertStringNotContainsString('id="tf-client-pad"', $form);
    }

    /** GET /me names the account's own saved signature and stamp. */
    public function test_me_gives_the_form_the_saved_signature_and_stamp(): void
    {
        $this->admin->forceFill(['signature_image' => 'users/signatures/a.png', 'stamp_image' => 'users/stamps/a.png'])->save();

        $this->actingAs($this->admin, 'web')->getJson('/api/v1/me')->assertOk()
            ->assertJsonPath('signature_url', route('api.users.images.download', ['user' => $this->admin->id, 'type' => 'signature']))
            ->assertJsonPath('stamp_url', route('api.users.images.download', ['user' => $this->admin->id, 'type' => 'stamp']));
    }

    public function test_me_has_no_image_urls_without_saved_images(): void
    {
        $this->actingAs($this->dataEntry, 'web')->getJson('/api/v1/me')->assertOk()
            ->assertJsonPath('signature_url', null)
            ->assertJsonPath('stamp_url', null);
    }

    /** The form sends strings (FormData): a trip on a service a PO of the project includes, charged to it. */
    public function test_a_trip_is_created_in_the_new_order_on_a_po_that_includes_the_service(): void
    {
        $this->actingAs($this->admin, 'web');

        $options = $this->getJson('/api/v1/trips/options/purchase-orders?'.http_build_query(['project_id' => $this->project->id, 'main_service_id' => $this->service->id]))->assertOk();
        $this->assertSame([$this->po->id], collect($options->json('data'))->pluck('id')->all());

        $response = $this->post('/api/v1/trips', $this->asStrings($this->staffData()), ['Accept' => 'application/json'])->assertCreated();

        $trip = Trip::findOrFail($response->json('data.id'));
        $this->assertSame($this->line->id, (int) $trip->purchase_order_service_id);
        $this->assertTrue((bool) $trip->requires_purchase_order);
        $this->assertEquals(100, $trip->trip_cost);
    }

    /** A service no PO of the project includes: it is offered (service before PO), the PO list is empty and the trip goes without a PO. */
    public function test_a_trip_on_a_service_no_po_includes_goes_without_a_po(): void
    {
        [$service, $sub] = $this->serviceWithoutPo();
        $this->actingAs($this->admin, 'web');

        $services = $this->getJson('/api/v1/trips/options/main-services?'.http_build_query(['project_id' => $this->project->id, 'vehicle_id' => $this->vehicle->id]))->assertOk();
        $this->assertContains($service->id, collect($services->json('data'))->pluck('id')->all());

        $options = $this->getJson('/api/v1/trips/options/purchase-orders?'.http_build_query(['project_id' => $this->project->id, 'main_service_id' => $service->id]))->assertOk();
        $this->assertSame([], $options->json('data'));
        $this->assertTrue($options->json('meta.without_purchase_order_only'));
        $this->assertSame([$this->po->id], collect($options->json('project_purchase_orders'))->pluck('id')->all(), 'The project\'s PO is still listed under the select.');
        $this->assertFalse($options->json('project_purchase_orders.0.covers_main_service'));

        $data = $this->asStrings($this->staffData(['main_service_id' => $service->id, 'sub_service_id' => $sub->id, 'purchase_order_id' => null]));

        $this->post('/api/v1/trips', $data, ['Accept' => 'application/json'])
            ->assertStatus(422)->assertJsonValidationErrors('requires_purchase_order');

        $response = $this->post('/api/v1/trips', [...$data, 'requires_purchase_order' => '0', 'trip_cost' => '250'], ['Accept' => 'application/json'])->assertCreated();

        $trip = Trip::findOrFail($response->json('data.id'));
        $this->assertNull($trip->purchase_order_service_id);
        $this->assertEquals(250, $trip->trip_cost);
    }

    public function test_a_trip_is_edited_in_the_new_order_from_a_po_service_to_one_without_and_back(): void
    {
        [$service, $sub] = $this->serviceWithoutPo();
        $trip = $this->createAwaiting();
        $this->actingAs($this->dataEntry, 'web');

        $this->post("/api/v1/trips/{$trip->id}", [
            '_method' => 'PATCH',
            'main_service_id' => (string) $service->id,
            'sub_service_id' => (string) $sub->id,
            'requires_purchase_order' => '0',
            'purchase_order_id' => '',
            'trip_cost' => '300',
        ], ['Accept' => 'application/json'])->assertOk();

        $trip->refresh();
        $this->assertSame($service->id, (int) $trip->main_service_id);
        $this->assertNull($trip->purchase_order_service_id);
        $this->assertEquals(300, $trip->trip_cost);

        $this->post("/api/v1/trips/{$trip->id}", [
            '_method' => 'PATCH',
            'main_service_id' => (string) $this->service->id,
            'sub_service_id' => (string) $this->sub->id,
            'requires_purchase_order' => '1',
            'purchase_order_id' => (string) $this->po->id,
        ], ['Accept' => 'application/json'])->assertOk();

        $trip->refresh();
        $this->assertSame($this->line->id, (int) $trip->purchase_order_service_id);
        $this->assertEquals(100, $trip->trip_cost);
    }

    /** @return array{0: MainService, 1: SubService} a service that suits the vehicle and containers, with no PO in the project */
    private function serviceWithoutPo(): array
    {
        $service = MainService::factory()->create(['name' => 'Construction Waste', 'service_type' => 'non_hazardous']);
        $sub = SubService::factory()->forService($service)->create(['name' => 'Rubble']);
        $sub->facilities()->attach($this->facility);
        $this->makeCompatible(null, $this->vehicle, $service, [$sub], [$this->goingAsset, $this->returningAsset]);

        return [$service, $sub];
    }

    /** What the browser's form sends (FormData): every value a string, booleans as 1 / 0, nothing for null — with the quantity it prefills. */
    private function asStrings(array $data): array
    {
        $data += ['quantity_ton' => 3.75, 'quantity_cbm' => 12];

        return array_map(fn ($v) => is_bool($v) ? ($v ? '1' : '0') : (string) $v, array_filter($data, fn ($v) => $v !== null));
    }

    private function assertFieldOrder(string $html, array $fields): void
    {
        $positions = array_map(fn (string $field) => strpos($html, 'data-field="'.$field.'"'), $fields);

        foreach ($positions as $i => $position) {
            $this->assertNotFalse($position, "No field {$fields[$i]} on the form.");
        }

        for ($i = 1; $i < count($fields); $i++) {
            $this->assertLessThan($positions[$i], $positions[$i - 1], "{$fields[$i - 1]} must come before {$fields[$i]}.");
        }
    }
}
