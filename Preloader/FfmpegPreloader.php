<?php

declare(strict_types=1);

namespace Padam87\ImageFilterBundle\Preloader;

use Padam87\ImageFilterBundle\Exception\PreloadFailedException;

/**
 * A frame of a video: Imagick can't read videos, so without ffmpeg they have no image.
 */
class FfmpegPreloader extends AbstractProcessPreloader
{
    public function __construct(
        string $binary = 'ffmpeg',
        OnFailure $onFailure = OnFailure::Fail,
        int $timeout = 30,
        private readonly string $ffprobeBinary = 'ffprobe',
        private readonly float $seek = 1.0,
    ) {
        parent::__construct($binary, $onFailure, $timeout);
    }

    public function supports(string $path, string $mimeType): bool
    {
        return str_starts_with($mimeType, 'video/');
    }

    public function preload(string $path, int $page = 1): string
    {
        try {
            return $this->frame($path, $this->seek);
        } catch (PreloadFailedException $e) {
            // shorter than the seek: the first frame
            if ($this->seek > 0) {
                return $this->frame($path, 0);
            }

            throw $e;
        }
    }

    public function probe(string $path): ?Probe
    {
        try {
            $output = $this->run([
                $this->ffprobeBinary, '-v', 'error', '-select_streams', 'v:0', '-show_entries', 'stream=width,height', '-of', 'csv=p=0', $path,
            ])->getOutput();
        } catch (\RuntimeException) {
            return null;
        }

        if (!preg_match('~^(\d+),(\d+)~', trim($output), $m)) {
            return null;
        }

        return new Probe(1, (int) $m[1], (int) $m[2]);
    }

    private function frame(string $path, float $seek): string
    {
        return $this->render(fn (string $png) => [
            $this->binary, '-v', 'error', '-y', '-ss', sprintf('%.3F', $seek), '-i', $path, '-frames:v', '1', '-f', 'image2', '-c:v', 'png', $png,
        ]);
    }
}
