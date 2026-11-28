<?php

declare(strict_types=1);

namespace Padam87\ImageFilterBundle\Preset;

/**
 * One configured output: the format, the quality and the filters a source page is turned into.
 */
final readonly class Preset
{
    /**
     * @param array<string, array<string, mixed>> $filters filter name => options, applied in this order
     */
    public function __construct(
        public string $name,
        public string $format = 'webp',
        public int $quality = 80,
        public string $background = 'transparent',
        public ?string $version = null,
        public bool $passthrough = false,
        public bool $auto = false,
        public bool $strip = true,
        public int $resolution = 144,
        public array $filters = [],
    ) {
    }

    /**
     * The directory of the generated files under the media directory: the preset, and its version when it has one,
     * so a new version never serves the files of the old one.
     */
    public function directory(): string
    {
        return null === $this->version ? $this->name : $this->name . '/v' . $this->version;
    }

    /**
     * A passthrough preset links images as they are, in their own format; anything else (a PDF, a video) is
     * rendered as with any other preset.
     */
    public function passesThrough(string $mimeType): bool
    {
        return $this->passthrough && str_starts_with($mimeType, 'image/');
    }
}
