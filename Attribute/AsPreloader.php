<?php

declare(strict_types=1);

namespace Padam87\ImageFilterBundle\Attribute;

/**
 * Registers a PreloaderInterface service; the built-in ones are mutool 40, rsvg 30, ghostscript 20, ffmpeg 10
 */
#[\Attribute(\Attribute::TARGET_CLASS)]
final readonly class AsPreloader
{
    public function __construct(public int $priority = 0)
    {
    }
}
