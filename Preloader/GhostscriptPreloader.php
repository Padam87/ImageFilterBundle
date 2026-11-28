<?php

declare(strict_types=1);

namespace Padam87\ImageFilterBundle\Preloader;

/**
 * EPS and PostScript with Ghostscript directly: through Imagick the colours come out crude and fully saturated, and
 * an EPS gets a whole page around it instead of its bounding box.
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
    ) {
        parent::__construct($binary, $onFailure, $timeout);
    }

    public function supports(string $path, string $mimeType): bool
    {
        return in_array($mimeType, ['application/postscript', 'image/x-eps', 'application/eps', 'image/eps'], true)
            || in_array($this->extension($path), ['eps', 'epsf', 'epsi', 'ps'], true);
    }

    public function preload(string $path, int $page = 1): string
    {
        $eps = 'ps' !== $this->extension($path);

        return $this->render(fn (string $png) => [
            $this->binary, '-q', '-dSAFER', '-dBATCH', '-dNOPAUSE',
            ...($eps ? ['-dEPSCrop'] : []),
            '-dFirstPage=' . $page, '-dLastPage=' . $page,
            '-sDEVICE=pngalpha',
            '-r' . $this->resolution,
            '-dTextAlphaBits=4', '-dGraphicsAlphaBits=4',
            '-sOutputFile=' . $png,
            $path,
        ]);
    }
}
