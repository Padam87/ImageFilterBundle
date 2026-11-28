<?php

declare(strict_types=1);

namespace Padam87\ImageFilterBundle\Tests\Hint;

use Padam87\ImageFilterBundle\Hint\HintInterface;
use Padam87\ImageFilterBundle\Hint\Hints;
use Padam87\ImageFilterBundle\Hint\SizeHint;
use Padam87\ImageFilterBundle\Tests\Fixtures;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class HintsTest extends TestCase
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

    public function testScale(): void
    {
        // a 1000x500 source in a 400x400 box
        self::assertEqualsWithDelta(0.4, new SizeHint(400, 400)->scale(1000, 500), 0.001, 'fit: the larger side');
        self::assertEqualsWithDelta(0.8, new SizeHint(400, 400, cover: true)->scale(1000, 500), 0.002, 'cover: the smaller side');
        self::assertGreaterThanOrEqual(400, 1000 * new SizeHint(400, 400)->scale(1000, 500), 'never a pixel short');
    }

    public function testTheCollection(): void
    {
        $other = new class implements HintInterface {
        };

        $hints = new Hints((function () use ($other): \Generator {
            yield new SizeHint(800, 800);
            yield $other;
            yield new SizeHint(100, 100);
        })());

        self::assertCount(3, $hints);
        self::assertEquals(new SizeHint(100, 100), $hints->size(), 'the latest');
        self::assertSame($other, $hints->latest($other::class));
        self::assertEquals([new SizeHint(800, 800), new SizeHint(100, 100)], $hints->all(SizeHint::class));
        self::assertSame([$other], $hints->without(SizeHint::class)->all());
        self::assertNull($hints->without(SizeHint::class)->size());
        self::assertEquals(new SizeHint(5, 5), $hints->with(new SizeHint(5, 5))->size());
        self::assertNull(new Hints()->size());
    }

    /**
     * @return iterable<string, array{array<string, mixed>, SizeHint|null}>
     */
    public static function presets(): iterable
    {
        yield 'thumbnail' => [['filters' => ['thumbnail' => ['width' => 400, 'height' => 300]]], new SizeHint(400, 300)];
        yield 'exact thumbnail covers' => [['filters' => ['thumbnail' => ['width' => 400, 'height' => 300, 'bestfit' => false]]], new SizeHint(400, 300, true)];
        yield 'downscale' => [['filters' => ['downscale' => ['width' => 1480, 'height' => 1110]]], new SizeHint(1480, 1110)];
        yield 'the latest size counts' => [['filters' => ['resize' => ['width' => 800, 'height' => 800], 'thumbnail' => ['width' => 100, 'height' => 100]]], new SizeHint(100, 100)];
        yield 'a pad yields nothing' => [['filters' => ['thumbnail' => ['width' => 100, 'height' => 100], 'pad' => ['width' => 120, 'height' => 120]]], new SizeHint(100, 100)];
        yield 'a trim yields nothing' => [['filters' => ['trim' => [], 'resize' => ['width' => 800, 'height' => 800]]], new SizeHint(800, 800)];
        yield 'no filters' => [[], null];
    }

    /**
     * @param array<string, mixed> $preset
     */
    #[DataProvider('presets')]
    public function testThePresetsSizeHint(array $preset, ?SizeHint $expected): void
    {
        self::assertEquals($expected, $this->imageFilter(['test' => $preset])->hints('test')->size());
    }

    public function testThePresetTakesAllTheHints(): void
    {
        $hints = $this->imageFilter(['test' => ['filters' => [
            'resize' => ['width' => 800, 'height' => 800],
            'trim' => [],
            'thumbnail' => ['width' => 100, 'height' => 100],
        ]]])->hints('test');

        self::assertEquals([new SizeHint(800, 800), new SizeHint(100, 100)], $hints->all());
    }
}
