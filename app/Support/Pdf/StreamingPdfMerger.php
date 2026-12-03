<?php

namespace App\Support\Pdf;

use RuntimeException;

/**
 * Joins many DomPDF files into ONE PDF written straight to disk, so a report of any size (tens of thousands of pages)
 * is assembled in constant memory: one part is held at a time, and what stays in memory is the cross-reference table
 * (an offset per object) and the hashes of the large streams already written.
 *
 * Why our own instead of a library: FPDI/TCPDF and the like build the whole output in memory (a 5,000-page report with
 * receipt photos is hundreds of MB), and qpdf/Ghostscript aren't on shared hosting. The inputs are always our own
 * DomPDF output, which DompdfFile reads (and refuses anything else).
 *
 * How:
 *  - each part's page tree node (`/Pages`, which carries the resources its pages inherit) becomes a kid of one root
 *    page tree — the pages themselves are copied as they are, renumbered;
 *  - a large stream (an image, a font file) identical to one already written is written once and shared — the logo
 *    on every trip document, a font every part embeds the same way;
 *  - every page gets "Page n of N" at its foot (Helvetica, not embedded): a `q` before its content and the number
 *    after a `Q`, so whatever state the page leaves can't move or recolour it;
 *  - optional bookmarks: a title pointing at the first page of a part (the sustainability report's letters).
 */
final class StreamingPdfMerger
{
    /** Streams this size or more are hashed and shared when identical. */
    private const SHARE_FROM_BYTES = 1024;

    private const FONT_NAME = 'GcmPn';

    /** Helvetica widths (1/1000 em) of the characters the page label uses. */
    private const HELVETICA = [' ' => 278, 'P' => 667, 'a' => 556, 'g' => 556, 'e' => 556, 'o' => 556, 'f' => 278, '/' => 278];

    /** @var resource */
    private $out;

    private int $written = 0;

    private int $next = 1;

    /** @var array<int, int> object number → byte offset */
    private array $offsets = [];

    /** @var array<string, int> sha1 of a large stream → the object it was written as */
    private array $shared = [];

    /**
     * @param  list<array{path: string, bookmark?: ?string}>  $parts  in page order
     * @param  array{title?: string, page_label?: string, label_y?: float, label_size?: float}  $options
     *                                                                                                   page_label: sprintf format with the page and the total (null = no numbers)
     * @return int the number of pages written
     */
    public static function merge(array $parts, string $output, array $options = []): int
    {
        return (new self)->run($parts, $output, $options);
    }

    /** @param list<array{path: string, bookmark?: ?string}> $parts */
    private function run(array $parts, string $output, array $options): int
    {
        if ($parts === []) {
            throw new RuntimeException('Nothing to merge.');
        }

        // First pass: the total, so every page can say "of N".
        $total = 0;
        foreach ($parts as $part) {
            $total += DompdfFile::pageCount($part['path']);
        }

        $label = array_key_exists('page_label', $options) ? $options['page_label'] : 'Page %d of %d';
        $labelY = (float) ($options['label_y'] ?? 14);
        $labelSize = (float) ($options['label_size'] ?? 7);

        $this->out = fopen($output, 'wb');

        if ($this->out === false) {
            throw new RuntimeException("Cannot write {$output}");
        }

        try {
            $this->write("%PDF-1.7\n%\xE2\xE3\xCF\xD3\n");

            $catalog = $this->allocate();
            $rootPages = $this->allocate();
            $font = $this->allocate();
            $open = $this->allocate();

            $this->object($font, '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>');
            $this->stream($open, '<<', "q\n");

            $kids = [];
            $bookmarks = [];
            $page = 0;

            foreach ($parts as $part) {
                $file = new DompdfFile($part['path']);
                $map = $this->mapObjects($file);
                $pages = array_flip($file->pageObjects());
                $first = true;

                foreach ($file->objects() as $number => $object) {
                    if (! isset($map[$number]) || $map[$number]['shared']) {
                        continue; // the part's catalog, outline and info are replaced by ours; a shared stream is already out
                    }

                    $dict = $this->renumber($object['dict'], $map);
                    $target = $map[$number]['to'];

                    if ($number === $file->pagesNode()) {
                        $dict = $this->asChildPageTree($dict, $rootPages, $font);
                    } elseif (isset($pages[$number])) {
                        // Pages are listed in /Kids order and DomPDF writes them in that order too.
                        $page++;

                        if ($label !== null) {
                            $dict = $this->withPageLabel($dict, $open, sprintf($label, $page, $total), $labelY, $labelSize);
                        }

                        if ($first && ! empty($part['bookmark'])) {
                            $bookmarks[] = [$part['bookmark'], $target];
                        }

                        $first = false;
                    }

                    $object['stream'] === null ? $this->object($target, $dict) : $this->stream($target, $dict, $object['stream']);
                }

                $kids[] = $map[$file->pagesNode()]['to'];
                unset($file, $map);
            }

            $this->object($rootPages, '<< /Type /Pages /Kids ['.implode(' ', array_map(fn ($k) => "{$k} 0 R", $kids))."] /Count {$total} >>");
            $outline = $bookmarks === [] ? null : $this->outline($bookmarks);
            $this->object($catalog, '<< /Type /Catalog /Pages '.$rootPages.' 0 R'
                .($outline === null ? '' : " /Outlines {$outline} 0 R /PageMode /UseOutlines").' >>');

            $info = $this->allocate();
            $this->object($info, '<< /Title '.self::text($options['title'] ?? '').' /Producer (GCM) /CreationDate (D:'.now()->format('YmdHisO').') >>');

            $this->trailer($catalog, $info);
        } finally {
            fclose($this->out);
        }

        return $total;
    }

