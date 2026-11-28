<?php

declare(strict_types=1);

namespace Padam87\ImageFilterBundle\Tests;

use Padam87\ImageFilterBundle\Exception\ImageFilterException;
use Padam87\ImageFilterBundle\Exception\UnknownPresetException;
use Padam87\ImageFilterBundle\Hint\Hints;
use Padam87\ImageFilterBundle\Message\FilterImageMessageAsync;
use Padam87\ImageFilterBundle\Preloader\OnFailure;
use Padam87\ImageFilterBundle\Preloader\PreloaderInterface;
use Padam87\ImageFilterBundle\Preloader\Probe;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;

final class ImageFilterTest extends TestCase
{
    use Fixtures;

    private const array PRESETS = [
        'original' => ['format' => 'webp', 'quality' => 80],
        'thumbnail' => ['format' => 'webp', 'quality' => 80, 'auto' => true, 'filters' => ['thumbnail' => ['width' => 100, 'height' => 100]]],
        'jpeg' => ['format' => 'jpg', 'quality' => 80],
        'versioned' => ['format' => 'png', 'version' => '2'],
        'passthrough' => ['format' => 'webp', 'passthrough' => true, 'auto' => true],
    ];

    protected function setUp(): void
    {
        $this->setUpProject();
    }

    protected function tearDown(): void
    {
        $this->tearDownProject();
    }

    public function testApply(): void
    {
        $source = $this->image('photo.png', 400, 200);
        $imageFilter = $this->imageFilter(self::PRESETS);

        self::assertTrue($imageFilter->apply($source, 1, 'thumbnail'));

        $target = $this->projectDir . '/public/media/thumbnail/public/uploads/photo_1.webp';
        self::assertSame($target, $imageFilter->getFilteredFile($source, 1, 'thumbnail')->getPathname());
        self::assertSame([100, 50, 'webp'], self::identify($target));
        self::assertSame([], $this->temporaryFiles(), 'no temporary files left');
    }

    public function testAnExistingFileIsKept(): void
    {
        $source = $this->image('photo.png', 400, 200);
        $imageFilter = $this->imageFilter(self::PRESETS);
        $imageFilter->apply($source, 1, 'thumbnail');

        $target = $imageFilter->getFilteredFile($source, 1, 'thumbnail')->getPathname();
        file_put_contents($target, 'kept');

        // a second request (or worker) finds it there: the file is there, not a failure
        self::assertTrue($imageFilter->apply($source, 1, 'thumbnail'));
        self::assertSame('kept', file_get_contents($target));
    }

    public function testAMissingSource(): void
    {
        self::assertFalse($this->imageFilter(self::PRESETS)->apply($this->projectDir . '/public/uploads/gone.png'));
    }

    public function testAnUnknownPreset(): void
    {
        $this->expectException(UnknownPresetException::class);

        $this->imageFilter(self::PRESETS)->apply($this->image('a.png', 10, 10), 1, 'nope');
    }

    public function testARelativeSourceIsInTheProject(): void
    {
        $this->image('photo.png', 40, 20);

        self::assertTrue($this->imageFilter(self::PRESETS)->apply('public/uploads/photo.png'));
        self::assertFileExists($this->projectDir . '/public/media/original/public/uploads/photo_1.webp');
    }

    public function testASourceOutsideTheProjectHasNoServerPathsInTheMedia(): void
    {
        $outside = sys_get_temp_dir() . '/outside_' . bin2hex(random_bytes(4)) . '.png';
        copy($this->image('a.png', 10, 10), $outside);

        try {
            $imageFilter = $this->imageFilter(self::PRESETS);
            $imageFilter->apply($outside);
            $target = $imageFilter->getFilteredFile($outside)->getPathname();

            self::assertFileExists($target);
            self::assertStringStartsWith($this->projectDir . '/public/media/original/_external/', $target);
            self::assertStringNotContainsString(sys_get_temp_dir(), substr($target, strlen($this->projectDir)));
        } finally {
            unlink($outside);
        }
    }

    public function testAVersionHasItsOwnDirectory(): void
    {
        $source = $this->image('photo.png', 40, 20);
        $imageFilter = $this->imageFilter(self::PRESETS);
        $imageFilter->apply($source, 1, 'versioned');

        self::assertFileExists($this->projectDir . '/public/media/versioned/v2/public/uploads/photo_1.png');
    }

