<?php

namespace Tests\Support;

/** Reads back what was drawn on each page of a PDF written by DomPDF: its texts and images with their places (points). */
trait ReadsPdfDrawing
{
    /** @return list<array{texts: list<array{text: string, x: float, y: float}>, images: list<array{x: float, y: float, w: float, h: float}>}> */
    private function drawing(string $pdf): array
    {
        preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s', $pdf, $streams);
        $pages = [];

        foreach ($streams[1] as $stream) {
            $content = @gzuncompress($stream);

            if ($content === false || ! str_contains($content, ' TJ')) {
                continue;
            }

            $texts = [];
            preg_match_all('/([-\d.]+) ([-\d.]+) (?:Td|Tm)\b.*?\[\((.*?)(?<!\\\\)\)\] TJ/s', $content, $found, PREG_SET_ORDER);
            foreach ($found as $m) {
                $bytes = strtr($m[3], ['\\\\' => '\\', '\\(' => '(', '\\)' => ')', '\\r' => "\r", '\\n' => "\n"]);
                $texts[] = ['text' => mb_convert_encoding($bytes, 'UTF-8', 'UTF-16BE'), 'x' => (float) $m[1], 'y' => (float) $m[2]];
            }

            $images = [];
            preg_match_all('/([-\d.]+) 0 0 ([-\d.]+) ([-\d.]+) ([-\d.]+) cm\s*\/\w+ Do/', $content, $found, PREG_SET_ORDER);
            foreach ($found as [, $w, $h, $x, $y]) {
                $images[] = ['x' => (float) $x, 'y' => (float) $y, 'w' => (float) $w, 'h' => (float) $h];
            }

            $pages[] = compact('texts', 'images');
        }

        return $pages;
    }

    /** @return list<string> every text of the PDF, in the order it was drawn */
    private function printed(string $pdf): array
    {
        return array_column(array_merge(...array_column($this->drawing($pdf), 'texts')), 'text');
    }

    private function pageCount(string $pdf): int
    {
        return preg_match_all('#/Type\s*/Page\b(?!s)#', $pdf);
    }
}
