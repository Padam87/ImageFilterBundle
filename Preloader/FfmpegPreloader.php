<?php

declare(strict_types=1);

namespace Padam87\ImageFilterBundle\Preloader;

use Padam87\ImageFilterBundle\Exception\PreloadFailedException;
use Padam87\ImageFilterBundle\Hint\Hints;
use Padam87\ImageFilterBundle\Hint\SizeHint;

/**
 * A frame of a video: Imagick can't read videos, so without ffmpeg they have no image.
 *
 * With a size hint, ffmpeg scales the frame down to it (never up).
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

    public function preload(string $path, int $page = 1, Hints $hints = new Hints()): string
    {
        $hint = $hints->size();
        try {
            return $this->frame($path, $this->seek, $hint);
        } catch (PreloadFailedException $e) {
            // shorter than the seek: the first frame
            if ($this->seek > 0) {
                return $this->frame($path, 0, $hint);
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

    private function frame(string $path, float $seek, ?SizeHint $hint): string
    {
        // within the frame's own size: the box, kept in proportion (decrease: inside it, increase: covering it)
        $scale = null === $hint ? [] : ['-vf', sprintf(
            "scale=w='min(iw,%d)':h='min(ih,%d)':force_original_aspect_ratio=%s",
            $hint->width,
            $hint->height,
            $hint->cover ? 'increase' : 'decrease',
        )];

        return $this->render(fn (string $png) => [
            $this->binary, '-v', 'error', '-y', '-ss', sprintf('%.3F', $seek), '-i', $path, '-frames:v', '1', ...$scale, '-f', 'image2', '-c:v', 'png', $png,
        ]);
    }
}
