<?php

declare(strict_types=1);

namespace Padam87\ImageFilterBundle\Preloader;

use Padam87\ImageFilterBundle\Exception\PreloadFailedException;

/**
 * Renders a page of a source to a PNG before Imagick reads it, with a tool that reads that kind of file better than
 * Imagick does (or that Imagick can't read at all, like videos).
 *
 * The first preloader that supports the file, is available and succeeds gives the PNG; without one, Imagick reads
 * the source itself.
 */
interface PreloaderInterface
{
    public function supports(string $path, string $mimeType): bool;

    /**
     * The tool is installed; a missing tool is skipped, never a failure
     */
    public function isAvailable(): bool;

    /**
     * What the chain does when preload() throws
     */
    public function onFailure(): OnFailure;

    /**
     * @return string a temporary PNG, deleted by the caller
     *
     * @throws PreloadFailedException the tool failed on the file
     */
    public function preload(string $path, int $page = 1): string;

    /**
     * The page count and the size of the first page, or null to leave it to the next preloader (or Imagick)
     */
    public function probe(string $path): ?Probe;
}
