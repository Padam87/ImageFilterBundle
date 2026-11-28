<?php

declare(strict_types=1);

namespace Padam87\ImageFilterBundle\Hint;

/**
 * The size a preset needs of the source: a preloader renders a vector page (or decodes a large JPEG) at about this
 * size, instead of at a fixed resolution that is far too large for a thumbnail, or too small for a large preset.
 *
 * fit: the image goes inside the box (the larger side counts); cover: it fills the box (the smaller side counts).
 */
final readonly class SizeHint implements HintInterface
{
    public function __construct(
        public int $width,
        public int $height,
        public bool $cover = false,
    ) {
        if ($width < 1 || $height < 1) {
            throw new \InvalidArgumentException('A size hint needs a width and a height.');
        }
    }

    /**
     * The scale of a source of this size to the box
     */
    public function scale(float $width, float $height): float
    {
        // half a pixel over, so rounding never renders a pixel short of the box
        $x = ($this->width + 0.5) / $width;
        $y = ($this->height + 0.5) / $height;

        return $this->cover ? max($x, $y) : min($x, $y);
    }
}
