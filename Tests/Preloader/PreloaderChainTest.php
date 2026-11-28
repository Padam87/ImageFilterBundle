<?php

declare(strict_types=1);

namespace Padam87\ImageFilterBundle\Tests\Preloader;

use Padam87\ImageFilterBundle\Exception\ImageFilterException;
use Padam87\ImageFilterBundle\Exception\PreloadFailedException;
use Padam87\ImageFilterBundle\Exception\PreloaderUnavailableException;
use Padam87\ImageFilterBundle\Hint\Hints;
use Padam87\ImageFilterBundle\Hint\SizeHint;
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

    public function testWithoutPreloadersNothingIsRendered(): void
    {
        self::assertNull(new PreloaderChain()->preload($this->image('a.png', 30, 20), 1, 'image/png'));
    }

    public function testThePreloadersPng(): void
    {
        $png = $this->image('rendered.png', 7, 9);

        self::assertSame($png, new PreloaderChain([$this->preloader(png: $png)])->preload($this->image('source.png', 30, 20), 1, 'image/png'));
        self::assertFileExists($png, 'the caller deletes it, after reading it');
    }

    public function testTheHintsArePassedOn(): void
    {
        $preloader = $this->preloader(png: $this->image('rendered.png', 7, 9));

        new PreloaderChain([$preloader])->preload($this->image('a.png', 30, 20), 1, 'image/png', new Hints([new SizeHint(400, 300, true)]));

        self::assertEquals(new SizeHint(400, 300, true), $preloader->hint());
    }

    public function testAMissingToolFailsLoudly(): void
    {
        $this->expectException(PreloaderUnavailableException::class);

        new PreloaderChain([$this->preloader(available: false, onFailure: OnFailure::Fallback)])->preload($this->image('a.png', 30, 20), 1, 'image/png');
    }

    public function testAMissingToolFailsLoudlyInTheProbeToo(): void
    {
        $this->expectException(PreloaderUnavailableException::class);

        new PreloaderChain([$this->preloader(available: false)])->probe($this->image('a.png', 30, 20), 'image/png');
    }

    public function testAnUnsupportedFileIsSkipped(): void
    {
        // its tool doesn't matter for a file it doesn't read
        $chain = new PreloaderChain([$this->preloader(supports: false, available: false, onFailure: OnFailure::Fail)]);

        self::assertNull($chain->preload($this->image('a.png', 30, 20), 1, 'image/png'));
        self::assertNull($chain->probe($this->image('a.png', 30, 20), 'image/png'));
    }

    public function testAFailureFallsBackToTheNextOne(): void
    {
        $png = $this->image('rendered.png', 7, 9);

        self::assertSame($png, new PreloaderChain([
            $this->preloader(fails: true, onFailure: OnFailure::Fallback),
            $this->preloader(png: $png),
        ])->preload($this->image('a.png', 30, 20), 1, 'image/png'));
    }

    public function testAFailureOfTheLastOneFallsBackToNothing(): void
    {
        self::assertNull(new PreloaderChain([$this->preloader(fails: true, onFailure: OnFailure::Fallback)])->preload($this->image('a.png', 30, 20), 1, 'image/png'));
    }

    public function testAFailureIsFinal(): void
    {
        $this->expectException(ImageFilterException::class);

        new PreloaderChain([
            $this->preloader(fails: true, onFailure: OnFailure::Fail),
            $this->preloader(png: $this->image('rendered.png', 7, 9)),
        ])->preload($this->image('a.png', 30, 20), 1, 'image/png');
    }

    public function testProbe(): void
    {
        $source = $this->image('a.png', 30, 20);

        self::assertEquals(new Probe(3, 10, 20), new PreloaderChain([$this->preloader(probe: new Probe(3, 10, 20))])->probe($source, 'image/png'));
        self::assertNull(new PreloaderChain([$this->preloader()])->probe($source, 'image/png'), 'no preloader knows it');
    }

    private function preloader(
        bool $supports = true,
        bool $available = true,
        bool $fails = false,
        OnFailure $onFailure = OnFailure::Fallback,
        ?string $png = null,
        ?Probe $probe = null,
    ): PreloaderInterface {
        /** @var PreloaderInterface&object{hint: callable} */
        return new class($supports, $available, $fails, $onFailure, $png, $probe) implements PreloaderInterface {
            private ?SizeHint $hint = null;

            public function __construct(
                private readonly bool $supports,
                private readonly bool $available,
                private readonly bool $fails,
                private readonly OnFailure $onFailure,
                private readonly ?string $png,
                private readonly ?Probe $probe,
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

            public function preload(string $path, int $page = 1, Hints $hints = new Hints()): string
            {
                $this->hint = $hints->size();

                if ($this->fails || null === $this->png) {
                    throw new PreloadFailedException('failed');
                }

                return $this->png;
            }

            public function probe(string $path): ?Probe
            {
                return $this->probe;
            }

            public function hint(): ?SizeHint
            {
                return $this->hint;
            }
        };
    }
}
