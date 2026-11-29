<?php

namespace Plugin\Gamification\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Plugin\Gamification\Sharing\IconRenderer;

/** Badge icons drawn into the shared-badge and Open Badges pictures. */
final class IconRendererTest extends TestCase
{
    public function testPickerNamesAreFoundAndUnknownOnesAreNot(): void
    {
        $this->assertTrue(IconRenderer::has('trophy'));
        $this->assertTrue(IconRenderer::has('book-open'));
        $this->assertTrue(IconRenderer::has('arrow-down-a-z'), 'names whose digits/letters Lucide runs together');
        $this->assertFalse(IconRenderer::has('no-such-icon'));
        $this->assertFalse(IconRenderer::draw(imagecreatetruecolor(10, 10), 'no-such-icon', 5, 5, 10, [255, 255, 255]));
    }

    public function testAnIconIsDrawnWhereItsShapesAre(): void
    {
        // 'minus' is one line across the middle (M5 12h14): painted there, nothing at the top
        $img = imagecreatetruecolor(240, 240);
        $this->assertTrue(IconRenderer::draw($img, 'minus', 120, 120, 240, [255, 255, 255]));
        $this->assertSame(0xFFFFFF, imagecolorat($img, 120, 120) & 0xFFFFFF);
        $this->assertSame(0xFFFFFF, imagecolorat($img, 60, 120) & 0xFFFFFF);
        $this->assertSame(0, imagecolorat($img, 120, 40) & 0xFFFFFF);
        $this->assertSame(0, imagecolorat($img, 20, 120) & 0xFFFFFF, 'the line starts at x=5 of 24');
    }

    public function testArcsWithRunTogetherFlagsLandWhereTheySay(): void
    {
        // book-open's spine meets the page curves at the bottom middle (12, 21) only when "a5 5 0 014 2" reads x=4
        $img = imagecreatetruecolor(240, 240);
        IconRenderer::draw($img, 'book-open', 120, 120, 240, [255, 255, 255]);
        $this->assertSame(0xFFFFFF, imagecolorat($img, 120, 205) & 0xFFFFFF);
        $this->assertSame(0, imagecolorat($img, 200, 230) & 0xFFFFFF, 'nothing drawn off past the book');
    }
}
