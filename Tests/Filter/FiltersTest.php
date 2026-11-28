<?php

declare(strict_types=1);

namespace Padam87\ImageFilterBundle\Tests\Filter;

use Padam87\ImageFilterBundle\Exception\ImageFilterException;
use Padam87\ImageFilterBundle\Filter\DownscaleFilter;
use Padam87\ImageFilterBundle\Filter\PadFilter;
use Padam87\ImageFilterBundle\Filter\ResizeFilter;
use Padam87\ImageFilterBundle\Filter\ThumbnailFilter;
use Padam87\ImageFilterBundle\Filter\TrimFilter;
use Padam87\ImageFilterBundle\Preset\Preset;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class FiltersTest extends TestCase
{
    /**
     * @return iterable<string, array{class-string, array<string, mixed>, array{int, int}, array{int, int}}>
     */
    public static function sizes(): iterable
    {
        yield 'thumbnail fits' => [ThumbnailFilter::class, ['width' => 100, 'height' => 100], [400, 200], [100, 50]];
        yield 'thumbnail fill' => [ThumbnailFilter::class, ['width' => 100, 'height' => 100, 'fill' => true], [400, 200], [100, 100]];
        yield 'thumbnail exact' => [ThumbnailFilter::class, ['width' => 100, 'height' => 100, 'bestfit' => false], [400, 200], [100, 100]];
        yield 'thumbnail upscales' => [ThumbnailFilter::class, ['width' => 100, 'height' => 100], [20, 10], [100, 50]];
        yield 'thumbnail without upscale' => [ThumbnailFilter::class, ['width' => 100, 'height' => 100, 'upscale' => false], [20, 10], [20, 10]];
        yield 'thumbnail without upscale, fill' => [ThumbnailFilter::class, ['width' => 100, 'height' => 100, 'upscale' => false, 'fill' => true], [20, 10], [100, 100]];
        yield 'resize down' => [ResizeFilter::class, ['width' => 100, 'height' => 100], [400, 200], [100, 50]];
        yield 'resize up' => [ResizeFilter::class, ['width' => 100, 'height' => 100], [20, 10], [100, 50]];
        yield 'resize fill' => [ResizeFilter::class, ['width' => 100, 'height' => 100, 'fill' => true], [400, 200], [100, 100]];
        yield 'downscale' => [DownscaleFilter::class, ['width' => 100, 'height' => 100], [400, 200], [100, 50]];
        yield 'downscale leaves a small one' => [DownscaleFilter::class, ['width' => 100, 'height' => 100], [20, 10], [20, 10]];
        yield 'pad' => [PadFilter::class, ['width' => 100, 'height' => 80], [40, 20], [100, 80]];
    }

    /**
     * @param class-string<ThumbnailFilter|ResizeFilter|DownscaleFilter|PadFilter> $filter
     * @param array<string, mixed>                                                $options
     * @param array{int, int}                                                     $size
     * @param array{int, int}                                                     $expected
     */
    #[DataProvider('sizes')]
    public function testSize(string $filter, array $options, array $size, array $expected): void
    {
        $image = $this->image(...$size);

        new $filter()->apply($image, $options, new Preset('test'));

        self::assertSame($expected, [$image->getImageWidth(), $image->getImageHeight()]);
    }

    public function testPadCentresOnTheBackground(): void
    {
        $image = $this->image(40, 20, 'red');

        new PadFilter()->apply($image, ['width' => 100, 'height' => 80], new Preset('test', background: 'blue'));

        self::assertSame('blue', $this->color($image, 0, 0));
        self::assertSame('red', $this->color($image, 50, 40));
        self::assertSame('blue', $this->color($image, 29, 40));
        self::assertSame('red', $this->color($image, 30, 40));
    }

    public function testTrim(): void
    {
        $image = $this->image(100, 100, 'white');
        $image->drawImage($this->rectangle(20, 30, 59, 49));

        new TrimFilter()->apply($image, [], new Preset('test'));

        self::assertSame([40, 20], [$image->getImageWidth(), $image->getImageHeight()]);
        self::assertSame([0, 0], array_values(array_intersect_key($image->getImagePage(), ['x' => 0, 'y' => 0])));
    }

    public function testTrimLeavesASingleColourImage(): void
    {
        $image = $this->image(100, 50, 'white');

        new TrimFilter()->apply($image, [], new Preset('test'));

        self::assertSame([100, 50], [$image->getImageWidth(), $image->getImageHeight()]);
    }

    public function testTheBoxIsRequired(): void
    {
        $this->expectException(ImageFilterException::class);

        new ThumbnailFilter()->apply($this->image(10, 10), ['width' => 100], new Preset('test'));
    }

    private function image(int $width, int $height, string $color = 'red'): \Imagick
    {
        $image = new \Imagick();
        $image->newImage($width, $height, new \ImagickPixel($color));
        $image->setImageFormat('png');

        return $image;
    }

    private function rectangle(int $x1, int $y1, int $x2, int $y2): \ImagickDraw
    {
        $draw = new \ImagickDraw();
        $draw->setFillColor(new \ImagickPixel('black'));
        $draw->rectangle($x1, $y1, $x2, $y2);

        return $draw;
    }

    private function color(\Imagick $image, int $x, int $y): string
    {
        $color = $image->getImagePixelColor($x, $y)->getColor();

        return match (true) {
            $color['r'] > 200 && $color['g'] < 50 && $color['b'] < 50 => 'red',
            $color['b'] > 200 && $color['r'] < 50 && $color['g'] < 50 => 'blue',
            default => sprintf('rgb(%d,%d,%d)', $color['r'], $color['g'], $color['b']),
        };
    }
}
