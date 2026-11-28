<?php

declare(strict_types=1);

namespace Padam87\ImageFilterBundle\Tests\Preloader;

use Padam87\ImageFilterBundle\Preloader\PreloaderChain;
use Padam87\ImageFilterBundle\Preloader\RsvgPreloader;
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

    public function testWithoutRsvgImagickReadsIt(): void
    {
        $image = new \Imagick();
        new PreloaderChain([new RsvgPreloader(binary: 'rsvg-convert-not-installed')])->read($image, $this->svg(), 1, 'image/svg+xml');

        self::assertSame([100, 50], [$image->getImageWidth(), $image->getImageHeight()]);
    }

    private function svg(): string
    {
        $path = $this->projectDir . '/public/uploads/a.svg';
        file_put_contents($path, '<svg xmlns="http://www.w3.org/2000/svg" width="100" height="50" viewBox="0 0 100 50"><rect width="100" height="50" fill="red"/></svg>');

        return $path;
    }
}