    /**
     * Where each object of the part goes: a new number, or — for a large stream identical to one already written —
     * that object. A stream's references are resolved first so its renumbered dictionary can be compared.
     *
     * @return array<int, array{to: int, shared: bool}>
     */
    private function mapObjects(DompdfFile $file): array
    {
        $objects = $file->objects();
        $map = [];
        $busy = [];

        $resolve = function (int $number) use (&$resolve, &$map, &$busy, $objects): void {
            if (isset($map[$number]) || ! isset($objects[$number])) {
                return;
            }

            $object = $objects[$number];

            if ($object['stream'] === null || strlen($object['stream']) < self::SHARE_FROM_BYTES || isset($busy[$number])) {
                $map[$number] = ['to' => $this->allocate(), 'shared' => false];

                return;
            }

            $busy[$number] = true;
            preg_match_all('/(\d+)\s+0\s+R/', $object['dict'], $refs);
            foreach ($refs[1] as $ref) {
                $resolve((int) $ref);
            }
            unset($busy[$number]);

            $hash = sha1($this->renumber($object['dict'], $map)."\0".$object['stream']);

            if (isset($this->shared[$hash])) {
                $map[$number] = ['to' => $this->shared[$hash], 'shared' => true];

                return;
            }

            $map[$number] = ['to' => $this->allocate(), 'shared' => false];
            $this->shared[$hash] = $map[$number]['to'];
        };

        foreach (array_keys($objects) as $number) {
            if (! in_array($number, $file->dropped(), true)) {
                $resolve($number);
            }
        }

        return $map;
    }

    /**
     * Rewrites every `N 0 R` to the object's new number, leaving literal strings `( … )` untouched.
     *
     * @param  array<int, array{to: int, shared: bool}>  $map
     */
    private function renumber(string $dict, array $map): string
    {
        return preg_replace_callback('/\((?:\\\\.|[^\\\\()])*\)|(\d+)\s+0\s+R/s', function (array $m) use ($map) {
            if (! isset($m[1]) || $m[1] === '') {
                return $m[0];
            }

            $to = $map[(int) $m[1]]['to'] ?? null;

            if ($to === null) {
                throw new RuntimeException("Reference to an unknown object {$m[1]}.");
            }

            return "{$to} 0 R";
        }, $dict);
    }

    /** The part's page tree under ours, with the page-number font added to the resources its pages inherit. */
    private function asChildPageTree(string $dict, int $parent, int $font): string
    {
        $fontRef = '/'.self::FONT_NAME." {$font} 0 R";

        if (preg_match('/\/Font\s*<</', $dict)) {
            $dict = preg_replace('/\/Font\s*<</', '/Font << '.$fontRef, $dict, 1);
        } elseif (preg_match('/\/Resources\s*<</', $dict)) {
            $dict = preg_replace('/\/Resources\s*<</', '/Resources << /Font << '.$fontRef.' >>', $dict, 1);
        } elseif (! str_contains($dict, '/Resources')) {
            $dict = self::beforeClose($dict, '/Resources << /Font << '.$fontRef.' >> >>');
        } else {
            throw new RuntimeException('Unsupported /Resources on a page tree node.');
        }

        return self::beforeClose($dict, "/Parent {$parent} 0 R");
    }

