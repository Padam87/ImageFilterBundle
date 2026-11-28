<?php

declare(strict_types=1);

namespace Padam87\ImageFilterBundle\Preloader;

use Padam87\ImageFilterBundle\Exception\ImageFilterException;
use Padam87\ImageFilterBundle\Exception\PreloadFailedException;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

/**
 * Reads a page of a source into Imagick: through the first preloader that supports it, is available and succeeds,
 * otherwise Imagick reads the source itself.
 */
class PreloaderChain
{
    /** @var list<PreloaderInterface> */
    private array $preloaders;

    private LoggerInterface $logger;

    /**
     * @param iterable<PreloaderInterface> $preloaders by priority
     */
    public function __construct(iterable $preloaders = [], ?LoggerInterface $logger = null)
    {
        $this->preloaders = [...$preloaders];
        $this->logger = $logger ?? new NullLogger();
    }

    /**
     * @throws ImageFilterException a preloader with on_failure: fail failed, or Imagick can't read the source
     */
    public function read(\Imagick $image, string $path, int $page, string $mimeType): void
    {
        foreach ($this->preloaders as $preloader) {
            if (!$preloader->supports($path, $mimeType) || !$preloader->isAvailable()) {
                continue;
            }

            try {
                $png = $preloader->preload($path, $page);
            } catch (PreloadFailedException $e) {
                if (OnFailure::Fail === $preloader->onFailure()) {
                    throw new ImageFilterException(sprintf('Page %d of "%s": %s', $page, $path, $e->getMessage()), previous: $e);
                }

                $this->logger->info('Image filter preloader failed, falling back: {message}', ['message' => $e->getMessage(), 'path' => $path]);

                continue;
            }

            try {
                $image->readImage('png:' . $png);
            } catch (\ImagickException $e) {
                throw new ImageFilterException(sprintf('Page %d of "%s": %s', $page, $path, $e->getMessage()), previous: $e);
            } finally {
                @unlink($png);
            }

            return;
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
     * The page count and the first page's size: from the first preloader that knows it, otherwise Imagick's ping
     */
    public function probe(string $path, string $mimeType): ?Probe
    {
        foreach ($this->preloaders as $preloader) {
            if ($preloader->supports($path, $mimeType) && $preloader->isAvailable() && null !== $probe = $preloader->probe($path)) {
                return $probe;
            }
        }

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
}
