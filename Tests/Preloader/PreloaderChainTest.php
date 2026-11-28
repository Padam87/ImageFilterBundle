<?php

declare(strict_types=1);

namespace Padam87\ImageFilterBundle\Tests\Preloader;

use Padam87\ImageFilterBundle\Exception\ImageFilterException;
use Padam87\ImageFilterBundle\Exception\PreloadFailedException;
use Padam87\ImageFilterBundle\Preloader\OnFailure;
use Padam87\ImageFilterBundle\Preloader\PreloaderChain;
use Padam87\ImageFilterBundle\Preloader\PreloaderInterface;
use Padam87\ImageFilterBundle\Preloader\Probe;
use Padam87\ImageFilterBundle\Tests\Fixtures;
use PHPUnit\Framework\TestCase;

final class PreloaderChainTest extends TestCase
{
    use Fixtures;

    protected function setUp(): void
    {
        $this->setUpProject();
    }

    protected function tearDown(): void
    {
        $this->tearDownProject();
    }

    public function testWithoutPreloadersImagickReadsTheSource(): void
    {
        $image = new \Imagick();
        new PreloaderChain()->read($image, $this->image('a.png', 30, 20), 1, 'image/png');

        self::assertSame([30, 20], [$image->getImageWidth(), $image->getImageHeight()]);
    }

    public function testThePreloadersPngIsRead(): void
    {
        $png = $this->image('rendered.png', 7, 9);
        $copy = $png . '.copy.png';
        copy($png, $copy);

        $image = new \Imagick();
        new PreloaderChain([$this->preloader(png: $copy)])->read($image, $this->image('source.png', 30, 20), 1, 'image/png');

        self::assertSame([7, 9], [$image->getImageWidth(), $image->getImageHeight()]);
        self::assertFileDoesNotExist($copy, 'the temporary PNG is deleted');
    }

    public function testAMissingToolIsSkipped(): void
    {
        $image = new \Imagick();
        new PreloaderChain([$this->preloader(available: false, onFailure: OnFailure::Fail)])->read($image, $this->image('a.png', 30, 20), 1, 'image/png');

        self::assertSame(30, $image->getImageWidth());
    }

    public function testAnUnsupportedFileIsSkipped(): void
    {
        $image = new \Imagick();
        new PreloaderChain([$this->preloader(supports: false, onFailure: OnFailure::Fail)])->read($image, $this->image('a.png', 30, 20), 1, 'image/png');

        self::assertSame(30, $image->getImageWidth());
    }

    public function testAFailureFallsBackToTheNextOne(): void
    {
        $png = $this->image('rendered.png', 7, 9);

        $image = new \Imagick();
        new PreloaderChain([
            $this->preloader(fails: true, onFailure: OnFailure::Fallback),
            $this->preloader(png: $png),
        ])->read($image, $this->image('a.png', 30, 20), 1, 'image/png');

        self::assertSame(7, $image->getImageWidth());
    }

    public function testAFailureFallsBackToImagick(): void
    {
        $image = new \Imagick();
        new PreloaderChain([$this->preloader(fails: true, onFailure: OnFailure::Fallback)])->read($image, $this->image('a.png', 30, 20), 1, 'image/png');

        self::assertSame(30, $image->getImageWidth());
    }

    public function testAFailureIsFinal(): void
    {
        $this->expectException(ImageFilterException::class);

        new PreloaderChain([$this->preloader(fails: true, onFailure: OnFailure::Fail)])->read(new \Imagick(), $this->image('a.png', 30, 20), 1, 'image/png');
    }

    public function testAnUnreadableSource(): void
    {
        $path = $this->projectDir . '/public/uploads/broken.png';
        file_put_contents($path, 'not an image');

        $this->expectException(ImageFilterException::class);

        new PreloaderChain()->read(new \Imagick(), $path, 1, 'image/png');
    }

    public function testProbeAsksThePreloaderFirst(): void
    {
        $probe = new PreloaderChain([$this->preloader(probe: new Probe(3, 10, 20))])->probe($this->image('a.png', 30, 20), 'image/png');

        self::assertEquals(new Probe(3, 10, 20), $probe);
    }

    public function testProbeWithImagick(): void
    {
        $probe = new PreloaderChain()->probe($this->image('a.png', 30, 20), 'image/png');

        self::assertEquals(new Probe(1, 30, 20), $probe);
    }

    public function testTheFramesOfAnAnimationAreNotPages(): void
    {
        $path = $this->projectDir . '/public/uploads/animated.gif';
        $gif = new \Imagick();

        foreach (['red', 'blue', 'green'] as $color) {
            $gif->newImage(10, 10, new \ImagickPixel($color));
            $gif->setImageFormat('gif');
        }

        $gif->writeImages($path, true);

        self::assertSame(1, new PreloaderChain()->probe($path, 'image/gif')?->pageCount);
    }

    private function preloader(
        bool $supports = true,
        bool $available = true,
        bool $fails = false,
        OnFailure $onFailure = OnFailure::Fallback,
        ?string $png = null,
        ?Probe $probe = null,
    ): PreloaderInterface {
        return new readonly class($supports, $available, $fails, $onFailure, $png, $probe) implements PreloaderInterface {
            public function __construct(
                private bool $supports,
                private bool $available,
                private bool $fails,
                private OnFailure $onFailure,
                private ?string $png,
                private ?Probe $probe,
            ) {
            }

            public function supports(string $path, string $mimeType): bool
            {
                return $this->supports;
            }

            public function isAvailable(): bool
            {
                return $this->available;
            }

            public function onFailure(): OnFailure
            {
                return $this->onFailure;
            }

            public function preload(string $path, int $page = 1): string
            {
                if ($this->fails || null === $this->png) {
                    throw new PreloadFailedException('failed');
                }

                return $this->png;
            }

            public function probe(string $path): ?Probe
            {
                return $this->probe;
            }
        };
    }
}
