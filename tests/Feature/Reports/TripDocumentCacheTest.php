<?php

namespace Tests\Feature\Reports;

use App\Domain\Reports\Sustainability\Jobs\WarmTripDocuments;
use App\Domain\Reports\Sustainability\TripDocumentCache;
use App\Domain\Trips\Documents\TripDocumentRenderer;
use App\Domain\Trips\Documents\TripDocuments;
use App\Domain\Trips\Support\TripFiles;
use App\Models\MainService;
use App\Models\SubService;
use App\Models\Trip;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Trips\TripTestCase;

/**
 * Part 8.5 — the report's stored copy of each trip's documents: reused while it is still the trip's documents (د3:
 * the documents are the trip's current data), renewed when anything they print changes, removed when the trip is
 * cancelled, and rendered in the background as soon as a trip completes.
 */
class TripDocumentCacheTest extends TripTestCase
{
    private function trip(array $overrides = []): Trip
    {
        return Trip::factory()->forProject($this->project)->create(array_merge([
            'status' => Trip::STATUS_COMPLETED,
            'main_service_id' => $this->service->id,
            'sub_service_id' => $this->sub->id,
            'quantity_ton' => 3,
            'trip_at' => '2026-11-03 09:00:00',
        ], $overrides));
    }

    private function files(Trip $trip): array
    {
        return Storage::disk(TripFiles::DISK)->files(TripDocumentCache::DIR.'/'.$trip->tenant_id.'/'.$trip->id);
    }

    public function test_the_same_trip_is_rendered_once(): void
    {
        $trip = $this->trip();

        $first = TripDocumentCache::path($trip, TripDocumentCache::KINDS);
        $this->assertFileExists($first);
        $this->assertStringStartsWith('%PDF', file_get_contents($first));
        $this->assertNotNull($trip->fresh()->document_number, 'the number is reserved before the documents are drawn');

        touch($first, 1_000_000);
        $this->assertSame($first, TripDocumentCache::path($trip->fresh(), TripDocumentCache::KINDS));
        $this->assertSame(1_000_000, filemtime($first), 'not drawn again');
        $this->assertCount(1, $this->files($trip));
    }

    public function test_a_change_to_what_the_documents_print_renews_the_copy(): void
    {
        $trip = $this->trip();
        $before = TripDocumentCache::path($trip, TripDocumentCache::KINDS);

        // The quantity in tonnes isn't printed (the documents list capacities): editing it keeps the copy.
        $trip->forceFill(['quantity_ton' => 9])->save();
        $this->assertSame($before, TripDocumentCache::path($trip->fresh(), TripDocumentCache::KINDS));

        // The date is printed.
        $trip->forceFill(['trip_at' => '2026-11-04 09:00:00'])->save();
        $edited = TripDocumentCache::path($trip->fresh(), TripDocumentCache::KINDS);
        $this->assertNotSame($before, $edited);
        $this->assertFileDoesNotExist($before, 'the old copy is removed');

        // A new sub-service changes the lists every document prints (د8).
        SubService::factory()->forService($this->service)->create(['name' => 'Brand new stream']);
        $this->assertNotSame($edited, TripDocumentCache::path($trip->fresh(), TripDocumentCache::KINDS));
        $this->assertCount(1, $this->files($trip));
    }

    public function test_each_choice_of_documents_has_its_own_copy(): void
    {
        $trip = $this->trip();

        $all = TripDocumentCache::path($trip, TripDocumentCache::KINDS);
        $dn = TripDocumentCache::path($trip, [TripDocuments::DELIVERY_NOTE]);

        $this->assertNotSame($all, $dn);
        $this->assertFileExists($all);
        $this->assertCount(2, $this->files($trip));
    }

    public function test_only_the_documents_the_trip_has(): void
    {
        $water = MainService::factory()->supplying()->create();
        $supply = $this->trip(['main_service_id' => $water->id, 'sub_service_id' => SubService::factory()->forService($water)->create(['asset_type' => 'tank'])->id]);
        $noPhoto = $this->trip();

        $this->assertSame([TripDocuments::DELIVERY_NOTE], TripDocumentCache::kindsFor($supply, TripDocumentCache::KINDS), 'a supply trip has no manifest');
        $this->assertSame([TripDocuments::DELIVERY_NOTE, TripDocuments::WASTE_MANIFEST], TripDocumentCache::kindsFor($noPhoto, TripDocumentCache::KINDS));
        $this->assertNull(TripDocumentCache::path($noPhoto, [TripDocuments::RECYCLE_RECEIPT]), 'asked for the receipt only, and there is none');
    }

    public function test_the_report_copy_scales_a_big_receipt_photo_down_and_the_document_keeps_it(): void
    {
        $image = imagecreatetruecolor(3200, 2400);
        imagefill($image, 0, 0, imagecolorallocate($image, 200, 210, 220));
        ob_start();
        imagejpeg($image, null, 90);
        Storage::disk(TripFiles::DISK)->put('trips/receipt.jpg', ob_get_clean());

        $trip = $this->trip(['recycle_receipt_path' => 'trips/receipt.jpg']);
        $kinds = [TripDocuments::RECYCLE_RECEIPT];

        $this->assertStringContainsString('/Width 1600', file_get_contents(TripDocumentCache::path($trip, $kinds)));
        $this->assertStringContainsString('/Width 3200', TripDocumentRenderer::pdf($trip, $kinds), 'opened on its own, the photo is as uploaded');
    }

    public function test_a_completed_trip_is_warmed_in_the_background_and_a_cancelled_one_forgotten(): void
    {
        config(['reports.warm_documents' => true]);
        Queue::fake([WarmTripDocuments::class]);

        $trip = $this->finalApprove($this->clientApprove($this->createAwaiting()));
        Queue::assertPushed(WarmTripDocuments::class, fn ($job) => $job->tripId === $trip->id && $job->tenantId === $this->tenant->id);

        (new WarmTripDocuments($this->tenant->id, $trip->id))->handle();
        $this->assertCount(1, $this->files($trip));

        $this->cancel($trip->fresh());
        $this->assertSame([], $this->files($trip), 'a cancelled trip has no documents');
    }

    public function test_nothing_is_queued_when_warming_is_off(): void
    {
        config(['reports.warm_documents' => false]);
        Queue::fake([WarmTripDocuments::class]);

        $this->finalApprove($this->clientApprove($this->createAwaiting()));

        Queue::assertNothingPushed();
    }
}
