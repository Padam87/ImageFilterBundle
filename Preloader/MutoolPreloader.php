<?php

declare(strict_types=1);

namespace Padam87\ImageFilterBundle\Preloader;

use Padam87\ImageFilterBundle\Exception\PreloadFailedException;
use Padam87\ImageFilterBundle\Hint\Hints;

/**
 * PDF, XPS and EPUB pages with MuPDF: faster and more faithful than Imagick's Ghostscript delegate.
 *
 * With a size hint, the page is drawn at the resolution that gives that size (an A0 poster's thumbnail is not drawn
 * at 9000 pixels first); without one, at the configured resolution.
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

    /** @var array<string, list<array{float, float}>> */
    private array $pages = [];

    public function __construct(
        string $binary = 'mutool',
        OnFailure $onFailure = OnFailure::Fail,
        int $timeout = 60,
        private readonly int $resolution = 144,
        private readonly int $maxResolution = 600,
    ) {
        parent::__construct($binary, $onFailure, $timeout);
    }

    public function supports(string $path, string $mimeType): bool
    {
        return in_array($mimeType, self::MIME_TYPES, true);
    }

    public function preload(string $path, int $page = 1, Hints $hints = new Hints()): string
    {
        $hint = $hints->size();
        $pages = $this->pages($path);

        // mutool draws the last page for a page past it
        if ($page < 1 || $page > count($pages)) {
            throw new PreloadFailedException(sprintf('"%s" has no page %d.', $path, $page));
        }

        $resolution = $this->resolution;

        if (null !== $hint && $pages[$page - 1][0] > 0 && $pages[$page - 1][1] > 0) {
            // the page sizes are in points, 72 to the inch
            $resolution = min($this->maxResolution, 72 * $hint->scale(...$pages[$page - 1]));
        }

        return $this->render(fn (string $png) => [
            $this->binary, 'draw', '-q', '-r', sprintf('%.3F', max(1, $resolution)), '-F', 'png', '-o', $png, $path, (string) $page,
        ]);
    }

    public function probe(string $path): ?Probe
    {
        if (!$this->isAvailable()) {
            return null;
        }

        try {
            $pages = $this->pages($path);
        } catch (PreloadFailedException) {
            return null;
        }

        return new Probe(count($pages), (int) round($pages[0][0]), (int) round($pages[0][1]));
    }

    /**
     * The size of every page, in points, turned with the page: one mutool pages, kept for the pages of the same file
     * (a worker generating every page of a long PDF asks for each)
     *
     * @return list<array{float, float}>
     *
     * @throws PreloadFailedException
     */
    private function pages(string $path): array
    {
        $key = $path . ':' . @filemtime($path);

        if (isset($this->pages[$key])) {
            return $this->pages[$key];
        }

        $output = $this->run([$this->binary, 'pages', $path])->getOutput();

        preg_match_all('~<page pagenum="\d+">(.*?)</page>~s', $output, $matches);

        if ([] === $matches[1]) {
            throw new PreloadFailedException(sprintf('"%s" has no pages.', $path));
        }

        if (count($this->pages) >= 100) {
            $this->pages = [];
        }

        return $this->pages[$key] = array_map($this->size(...), $matches[1]);
    }

    /**
     * The visible (crop) box of the page, turned with the page
     *
     * @return array{float, float}
     */
    private function size(string $page): array
    {
        foreach (['CropBox', 'MediaBox'] as $name) {
            if (preg_match('~<' . $name . ' l="([-\d.]+)" b="([-\d.]+)" r="([-\d.]+)" t="([-\d.]+)"~', $page, $m)) {
                $width = abs((float) $m[3] - (float) $m[1]);
                $height = abs((float) $m[4] - (float) $m[2]);

                if (preg_match('~<Rotate v="(-?\d+)"~', $page, $r) && 0 !== intdiv((int) $r[1], 90) % 2) {
                    return [$height, $width];
                }

                return [$width, $height];
            }
        }

        return [0.0, 0.0];
    }
}
