<?php

declare(strict_types=1);

namespace Padam87\ImageFilterBundle\Attribute;

/**
 * Registers a FilterInterface service under the name the presets use it by
 */
#[\Attribute(\Attribute::TARGET_CLASS)]
final readonly class AsImageFilter
{
    public function __construct(public string $name)
    {
    }
}
