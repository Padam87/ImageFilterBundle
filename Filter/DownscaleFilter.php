<?php

declare(strict_types=1);

namespace Padam87\ImageFilterBundle\Filter;

use Padam87\ImageFilterBundle\Preset\Preset;
use Padam87\ImageFilterBundle\Hint\SizeHint;

/**
 * Fits the image in the box, keeping the aspect ratio; a smaller one is left as it is
 *
 * options: width, height
 */
final class DownscaleFilter implements FilterInterface
{
    public const string NAME = 'downscale';

    public function apply(\Imagick $image, array $options, Preset $preset): void
    {
        [$width, $height] = Size::box($options);

        if (!Size::fits($image, $width, $height)) {
            $image->resizeImage($width, $height, \Imagick::FILTER_LANCZOS, 1, true);
        }
    }

    public function hints(array $options): iterable
    {
        [$width, $height] = Size::box($options);

        yield new SizeHint($width, $height);
    }
}
