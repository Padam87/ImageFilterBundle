<?php

declare(strict_types=1);

namespace Padam87\ImageFilterBundle\Tests\Preloader;

use Padam87\ImageFilterBundle\Preloader\GhostscriptPreloader;
use Padam87\ImageFilterBundle\Hint\Hints;
use Padam87\ImageFilterBundle\Hint\SizeHint;
use Padam87\ImageFilterBundle\Tests\Fixtures;
use PHPUnit\Framework\TestCase;

final class GhostscriptPreloaderTest extends TestCase
{
    use Fixtures;

    protected function setUp(): void
    {
        self::requireBinary('gs');
        $this->setUpProject();
    }

    protected function tearDown(): void
    {
        $this->tearDownProject();
    }

    public function testAnEpsIsCroppedToItsBoundingBox(): void
    {
        $png = new GhostscriptPreloader(resolution: 144)->preload($this->eps('a.eps', 100, 50));

        try {
            self::assertSame([200, 100, 'png'], self::identify($png));
        } finally {
            unlink($png);
        }
    }

    public function testDrawnAtTheSizeHint(): void
    {
        $png = new GhostscriptPreloader()->preload($this->eps('a.eps', 100, 50), 1, new Hints([new SizeHint(400, 400)]));

        try {
            [$width, $height] = self::identify($png);

            self::assertEqualsWithDelta(400, $width, 1);
            self::assertEqualsWithDelta(200, $height, 1);
        } finally {
            unlink($png);
        }
    }
}
