<?php

declare(strict_types=1);

namespace Padam87\ImageFilterBundle\Filter;

use Padam87\ImageFilterBundle\Preset\Preset;

/**
 * One step of a preset, with the options the preset gives it. Register your own with #[AsImageFilter('name')].
 */
interface FilterInterface
{
    /**
     * @param array<string, mixed> $options
     */
    public function apply(\Imagick $image, array $options, Preset $preset): void;
}
