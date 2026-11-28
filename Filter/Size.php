<?php

declare(strict_types=1);

namespace Padam87\ImageFilterBundle\Filter;

use Padam87\ImageFilterBundle\Exception\ImageFilterException;

/**
 * @internal
 */
final class Size
{
    /**
     * The width and height options of a filter
     *
     * @param array<string, mixed> $options
     *
     * @return array{int, int}
     */
    public static function box(array $options): array
    {
        $width = (int) ($options['width'] ?? 0);
        $height = (int) ($options['height'] ?? 0);

        if ($width < 1 || $height < 1) {
            throw new ImageFilterException('The filter needs a width and a height.');
        }

        return [$width, $height];
    }

    public static function fits(\Imagick $image, int $width, int $height): bool
    {
        return $image->getImageWidth() <= $width && $image->getImageHeight() <= $height;
    }
}
