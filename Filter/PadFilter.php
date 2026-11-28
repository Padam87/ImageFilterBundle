<?php

declare(strict_types=1);

namespace Padam87\ImageFilterBundle\Filter;

use Padam87\ImageFilterBundle\Preset\Preset;

/**
 * Puts the image on a canvas of the box's size, in the middle, with the preset's background; a larger image is cut
 * to the box (put a downscale or a thumbnail before it)
 *
 * options: width, height
 */
final class PadFilter implements FilterInterface
{
    public const string NAME = 'pad';

    public function apply(\Imagick $image, array $options, Preset $preset): void
    {
        [$width, $height] = Size::box($options);

        self::pad($image, $width, $height, $preset->background);
    }

    public static function pad(\Imagick $image, int $width, int $height, string $background): void
    {
        $image->setImageBackgroundColor($background);
        $image->extentImage(
            $width,
            $height,
            -intdiv($width - $image->getImageWidth(), 2),
            -intdiv($height - $image->getImageHeight(), 2),
        );
        $image->setImagePage(0, 0, 0, 0);
    }

    public function hints(array $options): iterable
    {
        // the canvas around the image: the image itself is sized by the filters before it
        yield from [];
    }
}
