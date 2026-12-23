<?php

namespace App\Support\Pdf;

use GdImage;

/**
 * A signature or a stamp ready to print: people upload photos and scans of paper, so its background is grey or tinted and
 * would show as a box on the page. The paper is made white (also where the light is uneven), the ink keeps its colours,
 * and the empty margins are cut so the ink fills the place it has on the page.
 *
 * GD only (no Imagick on the hosting). A picture that is not ink on lighter paper, or can't be read, is returned as it is.
 */
final class InkPicture
{
    /** Enough for print at the size the documents use, and small enough to go over pixel by pixel. */
    private const EDGE = 480;

    /** More pixels than this are not opened at all: GD would need too much memory. */
    private const MAX_PIXELS = 24_000_000;

    /** The paper is measured in cells of this many pixels, so a shadow over a part of the photo is evened out. */
    private const CELL = 32;

    /** From this share of the paper's brightness up it is paper; under INK it is ink; between them it fades. */
    private const PAPER = .93;

    private const INK = .78;

    /** Darker than this (of 255) there is no paper in the picture. */
    private const DARKEST_PAPER = 110;

    public static function clean(string $bytes): string
    {
        $info = @getimagesizefromstring($bytes);

        if ($info === false || $info[0] * $info[1] > self::MAX_PIXELS || ! ($source = @imagecreatefromstring($bytes))) {
            return $bytes;
        }

        $picture = self::onWhite($source, $info[0], $info[1]);
        $paper = self::paper($picture);

        if ($paper === null) {
            return $bytes;
        }

        $box = self::whiten($picture, $paper);

        if ($box !== null && ($cut = imagecrop($picture, $box)) !== false) {
            $picture = $cut;
        }

        ob_start();
        imagepng($picture, null, 6);

        return (string) ob_get_clean();
    }

    private static function onWhite(GdImage $source, int $width, int $height): GdImage
    {
        $scale = min(1, self::EDGE / max($width, $height));
        $w = max(1, (int) round($width * $scale));
        $h = max(1, (int) round($height * $scale));

        $picture = imagecreatetruecolor($w, $h);
        imagefill($picture, 0, 0, 0xFFFFFF);
        imagecopyresampled($picture, $source, 0, 0, 0, 0, $w, $h, $width, $height);

        return $picture;
    }

    /**
     * The paper's colour in every cell: the light tone most of the cell reaches, taken from the lightest of the cells
     * around it so a cell full of ink is not mistaken for dark paper. Null if the picture has no paper.
     *
     * @return list<list<array{0: int, 1: int, 2: int}>>|null
     */
    private static function paper(GdImage $picture): ?array
    {
        $w = imagesx($picture);
        $h = imagesy($picture);
        $cells = [];
        $all = [];

        for ($top = 0; $top < $h; $top += self::CELL) {
            $row = [];
            for ($left = 0; $left < $w; $left += self::CELL) {
                $tones = [];
                for ($y = $top; $y < min($h, $top + self::CELL); $y += 2) {
                    for ($x = $left; $x < min($w, $left + self::CELL); $x += 2) {
                        $c = imagecolorat($picture, $x, $y);
                        $tones[] = [(($c >> 16) & 255) + (($c >> 8) & 255) + ($c & 255), $c];
                    }
                }
                sort($tones);
                $row[] = $all[] = $tones[(int) (count($tones) * .7)];
            }
            $cells[] = $row;
        }

        sort($all);
        $usual = $all[(int) (count($all) * .7)];

        if ($usual[0] / 3 < self::DARKEST_PAPER) {
            return null;
        }

        $paper = [];
        foreach ($cells as $r => $row) {
            foreach ($row as $c => $cell) {
                for ($dr = -1; $dr <= 1; $dr++) {
                    for ($dc = -1; $dc <= 1; $dc++) {
                        $cell = max($cell, $cells[$r + $dr][$c + $dc] ?? $cell);
                    }
                }
                $tone = $cell[0] < $usual[0] * .7 ? $usual[1] : $cell[1];
                $paper[$r][$c] = [max(1, ($tone >> 16) & 255), max(1, ($tone >> 8) & 255), max(1, $tone & 255)];
            }
        }

        return $paper;
    }

    /**
     * Turns the paper white in place.
     *
     * @return array{x: int, y: int, width: int, height: int}|null the part with ink in it
     */
    private static function whiten(GdImage $picture, array $paper): ?array
    {
        $w = imagesx($picture);
        $h = imagesy($picture);
        $rows = $columns = [];

        for ($y = 0; $y < $h; $y++) {
            for ($x = 0; $x < $w; $x++) {
                $c = imagecolorat($picture, $x, $y);
                if ($c === 0xFFFFFF) {
                    continue;
                }
                [$pr, $pg, $pb] = $paper[intdiv($y, self::CELL)][intdiv($x, self::CELL)];
                $r = min(1, (($c >> 16) & 255) / $pr);
                $g = min(1, (($c >> 8) & 255) / $pg);
                $b = min(1, ($c & 255) / $pb);
                $lightest = min($r, $g, $b);

                if ($lightest >= self::PAPER) {
                    imagesetpixel($picture, $x, $y, 0xFFFFFF);

                    continue;
                }
                if ($lightest > self::INK) {
                    $fade = ($lightest - self::INK) / (self::PAPER - self::INK);
                    $r += (1 - $r) * $fade;
                    $g += (1 - $g) * $fade;
                    $b += (1 - $b) * $fade;
                } else {
                    $rows[$y] = ($rows[$y] ?? 0) + 1;
                    $columns[$x] = ($columns[$x] ?? 0) + 1;
                }
                imagesetpixel($picture, $x, $y, ((int) round($r * 255) << 16) | ((int) round($g * 255) << 8) | (int) round($b * 255));
            }
        }

        [$rows, $y1, $y2] = self::inked($rows, $h, $w);
        [$columns, $x1, $x2] = self::inked($columns, $w, $h);

        if ($rows === [] || $columns === []) {
            return null;
        }

        $left = max($x1, min($columns) - 3);
        $top = max($y1, min($rows) - 3);

        return ['x' => $left, 'y' => $top, 'width' => min($x2, max($columns) + 4) - $left, 'height' => min($y2, max($rows) + 4) - $top];
    }

    /**
     * The rows (or columns) with ink: a single dark pixel is dust, and a line along the very edge is the edge of the
     * scanned sheet — both left out, the latter with the limits the cut must stay between.
     *
     * @param  array<int, int>  $counts  dark pixels by row
     * @return array{0: list<int>, 1: int, 2: int}
     */
    private static function inked(array $counts, int $length, int $across): array
    {
        $edge = max(2, (int) round($length * .02));
        $from = 0;
        $to = $length;

        foreach ($counts as $at => $n) {
            if ($n > $across / 2 && $at < $edge) {
                $from = max($from, $at + 2);
            } elseif ($n > $across / 2 && $at >= $length - $edge) {
                $to = min($to, $at - 1);
            }
        }

        return [array_keys(array_filter($counts, fn (int $n, int $at) => $n > 1 && $at >= $from && $at < $to, ARRAY_FILTER_USE_BOTH)), $from, $to];
    }
}
