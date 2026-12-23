<?php

namespace App\Domain\Trips\Documents;

use App\Support\ArabicText;
use App\Support\Pdf\Code128;
use App\Support\Pdf\InkPicture;
use Dompdf\Canvas;
use Dompdf\Dompdf;
use Dompdf\Options;

/**
 * Draws a trip's documents in the client's own design (his two templates of 2026-12-22), each document on ONE page.
 *
 * Drawn straight onto the PDF canvas, like PdfTableWriter, not from HTML: DomPDF has none of what the design is made of
 * (grid, flex, vertical text, a clipped rounded card), and only a drawing whose height is known before it is drawn can be
 * made to fit. Everything is laid out in the design's own CSS pixels; `$unit` is how many points one of them takes.
 *
 * One page (the client's "ratio"): the document is first laid out without drawing. If it is taller than the page it is
 * tried smaller, and the lists of services in more sub-columns, until it fits — the card always keeps the page's width.
 * The lists are printed whole (decision د8, no cap), so with hundreds of services even the smallest readable size
 * (MIN_UNIT) is not enough: only then do the remaining rows go on "continued" pages.
 *
 * Text is printed in Cairo (the design's font; resources/fonts/cairo), Arabic included, and anything Cairo has no glyph
 * for in DejaVu Sans. Colours and sizes below are the template's.
 */
final class TripDocumentPainter
{
    /** The card's width on the page and the page's margins, in points (A4 is 595.28 × 841.89). */
    private const CARD = 551.28;

    private const LEFT = 22.0;

    private const TOP = 20.0;

    /** The card's lowest point: under it the sustainability report writes "Page n of N". */
    private const BOTTOM = 819.0;

    /** Points per design pixel when nothing has to shrink: the card's width over the template's (794 and 850 px). */
    private const UNIT = 0.69;

    /** The smallest: a list item is then 5.2 pt. */
    private const MIN_UNIT = 0.52;

    private const MAX_TRACKS = 8;

    private const NAVY = '#1e293b';

    private const ORANGE = '#f97316';

    private const FAINT = '#9a9fa7'; // white at 55% over the navy bar

    private const LINE = '#e2e8f0';

    private const EDGE = '#cbd5e1';

    private const PALE = '#f8fafc';

    private const REGULAR = 'Cairo-Regular';

    private const BOLD = 'Cairo-Bold';

    private const HEAVY = 'Cairo-ExtraBold';

    private Dompdf $dompdf;

    private Canvas $canvas;

    private float $unit = self::UNIT;

    /** 1 = the design's roomy rows, 0 = tight ones: the first thing given up on a full page. */
    private float $air = 0;

    /** Laying out only: nothing is drawn. */
    private bool $dry = false;

    /** The card's width in design pixels at the current unit. */
    private float $w = 0;

    private bool $firstPage = true;

    /** A label was shortened with "…" in the last layout. */
    private bool $cut = false;

    /** @var list<string> images written for DomPDF to read */
    private array $files = [];

    /** @var array<string, array{0: string, 1: string}> */
    private array $shaped = [];

    /** @var array<string, float> widths at 100 pt */
    private array $widths = [];

    /** @var array<string, list<string>> */
    private array $wrapped = [];

    /** @var array<int, true>|null the characters Cairo has */
    private static ?array $glyphs = null;

    /**
     * @param  list<array{doc: array<string, mixed>, kinds: list<string>}>  $pages  TripDocumentRenderer::pages(), one per trip
     */
    public static function render(array $pages): string
    {
        return (new self)->build($pages);
    }

    private function build(array $pages): string
    {
        $cache = storage_path('framework/cache/pdf-fonts');
        if (! is_dir($cache)) {
            @mkdir($cache, 0775, true);
        }

        $options = new Options;
        $options->set('enable_font_subsetting', true);
        $options->setFontHeightRatio(1.0); // so get_font_height() is the very height text() adds to its y
        if (is_dir($cache)) {
            $options->setFontCache($cache);
        }

        $this->dompdf = new Dompdf($options);
        $this->dompdf->setPaper('a4');
        $this->canvas = $this->dompdf->getCanvas();

        try {
            foreach ($pages as $page) {
                foreach ($page['kinds'] as $kind) {
                    $kind === TripDocuments::RECYCLE_RECEIPT
                        ? $this->receipt($page['doc'])
                        : $this->document($page['doc'], $kind);
                }
            }

            return $this->dompdf->output();
        } finally {
            array_map(fn (string $file) => @unlink($file), $this->files);
        }
    }

    // ------------------------------------------------------------------ fitting a document to its page

    /** The delivery note or the waste manifest: the largest layout that fits one page, then drawn. */
    private function document(array $doc, string $kind): void
    {
        $columns = $kind === TripDocuments::DELIVERY_NOTE
            ? [
                ['Non-Hazardous waste', $doc['services']['non_hazardous']],
                ['Hazardous waste', $doc['services']['hazardous']],
                ['Supplying water', $doc['services']['supplying']],
                ['Quantity', $doc['capacities']],
            ]
            : [
                ['Non-Hazardous', $doc['services']['non_hazardous']],
                ['Hazardous', $doc['services']['hazardous']],
                ['Quantity', $doc['capacities']],
                ['Skip Color Code', $doc['colors']],
            ];

        $body = fn (array $grid, ?int $rows = null, ?int $remarks = null) => $kind === TripDocuments::DELIVERY_NOTE
            ? $this->deliveryNote($doc, $grid, $rows, $remarks)
            : $this->manifest($doc, $grid, $rows);

        // Whole labels first; a layout that has to shorten one only if no other fits.
        foreach ([false, true] as $mayCut) {
            foreach (self::candidates() as [$unit, $tracks, $air]) {
                $this->scale($unit, $air);
                $this->cut = false;
                $grid = $this->grid($columns, $tracks, $kind);

                if (($mayCut || ! $this->cut) && $this->measure(fn () => $body($grid)) <= $this->room()) {
                    $this->card(fn () => $body($grid));

                    return;
                }
            }
        }

        $this->paged($doc, $kind, $columns, $body);
    }

