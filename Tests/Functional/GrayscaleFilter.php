<?php

declare(strict_types=1);

namespace Padam87\ImageFilterBundle\Tests\Functional;

use Padam87\ImageFilterBundle\Attribute\AsImageFilter;
use Padam87\ImageFilterBundle\Filter\FilterInterface;
use Padam87\ImageFilterBundle\Preset\Preset;

/**
 * An app's own filter, registered by its attribute
 */
#[AsImageFilter('grayscale')]
final class GrayscaleFilter implements FilterInterface
{
    public function apply(\Imagick $image, array $options, Preset $preset): void
    {
        $image->transformImageColorspace(\Imagick::COLORSPACE_GRAY);
    }

    public function hints(array $options): iterable
    {
        yield from [];
    }
}
