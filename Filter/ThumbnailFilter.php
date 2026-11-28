<?php

declare(strict_types=1);

namespace Padam87\ImageFilterBundle\Filter;

use Padam87\ImageFilterBundle\Preset\Preset;
use Padam87\ImageFilterBundle\Hint\SizeHint;

/**
 * Fits the image in the box (bestfit) or scales it to exactly that size; fill pads it to the box with the preset's
 * background. Imagick's thumbnail: fast, and strips the profiles.
 *
 * options: width, height, bestfit (true), fill (false), upscale (true)
 */
final class ThumbnailFilter implements FilterInterface
{
    public const string NAME = 'thumbnail';

    public function apply(\Imagick $image, array $options, Preset $preset): void
    {
        [$width, $height] = Size::box($options);
        $bestfit = $options['bestfit'] ?? true;

        if (!($options['upscale'] ?? true) && Size::fits($image, $width, $height)) {
            if ($options['fill'] ?? false) {
                PadFilter::pad($image, $width, $height, $preset->background);
            }

            return;
        }

        $image->setImageBackgroundColor($preset->background);
        $image->thumbnailImage($width, $height, $bestfit, $bestfit && ($options['fill'] ?? false));
    }

    public function hints(array $options): iterable
    {
        [$width, $height] = Size::box($options);

        // exact (not bestfit): both sides are scaled to the box
        yield new SizeHint($width, $height, !($options['bestfit'] ?? true));
    }
}
