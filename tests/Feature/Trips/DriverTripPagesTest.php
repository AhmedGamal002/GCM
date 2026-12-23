<?php

namespace Tests\Feature\Trips;

use App\Models\Driver;

/**
 * Part 7.6 — the driver's trip pages (Blade shells): his table, the create form, the details. A driver account
 * only; another driver's trip is a 404; staff and the client keep their own pages. One actor per test.
 */
class DriverTripPagesTest extends TripTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_the_driver_opens_his_list_form_and_details(): void
    {
        $trip = $this->createByDriver();
        $this->actingAs($this->driver->user, 'web');

        $this->get('/app/driver-trip/list')->assertOk()->assertSee('driverTripListTranslations', false);
        $this->get('/app/driver-trip/add')->assertOk()->assertSee('driverTripAddConfig', false)->assertSee('id="driverTripForm"', false);
        $this->get("/app/driver-trip/view/{$trip->id}")->assertOk()->assertSee($trip->code)->assertSee('driverTripViewConfig', false);
    }

    public function test_the_create_form_has_no_gallery_and_no_typed_location(): void
    {
        $this->actingAs($this->driver->user, 'web');
        $html = $this->get('/app/driver-trip/add')->assertOk()->getContent();

        // the live photo and the location come only from the widgets (ج12): no file input for the photo, no location text box
        $this->assertStringNotContainsString('name="live_photo"', $html);
        $this->assertStringNotContainsString('name="location_url"', $html);
        $this->assertStringContainsString('id="df-take-photo"', $html);
        $this->assertStringContainsString('id="df-get-location"', $html);
        $this->assertMatchesRegularExpression('/id="df-submit"[^>]*disabled/', $html);
    }

    /** The project and the vehicle are stamped on the photo, so the camera opens only once both are chosen. */
    public function test_the_camera_button_starts_closed_until_the_project_and_the_vehicle_are_chosen(): void
    {
        $html = $this->actingAs($this->driver->user, 'web')->get('/app/driver-trip/add')->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/id="df-take-photo"[^>]*disabled/', $html);
        $this->assertStringContainsString('photo_needs', $html);
        $this->assertStringContainsString('photo_again', $html);
    }

    public function test_the_create_form_shows_the_drivers_name_as_text_not_an_input(): void
    {
        $this->driver->user->update(['name' => 'Salem Al-Otaibi']);

        $html = $this->actingAs($this->driver->user, 'web')->get('/app/driver-trip/add')->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/id="df-driver_name">Salem Al-Otaibi</', $html);
        $this->assertStringNotContainsString('name="driver_id"', $html);
    }

    public function test_another_drivers_trip_is_a_404(): void
    {
        $other = Driver::factory()->create();
        $this->makeCompatible($other, $this->vehicle);
        $theirs = $this->createAwaiting(['driver_id' => $other->id]);

        $this->actingAs($this->driver->user, 'web')->get("/app/driver-trip/view/{$theirs->id}")->assertNotFound();
    }

    public function test_an_unknown_trip_is_a_404(): void
    {
        $this->actingAs($this->driver->user, 'web')->get('/app/driver-trip/view/999999')->assertNotFound();
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('others')]
    public function test_nobody_but_a_driver_opens_them(string $property): void
    {
        $trip = $this->createByDriver();
        $this->actingAs($this->{$property}, 'web');

        $this->get('/app/driver-trip/list')->assertForbidden();
        $this->get('/app/driver-trip/add')->assertForbidden();
        $this->get("/app/driver-trip/view/{$trip->id}")->assertForbidden();
    }

    public static function others(): array
    {
        return ['system admin' => ['admin'], 'data entry' => ['dataEntry'], 'auditor' => ['auditor'], 'client manager' => ['clientManager']];
    }

    public function test_a_guest_is_sent_to_login(): void
    {
        $this->get('/app/driver-trip/list')->assertRedirect('/login');
    }

    public function test_the_driver_has_no_staff_or_client_trip_pages(): void
    {
        $trip = $this->createByDriver();
        $this->actingAs($this->driver->user, 'web');

        $this->get('/app/trip/list')->assertForbidden();
        $this->get('/app/trip/add')->assertForbidden();
        $this->get("/app/trip/view/{$trip->id}")->assertForbidden();
        $this->get('/app/client-trip/list')->assertForbidden();
    }

    public function test_the_drivers_menu_has_trips_with_list_and_add_only(): void
    {
        $this->actingAs($this->driver->user, 'web')->get('/app/driver-trip/list')
            ->assertSee('app/driver-trip/list', false)
            ->assertSee('app/driver-trip/add', false)
            ->assertDontSee('app/trip/list', false)
            ->assertDontSee('app/client-trip/list', false);
    }

    public function test_the_other_roles_menus_do_not_show_the_drivers_entry(): void
    {
        $this->actingAs($this->admin, 'web')->get('/app/trip/list')->assertDontSee('app/driver-trip/list', false);
    }

    public function test_the_wording_is_in_both_languages(): void
    {
        $ar = json_decode(file_get_contents(lang_path('ar.json')), true);

        foreach (['My trips', 'On site', 'Upload', 'Current photo', 'Take the live location and the live photo to create the trip.',
            'Choose the project and the vehicle first: they are written on the photo.', 'The project or the vehicle changed. Take the photo again.',
            'Share', 'This browser cannot share photos, so the photo was downloaded. Send it from WhatsApp.',
            'The photo could not be loaded. Check your connection and press Share again.', 'The photo is ready. Press Share again.',
            'Choose the chat in WhatsApp Web, press Ctrl+V to paste the photo, then send it.',
            'Choose the chat in WhatsApp Web and attach the photo from your downloads.', 'The photo is copied', 'The photo was downloaded', 'WhatsApp Web', 'Open WhatsApp Web'] as $key) {
            $this->assertArrayHasKey($key, $ar, "ar.json lacks: $key");
            $this->assertNotSame($key, $ar[$key], "ar.json has the English text for: $key");
        }
    }
    public function test_the_vehicle_type_is_plain_text_in_the_form_and_a_row_under_the_vehicle_in_the_details(): void
    {
        $trip = $this->createByDriver();
        $this->actingAs($this->driver->user, 'web');

        $form = $this->get('/app/driver-trip/add')->assertOk()->getContent();
        $this->assertStringContainsString('id="df-vehicle_type"', $form);
        $this->assertDoesNotMatchRegularExpression('/<input[^>]*id="df-vehicle_type"/', $form);

        $details = $this->get("/app/driver-trip/view/{$trip->id}")->assertOk()->getContent();
        $this->assertLessThan(strpos($details, 'data-row="vehicle_type"'), strpos($details, 'data-row="vehicle"'));
        $this->assertLessThan(strpos($details, 'data-row="going"'), strpos($details, 'data-row="vehicle_type"'));
    }
    public function test_the_drivers_details_page_has_the_documents_card_and_no_export_and_the_receipt_takes_photos_only(): void
    {
        $trip = $this->createByDriver();

        $html = $this->actingAs($this->driver->user, 'web')->get("/app/driver-trip/view/{$trip->id}")->assertOk()->getContent();

        $this->assertStringContainsString('id="dv-generated-card"', $html);
        $this->assertStringNotContainsString('export-documents', $html);
        $this->assertStringContainsString('accept=".jpg,.jpeg,.png"', $html);
        $this->assertStringNotContainsString('.pdf', substr($html, strpos($html, 'dv-receipt-file') - 80, 260));
    }

    public function test_the_details_page_has_the_share_button_beside_the_live_photo_only(): void
    {
        $trip = $this->createByDriver();

        $html = $this->actingAs($this->driver->user, 'web')->get("/app/driver-trip/view/{$trip->id}")->assertOk()->getContent();

        foreach (['dv-share', 'dv-share-web'] as $button) {
            $this->assertSame(1, substr_count($html, "id=\"{$button}\""));
            $this->assertLessThan(strpos($html, 'id="dv-photo"'), strpos($html, "id=\"{$button}\""));
        }
        $this->assertGreaterThan(strpos($html, 'id="dv-photo"'), strpos($html, 'id="dv-receipt-current"'));
    }

    /** What the button shares: the photo itself, as a type the phone's share list takes. */
    public function test_the_driver_gets_the_photo_itself_from_the_link_the_button_uses(): void
    {
        $trip = $this->createByDriver();
        $this->actingAs($this->driver->user, 'web');

        $url = $this->getJson("/api/v1/trips/{$trip->id}")->assertOk()->json('data.files.live-photo');
        $this->assertContains($this->get($url)->assertOk()->headers->get('Content-Type'), ['image/jpeg', 'image/png']);
    }
}