    /** The page's content wrapped in q … Q, then the page number drawn in a clean state. */
    private function withPageLabel(string $dict, int $open, string $text, float $y, float $size): string
    {
        if (! preg_match('/\/MediaBox\s*\[\s*([\d.\-]+)\s+([\d.\-]+)\s+([\d.\-]+)\s+([\d.\-]+)\s*\]/', $dict, $box)) {
            throw new RuntimeException('A page without its own /MediaBox.');
        }

        $x = round(((float) $box[1] + (float) $box[3]) / 2 - self::textWidth($text, $size) / 2, 2);
        $stamp = $this->allocate();
        $this->stream($stamp, '<<', sprintf(
            "Q\nq 0.45 g BT /%s %s Tf %s %s Td %s Tj ET Q\n",
            self::FONT_NAME, $size, $x, round($y + (float) $box[2], 2), self::text($text),
        ));

        if (preg_match('/\/Contents\s*\[(.*?)\]/s', $dict, $c) || preg_match('/\/Contents\s+(\d+\s+0\s+R)/', $dict, $c)) {
            return str_replace($c[0], "/Contents [{$open} 0 R {$c[1]} {$stamp} 0 R]", $dict);
        }

        throw new RuntimeException('A page without /Contents.');
    }

    /**
     * @param  list<array{0: string, 1: int}>  $bookmarks  [title, page object]
     * @return int the outline root
     */
    private function outline(array $bookmarks): int
    {
        $root = $this->allocate();
        $items = array_map(fn () => $this->allocate(), $bookmarks);
        $last = count($items) - 1;

        foreach ($bookmarks as $i => [$title, $page]) {
            $this->object($items[$i], '<< /Title '.self::text($title)." /Parent {$root} 0 R"
                .($i > 0 ? ' /Prev '.$items[$i - 1].' 0 R' : '')
                .($i < $last ? ' /Next '.$items[$i + 1].' 0 R' : '')
                ." /Dest [{$page} 0 R /Fit] >>");
        }

        $this->object($root, "<< /Type /Outlines /First {$items[0]} 0 R /Last {$items[$last]} 0 R /Count ".count($items).' >>');

        return $root;
    }

    private function trailer(int $catalog, int $info): void
    {
        $xref = $this->written;
        $size = $this->next;
        $this->write("xref\n0 {$size}\n0000000000 65535 f \n");

        for ($n = 1; $n < $size; $n++) {
            if (! isset($this->offsets[$n])) {
                throw new RuntimeException("Object {$n} was allocated but never written.");
            }

            $this->write(sprintf("%010d 00000 n \n", $this->offsets[$n]));
        }

        $id = bin2hex(random_bytes(16));
        $this->write("trailer\n<< /Size {$size} /Root {$catalog} 0 R /Info {$info} 0 R /ID [<{$id}> <{$id}>] >>\nstartxref\n{$xref}\n%%EOF\n");
    }

    private function allocate(): int
    {
        return $this->next++;
    }

    private function object(int $number, string $dict): void
    {
        $this->offsets[$number] = $this->written;
        $this->write("{$number} 0 obj\n{$dict}\nendobj\n");
    }

    /** A stream object; `$dict` is its dictionary (its /Length is set here) — `'<<'` for an empty one. */
    private function stream(int $number, string $dict, string $data): void
    {
        $dict = $dict === '<<' ? '<< >>' : $dict;
        $dict = preg_match('/\/Length\s+\d+(?!\s+0\s+R)/', $dict)
            ? preg_replace('/\/Length\s+\d+(?!\s+0\s+R)/', '/Length '.strlen($data), $dict, 1)
            : self::beforeClose($dict, '/Length '.strlen($data));

        $this->offsets[$number] = $this->written;
        $this->write("{$number} 0 obj\n{$dict}\nstream\n");
        $this->write($data);
        $this->write("\nendstream\nendobj\n");
    }

    private function write(string $bytes): void
    {
        if (fwrite($this->out, $bytes) !== strlen($bytes)) {
            throw new RuntimeException('Writing the merged PDF failed (disk full?).');
        }

        $this->written += strlen($bytes);
    }

    /** Inserts an entry before the dictionary's closing `>>`. */
    private static function beforeClose(string $dict, string $entry): string
    {
        $at = strrpos($dict, '>>');

        if ($at === false) {
            throw new RuntimeException('Not a dictionary.');
        }

        return substr($dict, 0, $at).' '.$entry.' '.substr($dict, $at);
    }

    /** A PDF text string: ASCII as a literal, anything else UTF-16BE with a BOM (bookmarks may be Arabic). */
    private static function text(string $value): string
    {
        if (preg_match('/^[\x20-\x7E]*$/', $value)) {
            return '('.strtr($value, ['\\' => '\\\\', '(' => '\\(', ')' => '\\)']).')';
        }

        return '<FEFF'.strtoupper(bin2hex(mb_convert_encoding($value, 'UTF-16BE', 'UTF-8'))).'>';
    }

    private static function textWidth(string $text, float $size): float
    {
        $units = 0;
        foreach (str_split($text) as $char) {
            $units += ctype_digit($char) ? 556 : (self::HELVETICA[$char] ?? 556);
        }

        return $units * $size / 1000;
    }
}
