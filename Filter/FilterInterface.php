<?php

declare(strict_types=1);

namespace Padam87\ImageFilterBundle\Filter;

use Padam87\ImageFilterBundle\Hint\HintInterface;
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

    /**
     * What the filter tells of what it needs of the source, with these options: a SizeHint for a filter that scales
     * to a box. Usually a generator; a filter with nothing to tell yields nothing.
     *
     * @param array<string, mixed> $options
     *
     * @return iterable<HintInterface>
     */
    public function hints(array $options): iterable;
}
