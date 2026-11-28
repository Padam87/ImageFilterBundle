<?php

declare(strict_types=1);

namespace Padam87\ImageFilterBundle\Preloader;

use Padam87\ImageFilterBundle\Exception\PreloadFailedException;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

/**
 * A preloader running a command line tool
 */
abstract class AbstractProcessPreloader implements PreloaderInterface
{
    private ?bool $available = null;

    public function __construct(
        protected readonly string $binary,
        protected readonly OnFailure $onFailure,
        protected readonly int $timeout,
    ) {
    }

    public function isAvailable(): bool
    {
        return $this->available ??= $this->find($this->binary);
    }

    public function binary(): string
    {
        return $this->binary;
    }

    public function onFailure(): OnFailure
    {
        return $this->onFailure;
    }

    public function probe(string $path): ?Probe
    {
        return null;
    }

    /**
     * @param list<string> $command
     *
     * @throws PreloadFailedException
     */
    protected function run(array $command): Process
    {
        $process = new Process($command);
        $process->setTimeout($this->timeout);

        try {
            $process->run();
        } catch (\Symfony\Component\Process\Exception\RuntimeException $e) {
            throw new PreloadFailedException(sprintf('%s: %s', $command[0], $e->getMessage()), previous: $e);
        }

        if (!$process->isSuccessful()) {
            throw new PreloadFailedException(sprintf('%s failed: %s', $command[0], trim($process->getErrorOutput() ?: $process->getOutput())));
        }

        return $process;
    }

    /**
     * Runs the command writing the PNG, and checks it wrote one
     *
     * @param \Closure(string): list<string> $command gets the PNG's path
     *
     * @throws PreloadFailedException
     */
    protected function render(\Closure $command): string
    {
        $png = $this->temporaryFile();

        try {
            $this->run($command($png));

            clearstatcache(true, $png);

            if (!is_file($png) || 0 === filesize($png)) {
                throw new PreloadFailedException(sprintf('%s wrote no image.', $this->binary));
            }
        } catch (PreloadFailedException $e) {
            @unlink($png);

            throw $e;
        }

        return $png;
    }

    protected function temporaryFile(): string
    {
        // the tools pick the format by the extension, so not tempnam()
        return sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'image_filter_' . bin2hex(random_bytes(8)) . '.png';
    }

    protected function extension(string $path): string
    {
        return strtolower(pathinfo($path, PATHINFO_EXTENSION));
    }

    private function find(string $binary): bool
    {
        if (str_contains($binary, '/')) {
            return is_file($binary) && is_executable($binary);
        }

        return null !== new ExecutableFinder()->find($binary);
    }
}
