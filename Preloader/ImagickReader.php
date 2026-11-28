<?php

declare(strict_types=1);

namespace Padam87\ImageFilterBundle\Preloader;

use Padam87\ImageFilterBundle\Exception\ImageFilterException;
use Padam87\ImageFilterBundle\Hint\Hints;
use Padam87\ImageFilterBundle\Hint\SizeHint;

/**
 * Reads a page into Imagick: the PNG a preloader rendered of it, or the source itself when no preloader did (none
 * supports the file, its tool is missing, or it failed and fell back).
 *
 * Reading a source itself, it follows the size hint too, so the output doesn't depend on which tools are installed:
 *
 * - JPEGs: no preloader reads them, so this is the only place a size hint can help them. libjpeg decodes at 1/2, 1/4
 *   or 1/8 straight away, so a 6000 pixel photo's thumbnail doesn't decode 6000 pixels first
 * - vector sources Imagick reads through its delegates (a PDF without mutool, an SVG without rsvg): read at the
 *   resolution that gives the size, instead of the preset's fixed one
 */
class ImagickReader
{
    /** Read through a delegate (Ghostscript, Imagick's SVG renderer): their resolution follows the size hint */
    private const array VECTOR_MIME_TYPES = [
        'application/pdf',
        'application/x-pdf',
        'application/postscript',
        'application/eps',
        'image/eps',
        'image/x-eps',
        'image/svg+xml',
    ];

    public function __construct(private readonly int $maxResolution = 600)
    {
    }

    /**
     * @throws ImageFilterException Imagick can't read the source, or it has no such page
     */
    public function read(\Imagick $image, string $path, int $page, string $mimeType, Hints $hints = new Hints()): void
    {
        if (null !== $size = $hints->size()) {
            match (true) {
                'image/jpeg' === $mimeType => $this->decodeJpegAt($image, $size),
                in_array($mimeType, self::VECTOR_MIME_TYPES, true) => $this->readVectorAt($image, $path, $page, $size),
                default => null,
            };
        }

        try {
            $image->readImage($path . '[' . ($page - 1) . ']');
        } catch (\ImagickException $e) {
            throw new ImageFilterException(sprintf('Page %d of "%s": %s', $page, $path, $e->getMessage()), previous: $e);
        }

        // a page past the last one of a multi-page file reads as nothing in some Imagick versions
        if (0 === $image->getNumberImages()) {
            throw new ImageFilterException(sprintf('"%s" has no page %d.', $path, $page));
        }
    }

    /**
     * The page count and the first page's size, from Imagick's ping
     */
    public function probe(string $path): ?Probe
    {
        $image = new \Imagick();

        try {
            $image->pingImage($path);
        } catch (\ImagickException) {
            return null;
        }

        // the frames of an animation are not pages
        $pages = in_array(strtolower($image->getImageFormat()), ['gif', 'webp', 'apng', 'png'], true) ? 1 : $image->getNumberImages();
        $image->setIteratorIndex(0);

        return new Probe(max(1, $pages), $image->getImageWidth(), $image->getImageHeight());
    }

    /**
     * libjpeg picks the largest reduction that still gives no less than this: twice the box, so the resize after it
     * still has detail to work with
     */
    private function decodeJpegAt(\Imagick $image, SizeHint $hint): void
    {
        $image->setOption('jpeg:size', sprintf('%dx%d', 2 * $hint->width, 2 * $hint->height));
    }

    /**
     * The page's size from a ping at 72 DPI (points), the resolution that gives the box from it
     */
    private function readVectorAt(\Imagick $image, string $path, int $page, SizeHint $hint): void
    {
        $ping = new \Imagick();

        try {
            $ping->pingImage($path . '[' . ($page - 1) . ']');
            $width = $ping->getImageWidth();
            $height = $ping->getImageHeight();
        } catch (\ImagickException) {
            // the read itself tells what is wrong with it
            return;
        } finally {
            $ping->clear();
        }

        if ($width > 0 && $height > 0) {
            $resolution = max(1, min($this->maxResolution, 72 * $hint->scale($width, $height)));
            $image->setResolution($resolution, $resolution);
        }
    }
}
