<?php

declare(strict_types=1);

namespace Padam87\ImageFilterBundle\Tests\Preloader;

use Padam87\ImageFilterBundle\Exception\PreloadFailedException;
use Padam87\ImageFilterBundle\Preloader\MutoolPreloader;
use Padam87\ImageFilterBundle\Preloader\Probe;
use Padam87\ImageFilterBundle\Hint\Hints;
use Padam87\ImageFilterBundle\Hint\SizeHint;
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

    public function testDrawnAtTheSizeHint(): void
    {
        self::requireBinary('mutool');

        // A4, in points
        $pdf = $this->pdf('a4.pdf', [[595, 842]]);
        $preloader = new MutoolPreloader(resolution: 144, maxResolution: 600);

        $sizes = [
            'no hint' => null,
            'fit' => new SizeHint(400, 400),
            'cover' => new SizeHint(400, 400, cover: true),
            'capped' => new SizeHint(100000, 100000),
        ];

        foreach ($sizes as $name => $hint) {
            $png = $preloader->preload($pdf, 1, new Hints(array_filter([$hint])));
            [$width, $height] = self::identify($png);
            unlink($png);

            $sizes[$name] = [$width, $height];
        }

        self::assertSame([1190, 1684], $sizes['no hint'], 'at 144 DPI');
        // never a pixel short of the box, at most one over
        self::assertContains($sizes['fit'][1], [400, 401], 'the height in the box');
        self::assertEqualsWithDelta(283, $sizes['fit'][0], 1);
        self::assertContains($sizes['cover'][0], [400, 401], 'the width covers the box');
        self::assertEqualsWithDelta(566, $sizes['cover'][1], 1);
        self::assertSame([4959, 7017], $sizes['capped'], 'at 600 DPI at most: 595 and 842 points, rounded up');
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
