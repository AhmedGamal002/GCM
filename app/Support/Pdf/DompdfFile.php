<?php

namespace App\Support\Pdf;

use RuntimeException;

/**
 * One PDF written by DomPDF (CPDF), read back so StreamingPdfMerger can copy its objects into a bigger file.
 *
 * Not a general PDF parser on purpose: it reads exactly what DomPDF writes — a classic `xref` table (no object or
 * xref streams), every object `N 0 obj … endobj`, a stream's `/Length` a direct number, the page resources on the
 * `/Pages` node (the pages inherit them) and the pages its direct kids. Anything else is refused with an exception,
 * so a change in DomPDF's output shows up as a failing test (StreamingPdfMergerTest), never as a broken report.
 */
final class DompdfFile
{
    /** @var array<int, array{dict: string, stream: ?string}> */
    private array $objects = [];

    private int $root;

    private int $pages;

    /** @var list<int> */
    private array $kids = [];

    /** @var list<int> */
    private array $dropped = [];

    public function __construct(private readonly string $path)
    {
        $bytes = @file_get_contents($path);

        if ($bytes === false || ! str_starts_with($bytes, '%PDF-')) {
            throw new RuntimeException("Not a PDF: {$path}");
        }

        $this->parse($bytes);
    }

    /** Only the page count — what the merger's first pass needs, without keeping the file. */
    public static function pageCount(string $path): int
    {
        return count((new self($path))->kids);
    }

    /** @return array<int, array{dict: string, stream: ?string}> */
    public function objects(): array
    {
        return $this->objects;
    }

    public function root(): int
    {
        return $this->root;
    }

    public function pagesNode(): int
    {
        return $this->pages;
    }

    /** @return list<int> the page objects, in order */
    public function pageObjects(): array
    {
        return $this->kids;
    }

    /** @return list<int> objects a merge leaves out (the catalog, its outline, the document info) */
    public function dropped(): array
    {
        return $this->dropped;
    }

    private function parse(string $bytes): void
    {
        $startxref = strrpos($bytes, 'startxref');

        if ($startxref === false || ! preg_match('/startxref\s+(\d+)/', $bytes, $m, 0, $startxref)) {
            throw new RuntimeException("No startxref in {$this->path}");
        }

        $offset = (int) $m[1];

        if (substr($bytes, $offset, 4) !== 'xref') {
            throw new RuntimeException("Unsupported cross-reference (not a classic xref table) in {$this->path}");
        }

        $trailerAt = strpos($bytes, 'trailer', $offset);
        $table = substr($bytes, $offset + 4, $trailerAt - $offset - 4);
        $offsets = [];

        // Subsections: "first count" then `count` lines "oooooooooo ggggg n|f".
        $lines = preg_split('/\r\n|\r|\n/', trim($table));
        $current = 0;

        foreach ($lines as $line) {
            $line = trim($line);

            if (preg_match('/^(\d+)\s+(\d+)$/', $line, $sub)) {
                $current = (int) $sub[1];

                continue;
            }

            if (preg_match('/^(\d{10})\s+(\d{5})\s+([nf])$/', $line, $entry)) {
                if ($entry[3] === 'n') {
                    $offsets[$current] = (int) $entry[1];
                }
                $current++;
            }
        }

        foreach ($offsets as $number => $at) {
            $this->objects[$number] = $this->readObject($bytes, $number, $at);
        }

        if (! preg_match('/\/Root\s+(\d+)\s+0\s+R/', substr($bytes, $trailerAt), $r)) {
            throw new RuntimeException("No /Root in {$this->path}");
        }

        $this->root = (int) $r[1];

        if (! preg_match('/\/Pages\s+(\d+)\s+0\s+R/', $this->objects[$this->root]['dict'] ?? '', $p)) {
            throw new RuntimeException("No /Pages in the catalog of {$this->path}");
        }

        $this->pages = (int) $p[1];

        // What a merge replaces: the catalog, what it points to besides the page tree (DomPDF: an empty outline),
        // and the document info.
        preg_match_all('/(\d+)\s+0\s+R/', $this->objects[$this->root]['dict'], $fromCatalog);
        $this->dropped = array_values(array_diff(array_map('intval', [$this->root, ...$fromCatalog[1]]), [$this->pages]));

        if (preg_match('/\/Info\s+(\d+)\s+0\s+R/', substr($bytes, $trailerAt), $info)) {
            $this->dropped[] = (int) $info[1];
        }
        $pagesDict = $this->objects[$this->pages]['dict'] ?? '';

        if (! preg_match('/\/Kids\s*\[(.*?)\]/s', $pagesDict, $k)) {
            throw new RuntimeException("No /Kids in the page tree of {$this->path}");
        }

        preg_match_all('/(\d+)\s+0\s+R/', $k[1], $refs);

        foreach ($refs[1] as $kid) {
            $kid = (int) $kid;

            if (! preg_match('/\/Type\s*\/Page\b(?!s)/', $this->objects[$kid]['dict'] ?? '')) {
                throw new RuntimeException("Nested page tree (kid {$kid} is not a page) in {$this->path}");
            }

            $this->kids[] = $kid;
        }
    }

    /** @return array{dict: string, stream: ?string} */
    private function readObject(string $bytes, int $number, int $at): array
    {
        if (! preg_match('/\G\s*'.$number.'\s+0\s+obj\b/', $bytes, $head, 0, $at)) {
            throw new RuntimeException("Object {$number} is not where the xref says in {$this->path}");
        }

        $start = $at + strlen($head[0]);
        $end = strpos($bytes, 'endobj', $start);
        $streamAt = strpos($bytes, 'stream', $start);

        if ($streamAt !== false && $streamAt < $end) {
            $dict = substr($bytes, $start, $streamAt - $start);

            if (! preg_match('/\/Length\s+(\d+)(?!\s+0\s+R)/', $dict, $len)) {
                throw new RuntimeException("Object {$number} has an indirect or missing /Length in {$this->path}");
            }

            $dataAt = $streamAt + 6;
            $dataAt += $bytes[$dataAt] === "\r" ? 2 : 1; // "stream" then CRLF or LF
            $data = substr($bytes, $dataAt, (int) $len[1]);

            return ['dict' => trim($dict), 'stream' => $data];
        }

        return ['dict' => trim(substr($bytes, $start, $end - $start)), 'stream' => null];
    }
}