    /** @return list<array{0: float, 1: int, 2: float}> [unit, sub-columns, air], the best looking first */
    private static function candidates(): array
    {
        static $out = null;

        if ($out === null) {
            $at = fn (float $factor) => max(self::MIN_UNIT, self::UNIT * $factor);
            $out = [[$at(1), 4, 1.0], [$at(1), 4, .5], [$at(1), 4, 0.0], [$at(.95), 4, 0.0], [$at(.9), 4, 0.0]];

            foreach ([.95, .9, .85, .8, .75] as $factor) {
                foreach (range(4, self::MAX_TRACKS) as $tracks) {
                    $out[] = [$at($factor), $tracks, 0.0];
                }
            }
        }

        return $out;
    }

    /** Lists (or remarks) longer than a page at the smallest size: what fits, then "continued" pages. */
    private function paged(array $doc, string $kind, array $columns, \Closure $body): void
    {
        $this->scale(self::MIN_UNIT);
        $grid = $this->grid($columns, self::MAX_TRACKS, $kind);
        $total = count($grid['heights']);
        $note = $kind === TripDocuments::DELIVERY_NOTE;
        $lines = $note ? count($this->remarkLines($doc)) : 0;

        // The remarks first give way down to a few lines, then the rows down to what is left.
        $remarks = $lines;
        while ($remarks > 6 && $this->measure(fn () => $body($grid, min($total, 12), $remarks)) > $this->room()) {
            $remarks--;
        }
        $rows = $total;
        while ($rows > 1 && $this->measure(fn () => $body($grid, $rows, $remarks)) > $this->room()) {
            $rows--;
        }

        $this->card(fn () => $body($grid, $rows, $remarks));

        while ($rows < $total) {
            $from = $rows;
            $next = function (int $to) use ($doc, $kind, $grid, $from, $note) {
                $y = $this->topBar($doc, $kind);
                $y = $this->listTitle($y, ($note ? 'Type of Service' : 'Type of Waste Collected').' (continued)', $note);
                $y = $this->rows($grid, $y, $from, $to, $note, $this->w);

                return $this->footer($y, $note);
            };
            $rows = $total;
            while ($rows > $from + 1 && $this->measure(fn () => $next($rows)) > $this->room()) {
                $rows--;
            }
            $this->card(fn () => $next($rows));
        }

        while ($remarks < $lines) {
            $from = $remarks;
            $next = function (int $to) use ($doc, $kind, $from) {
                return $this->footer($this->remarksBlock($doc, $this->topBar($doc, $kind), $from, $to), true);
            };
            $remarks = $lines;
            while ($remarks > $from + 1 && $this->measure(fn () => $next($remarks)) > $this->room()) {
                $remarks--;
            }
            $this->card(fn () => $next($remarks));
        }
    }

    private function scale(float $unit, float $air = 0): void
    {
        $this->unit = $unit;
        $this->air = $air;
        $this->w = self::CARD / $unit;
    }

    /** The page's height in design pixels at the current unit. */
    private function room(): float
    {
        return (self::BOTTOM - self::TOP) / $this->unit;
    }

    private function measure(\Closure $body): float
    {
        $this->dry = true;

        try {
            return $body();
        } finally {
            $this->dry = false;
        }
    }

    /** A new page with the rounded card, its watermark and what `$body` draws in it. */
    private function card(\Closure $body): void
    {
        $height = $this->measure($body);

        if (! $this->firstPage) {
            $this->canvas->new_page();
        }
        $this->firstPage = false;

        // Two rounded shapes, the edge's colour then white: the card's 1.5 px border.
        foreach ([[0, self::EDGE, 10], [1.5, '#ffffff', 8.5]] as [$inset, $color, $radius]) {
            $this->canvas->save();
            $r = $radius * $this->unit;
            $this->canvas->clipping_roundrectangle(self::LEFT + $inset * $this->unit, self::TOP + $inset * $this->unit, ($this->w - 2 * $inset) * $this->unit, ($height - 2 * $inset) * $this->unit, $r, $r, $r, $r);
            $this->fill(0, 0, $this->w, $height, $color);

            if ($inset > 0) {
                $side = min(520, .7 * $this->w, .8 * $height);
                $this->picture(self::asset('watermark.png'), ($this->w - $side) / 2, ($height - $side) / 2, $side, $side);
                $body();
            }

            $this->canvas->clipping_end();
            $this->canvas->restore();
        }
    }

    // ------------------------------------------------------------------ the three documents

