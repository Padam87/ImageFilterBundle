<?php

declare(strict_types=1);

namespace Padam87\ImageFilterBundle\Preloader;

use Padam87\ImageFilterBundle\Exception\PreloadFailedException;

/**
 * PDF, XPS and EPUB pages with MuPDF: faster and more faithful than Imagick's Ghostscript delegate.
 *
 * mutool also fails on a broken file it repaired and drew with errors, so by default its failure is final: no image
 * rather than the wrong one Ghostscript would draw.
 */
class MutoolPreloader extends AbstractProcessPreloader
{
    private const array MIME_TYPES = [
        'application/pdf',
        'application/x-pdf',
        'application/vnd.ms-xpsdocument',
        'application/oxps',
        'application/epub+zip',
    ];

    /** @var array<string, int> */
    private array $pageCounts = [];

    public function __construct(
        string $binary = 'mutool',
        OnFailure $onFailure = OnFailure::Fail,
        int $timeout = 60,
        private readonly int $resolution = 144,
    ) {
        parent::__construct($binary, $onFailure, $timeout);
    }

    public function supports(string $path, string $mimeType): bool
    {
        return in_array($mimeType, self::MIME_TYPES, true);
    }

    public function preload(string $path, int $page = 1): string
    {
        // mutool draws the last page for a page past it
        if ($page < 1 || $page > $this->pageCount($path)) {
            throw new PreloadFailedException(sprintf('"%s" has no page %d.', $path, $page));
        }

        return $this->render(fn (string $png) => [
            $this->binary, 'draw', '-q', '-r', (string) $this->resolution, '-F', 'png', '-o', $png, $path, (string) $page,
        ]);
    }

    public function probe(string $path): ?Probe
    {
        if (!$this->isAvailable()) {
            return null;
        }

        try {
            $count = $this->pageCount($path);
            $box = $this->run([$this->binary, 'pages', $path, '1'])->getOutput();
        } catch (PreloadFailedException) {
            return null;
        }

        [$width, $height] = $this->size($box);

        return new Probe($count, $width, $height);
    }

    /**
     * Counted by mutool pages, which works for XPS and EPUB too (unlike the PDF trailer's page count)
     *
     * @throws PreloadFailedException
     */
    private function pageCount(string $path): int
    {
        // a worker generating every page of a long PDF asks it for each page
        $key = $path . ':' . @filemtime($path);

        if (isset($this->pageCounts[$key])) {
            return $this->pageCounts[$key];
        }

        $count = preg_match_all('~<page pagenum="~', $this->run([$this->binary, 'pages', $path])->getOutput());

        if ($count < 1) {
            throw new PreloadFailedException(sprintf('"%s" has no pages.', $path));
        }

        if (count($this->pageCounts) >= 100) {
            $this->pageCounts = [];
        }

        return $this->pageCounts[$key] = $count;
    }

    /**
     * The visible (crop) box of the page, in points, turned with the page
     *
     * @return array{int, int}
     */
    private function size(string $pages): array
    {
        $box = null;

        foreach (['CropBox', 'MediaBox'] as $name) {
            if (preg_match('~<' . $name . ' l="([-\d.]+)" b="([-\d.]+)" r="([-\d.]+)" t="([-\d.]+)"~', $pages, $m)) {
                $box = $m;

                break;
            }
        }

        if (null === $box) {
            return [0, 0];
        }

        $width = (int) round(abs((float) $box[3] - (float) $box[1]));
        $height = (int) round(abs((float) $box[4] - (float) $box[2]));

        if (preg_match('~<Rotate v="(-?\d+)"~', $pages, $m) && 0 !== ((int) $m[1] / 90) % 2) {
            return [$height, $width];
        }

        return [$width, $height];
    }
}
