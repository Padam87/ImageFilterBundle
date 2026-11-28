<?php

declare(strict_types=1);

namespace Padam87\ImageFilterBundle\Preloader;

use Padam87\ImageFilterBundle\Hint\Hints;

/**
 * EPS and PostScript with Ghostscript directly: through Imagick the colours come out crude and fully saturated, and
 * an EPS gets a whole page around it instead of its bounding box.
 *
 * With a size hint, an EPS is drawn at the resolution that gives that size (from its bounding box); PostScript, whose
 * page sizes are not known before drawing, at the configured resolution.
 *
 * PDFs are mutool's; with mutool disabled or missing, Imagick reads them with Ghostscript anyway.
 */
class GhostscriptPreloader extends AbstractProcessPreloader
{
    public function __construct(
        string $binary = 'gs',
        OnFailure $onFailure = OnFailure::Fallback,
        int $timeout = 30,
        private readonly int $resolution = 144,
        private readonly int $maxResolution = 600,
    ) {
        parent::__construct($binary, $onFailure, $timeout);
    }

    public function supports(string $path, string $mimeType): bool
    {
        return in_array($mimeType, ['application/postscript', 'image/x-eps', 'application/eps', 'image/eps'], true)
            || in_array($this->extension($path), ['eps', 'epsf', 'epsi', 'ps'], true);
    }

    public function preload(string $path, int $page = 1, Hints $hints = new Hints()): string
    {
        $hint = $hints->size();
        $eps = 'ps' !== $this->extension($path);
        $resolution = $this->resolution;

        if (null !== $hint && $eps && null !== $box = $this->boundingBox($path)) {
            $resolution = min($this->maxResolution, 72 * $hint->scale(...$box));
        }

        return $this->render(fn (string $png) => [
            $this->binary, '-q', '-dSAFER', '-dBATCH', '-dNOPAUSE',
            ...($eps ? ['-dEPSCrop'] : []),
            '-dFirstPage=' . $page, '-dLastPage=' . $page,
            '-sDEVICE=pngalpha',
            '-r' . sprintf('%.3F', max(1, $resolution)),
            '-dTextAlphaBits=4', '-dGraphicsAlphaBits=4',
            '-sOutputFile=' . $png,
            $path,
        ]);
    }

    /**
     * The width and height of the EPS's bounding box, in points, from its header
     *
     * @return array{float, float}|null
     */
    private function boundingBox(string $path): ?array
    {
        $head = (string) @file_get_contents($path, length: 16384);

        foreach (['%%HiResBoundingBox:', '%%BoundingBox:'] as $comment) {
            if (preg_match('~^' . preg_quote($comment, '~') . '\s*([-\d.]+)\s+([-\d.]+)\s+([-\d.]+)\s+([-\d.]+)~m', $head, $m)) {
                $width = (float) $m[3] - (float) $m[1];
                $height = (float) $m[4] - (float) $m[2];

                if ($width > 0 && $height > 0) {
                    return [$width, $height];
                }
            }
        }

        return null;
    }
}
