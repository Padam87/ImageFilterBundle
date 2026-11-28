<?php

declare(strict_types=1);

namespace Padam87\ImageFilterBundle\Tests;

use Padam87\ImageFilterBundle\Filter\DownscaleFilter;
use Padam87\ImageFilterBundle\Filter\FilterRegistry;
use Padam87\ImageFilterBundle\Filter\PadFilter;
use Padam87\ImageFilterBundle\Filter\ResizeFilter;
use Padam87\ImageFilterBundle\Filter\ThumbnailFilter;
use Padam87\ImageFilterBundle\Filter\TrimFilter;
use Padam87\ImageFilterBundle\ImageFilter;
use Padam87\ImageFilterBundle\Preloader\GhostscriptPreloader;
use Padam87\ImageFilterBundle\Preloader\ImagickReader;
use Padam87\ImageFilterBundle\Preloader\MutoolPreloader;
use Padam87\ImageFilterBundle\Preloader\PreloaderChain;
use Padam87\ImageFilterBundle\Preloader\PreloaderInterface;
use Padam87\ImageFilterBundle\Preset\PresetRegistry;
use Padam87\ImageFilterBundle\Url\ResolveToken;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * A temporary project directory with sources made by Imagick, and an ImageFilter on it
 */
trait Fixtures
{
    private string $projectDir;

    protected function setUpProject(): void
    {
        $this->projectDir = sys_get_temp_dir() . '/image_filter_test_' . bin2hex(random_bytes(6));
        mkdir($this->projectDir . '/public/uploads', 0777, true);
    }

    protected function tearDownProject(): void
    {
        if (isset($this->projectDir)) {
            new Filesystem()->remove($this->projectDir);
        }
    }

    /**
     * @param array<string, array<string, mixed>> $presets
     * @param list<PreloaderInterface>|null       $preloaders default: mutool and ghostscript, those installed (as
     *                                                       an app enables only what it has)
     */
    protected function imageFilter(array $presets, ?array $preloaders = null, ?MessageBusInterface $bus = null, string $fallbackBaseUrl = '', string $fallbackSecret = ''): ImageFilter
    {
        $filters = [];

        foreach ([ThumbnailFilter::class, ResizeFilter::class, DownscaleFilter::class, TrimFilter::class, PadFilter::class] as $class) {
            $filters[$class::NAME] = fn () => new $class();
        }

        return new ImageFilter(
            new PresetRegistry($presets),
            new PreloaderChain($preloaders ?? array_filter([new MutoolPreloader(), new GhostscriptPreloader()], fn (PreloaderInterface $preloader) => $preloader->isAvailable())),
            new ImagickReader(),
            new FilterRegistry(new ServiceLocator($filters)),
            new ResolveToken('test secret'),
            $bus,
            $this->projectDir,
            $this->projectDir . '/public',
            'media',
            $fallbackBaseUrl,
            $fallbackSecret,
        );
    }

    /**
     * An image of the size, in the colour; transparent: a red square in the middle of a transparent one
     */
    protected function image(string $name, int $width, int $height, string $color = 'red', string $format = 'png'): string
    {
        $path = $this->projectDir . '/public/uploads/' . $name;

        $image = new \Imagick();
        $image->newImage($width, $height, new \ImagickPixel($color));
        $image->setImageFormat($format);
        $image->writeImage($path);

        return $path;
    }

    /**
     * A PDF with a page of each size (in points)
     *
     * @param list<array{int, int}> $pages
     */
    protected function pdf(string $name, array $pages): string
    {
        $path = $this->projectDir . '/public/uploads/' . $name;

        $pdf = new \Imagick();

        foreach ($pages as [$width, $height]) {
            $pdf->newImage($width, $height, new \ImagickPixel('blue'));
            $pdf->setImageFormat('pdf');
        }

        $pdf->writeImages($path, true);

        return $path;
    }

    protected function eps(string $name, int $width, int $height): string
    {
        $path = $this->projectDir . '/public/uploads/' . $name;

        file_put_contents($path, <<<EPS
            %!PS-Adobe-3.0 EPSF-3.0
            %%BoundingBox: 0 0 $width $height
            0 1 0 setrgbcolor
            0 0 $width $height rectfill
            showpage
            EPS);

        return $path;
    }

    protected static function requireBinary(string $binary): void
    {
        if (null === new \Symfony\Component\Process\ExecutableFinder()->find($binary)) {
            self::markTestSkipped(sprintf('%s is not installed.', $binary));
        }
    }

    /**
     * @return array{int, int, string} width, height, format
     */
    protected static function identify(string $path): array
    {
        $image = new \Imagick($path);

        return [$image->getImageWidth(), $image->getImageHeight(), strtolower($image->getImageFormat())];
    }
}
