<?php

namespace App\Domain\Trips\Documents;

use App\Models\Trip;
use App\Support\ArabicText;

/**
 * A trip's documents in ONE PDF: which of them print and from what data; TripDocumentPainter draws them, in the order
 * asked, each on its own page. The documents are English (FRD: "جميع الملفات باللغة الانجليزية") with Arabic wherever it
 * was typed into the data.
 */
final class TripDocumentRenderer
{
    /**
     * @param  list<string>  $kinds  TripDocuments kinds, in page order
     * @param  bool  $forReport  the sustainability report's copy: the receipt photo scaled down (TripDocumentData::forReport)
     * @param  bool  $preview  the layout preview: no numbers, names, signatures or stamps (TripDocumentData::forPreview)
     */
    public static function pdf(Trip $trip, array $kinds, bool $forReport = false, bool $preview = false): string
    {
        return TripDocumentPainter::render([self::pages($trip, $kinds, $forReport, $preview)]);
    }

    /**
     * One trip's pages: its data and the kinds that will actually print (a recycle receipt without an
     * uploaded image is left out — د10 (3)).
     *
     * @param  list<string>  $kinds
     * @return array{doc: array<string, mixed>, kinds: list<string>}
     */
    public static function pages(Trip $trip, array $kinds, bool $forReport = false, bool $preview = false): array
    {
        $doc = match (true) {
            $preview => TripDocumentData::forPreview($trip),
            $forReport => TripDocumentData::forReport($trip),
            default => TripDocumentData::for($trip),
        };

        $kinds = array_values(array_filter($kinds, fn (string $kind) => match ($kind) {
            TripDocuments::RECYCLE_RECEIPT => $doc['receipt']['image'] !== null,
            default => true,
        }));

        return ['doc' => $doc, 'kinds' => $kinds];
    }

    /** Text for a cell: Arabic shaped and ordered, everything escaped by the caller (Blade {{ }}). */
    public static function text(?string $value): string
    {
        return ArabicText::forPdf($value ?? '');
    }

    /**
     * The size (points) a receipt photo is drawn at: the image scaled down — never up — to fit the
     * configured box, keeping its proportions.
     *
     * @param  array{width: int, height: int}  $image
     * @return array{width: int, height: int}
     */
    public static function fit(array $image): array
    {
        $box = config('trip_documents.receipt_box');
        $scale = min(1, $box['width'] / max(1, $image['width']), $box['height'] / max(1, $image['height']));

        return ['width' => (int) floor($image['width'] * $scale), 'height' => (int) floor($image['height'] * $scale)];
    }
}
