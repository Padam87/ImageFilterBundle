<?php

declare(strict_types=1);

namespace Padam87\ImageFilterBundle\Tests\Preloader;

use Padam87\ImageFilterBundle\Preloader\ImagickReader;
use Padam87\ImageFilterBundle\Preloader\PreloaderChain;
use Padam87\ImageFilterBundle\Preloader\RsvgPreloader;
use Padam87\ImageFilterBundle\Exception\PreloaderUnavailableException;
use Padam87\ImageFilterBundle\Hint\Hints;
use Padam87\ImageFilterBundle\Hint\SizeHint;
use Padam87\ImageFilterBundle\Tests\Fixtures;
use PHPUnit\Framework\TestCase;

final class RsvgPreloaderTest extends TestCase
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

    public function testRendersAtTheWidth(): void
    {
        self::requireBinary('rsvg-convert');

        $png = new RsvgPreloader(width: 400)->preload($this->svg());

        try {
            self::assertSame([400, 200, 'png'], self::identify($png));
        } finally {
            unlink($png);
        }
    }

    public function testRendersAtTheSizeHint(): void
    {
        self::requireBinary('rsvg-convert');

        $preloader = new RsvgPreloader();

        foreach ([[new SizeHint(300, 300), [300, 150]], [new SizeHint(300, 300, cover: true), [600, 300]]] as [$hint, $expected]) {
            $png = $preloader->preload($this->svg(), 1, new Hints([$hint]));

            try {
                [$width, $height] = self::identify($png);

                self::assertEqualsWithDelta($expected[0], $width, 1);
                self::assertEqualsWithDelta($expected[1], $height, 1);
            } finally {
                unlink($png);
            }
        }
    }

    public function testEnabledWithoutRsvgFailsLoudly(): void
    {
        $this->expectException(PreloaderUnavailableException::class);
        $this->expectExceptionMessage('rsvg-convert-not-installed');

        new PreloaderChain([new RsvgPreloader(binary: 'rsvg-convert-not-installed')])->preload($this->svg(), 1, 'image/svg+xml');
    }

    public function testDisabledImagickReadsIt(): void
    {
        $svg = $this->svg();

        self::assertNull(new PreloaderChain([])->preload($svg, 1, 'image/svg+xml'));

        $image = new \Imagick();
        new ImagickReader()->read($image, $svg, 1, 'image/svg+xml');

        self::assertSame([100, 50], [$image->getImageWidth(), $image->getImageHeight()]);
    }

    private function svg(): string
    {
        $path = $this->projectDir . '/public/uploads/a.svg';
        // stroke-width on the root: not the width
        file_put_contents($path, '<svg xmlns="http://www.w3.org/2000/svg" stroke-width="3" width="100" height="50" viewBox="0 0 100 50"><rect width="100" height="50" fill="red"/></svg>');

        return $path;
    }
}