    public function testJpegIsFlattenedOntoWhite(): void
    {
        $source = $this->image('transparent.png', 40, 20, 'transparent');
        $imageFilter = $this->imageFilter(self::PRESETS);
        $imageFilter->apply($source, 1, 'jpeg');

        $image = new \Imagick($imageFilter->getFilteredFile($source, 1, 'jpeg')->getPathname());
        $color = $image->getImagePixelColor(5, 5)->getColor();

        self::assertSame('jpeg', strtolower($image->getImageFormat()));
        self::assertGreaterThan(250, min($color['r'], $color['g'], $color['b']), 'white, not black');
    }

    public function testExifOrientation(): void
    {
        $path = $this->projectDir . '/public/uploads/rotated.jpg';
        $image = new \Imagick();
        $image->newImage(40, 20, new \ImagickPixel('red'));
        $image->setImageFormat('jpg');
        $jpeg = $image->getImageBlob();

        // as a camera writes it (Imagick doesn't write the orientation of an image without EXIF): orientation 6,
        // turn it right
        $tiff = "MM\0\x2a\0\0\0\x08" . "\0\x01" . "\x01\x12\0\x03\0\0\0\x01\0\x06\0\0" . "\0\0\0\0";
        file_put_contents($path, substr($jpeg, 0, 2) . "\xFF\xE1" . pack('n', 8 + strlen($tiff)) . "Exif\0\0" . $tiff . substr($jpeg, 2));

        $imageFilter = $this->imageFilter(self::PRESETS);
        $imageFilter->apply($path);

        self::assertSame([20, 40, 'webp'], self::identify($imageFilter->getFilteredFile($path)->getPathname()));
    }

    public function testThePreloadersPngIsReadAndDeleted(): void
    {
        $rendered = $this->image('rendered.png', 70, 90);
        $preloader = new class($rendered) implements PreloaderInterface {
            public ?string $png = null;

            public function __construct(private readonly string $rendered)
            {
            }

            public function supports(string $path, string $mimeType): bool
            {
                return true;
            }

            public function isAvailable(): bool
            {
                return true;
            }

            public function onFailure(): OnFailure
            {
                return OnFailure::Fail;
            }

            public function preload(string $path, int $page = 1, Hints $hints = new Hints()): string
            {
                copy($this->rendered, $this->png = sys_get_temp_dir() . '/preloaded_' . bin2hex(random_bytes(4)) . '.png');

                return $this->png;
            }

            public function probe(string $path): ?Probe
            {
                return null;
            }
        };

        $source = $this->image('source.png', 300, 200);
        $imageFilter = $this->imageFilter(self::PRESETS, [$preloader]);
        $imageFilter->apply($source);

        self::assertSame([70, 90, 'webp'], self::identify($imageFilter->getFilteredFile($source)->getPathname()), 'the preloader\'s image');
        self::assertFileDoesNotExist((string) $preloader->png, 'the temporary PNG is deleted');
    }

    public function testPassthroughLinksImages(): void
    {
        $source = $this->image('photo.png', 40, 20);
        $imageFilter = $this->imageFilter(self::PRESETS);
        $imageFilter->apply($source, 1, 'passthrough');

        $target = $this->projectDir . '/public/media/passthrough/public/uploads/photo_1.png';
        self::assertTrue(is_link($target));
        self::assertSame($source, readlink($target));
        self::assertSame($target, $imageFilter->getFilteredFile($source, 1, 'passthrough')->getPathname());
    }

    public function testPassthroughRendersPdfs(): void
    {
        self::requireBinary('mutool');

        $source = $this->pdf('doc.pdf', [[100, 50]]);
        $imageFilter = $this->imageFilter(self::PRESETS);
        $imageFilter->apply($source, 1, 'passthrough');

        self::assertSame([200, 100, 'webp'], self::identify($this->projectDir . '/public/media/passthrough/public/uploads/doc_1.webp'));
    }

    public function testPdfPagesThroughMutool(): void
    {
        self::requireBinary('mutool');

        $source = $this->pdf('doc.pdf', [[100, 50], [300, 150]]);
        $imageFilter = $this->imageFilter(self::PRESETS);

        self::assertEquals(new Probe(2, 100, 50), $imageFilter->probe($source));

        $imageFilter->apply($source, 2);

        self::assertSame([600, 300, 'webp'], self::identify($this->projectDir . '/public/media/original/public/uploads/doc_2.webp'));
    }

