<?php

declare(strict_types=1);

namespace Padam87\ImageFilterBundle\Preloader;

/**
 * SVGs with librsvg: Imagick's own renderer can't read embedded images and can take minutes on large files.
 *
 * Rendered at a fixed width (the presets downscale it); a failure falls back to Imagick by default, its image of a
 * simple SVG is still fine.
 */
class RsvgPreloader extends AbstractProcessPreloader
{
    public function __construct(
        string $binary = 'rsvg-convert',
        OnFailure $onFailure = OnFailure::Fallback,
        int $timeout = 30,
        private readonly int $width = 2000,
    ) {
        parent::__construct($binary, $onFailure, $timeout);
    }

    public function supports(string $path, string $mimeType): bool
    {
        return 'image/svg+xml' === $mimeType || 'svg' === $this->extension($path);
    }

    public function preload(string $path, int $page = 1): string
    {
        if (1 !== $page) {
            throw new \Padam87\ImageFilterBundle\Exception\PreloadFailedException('An SVG has one page.');
        }

        return $this->render(fn (string $png) => [
            $this->binary, '--width', (string) $this->width, '--keep-aspect-ratio', '--format', 'png', '--output', $png, $path,
        ]);
    }
}
