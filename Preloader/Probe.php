<?php

declare(strict_types=1);

namespace Padam87\ImageFilterBundle\Preloader;

/**
 * What a source has: its page count (frames are not pages: an animated GIF or a video has one) and the size of the
 * first page, in pixels, or in points for PDFs
 */
final readonly class Probe
{
    public function __construct(
        public int $pageCount,
        public int $width,
        public int $height,
    ) {
    }
}