    public function testABrokenPdfHasNoImage(): void
    {
        self::requireBinary('mutool');

        $path = $this->projectDir . '/public/uploads/broken.pdf';
        file_put_contents($path, '%PDF-1.4 garbage');

        try {
            $this->imageFilter(self::PRESETS)->apply($path);
            self::fail('A broken PDF has no image.');
        } catch (ImageFilterException) {
        }

        self::assertSame([], $this->temporaryFiles());
        self::assertFileDoesNotExist($this->projectDir . '/public/media/original/public/uploads/broken_1.webp');
    }

    public function testEpsThroughGhostscript(): void
    {
        self::requireBinary('gs');

        $source = $this->eps('logo.eps', 100, 50);
        $imageFilter = $this->imageFilter(self::PRESETS);
        $imageFilter->apply($source);

        self::assertSame([200, 100, 'webp'], self::identify($imageFilter->getFilteredFile($source)->getPathname()));
    }

    public function testPublicUrl(): void
    {
        $source = $this->image('photo.png', 40, 20);
        $imageFilter = $this->imageFilter(self::PRESETS);
        $url = $imageFilter->getPublicUrl($source, 1, 'thumbnail');

        self::assertStringStartsWith('/media/thumbnail/public/uploads/photo_1.webp?t=' . filemtime($source) . '&resolve=', $url);

        [$path, $key] = self::resolveParts($url);
        self::assertSame(22, strlen($key), 'a short key');
        self::assertSame([$source, 1, 'thumbnail'], $imageFilter->resolve($path, $key));

        $imageFilter->apply($source, 1, 'thumbnail');

        self::assertSame('/media/thumbnail/public/uploads/photo_1.webp?t=' . filemtime($source), $imageFilter->getPublicUrl($source, 1, 'thumbnail'));
        self::assertNull($imageFilter->getPublicUrl(null));
    }

    public function testFallbackUrlOfAMissingSource(): void
    {
        $imageFilter = $this->imageFilter(self::PRESETS, fallbackBaseUrl: 'https://example.com/');

        self::assertSame(
            'https://example.com/media/thumbnail/public/uploads/gone_1.webp',
            $imageFilter->getPublicUrl($this->projectDir . '/public/uploads/gone.jpg', 1, 'thumbnail'),
        );
        self::assertSame(
            'https://example.com/media/passthrough/public/uploads/gone_1.jpg',
            $imageFilter->getPublicUrl($this->projectDir . '/public/uploads/gone.jpg', 1, 'passthrough'),
            'the format of a passthrough by the extension',
        );
    }

    public function testResolveRejectsARemovedPreset(): void
    {
        [$path, $key] = self::resolveParts($this->imageFilter(self::PRESETS + ['removed' => []])->getPublicUrl($this->image('a.png', 10, 10), 1, 'removed'));

        self::assertNull($this->imageFilter(self::PRESETS)->resolve($path, $key));
    }

    public function testResolveFindsTheSourceFromThePath(): void
    {
        $imageFilter = $this->imageFilter(self::PRESETS);
        $jpeg = $this->image('photo.jpg', 40, 20, 'red', 'jpg');
        // another source of the same name, not an image: its thumbnail would have the same path, the image wins
        file_put_contents($this->projectDir . '/public/uploads/photo.txt', 'not an image');

        foreach (['versioned', 'passthrough', 'thumbnail'] as $preset) {
            [$path, $key] = self::resolveParts($imageFilter->getPublicUrl($jpeg, 1, $preset));

            self::assertSame([$jpeg, 1, $preset], $imageFilter->resolve($path, $key), $preset);
        }
    }

    public function testResolveRejectsAKeyOfAnotherFile(): void
    {
        $imageFilter = $this->imageFilter(self::PRESETS);
        [$path, $key] = self::resolveParts($imageFilter->getPublicUrl($this->image('a.png', 10, 10), 1, 'thumbnail'));
        [$other] = self::resolveParts($imageFilter->getPublicUrl($this->image('b.png', 10, 10), 1, 'thumbnail'));

        self::assertNull($imageFilter->resolve($other, $key), 'another source');
        self::assertNull($imageFilter->resolve(str_replace('_1.webp', '_2.webp', $path), $key), 'another page');
        self::assertNull($imageFilter->resolve(str_replace('thumbnail/', 'original/', $path), $key), 'another preset');
        self::assertNull($imageFilter->resolve('thumbnail/../../../etc/passwd', $key));
    }

