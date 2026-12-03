<?php

namespace Tests\Feature\Reports;

use App\Support\Pdf\DompdfFile;
use App\Support\Pdf\StreamingPdfMerger;
use Barryvdh\DomPDF\Facade\Pdf;
use RuntimeException;
use Tests\TestCase;

/**
 * Part 8.5 — the merger that assembles a sustainability report of any size from DomPDF parts, in constant memory.
 * The files it reads are real DomPDF output (so a DomPDF upgrade that changes the format fails here first), and the
 * file it writes is checked structurally: every xref offset lands on its object, the pages and their numbers, the
 * bookmarks, and the sharing of identical large streams.
 */
class StreamingPdfMergerTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dir = sys_get_temp_dir().'/gcm-merger-'.bin2hex(random_bytes(4));
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->dir.'/*') ?: []);
        rmdir($this->dir);

        parent::tearDown();
    }

    /** A real DomPDF file of `$pages` pages, with an image (the brand logo) on each page. */
    private function part(string $name, int $pages, string $text = 'Part'): string
    {
        $logo = 'data:image/png;base64,'.base64_encode(file_get_contents(public_path('assets/img/branding/logo-light.png')));
        $html = '';

        for ($p = 1; $p <= $pages; $p++) {
            $html .= ($p > 1 ? '<div style="page-break-before: always"></div>' : '')
                ."<img src=\"{$logo}\" width=\"60\"><h1>{$text} {$p}</h1>";
        }

        $path = "{$this->dir}/{$name}.pdf";
        file_put_contents($path, Pdf::loadHTML("<html><body>{$html}</body></html>")->setPaper('a4')->output());

        return $path;
    }

    /** Every xref entry of the merged file must point at "N 0 obj". */
    private function assertWellFormed(string $pdf): void
    {
        $this->assertStringStartsWith('%PDF-1.7', $pdf);
        $this->assertMatchesRegularExpression('/startxref\s+(\d+)\s+%%EOF\s*$/', $pdf);
        preg_match('/startxref\s+(\d+)/', $pdf, $m, 0, strrpos($pdf, 'startxref'));
        $this->assertSame('xref', substr($pdf, (int) $m[1], 4));

        preg_match('/xref\s+0\s+(\d+)\s+(.*?)trailer/s', substr($pdf, (int) $m[1]), $xref);
        preg_match_all('/(\d{10}) \d{5} ([nf])/', $xref[2], $entries, PREG_SET_ORDER);
        $this->assertCount((int) $xref[1], $entries);

        foreach ($entries as $n => [, $offset, $type]) {
            if ($type === 'n') {
                $this->assertMatchesRegularExpression("/\\G{$n} 0 obj\\b/", substr($pdf, (int) $offset, 20), "object {$n}");
            }
        }
    }

    public function test_the_parts_become_one_document_with_every_page_numbered(): void
    {
        $out = "{$this->dir}/out.pdf";

        $pages = StreamingPdfMerger::merge([
            ['path' => $this->part('a', 2)],
            ['path' => $this->part('b', 3)],
            ['path' => $this->part('c', 1)],
        ], $out, ['title' => 'Sustainability Report']);

        $pdf = file_get_contents($out);
        $this->assertSame(6, $pages);
        $this->assertWellFormed($pdf);
        $this->assertMatchesRegularExpression('/\/Type \/Pages \/Kids \[[^\]]+\] \/Count 6/', $pdf);

        for ($p = 1; $p <= 6; $p++) {
            $this->assertStringContainsString("(Page {$p} of 6) Tj", $pdf);
        }

        $this->assertStringContainsString('/Title (Sustainability Report)', $pdf);
    }

    public function test_the_page_number_is_drawn_after_the_page_restores_its_state(): void
    {
        $out = "{$this->dir}/out.pdf";
        StreamingPdfMerger::merge([['path' => $this->part('a', 1)]], $out);
        $pdf = file_get_contents($out);

        // The page's contents: an opening "q", its own stream, then "Q" + the number.
        preg_match('/\/Contents \[(\d+) 0 R (\d+) 0 R (\d+) 0 R\]/', $pdf, $c);
        $this->assertNotEmpty($c);
        $this->assertMatchesRegularExpression("/\\b{$c[1]} 0 obj\\s*<<[^>]*>>\\s*stream\\s*q\\s*endstream/", $pdf);
        $this->assertMatchesRegularExpression("/\\b{$c[3]} 0 obj\\s*<<[^>]*>>\\s*stream\\s*Q\\s*q 0\\.45 g BT \\/GcmPn/", $pdf);
        $this->assertMatchesRegularExpression('/\/Font << \/GcmPn \d+ 0 R/', $pdf, 'the font is added to the resources the page inherits');
    }

    public function test_numbers_can_be_left_off(): void
    {
        $out = "{$this->dir}/out.pdf";
        StreamingPdfMerger::merge([['path' => $this->part('a', 2)]], $out, ['page_label' => null]);

        $this->assertStringNotContainsString('Page 1 of 2', file_get_contents($out));
        $this->assertWellFormed(file_get_contents($out));
    }

    public function test_identical_large_streams_are_written_once(): void
    {
        $one = $this->part('a', 1, 'Same');
        $out = "{$this->dir}/out.pdf";

        StreamingPdfMerger::merge(array_fill(0, 20, ['path' => $one]), $out);

        // Twenty copies: the logo and the font are shared, so the file is far from twenty times the part.
        $this->assertLessThan(filesize($one) * 3, filesize($out));
        $this->assertSame(
            substr_count(file_get_contents($one), '/Subtype /Image'),
            substr_count(file_get_contents($out), '/Subtype /Image'),
            'the logo (and its mask) once, not twenty times',
        );
        $this->assertWellFormed(file_get_contents($out));
    }

    public function test_bookmarks_point_at_the_first_page_of_their_part(): void
    {
        $out = "{$this->dir}/out.pdf";

        StreamingPdfMerger::merge([
            ['path' => $this->part('a', 2), 'bookmark' => 'Letter 1 - General waste'],
            ['path' => $this->part('b', 2)],
            ['path' => $this->part('c', 1), 'bookmark' => 'نفايات طعام'],
        ], $out);

        $pdf = file_get_contents($out);
        $this->assertWellFormed($pdf);
        $this->assertMatchesRegularExpression('/\/Type \/Outlines \/First \d+ 0 R \/Last \d+ 0 R \/Count 2/', $pdf);
        $this->assertStringContainsString('/PageMode /UseOutlines', $pdf);
        $this->assertStringContainsString('/Title (Letter 1 - General waste)', $pdf);
        $this->assertStringContainsString('/Title <FEFF'.strtoupper(bin2hex(mb_convert_encoding('نفايات طعام', 'UTF-16BE', 'UTF-8'))).'>', $pdf);

        // Each destination is the page labelled where its part starts: page 1 and page 5.
        preg_match_all('/\/Dest \[(\d+) 0 R \/Fit\]/', $pdf, $dests);
        $labels = array_map(function ($page) use ($pdf) {
            preg_match("/\\b{$page} 0 obj\\s*<<.*?\\/Contents \\[\\d+ 0 R \\d+ 0 R (\\d+) 0 R\\]/s", $pdf, $c);
            preg_match("/\\b{$c[1]} 0 obj.*?\\((Page \\d+ of \\d+)\\)/s", $pdf, $l);

            return $l[1];
        }, $dests[1]);

        $this->assertSame(['Page 1 of 5', 'Page 5 of 5'], $labels);
    }

    public function test_memory_stays_flat_however_many_parts(): void
    {
        $parts = [];
        for ($i = 0; $i < 4; $i++) {
            $parts[] = $this->part("p{$i}", 3, "Distinct {$i}");
        }

        // What is held, not what PHP has yet to clean up: when its collector runs depends on everything run before.
        gc_collect_cycles();
        $before = memory_get_usage();
        StreamingPdfMerger::merge(array_map(fn ($i) => ['path' => $parts[$i % 4]], range(0, 399)), "{$this->dir}/big.pdf");

        // 400 parts (1,200 pages): only offsets and hashes are kept — a few MB at most.
        gc_collect_cycles();
        $this->assertLessThan(16 * 1024 * 1024, memory_get_usage() - $before);
        $this->assertStringContainsString('(Page 1200 of 1200) Tj', file_get_contents("{$this->dir}/big.pdf"));
    }

    public function test_a_file_dompdf_did_not_write_is_refused(): void
    {
        $path = "{$this->dir}/stream-xref.pdf";
        file_put_contents($path, "%PDF-1.5\n1 0 obj\n<< /Type /XRef >>\nstream\nxx\nendstream\nendobj\nstartxref\n9\n%%EOF\n");

        $this->expectException(RuntimeException::class);
        new DompdfFile($path);
    }
}