    /** «سند التسليم»: proof the trip was served, signed by GCM's (the hauler's) and the client's representatives (د5, د6). */
    private function deliveryNote(array $doc, array $grid, ?int $rows, ?int $remarkLines): float
    {
        $y = $this->topBar($doc, TripDocuments::DELIVERY_NOTE);
        $y = $this->meta($y, 3, [
            ['Contractor Name', $doc['company']],
            ['Project Name', $doc['project']],
            ['Date', $doc['date']],
            ['Driver Name', $doc['driver']],
            ['Vehicle Number', $doc['vehicle']],
            ['Waste Manifest No.', $doc['waste_manifest_number'], self::ORANGE],
        ]);
        $y = $this->listTitle($y, 'Type of Service', true);

        // The remarks stand in the table's last column, as designed; a long text gets the card's whole width under it.
        $width = $this->remarksWidth();
        $lines = $this->remarkLines($doc, $width);
        $head = 24;
        $listed = array_sum(array_slice($grid['heights'], 0, $rows ?? count($grid['heights'])));
        $needs = count($lines) * 14 + 14;
        $below = $needs > max($listed, 120);
        $end = $this->rows($grid, $y, 0, $rows ?? count($grid['heights']), true, $this->w - $width);
        $end = max($end, $y + $head + ($below ? 30 : max(30, $needs)));
        $x = $this->w - $width;

        $this->headCell($x, $y, $width, $head, 'Remarks');
        $this->box($x, $y + $head, $width, $end - $y - $head, '#e0e7ff', 1);
        $this->lines($below ? [$this->shape('See below', self::REGULAR)] : $lines, $x + 8, $y + $head + 7, $width - 16, 14, 10);
        $y = $end;

        if ($below) {
            $y = $this->remarksBlock($doc, $y, 0, $remarkLines);
        }

        // Signatures.
        $half = $this->w / 2;
        $this->rule(0, $y, $this->w, $y, self::LINE, 1.5);
        foreach ([['Hauler Representative', $doc['gcm']], ['Contractor Representative', $doc['client']]] as $i => [$role, $person]) {
            $this->signature($person, $i * $half + 20, $y + 8, $half - 40, 78, true);
            $this->text($this->one($person['name'], self::BOLD, 10, $half - 40), $i * $half + 20, $y + 90, 16, 10, '#000000', 'center', $half - 40);
            $this->rule($i * $half + 20, $y + 109, ($i + 1) * $half - 20, $y + 109, self::NAVY, 1.5);
            $this->text($this->shape(mb_strtoupper($role), self::BOLD), $i * $half + 20, $y + 112, 15, 8.5, self::NAVY, 'center', $half - 40, 1);
        }
        $this->rule($half, $y, $half, $y + 134, self::LINE, 1);

        return $this->footer($y + 134, true);
    }

    /**
     * «بيان النفايات (المنافست)»: the client as generator; GCM as transporter, represented by the trip's driver over GCM's
     * signature and stamp; the facility as receiver, whose discrepancy and sign boxes stay empty to be filled by hand —
     * all as in the client's template (confirmed 2026-12-23).
     */
    private function manifest(array $doc, array $grid, ?int $rows): float
    {
        $y = $this->topBar($doc, TripDocuments::WASTE_MANIFEST);
        $y = $this->meta($y, 2, [['Generator Name', $doc['company']], ['Project Name', $doc['project']], ['Waste Removal Date', $doc['date']]]);
        $y = $this->listTitle($y, 'Type of Waste Collected', false);
        $y = $this->rows($grid, $y, 0, $rows ?? count($grid['heights']), false, $this->w);

        $y = $this->party($y, 'Generator', function (float $x, float $y) use ($doc) {
            $y = $this->certification($x, $y);
            $y = $this->fields($x, $y, $this->w - $x, [['Authorized Representative', $doc['client']['name']]]);

            return $this->signRow($x, $y, $doc['client']);
        });

        $y = $this->party($y, 'Transporter', function (float $x, float $y) use ($doc) {
            $width = $this->w - $x;
            $y = $this->fields($x, $y, $width, [['Waste Transporter – Representative', $doc['driver']]]);
            $y = $this->fields($x, $y, $width, [['Tel. No.', $doc['driver_phone']]]);
            $y = $this->fields($x, $y, $width, [['Company Name', config('trip_documents.company_name')]]);
            $y = $this->fields($x, $y, $width, [['Vehicle No.', $doc['vehicle']], ['Permit No.', $doc['permit']]]);
            $y = $this->fields($x, $y, $width, [['Date', $doc['date']]]);

            return $this->signRow($x, $y, $doc['gcm']);
        });

        $y = $this->party($y, 'Receiver', function (float $x, float $y) use ($doc) {
            $top = $y;
            $half = ($this->w - $x) / 2;
            $this->fill($x, $y, $this->w - $x, 26, self::PALE);
            $this->text($this->shape('Discrepancy Indication Space', self::BOLD), $x + 12, $y, 26, 10);
            $this->text($this->shape('Waste Receiving Facility - Representative', self::BOLD), $x + $half + 12, $y, 26, 10);
            $y += 26;
            $this->rule($x, $y, $this->w, $y, self::EDGE, 1.5);

            foreach ([['Facility Owner / Operator', $doc['facility']], ['Designation', null], ['Facility Name', $doc['facility']], ['Date', $doc['date']]] as $field) {
                $y = $this->fields($x + $half, $y, $half, [$field], 150);
            }
            $this->fill($x + $half, $y, 150, 44, self::PALE);
            $this->text($this->shape('Sign / Stamp', self::BOLD), $x + $half + 12, $y, 44, 10);
            $this->rule($x + $half + 150, $y, $x + $half + 150, $y + 44, self::EDGE, 1.5);
            $this->rule($x + $half, $top, $x + $half, $y + 44, self::EDGE, 1.5);

            return $y + 44;
        });

        return $this->footer($y, false);
    }

