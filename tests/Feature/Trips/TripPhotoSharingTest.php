<?php

namespace Tests\Feature\Trips;

use App\Models\Contractor;
use App\Models\Driver;
use App\Models\User;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Sending and saving a trip's photo (client's PH03 notes, row 7; product owner 2026-12-23/24): the same two buttons in the details page
 * of every role that may open the photo — GCM staff, the client's accounts and the driver — and in no other page.
 * One actor per test.
 */
class TripPhotoSharingTest extends TripTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    /** @return array<string, array{string, string, string}> */
    public static function readers(): array
    {
        return [
            'system admin' => ['admin', '/app/trip/view', 'tv-photo'],
            'data entry' => ['dataEntry', '/app/trip/view', 'tv-photo'],
            'auditor' => ['auditor', '/app/trip/view', 'tv-photo'],
            'client manager' => ['clientManager', '/app/client-trip/view', 'ctv-photo'],
            'client auditor' => ['clientAuditor', '/app/client-trip/view', 'ctv-photo'],
            'driver' => ['driver', '/app/driver-trip/view', 'dv-photo'],
        ];
    }

    #[DataProvider('readers')]
    public function test_the_details_page_has_the_two_buttons_their_texts_and_the_line_under_them_once(string $who, string $page, string $photo): void
    {
        $trip = $this->createByDriver();

        $html = $this->actingAs($this->reader($who), 'web')->get("{$page}/{$trip->id}")->assertOk()->getContent();

        foreach (['trip-share', 'trip-share-button', 'trip-download-button', 'trip-share-note', $photo] as $id) {
            $this->assertSame(1, substr_count($html, "id=\"{$id}\""), $id);
        }

        $this->assertSame(1, preg_match('/data-texts="([^"]+)"/', $html, $found));
        $texts = json_decode(html_entity_decode($found[1], ENT_QUOTES), true);
        $this->assertSame(['downloaded', 'copied_title', 'copied', 'attach_title', 'attach', 'open', 'no_app', 'loading', 'failed', 'again'], array_keys($texts));
    }

    /** What the buttons send and save: the photo itself, as a type the device's share list takes. */
    #[DataProvider('readers')]
    public function test_the_reader_gets_the_photo_itself_from_the_link_the_buttons_use(string $who): void
    {
        $trip = $this->createByDriver();
        $this->actingAs($this->reader($who), 'web');

        $url = $this->getJson("/api/v1/trips/{$trip->id}")->assertOk()->json('data.files.live-photo');
        $this->assertContains($this->get($url)->assertOk()->headers->get('Content-Type'), ['image/jpeg', 'image/png']);
    }

    /** ج18: a contractor's user opens none of a trip's files. */
    public function test_the_contractors_user_has_no_photo_to_send_or_save(): void
    {
        $contractor = Contractor::factory()->create();
        $trip = $this->createByDriver();
        Driver::whereKey($this->driver->id)->update(['contractor_id' => $contractor->id]);

        $this->actingAs(User::factory()->contractorUser($contractor)->create(), 'web')
            ->get("/app/contractor-trip/view/{$trip->id}")->assertOk()->assertDontSee('trip-share', false)->assertDontSee('trip-download-button', false);
    }

    private function reader(string $who): User
    {
        return $who === 'driver' ? $this->driver->user : $this->{$who};
    }
}
