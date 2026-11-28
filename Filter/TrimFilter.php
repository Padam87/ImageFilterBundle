<?php

declare(strict_types=1);

namespace Padam87\ImageFilterBundle\Filter;

use Padam87\ImageFilterBundle\Preset\Preset;

/**
 * Cuts the border of the corners' colour (or transparency) off
 *
 * options: fuzz (0, a share of the colour range: 0.05 trims near-white too)
 */
final class TrimFilter implements FilterInterface
{
    public const string NAME = 'trim';

    public function apply(\Imagick $image, array $options, Preset $preset): void
    {
        $fuzz = (float) ($options['fuzz'] ?? 0) * \Imagick::getQuantum();

        // a single colour image has nothing to trim against, and would collapse to a pixel
        $trimmed = clone $image;
        $trimmed->trimImage($fuzz);

        if ($trimmed->getImageWidth() > 1 && $trimmed->getImageHeight() > 1) {
            $image->trimImage($fuzz);
            $image->setImagePage(0, 0, 0, 0);
        }

        $trimmed->clear();
    }

    public function hints(array $options): iterable
    {
        // how much it cuts depends on the image
        yield from [];
    }
}