    /** «إيصال التدوير»: the photo uploaded with the trip, on a page of its own with the number staff typed (د1, د10). */
    private function receipt(array $doc): void
    {
        $this->scale(self::UNIT, 1);
        $image = $doc['receipt']['image'];

        $this->card(function () use ($doc, $image) {
            $y = $this->topBar($doc, TripDocuments::RECYCLE_RECEIPT);
            $y = $this->meta($y, 2, [
                ['Contractor Name', $doc['company']],
                ['Project Name', $doc['project']],
                ['Facility Name', $doc['facility']],
                ['Date', $doc['date']],
            ]);
            [$width, $height] = array_values(TripDocumentRenderer::fit($image));
            $width /= $this->unit;
            $height /= $this->unit;

            if (! $this->dry) {
                $this->picture($this->file($image['src']), ($this->w - $width) / 2, $y + 14, $width, $height);
            }

            return $this->footer($y + $height + 28, false);
        });
    }

    // ------------------------------------------------------------------ the design's parts (each returns its lower edge)

    private function topBar(array $doc, string $kind): float
    {
        [$type, $number] = match ($kind) {
            TripDocuments::DELIVERY_NOTE => ['Service Delivery Note', $doc['delivery_note_number']],
            TripDocuments::WASTE_MANIFEST => ['Waste Management Manifest', $doc['waste_manifest_number']],
            TripDocuments::RECYCLE_RECEIPT => ['Recycle Receipt', $doc['receipt']['number']],
        };
        $preview = ! empty($doc['preview']);

        $this->fill(0, 0, $this->w, 64, self::NAVY);
        $this->picture(self::asset('logo.png'), 18, 13, 38, 38);
        $this->text($this->shape(config('trip_documents.brand.name'), self::HEAVY), 66, 14, 20, 13, '#ffffff', spacing: .5);
        $this->text($this->shape(mb_strtoupper(config('trip_documents.brand.sub')), self::BOLD), 66, 34, 13, 8, self::FAINT, spacing: 2);

        $title = $this->shape(mb_strtoupper($type), self::HEAVY);
        // A preview (trip not completed yet) has no number, names, signatures or stamps — and says so.
        $big = $preview ? 11 : 18;
        $value = $this->one($preview ? 'PREVIEW ONLY — not final document' : (string) $number, self::HEAVY, $big, 330);
        $spacing = $preview ? .3 : 1;
        $right = $this->w - 18;
        $this->text($title, $right - 330, 12, 14, 9, self::FAINT, 'right', 330, 2);
        $this->text($value, $right - 330, 27, 25, $big, self::ORANGE, 'right', 330, $spacing);

        if ($kind === TripDocuments::DELIVERY_NOTE && $doc['trip_code'] !== null) {
            $wide = max($this->width($title, 9, 2), $this->width($value, $big, $spacing));
            $this->barcode($doc['trip_code'], $right - $wide - 16, 11, 42);
        }

        return 64;
    }

    /** The trip's number as a barcode in a white box whose right edge is `$right`. */
    private function barcode(string $code, float $right, float $y, float $height): void
    {
        $bars = Code128::widths($code);
        $modules = array_sum($bars);
        $module = max(1.0, 124 / $modules) * self::UNIT / $this->unit; // the bars keep their printed size on a shrunk page
        $width = $modules * $module + 20 * $module; // the quiet zone a scanner needs: 10 modules a side
        $x = $right - $width;

        $this->fill($x, $y, $width, $height, '#ffffff');
        $at = $x + 10 * $module;
        foreach ($bars as $i => $bar) {
            if ($i % 2 === 0) {
                $this->fill($at, $y + 5, $bar * $module, 22, '#000000');
            }
            $at += $bar * $module;
        }
        $this->text($this->shape($code, self::BOLD), $x, $y + 28, 12, 8, '#000000', 'center', $width, 1);
    }

    /** Label over value cells, `$columns` a row; a last cell alone in its row takes the whole row. */
    private function meta(float $y, int $columns, array $cells): float
    {
        $width = $this->w / $columns;

        foreach (array_chunk($cells, $columns) as $r => $row) {
            $alone = count($row) === 1;
            $values = array_map(fn (array $c) => $this->wrap((string) ($c[1] ?? '') === '' ? '—' : $c[1], ($alone ? $this->w : $width) - 28, self::HEAVY, 11, 2), $row);
            $height = 26 + 4 * $this->air + max(array_map('count', $values)) * 15;

            if ($r > 0) {
                $this->rule(0, $y, $this->w, $y, self::LINE, 1);
            }
            foreach ($row as $c => $cell) {
                $x = $c * $width;
                $this->text($this->shape(mb_strtoupper($cell[0]), self::BOLD), $x + 14, $y + 7 + 2 * $this->air, 12, 8, spacing: .5);
                $this->lines($values[$c], $x + 14, $y + 20 + 2 * $this->air, $width - 28, 15, 11, $cell[2] ?? '#000000', false);
                if ($c > 0) {
                    $this->rule($x, $y, $x, $y + $height, self::LINE, 1);
                }
            }
            $y += $height;
        }
        $this->rule(0, $y, $this->w, $y, self::LINE, 1.5);

        return $y;
    }

