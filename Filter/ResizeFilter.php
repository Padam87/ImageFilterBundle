<?php

declare(strict_types=1);

namespace Padam87\ImageFilterBundle\Filter;

use Padam87\ImageFilterBundle\Preset\Preset;

/**
 * Resizes to the box (bestfit: within it, keeping the aspect ratio), up or down, with Lanczos; fill pads it to the box
 * with the preset's background.
 *
 * options: width, height, bestfit (true), fill (false)
 */
final class ResizeFilter implements FilterInterface
{
    public const string NAME = 'resize';

    public function apply(\Imagick $image, array $options, Preset $preset): void
    {
        [$width, $height] = Size::box($options);
        $bestfit = $options['bestfit'] ?? true;

        $image->resizeImage($width, $height, \Imagick::FILTER_LANCZOS, 1, $bestfit);

        if ($bestfit && ($options['fill'] ?? false)) {
            PadFilter::pad($image, $width, $height, $preset->background);
        }
    }
}
