<?php

declare(strict_types=1);

namespace Padam87\ImageFilterBundle\Tests\Preloader;

use Padam87\ImageFilterBundle\Exception\ImageFilterException;
use Padam87\ImageFilterBundle\Hint\Hints;
use Padam87\ImageFilterBundle\Hint\SizeHint;
use Padam87\ImageFilterBundle\Preloader\ImagickReader;
use Padam87\ImageFilterBundle\Preloader\Probe;
use Padam87\ImageFilterBundle\Tests\Fixtures;
use PHPUnit\Framework\TestCase;

final class ImagickReaderTest extends TestCase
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

    public function testAJpegIsDecodedAtAReducedScale(): void
    {
        $jpeg = $this->image('large.jpg', 4000, 2000, 'red', 'jpg');

        $image = new \Imagick();
        new ImagickReader()->read($image, $jpeg, 1, 'image/jpeg', new Hints([new SizeHint(200, 200)]));

        // libjpeg's 1/4: twice the box at least, far less than the source
        self::assertSame([1000, 500], [$image->getImageWidth(), $image->getImageHeight()]);

        $image = new \Imagick();
        new ImagickReader()->read($image, $jpeg, 1, 'image/jpeg');

        self::assertSame(4000, $image->getImageWidth(), 'without a hint, all of it');
    }

    public function testAVectorSourceIsReadAtTheHint(): void
    {
        self::requireBinary('gs');

        $image = new \Imagick();
        new ImagickReader()->read($image, $this->pdf('a4.pdf', [[595, 842]]), 1, 'application/pdf', new Hints([new SizeHint(400, 400)]));

        self::assertEqualsWithDelta(400, $image->getImageHeight(), 2);
    }

    public function testAnUnreadableSource(): void
    {
        $path = $this->projectDir . '/public/uploads/broken.png';
        file_put_contents($path, 'not an image');

        $this->expectException(ImageFilterException::class);

        new ImagickReader()->read(new \Imagick(), $path, 1, 'image/png');
    }

    public function testProbe(): void
    {
        $probe = new ImagickReader()->probe($this->image('a.png', 30, 20));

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

        self::assertSame(1, new ImagickReader()->probe($path)?->pageCount);
    }
}