    /** The title over the lists: the note's navy bar, the manifest's pale one with its mark. */
    private function listTitle(float $y, string $title, bool $note): float
    {
        if ($note) {
            $this->fill(0, $y, $this->w, 28, self::NAVY);
            $this->text($this->shape($title, self::HEAVY), 0, $y, 28, 11, '#ffffff', 'center', $this->w, 1);

            return $y + 28;
        }

        $this->fill(0, $y, $this->w, 25, self::PALE);
        $this->fill(14, $y + 6.5, 3, 12, self::NAVY);
        $this->text($this->shape(mb_strtoupper($title), self::HEAVY), 23, $y, 25, 8.5, spacing: 1.5);
        $this->rule(0, $y + 25, $this->w, $y + 25, self::LINE, 1.5);

        return $y + 25;
    }

    /**
     * The lists arranged for the current unit: `$tracks` sub-columns shared out so the longest list gets the most, each
     * list running down its sub-columns, every label wrapped to its cell (3 lines at most) and every row's height.
     *
     * @return array{columns: list<array>, tracks: list<int>, heights: list<float>}
     */
    private function grid(array $columns, int $tracks, string $kind): array
    {
        $note = $kind === TripDocuments::DELIVERY_NOTE;
        $counts = array_map(fn (array $c) => count($c[1]), $columns);
        $shares = array_fill(0, count($columns), 1);

        for ($spare = $tracks - count($columns); $spare > 0; $spare--) {
            $rows = array_map(fn (int $n, int $k) => $n / $k, $counts, $shares);
            $shares[array_search(max($rows), $rows, true)]++;
        }

        $track = ($this->w - ($note ? $this->remarksWidth() : 0)) / $tracks;
        $heights = [];
        $out = [];

        foreach ($columns as $c => [$title, $items]) {
            $perTrack = max(1, (int) ceil(count($items) / $shares[$c]));
            $cells = [];

            foreach ($items as $i => $item) {
                $lines = $this->wrap($item['label'], $track - 36, $item['checked'] ? self::HEAVY : self::REGULAR, 10, 3, true);
                $row = $i % $perTrack;
                $cells[intdiv($i, $perTrack)][$row] = $item + ['lines' => $lines];
                $heights[$row] = max($heights[$row] ?? 0, count($lines) * 13 + ($note ? 5 : 4) + 5 * $this->air);
            }
            $out[] = ['title' => $title, 'cells' => $cells];
        }
        ksort($heights);

        return ['columns' => $out, 'tracks' => $shares, 'heights' => array_values($heights)];
    }

    /** Rows `$from`…`$to` of the lists under their headings, over `$width` design pixels. */
    private function rows(array $grid, float $y, int $from, int $to, bool $note, float $width): float
    {
        $track = $width / array_sum($grid['tracks']);
        $head = $note ? 24 : 34;
        $top = $y;
        $heights = array_slice($grid['heights'], $from, $to - $from);
        $end = $y + $head + array_sum($heights) + ($note ? 0 : 8);

        if ($this->dry) {
            return $end;
        }

        $x = 0;
        foreach ($grid['columns'] as $c => $column) {
            $span = $grid['tracks'][$c] * $track;

            if ($note) {
                $this->headCell($x, $y, $span, $head, $column['title']);
            } else {
                $this->text($this->shape(mb_strtoupper($column['title']), self::HEAVY), $x + 12, $y + 8, 14, 8.5, self::NAVY, spacing: 1);
                $this->rule($x + 12, $y + 27, $x + $span - 12, $y + 27, '#d2d4d8', 2);
                if ($c > 0) {
                    $this->rule($x, $top, $x, $end, self::LINE, 1);
                }
            }

            for ($t = 0; $t < $grid['tracks'][$c]; $t++) {
                $at = $y + $head;

                foreach ($heights as $r => $height) {
                    $item = $column['cells'][$t][$from + $r] ?? null;

                    if ($note) {
                        $this->box($x, $at, 20, $height, '#e0e7ff', 1);
                        $this->box($x + 20, $at, $track - 20, $height, '#e0e7ff', 1);
                    }
                    if ($item !== null) {
                        $this->item($item, $x + ($note ? 4.5 : 12), $at, $height, $note);
                    }
                    $at += $height;
                }
                $x += $track;
            }
        }

        if (! $note) {
            $this->rule(0, $end, $this->w, $end, self::LINE, 1.5);
        }

        return $end;
    }

    /** One check box and its label; the trip's own is filled, ticked and heavy. */
    private function item(array $item, float $x, float $y, float $height, bool $note): void
    {
        $by = $y + ($height - 11) / 2;
        $on = $item['checked'];
        $this->fill($x, $by, 11, 11, $on ? self::NAVY : ($note ? '#c7d2fe' : self::EDGE));

        if ($on) {
            $this->stroke([[$x + 2.4, $by + 5.8], [$x + 4.6, $by + 8.1], [$x + 8.8, $by + 3.1]], '#ffffff', 1.7);
        } else {
            $this->fill($x + 1.5, $by + 1.5, 8, 8, $note ? '#f8f9ff' : self::PALE);
        }

        $x += $note ? 20.5 : 17;
        $this->lines($item['lines'], $x, $y + ($height - count($item['lines']) * 13) / 2, 0, 13, 10, $on ? self::NAVY : '#000000', false);
    }

    private function headCell(float $x, float $y, float $width, float $height, string $title): void
    {
        $this->fill($x, $y, $width, $height, '#f0f4ff');
        $this->box($x, $y, $width, $height, '#c7d2fe', 1);
        $this->text($this->shape(mb_strtoupper($title), self::HEAVY), $x, $y, $height, 9, '#3730a3', 'center', $width, .3);
    }

    private function remarksWidth(): float
    {
        return .2 * $this->w;
    }

