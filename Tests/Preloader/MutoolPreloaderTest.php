<?php

declare(strict_types=1);

namespace Padam87\ImageFilterBundle\Tests\Preloader;

use Padam87\ImageFilterBundle\Exception\PreloadFailedException;
use Padam87\ImageFilterBundle\Preloader\MutoolPreloader;
use Padam87\ImageFilterBundle\Preloader\Probe;
use Padam87\ImageFilterBundle\Tests\Fixtures;
use PHPUnit\Framework\TestCase;

final class MutoolPreloaderTest extends TestCase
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

    public function testSupports(): void
    {
        $preloader = new MutoolPreloader();

        self::assertTrue($preloader->supports('a.pdf', 'application/pdf'));
        self::assertFalse($preloader->supports('a.png', 'image/png'));
        self::assertFalse($preloader->supports('a.svg', 'image/svg+xml'));
    }

    public function testPreloadsThePage(): void
    {
        self::requireBinary('mutool');

        $pdf = $this->pdf('a.pdf', [[100, 50], [300, 150]]);

        $png = new MutoolPreloader(resolution: 144)->preload($pdf, 2);

        try {
            self::assertSame([600, 300, 'png'], self::identify($png));
        } finally {
            unlink($png);
        }
    }

    public function testAPagePastTheLastOneFails(): void
    {
        self::requireBinary('mutool');

        $pdf = $this->pdf('a.pdf', [[100, 50]]);

        $this->expectException(PreloadFailedException::class);

        new MutoolPreloader()->preload($pdf, 3);
    }

    public function testABrokenFileFails(): void
    {
        self::requireBinary('mutool');

        $path = $this->projectDir . '/public/uploads/broken.pdf';
        file_put_contents($path, '%PDF-1.4 garbage');

        $this->expectException(PreloadFailedException::class);

        new MutoolPreloader()->preload($path);
    }

    public function testProbe(): void
    {
        self::requireBinary('mutool');

        $pdf = $this->pdf('a.pdf', [[100, 50], [300, 150], [10, 10]]);

        self::assertEquals(new Probe(3, 100, 50), new MutoolPreloader()->probe($pdf));
    }

    public function testAMissingBinary(): void
    {
        self::assertFalse(new MutoolPreloader(binary: 'mutool-not-installed')->isAvailable());
        self::assertFalse(new MutoolPreloader(binary: '/nowhere/mutool')->isAvailable());
    }
}
