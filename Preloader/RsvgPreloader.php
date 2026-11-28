<?php

declare(strict_types=1);

namespace Padam87\ImageFilterBundle\Preloader;

use Padam87\ImageFilterBundle\Exception\PreloadFailedException;
use Padam87\ImageFilterBundle\Hint\Hints;
use Padam87\ImageFilterBundle\Hint\SizeHint;

/**
 * SVGs with librsvg: Imagick's own renderer can't read embedded images and can take minutes on large files.
 *
 * Rendered at the size hint (a cover hint needs the SVG's own size, read from its root element), or at the
 * configured width; a failure falls back to Imagick by default, its image of a simple SVG is still fine.
 */
class RsvgPreloader extends AbstractProcessPreloader
{
    /** CSS pixels of a unit */
    private const array UNITS = ['' => 1, 'px' => 1, 'pt' => 96 / 72, 'pc' => 16, 'mm' => 96 / 25.4, 'cm' => 96 / 2.54, 'in' => 96];

    public function __construct(
        string $binary = 'rsvg-convert',
        OnFailure $onFailure = OnFailure::Fallback,
        int $timeout = 30,
        private readonly int $width = 2000,
        private readonly int $maxSize = 8000,
    ) {
        parent::__construct($binary, $onFailure, $timeout);
    }

    public function supports(string $path, string $mimeType): bool
    {
        return 'image/svg+xml' === $mimeType || 'svg' === $this->extension($path);
    }

    public function preload(string $path, int $page = 1, Hints $hints = new Hints()): string
    {
        $hint = $hints->size();
        if (1 !== $page) {
            throw new PreloadFailedException('An SVG has one page.');
        }

        return $this->render(fn (string $png) => [
            $this->binary, ...$this->size($path, $hint), '--keep-aspect-ratio', '--format', 'png', '--output', $png, $path,
        ]);
    }

    /**
     * @return list<string> the size arguments
     */
    private function size(string $path, ?SizeHint $hint): array
    {
        if (null === $hint) {
            return ['--width', (string) $this->width];
        }

        if (!$hint->cover) {
            // keep-aspect-ratio: inside the box
            return ['--width', (string) min($this->maxSize, $hint->width), '--height', (string) min($this->maxSize, $hint->height)];
        }

        if (null === $size = $this->intrinsicSize($path)) {
            return ['--width', (string) max($this->width, $hint->width, $hint->height)];
        }

        $scale = $hint->scale(...$size);

        return [
            '--width', (string) min($this->maxSize, (int) ceil($size[0] * $scale)),
            '--height', (string) min($this->maxSize, (int) ceil($size[1] * $scale)),
        ];
    }

    /**
     * The width and height of the root element (or its viewBox), in CSS pixels
     *
     * @return array{float, float}|null
     */
    private function intrinsicSize(string $path): ?array
    {
        $head = (string) @file_get_contents($path, length: 8192);

        if (!preg_match('~<svg\b[^>]*>~is', $head, $root)) {
            return null;
        }

        $width = $this->length($root[0], 'width');
        $height = $this->length($root[0], 'height');

        if (null !== $width && null !== $height) {
            return [$width, $height];
        }

        if (preg_match('~\bviewBox\s*=\s*["\']\s*[-\d.e]+[\s,]+[-\d.e]+[\s,]+([\d.e]+)[\s,]+([\d.e]+)~i', $root[0], $m) && (float) $m[1] > 0 && (float) $m[2] > 0) {
            return [(float) $m[1], (float) $m[2]];
        }

        return null;
    }

    private function length(string $element, string $attribute): ?float
    {
        // not stroke-width
        if (!preg_match('~(?<![-\w])' . $attribute . '\s*=\s*["\']\s*([\d.]+)\s*(px|pt|pc|mm|cm|in)?\s*["\']~i', $element, $m)) {
            return null;
        }

        $length = (float) $m[1] * self::UNITS[strtolower($m[2] ?? '')];

        return $length > 0 ? $length : null;
    }
}