    /** The trip's notes, wrapped to `$width` (default: the card's whole width). */
    private function remarkLines(array $doc, ?float $width = null): array
    {
        return $this->wrap((string) $doc['remarks'], ($width ?? $this->w) - ($width === null ? 28 : 16), self::REGULAR, 10);
    }

    private function remarksBlock(array $doc, float $y, int $from, ?int $to): float
    {
        $lines = array_slice($this->remarkLines($doc), $from, $to === null ? null : $to - $from);
        $this->headCell(0, $y, $this->w, 22, $from > 0 ? 'Remarks (continued)' : 'Remarks');
        $this->lines($lines, 14, $y + 28, $this->w - 28, 14, 10);

        return $y + 36 + count($lines) * 14;
    }

    /** One of the manifest's three parties: the name upright at the side, its rows beside it. */
    private function party(float $y, string $name, \Closure $rows): float
    {
        $end = $this->measured(fn () => $rows(25, $y));
        $this->fill(0, $y, 25, $end - $y, self::PALE);
        $this->upright($this->shape(mb_strtoupper($name), self::HEAVY), 13, ($y + $end) / 2, 9, self::NAVY, 2);
        $rows(25, $y);
        $this->rule(25, $y, 25, $end, self::EDGE, 1.5);
        $this->rule(0, $end, $this->w, $end, self::EDGE, 1.5);

        return $end;
    }

    /** measure() inside a layout that may itself be a dry one. */
    private function measured(\Closure $body): float
    {
        $was = $this->dry;
        $this->dry = true;
        $height = $body();
        $this->dry = $was;

        return $height;
    }

    private function certification(float $x, float $y): float
    {
        $title = $this->shape("GENERATOR'S CERTIFICATION:", self::HEAVY);
        $indent = $this->width($title, 9) + 4;
        $room = $this->w - $x - 28;
        // The declaration starts on the title's line and goes on under it.
        $first = $this->wrap(config('trip_documents.generator_certification'), $room - $indent, self::REGULAR, 9)[0];
        $rest = $this->wrap(trim(mb_substr(config('trip_documents.generator_certification'), mb_strlen($first[0]))), $room, self::REGULAR, 9);
        $height = 14 + 14 * (1 + count($rest));

        $this->fill($x, $y, $this->w - $x, $height, '#fefce8');
        $this->text($title, $x + 14, $y + 7, 14, 9);
        $this->text($first, $x + 14 + $indent, $y + 7, 14, 9);
        $this->lines($rest, $x + 14, $y + 21, $room, 14, 9);
        $this->rule($x, $y + $height, $this->w, $y + $height, self::EDGE, 1.5);

        return $y + $height;
    }

    /** A row of label | value pairs sharing `$width`. A missing value prints "—". */
    private function fields(float $x, float $y, float $width, array $pairs, float $label = 200): float
    {
        $share = $width / count($pairs);
        $cells = [];
        foreach ($pairs as $i => [$name, $value]) {
            $labelWidth = $i === 0 ? $label : 110;
            $cells[] = [$x + $i * $share, $labelWidth, $name, $this->wrap($value ?? '—', $share - $labelWidth - 24, self::BOLD, 11, 2)];
        }
        $height = 5 * $this->air + max(26, 11 + 15 * max(array_map(fn (array $c) => count($c[3]), $cells)));

        foreach ($cells as $i => [$cx, $labelWidth, $name, $lines]) {
            $this->fill($cx, $y, $labelWidth, $height, self::PALE);
            $this->text($this->shape($name, self::BOLD), $cx + 12, $y, $height, 10);
            $this->rule($cx + $labelWidth, $y, $cx + $labelWidth, $y + $height, self::EDGE, 1.5);
            $this->lines($lines, $cx + $labelWidth + 12, $y + ($height - 15 * count($lines)) / 2, 0, 15, 11, '#000000', false);
            if ($i > 0) {
                $this->rule($cx, $y, $cx, $y + $height, self::EDGE, 1.5);
            }
        }
        $this->rule($x, $y + $height, $x + $width, $y + $height, self::EDGE, 1.5);

        return $y + $height;
    }

    private function signRow(float $x, float $y, array $person): float
    {
        $height = 70;
        $this->fill($x, $y, 200, $height, self::PALE);
        $this->text($this->shape('Sign / Stamp', self::BOLD), $x + 12, $y, $height, 10);
        $this->rule($x + 200, $y, $x + 200, $y + $height, self::EDGE, 1.5);
        $this->signature($person, $x + 212, $y + 2, $this->w - $x - 224, $height - 4, false);

        return $y + $height;
    }

    /**
     * The representative's signature with the stamp beside it, never over it, both on clean paper (InkPicture) — the
     * product owner's note of 2026-12-23; the client's design lays the stamp over the signature's end. Always inside its
     * own area, so a tall stamp never covers the text above or below it (client note 2026-12-17). "Multiply" lets the
     * page's watermark show through the white.
     */
    private function signature(array $person, float $x, float $y, float $width, float $height, bool $centred): void
    {
        if ($this->dry) {
            return;
        }

        $sign = $this->fitted($person['signature'], 150, min(60, $height));
        $stamp = $this->fitted($person['stamp'], 92, $height);
        $gap = $sign !== null && $stamp !== null ? 12 : 0;
        $total = ($sign[1] ?? 0) + $gap + ($stamp[1] ?? 0);
        $at = $centred ? $x + ($width - $total) / 2 : $x;

        if ($sign !== null) {
            $this->canvas->set_opacity(1, 'Multiply');
            $this->picture($sign[0], $at, $y + ($height - $sign[2]) / 2, $sign[1], $sign[2]);
            $at += $sign[1] + $gap;
        }
        if ($stamp !== null) {
            $this->canvas->set_opacity(.85, 'Multiply');
            $this->picture($stamp[0], $at, $y + ($height - $stamp[2]) / 2, $stamp[1], $stamp[2]);
        }
        $this->canvas->set_opacity(1, 'Normal');
    }