    public function testResolveOfAMissingSource(): void
    {
        $imageFilter = $this->imageFilter(self::PRESETS);
        $source = $this->image('gone.png', 10, 10);
        [$path, $key] = self::resolveParts($imageFilter->getPublicUrl($source, 1, 'thumbnail'));
        unlink($source);

        self::assertNull($imageFilter->resolve($path, $key));
    }

    public function testASourceOutsideTheProjectHasNoKey(): void
    {
        $outside = sys_get_temp_dir() . '/outside_' . bin2hex(random_bytes(4)) . '.png';
        copy($this->image('a.png', 10, 10), $outside);

        try {
            self::assertStringNotContainsString('resolve=', (string) $this->imageFilter(self::PRESETS)->getPublicUrl($outside));
        } finally {
            unlink($outside);
        }
    }

    public function testFallbackKeyIsTheOtherHosts(): void
    {
        $local = $this->imageFilter(self::PRESETS, fallbackBaseUrl: 'https://example.com', fallbackSecret: 'remote secret');
        [$path, $key] = self::resolveParts((string) $local->getFallbackUrl($this->projectDir . '/public/uploads/gone.jpg', 1, 'thumbnail'));

        self::assertSame('thumbnail/public/uploads/gone_1.webp', $path);
        self::assertTrue(new \Padam87\ImageFilterBundle\Url\ResolveToken('remote secret')->verify($path, $key));
        self::assertFalse(new \Padam87\ImageFilterBundle\Url\ResolveToken('test secret')->verify($path, $key));
    }

    /**
     * The path under the media directory and the resolve key of a url
     *
     * @return array{string, string}
     */
    private static function resolveParts(?string $url): array
    {
        parse_str((string) parse_url((string) $url, PHP_URL_QUERY), $query);

        return [rawurldecode(preg_replace('~^(?:https?://[^/]+)?/media/~', '', (string) parse_url((string) $url, PHP_URL_PATH))), (string) ($query['resolve'] ?? '')];
    }

    public function testClearCache(): void
    {
        self::requireBinary('mutool');

        $source = $this->pdf('doc.pdf', [[10, 10], [10, 10]]);
        $other = $this->image('doc_extra.png', 10, 10);
        $imageFilter = $this->imageFilter(self::PRESETS);

        foreach ([1, 2] as $page) {
            $imageFilter->apply($source, $page);
            $imageFilter->apply($source, $page, 'thumbnail');
        }

        $imageFilter->apply($other);

        $imageFilter->clearCache($source, ['original']);

        self::assertFileDoesNotExist($this->projectDir . '/public/media/original/public/uploads/doc_1.webp');
        self::assertFileDoesNotExist($this->projectDir . '/public/media/original/public/uploads/doc_2.webp');
        self::assertFileExists($this->projectDir . '/public/media/thumbnail/public/uploads/doc_1.webp', 'only the given presets');
        self::assertFileExists($this->projectDir . '/public/media/original/public/uploads/doc_extra_1.webp', 'not another source starting the same');

        $imageFilter->clearCache($source);

        self::assertFileDoesNotExist($this->projectDir . '/public/media/thumbnail/public/uploads/doc_2.webp');
    }

    public function testQueueEveryPageOfTheAutoPresets(): void
    {
        self::requireBinary('mutool');

        $bus = new class implements MessageBusInterface {
            /** @var list<object> */
            public array $messages = [];

            public function dispatch(object $message, array $stamps = []): Envelope
            {
                $this->messages[] = $message;

                return new Envelope($message);
            }
        };

        $source = $this->pdf('doc.pdf', [[10, 10], [10, 10], [10, 10]]);

        self::assertSame(6, $this->imageFilter(self::PRESETS, bus: $bus)->queue($source));
        self::assertContainsOnlyInstancesOf(FilterImageMessageAsync::class, $bus->messages);
        self::assertSame(
            ['thumbnail:1', 'thumbnail:2', 'thumbnail:3', 'passthrough:1', 'passthrough:2', 'passthrough:3'],
            array_map(fn (FilterImageMessageAsync $message) => $message->preset . ':' . $message->page, $bus->messages),
        );
    }

    /**
     * @return list<string>
     */
    private function temporaryFiles(): array
    {
        if (!is_dir($this->projectDir . '/public/media')) {
            return [];
        }

        return array_values(array_map(
            fn (\SplFileInfo $file) => $file->getPathname(),
            iterator_to_array(Finder::create()->files()->in($this->projectDir . '/public/media')->ignoreDotFiles(false)->name('*.tmp'), false),
        ));
    }
}
