<?php

namespace Tests\Unit;

use App\Support\Pdf\InkPicture;
use PHPUnit\Framework\TestCase;

/** Signatures and stamps photographed on paper print without the paper (product owner, 2026-12-23). */
class InkPictureTest extends TestCase
{
    /** A 300x200 picture of the paper's colour with a blue stroke from (100,80) to (200,120), and whatever `$more` draws. */
    private function picture(int $paper, ?callable $more = null, bool $jpeg = false): string
    {
        $image = imagecreatetruecolor(300, 200);
        imagefill($image, 0, 0, $paper);
        $more && $more($image);
        imagefilledrectangle($image, 100, 80, 200, 120, 0x1E46A0);
        ob_start();
        $jpeg ? imagejpeg($image, null, 85) : imagepng($image);

        return (string) ob_get_clean();
    }

    /** @return array{0: int, 1: int, 2: int, 3: int} width, height, the corner's colour, the middle's */
    private function read(string $bytes): array
    {
        $image = imagecreatefromstring($bytes);
        [$w, $h] = [imagesx($image), imagesy($image)];

        return [$w, $h, imagecolorat($image, 0, 0) & 0xFFFFFF, imagecolorat($image, intdiv($w, 2), intdiv($h, 2)) & 0xFFFFFF];
    }

    public function test_grey_and_tinted_paper_turns_white_and_the_margins_are_cut(): void
    {
        foreach ([0xF7F7F7, 0xF3F1EE, 0xDAE9FC, 0xA79E8D] as $paper) {
            [$w, $h, $corner, $ink] = $this->read(InkPicture::clean($this->picture($paper, jpeg: true)));

            $this->assertSame(0xFFFFFF, $corner, dechex($paper));
            $this->assertEqualsWithDelta(107, $w, 6);
            $this->assertEqualsWithDelta(47, $h, 6);
            $this->assertGreaterThan(($ink >> 16) + 60, $ink & 255, 'the ink stays blue');
        }
    }

    public function test_a_shadow_over_a_part_of_the_photo_is_evened_out(): void
    {
        $shadow = function ($image) {
            for ($x = 0; $x < 300; $x++) {
                $tone = 250 - intdiv($x, 4); // 250 on the left to 176 on the right
                imageline($image, $x, 0, $x, 199, ($tone << 16) | ($tone << 8) | $tone);
            }
        };

        $image = imagecreatefromstring(InkPicture::clean($this->picture(0xFFFFFF, $shadow)));

        $this->assertEqualsWithDelta(107, imagesx($image), 4);
        $this->assertSame(0xFFFFFF, imagecolorat($image, imagesx($image) - 1, 0) & 0xFFFFFF);
    }

    public function test_the_edge_of_the_scanned_sheet_is_left_out(): void
    {
        [$w, $h] = $this->read(InkPicture::clean($this->picture(0xFFFFFF, fn ($image) => imageline($image, 0, 1, 299, 1, 0x333333))));

        $this->assertEqualsWithDelta(107, $w, 2);
        $this->assertEqualsWithDelta(47, $h, 2);
    }

    public function test_transparent_paper_is_white_too(): void
    {
        $image = imagecreatetruecolor(300, 200);
        imagesavealpha($image, true);
        imagefill($image, 0, 0, imagecolorallocatealpha($image, 0, 0, 0, 127));
        imagefilledrectangle($image, 100, 80, 200, 120, 0x0A0A0A);
        ob_start();
        imagepng($image);

        [$w, , $corner, $ink] = $this->read(InkPicture::clean((string) ob_get_clean()));

        $this->assertEqualsWithDelta(107, $w, 2);
        $this->assertSame(0xFFFFFF, $corner);
        $this->assertLessThan(0x20, $ink & 255);
    }

    public function test_a_picture_without_paper_and_a_broken_one_stay_as_they_are(): void
    {
        $dark = $this->picture(0x101010);

        $this->assertSame($dark, InkPicture::clean($dark));
        $this->assertSame('not a picture', InkPicture::clean('not a picture'));
    }

    public function test_an_empty_picture_does_not_break(): void
    {
        $image = imagecreatetruecolor(50, 20);
        imagefill($image, 0, 0, 0xFFFFFF);
        ob_start();
        imagepng($image);

        $this->assertSame([50, 20], array_slice($this->read(InkPicture::clean((string) ob_get_clean())), 0, 2));
    }
}