    /** @return array{0: string, 1: float, 2: float}|null the image's file and its size inside the box */
    private function fitted(?string $src, float $width, float $height): ?array
    {
        if ($src === null) {
            return null;
        }
        $file = $this->file($src, ink: true);
        [$w, $h] = getimagesize($file);
        $scale = min($width / $w, $height / $h);

        return [$file, $w * $scale, $h * $scale];
    }

    private function footer(float $y, bool $note): float
    {
        $text = config('trip_documents.footer');
        $height = $note ? 50 : 66;
        // Each language shaped on its own: the English stays first, on the left.
        $binding = [ArabicText::plainIsolated($text['binding'].' · '.ArabicText::forPdf($text['binding_ar'])), self::REGULAR];
        $right = $note
            ? [[$binding, 8]]
            : [[$this->shape($text['issued_by'], self::REGULAR), 8], [$this->shape($text['issued_by_ar'], self::REGULAR), 8], [$binding, 7.5]];

        $this->fill(0, $y, $this->w, $height, self::PALE);
        $this->rule(0, $y, $this->w, $y, self::LINE, 1.5);
        $this->text($this->shape($text['address'], self::REGULAR), 16, $y + $height / 2 - 15, 15, 9);
        $this->text($this->shape($text['contact'], self::REGULAR), 16, $y + $height / 2, 15, 9);

        $at = $y + ($height - 14 - 13 * count($right)) / 2;
        $this->text($this->shape($text['title'], self::BOLD), $this->w - 416, $at, 14, 9, '#000000', 'right', 400);
        foreach ($right as $i => [$line, $size]) {
            $this->text($line, $this->w - 416, $at + 14 + 13 * $i, 13, $size, '#000000', 'right', 400);
        }

        return $y + $height;
    }

    // ------------------------------------------------------------------ text

    /** @return array{0: string, 1: string} the text as the PDF needs it (Arabic joined and ordered) and the font that has it */
    private function shape(string $text, string $font): array
    {
        return $this->shaped[$font.'|'.$text] ??= (function () use ($text, $font) {
            $shaped = ArabicText::forPdf($text);
            $cairo = ArabicText::plainIsolated($shaped);

            foreach (mb_str_split($cairo) as $char) {
                if (! isset(self::glyphs()[mb_ord($char)])) {
                    return [$shaped, $font === self::REGULAR ? 'DejaVuSans' : 'DejaVuSans-Bold'];
                }
            }

            return [$cairo, $font];
        })();
    }

    /** @return array<int, true> */
    private static function glyphs(): array
    {
        if (self::$glyphs === null) {
            preg_match_all('/^U (\d+) ;/m', (string) file_get_contents(resource_path('fonts/cairo/'.self::REGULAR.'.ufm')), $m);
            self::$glyphs = array_fill_keys(array_map('intval', $m[1]), true);
        }

        return self::$glyphs;
    }

    /** One line, shortened with "…" if it is wider than `$room`. */
    private function one(?string $text, string $font, float $size, float $room): array
    {
        return $this->wrap($text === null || $text === '' ? '—' : $text, $room, $font, $size, 1)[0];
    }

    /**
     * The text on as many lines as it needs, at most `$max` (the last then ends with "…"). Wrapped BEFORE it is shaped:
     * shaped Arabic is in visual order and can no longer be broken.
     *
     * @return list<array{0: string, 1: string}>
     */
    private function wrap(string $text, float $room, string $font, float $size, ?int $max = null, bool $isLabel = false): array
    {
        $key = implode('|', [$font, $size, round($room, 1), $max, $text]);

        if (! isset($this->wrapped[$key])) {
            $fits = fn (string $line) => $this->width($this->shape($line, $font), $size) <= $room;
            $lines = [];

            foreach (preg_split('/\R/u', $text) ?: [] as $paragraph) {
                $line = '';

                foreach (preg_split('/\s+/u', trim($paragraph)) ?: [] as $word) {
                    if ($fits(ltrim($line.' '.$word))) {
                        $line = ltrim($line.' '.$word);

                        continue;
                    }
                    if ($line !== '') {
                        $lines[] = $line;
                    }
                    // A word wider than the line is broken where it must.
                    while (! $fits($word) && mb_strlen($word) > 1) {
                        $take = mb_strlen($word) - 1;
                        while ($take > 1 && ! $fits(mb_substr($word, 0, $take))) {
                            $take--;
                        }
                        $lines[] = mb_substr($word, 0, $take);
                        $word = mb_substr($word, $take);
                    }
                    $line = $word;
                }
                if ($line !== '') {
                    $lines[] = $line;
                }
            }

            $short = $max !== null && count($lines) > $max;
            if ($short) {
                $lines = array_slice($lines, 0, $max);
                $last = $lines[$max - 1];
                while (mb_strlen($last) > 1 && ! $fits(rtrim($last).'…')) {
                    $last = mb_substr($last, 0, -1);
                }
                $lines[$max - 1] = rtrim($last).'…';
            }

            $this->wrapped[$key] = ['short' => $short, 'lines' => array_map(fn (string $line) => $this->shape($line, $font), $lines)];
        }

        if ($isLabel && $this->wrapped[$key]['short']) {
            $this->cut = true;
        }

        return $this->wrapped[$key]['lines'];
    }

