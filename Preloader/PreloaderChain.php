<?php

declare(strict_types=1);

namespace Padam87\ImageFilterBundle\Preloader;

use Padam87\ImageFilterBundle\Exception\ImageFilterException;
use Padam87\ImageFilterBundle\Exception\PreloadFailedException;
use Padam87\ImageFilterBundle\Exception\PreloaderUnavailableException;
use Padam87\ImageFilterBundle\Hint\Hints;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

/**
 * The preloaders, by priority: the first one that supports the file and succeeds renders the page. An enabled
 * preloader is expected to work: one whose tool is not installed fails loudly, it is never skipped silently.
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
     * @return string|null a temporary PNG of the page, deleted by the caller; null: no preloader rendered it (none
     *                     supports the file, or they failed and fell back)
     *
     * @throws ImageFilterException          a preloader with on_failure: fail failed
     * @throws PreloaderUnavailableException a preloader that supports the file has no tool
     */
    public function preload(string $path, int $page, string $mimeType, Hints $hints = new Hints()): ?string
    {
        foreach ($this->preloaders as $preloader) {
            if (!$preloader->supports($path, $mimeType)) {
                continue;
            }

            $this->assertAvailable($preloader);

            try {
                return $preloader->preload($path, $page, $hints);
            } catch (PreloadFailedException $e) {
                if (OnFailure::Fail === $preloader->onFailure()) {
                    throw new ImageFilterException(sprintf('Page %d of "%s": %s', $page, $path, $e->getMessage()), previous: $e);
                }

                $this->logger->info('Image filter preloader failed, falling back: {message}', ['message' => $e->getMessage(), 'path' => $path]);
            }
        }

        return null;
    }

    /**
     * The page count and the first page's size, from the first preloader that knows it; null: none does
     *
     * @throws PreloaderUnavailableException a preloader that supports the file has no tool
     */
    public function probe(string $path, string $mimeType): ?Probe
    {
        foreach ($this->preloaders as $preloader) {
            if (!$preloader->supports($path, $mimeType)) {
                continue;
            }

            $this->assertAvailable($preloader);

            if (null !== $probe = $preloader->probe($path)) {
                return $probe;
            }
        }

        return null;
    }

    private function assertAvailable(PreloaderInterface $preloader): void
    {
        if (!$preloader->isAvailable()) {
            throw new PreloaderUnavailableException(sprintf(
                'The %s is enabled, but its tool is not installed: install it, or disable the preloader.',
                $preloader instanceof AbstractProcessPreloader ? sprintf('%s preloader (%s)', $preloader::class, $preloader->binary()) : $preloader::class,
            ));
        }
    }
}
