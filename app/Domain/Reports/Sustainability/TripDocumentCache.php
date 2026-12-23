<?php

namespace App\Domain\Reports\Sustainability;

use App\Domain\Trips\Documents\TripDocumentData;
use App\Domain\Trips\Documents\TripDocumentNumber;
use App\Domain\Trips\Documents\TripDocumentRenderer;
use App\Domain\Trips\Documents\TripDocuments;
use App\Domain\Trips\Support\TripFiles;
use App\Models\Trip;
use Illuminate\Support\Facades\Storage;

/**
 * The sustainability report's copy of each trip's documents (8.5), stored once and reused by every report that
 * includes the trip — a month is ~3,000 trips and DomPDF takes ~0.65 s a trip, so rendering them for each report
 * would make every monthly report half an hour of work.
 *
 * A stored copy is only used while it is still the trip's documents (د3: the documents are the trip's CURRENT data):
 * its name carries TripDocumentData::fingerprint() — everything the documents print, the lists of services and
 * capacities included — plus the design's own hash, so editing the trip, adding a sub-service or changing the
 * design makes a new copy, and the old one is deleted. Kept on the private disk under the tenant and the trip.
 *
 * A trip's copy is rendered when it completes (WarmTripDocuments, in the background) and otherwise when a report
 * first needs it.
 */
final class TripDocumentCache
{
    public const DIR = 'trip-document-cache';

    /** The documents a report may include, in the order they print under a letter (د10). */
    public const KINDS = [TripDocuments::DELIVERY_NOTE, TripDocuments::WASTE_MANIFEST, TripDocuments::RECYCLE_RECEIPT];

    private static ?string $templates = null;

    /**
     * The local path of the trip's documents of these kinds (those the trip has), rendering them if no current copy
     * is stored; null if the trip has none of them (e.g. only a receipt was asked and the trip has no photo).
     *
     * @param  list<string>  $kinds
     */
    public static function path(Trip $trip, array $kinds): ?string
    {
        $kinds = self::kindsFor($trip, $kinds);

        if ($kinds === []) {
            return null;
        }

        // The number is printed on the documents, so it is part of what the copy is checked against: reserve it first.
        TripDocumentNumber::reserve($trip);

        $disk = Storage::disk(TripFiles::DISK);
        $dir = self::DIR.'/'.$trip->tenant_id.'/'.$trip->id;
        $slug = implode('-', array_map(fn (string $k) => substr(md5($k), 0, 4), $kinds)).'__'; // "__" ends the choice of kinds
        $name = "{$dir}/{$slug}".sha1(TripDocumentData::fingerprint($trip).'|'.self::templates()).'.pdf';

        if (! $disk->exists($name)) {
            $disk->put($name, TripDocumentRenderer::pdf($trip, $kinds, forReport: true));

            foreach ($disk->files($dir) as $old) {
                if ($old !== $name && str_starts_with(basename($old), $slug)) {
                    $disk->delete($old);
                }
            }
        }

        return $disk->path($name);
    }

    /**
     * The asked kinds this trip has, in print order: a supplying trip has no waste manifest (TripDocuments::available)
     * and a trip without a receipt photo no receipt page.
     *
     * @param  list<string>  $kinds
     * @return list<string>
     */
    public static function kindsFor(Trip $trip, array $kinds): array
    {
        $has = TripDocuments::available($trip);

        return array_values(array_filter(self::KINDS, fn (string $kind) => in_array($kind, $kinds, true) && match ($kind) {
            TripDocuments::RECYCLE_RECEIPT => $trip->recycle_receipt_path !== null,
            default => in_array($kind, $has, true),
        }));
    }

    /** Removes every stored copy of the trip (a cancelled trip has no documents). */
    public static function forget(Trip $trip): void
    {
        Storage::disk(TripFiles::DISK)->deleteDirectory(self::DIR.'/'.$trip->tenant_id.'/'.$trip->id);
    }

    /** A hash of what draws the documents: their design, pictures, font and fixed texts — a deploy that changes them renews every copy. */
    private static function templates(): string
    {
        if (self::$templates === null) {
            $files = [
                app_path('Domain/Trips/Documents/TripDocumentPainter.php'),
                app_path('Support/Pdf/InkPicture.php'),
                ...glob(resource_path('images/trip-documents/*')),
                ...glob(resource_path('fonts/cairo/*.ttf')),
            ];
            sort($files);

            self::$templates = sha1(implode('|', array_map(fn ($f) => md5_file($f), $files)).serialize(config('trip_documents')));
        }

        return self::$templates;
    }
}