    /** The width of a shaped text in design pixels. */
    private function width(array $shaped, float $size, float $spacing = 0): float
    {
        [$text, $font] = $shaped;
        $this->widths[$font.'|'.$text] ??= (float) $this->canvas->get_text_width($text, self::font($font), 100);

        return $this->widths[$font.'|'.$text] * $size / 100 + $spacing * mb_strlen($text);
    }

    private static function font(string $name): string
    {
        return str_starts_with($name, 'Cairo') ? resource_path('fonts/cairo/'.$name) : base_path('vendor/dompdf/dompdf/lib/fonts/'.$name);
    }

    /** @param list<array{0: string, 1: string}> $lines Arabic lines are set to the right of `$width` when `$aligned` */
    private function lines(array $lines, float $x, float $y, float $width, float $height, float $size, string $color = '#000000', bool $aligned = true): void
    {
        foreach ($lines as $i => $line) {
            $this->text($line, $x, $y + $i * $height, $height, $size, $color, $aligned && ArabicText::containsArabic($line[0]) ? 'right' : 'left', $width);
        }
    }

    /** One line of text centred in a line box `$height` high. */
    private function text(array $shaped, float $x, float $y, float $height, float $size, string $color = '#000000', string $align = 'left', float $width = 0, float $spacing = 0): void
    {
        if ($this->dry || $shaped[0] === '') {
            return;
        }

        if ($align !== 'left') {
            $free = $width - $this->width($shaped, $size, $spacing) + $spacing;
            $x += $align === 'right' ? $free : $free / 2;
        }

        $font = self::font($shaped[1]);
        $points = $size * $this->unit;
        // DomPDF puts the baseline one font height under the y it is given; the capitals' middle goes to the box's middle.
        $baseline = $this->py($y + $height / 2 + .35 * $size);
        $this->canvas->text($this->px($x), $baseline - $this->canvas->get_font_height($font, $points), $shaped[0], $font, $points, self::rgb($color), 0.0, $spacing * $this->unit);
    }

    /** Text read from bottom to top, centred on a point. */
    private function upright(array $shaped, float $cx, float $cy, float $size, string $color, float $spacing): void
    {
        if ($this->dry) {
            return;
        }
        $font = self::font($shaped[1]);
        $points = $size * $this->unit;
        $start = $this->py($cy + ($this->width($shaped, $size, $spacing) - $spacing) / 2);
        $this->canvas->text($this->px($cx + .35 * $size), $start - $this->canvas->get_font_height($font, $points), $shaped[0], $font, $points, self::rgb($color), 0.0, $spacing * $this->unit, -90.0);
    }

    // ------------------------------------------------------------------ shapes and pictures

    private function px(float $x): float
    {
        return self::LEFT + $x * $this->unit;
    }

    private function py(float $y): float
    {
        return self::TOP + $y * $this->unit;
    }

    private function fill(float $x, float $y, float $w, float $h, string $color): void
    {
        if (! $this->dry) {
            $this->canvas->filled_rectangle($this->px($x), $this->py($y), $w * $this->unit, $h * $this->unit, self::rgb($color));
        }
    }

    private function box(float $x, float $y, float $w, float $h, string $color, float $width): void
    {
        if (! $this->dry) {
            $this->canvas->rectangle($this->px($x), $this->py($y), $w * $this->unit, $h * $this->unit, self::rgb($color), $width * $this->unit);
        }
    }

    private function rule(float $x1, float $y1, float $x2, float $y2, string $color, float $width): void
    {
        $this->stroke([[$x1, $y1], [$x2, $y2]], $color, $width);
    }

    /** @param list<array{0: float, 1: float}> $points */
    private function stroke(array $points, string $color, float $width): void
    {
        if ($this->dry) {
            return;
        }
        for ($i = 1; $i < count($points); $i++) {
            $this->canvas->line($this->px($points[$i - 1][0]), $this->py($points[$i - 1][1]), $this->px($points[$i][0]), $this->py($points[$i][1]), self::rgb($color), $width * $this->unit);
        }
    }

    private function picture(string $file, float $x, float $y, float $w, float $h): void
    {
        if (! $this->dry) {
            $this->canvas->image($file, $this->px($x), $this->py($y), $w * $this->unit, $h * $this->unit);
        }
    }

    /** A data: URI (TripDocumentData) as a file DomPDF can read, once per image; removed after the PDF is made. `$ink`: a signature or a stamp. */
    private function file(string $src, bool $ink = false): string
    {
        $key = md5($src).($ink ? '-ink' : '');

        if (! isset($this->files[$key])) {
            $this->files[$key] = tempnam(sys_get_temp_dir(), 'trip-doc-');
            $bytes = base64_decode(substr($src, strpos($src, ',') + 1));
            file_put_contents($this->files[$key], $ink ? InkPicture::clean($bytes) : $bytes);
        }

        return $this->files[$key];
    }

    /** GCM's logo made for these pages: on white, no transparency (DomPDF splits a transparent PNG pixel by pixel). */
    private static function asset(string $name): string
    {
        return resource_path('images/trip-documents/'.$name);
    }

    /** @return array{0: float, 1: float, 2: float} */
    private static function rgb(string $hex): array
    {
        return array_map(fn (string $part) => hexdec($part) / 255, str_split(ltrim($hex, '#'), 2));
    }
}
