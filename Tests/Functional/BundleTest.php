<?php

declare(strict_types=1);

namespace Padam87\ImageFilterBundle\Tests\Functional;

use Padam87\ImageFilterBundle\ImageFilter;
use Padam87\ImageFilterBundle\Message\FilterImageMessage;
use Padam87\ImageFilterBundle\Preloader\FfmpegPreloader;
use Padam87\ImageFilterBundle\Preloader\GhostscriptPreloader;
use Padam87\ImageFilterBundle\Preloader\MutoolPreloader;
use Padam87\ImageFilterBundle\Preloader\PreloaderChain;
use Padam87\ImageFilterBundle\Preloader\RsvgPreloader;
use Padam87\ImageFilterBundle\Exception\PreloaderUnavailableException;
use Padam87\ImageFilterBundle\Preset\PresetRegistry;
use Padam87\ImageFilterBundle\Tests\Fixtures;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Messenger\MessageBusInterface;

final class BundleTest extends TestCase
{
    use Fixtures;

    private TestKernel $kernel;

    protected function setUp(): void
    {
        $this->setUpProject();

        $this->kernel = new TestKernel($this->projectDir);
        $this->kernel->boot();
    }

    protected function tearDown(): void
    {
        $this->kernel->shutdown();
        $this->tearDownProject();
    }

    public function testTheConfiguration(): void
    {
        $container = $this->kernel->getContainer();
        $presets = $container->get(PresetRegistry::class);

        self::assertSame(['original', 'gray', 'thumbnail'], array_keys($presets->all()));
        self::assertSame('thumbnail/v3', $presets->get('thumbnail')->directory());
        self::assertSame(['thumbnail' => ['width' => 100, 'height' => 100], 'pad' => ['width' => 100, 'height' => 100]], $presets->get('thumbnail')->filters);
        self::assertTrue($container->has(RsvgPreloader::class), 'enabled');
        self::assertTrue($container->has(GhostscriptPreloader::class), 'enabled by the shorthand');
        self::assertFalse($container->has(MutoolPreloader::class), 'disabled by default');
        self::assertFalse($container->has(FfmpegPreloader::class), 'disabled by default');
        self::assertInstanceOf(PreloaderChain::class, $container->get(PreloaderChain::class));
    }

    public function testAnAppsOwnFilter(): void
    {
        $source = $this->image('photo.png', 40, 20, 'red');
        $this->imageFilter()->apply($source, 1, 'gray');

        $image = new \Imagick($this->imageFilter()->getFilteredFile($source, 1, 'gray')->getPathname());
        $color = $image->getImagePixelColor(1, 1)->getColor();

        self::assertSame($color['r'], $color['g']);
        self::assertSame($color['g'], $color['b']);
    }

    public function testTheResolveRouteGeneratesTheFile(): void
    {
        $source = $this->image('photo.png', 400, 200);
        $url = $this->imageFilter()->getPublicUrl($source, 1, 'thumbnail');

        self::assertStringStartsWith('/media/thumbnail/v3/public/uploads/photo_1.webp?t=', (string) $url);

        $response = $this->kernel->handle(Request::create((string) $url));

        self::assertSame(200, $response->getStatusCode());
        self::assertInstanceOf(BinaryFileResponse::class, $response);
        self::assertSame([100, 100, 'webp'], self::identify($response->getFile()->getPathname()));
        self::assertStringContainsString('immutable', (string) $response->headers->get('Cache-Control'));
    }

    public function testCachedThoughTheAppStartedASession(): void
    {
        $url = (string) $this->imageFilter()->getPublicUrl($this->image('photo.png', 400, 200), 1, 'thumbnail');

        $response = $this->kernel->handle(Request::create($url));
        $cacheControl = (string) $response->headers->get('Cache-Control');

        self::assertStringContainsString('public', $cacheControl);
        self::assertStringContainsString('max-age=31536000', $cacheControl);
        self::assertStringNotContainsString('private', $cacheControl);
        self::assertFalse($response->headers->has('Symfony-Session-NoAutoCacheControl'), 'the internal header is not sent');
    }

    public function testAnEnabledPreloaderWithoutItsToolFailsLoudly(): void
    {
        $svg = $this->projectDir . '/public/uploads/logo.svg';
        file_put_contents($svg, '<svg xmlns="http://www.w3.org/2000/svg" width="10" height="10"/>');

        $this->expectException(PreloaderUnavailableException::class);

        // not the placeholder: a configuration error, not a broken file
        $this->kernel->handle(Request::create((string) $this->imageFilter()->getPublicUrl($svg)), catch: false);
    }

    public function testWithoutAKeyNotFound(): void
    {
        $this->expectException(NotFoundHttpException::class);

        $this->kernel->handle(Request::create('/media/thumbnail/v3/public/uploads/photo_1.webp'), catch: false);
    }

    public function testAChangedKeyNotFound(): void
    {
        $this->expectException(NotFoundHttpException::class);

        $this->kernel->handle(Request::create('/media/thumbnail/v3/public/uploads/photo_1.webp?resolve=AAAA'), catch: false);
    }

    public function testABrokenSourceGetsThePlaceholder(): void
    {
        $placeholder = $this->projectDir . '/public/placeholder.png';
        copy($this->image('placeholder.png', 5, 5), $placeholder);

        $broken = $this->projectDir . '/public/uploads/broken.png';
        file_put_contents($broken, 'not an image');

        $response = $this->kernel->handle(Request::create((string) $this->imageFilter()->getPublicUrl($broken)));

        self::assertSame(200, $response->getStatusCode());
        self::assertSame($placeholder, $response->getFile()->getPathname());
        self::assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
    }

    public function testTheMessagesAreHandled(): void
    {
        $source = $this->image('photo.png', 400, 200);
        /** @var MessageBusInterface $bus */
        $bus = $this->kernel->getContainer()->get('messenger.default_bus');

        $bus->dispatch(new FilterImageMessage($source, 1, 'original'));
        self::assertFileExists($this->projectDir . '/public/media/original/public/uploads/photo_1.webp');

        // the async one: no transport here, so it is handled right away too
        self::assertSame(1, $this->imageFilter()->queue($source));
        self::assertFileExists($this->projectDir . '/public/media/thumbnail/v3/public/uploads/photo_1.webp');
    }

    public function testWarmAndPrune(): void
    {
        $this->image('a.png', 40, 20);
        $this->image('b.png', 40, 20);
        $old = $this->projectDir . '/public/media/thumbnail/v2/public/uploads/a_1.webp';
        $unversioned = $this->projectDir . '/public/media/thumbnail/public/uploads/a_1.webp';
        $orphan = $this->projectDir . '/public/media/thumbnail/v3/public/uploads/gone_1.webp';
        $other = $this->projectDir . '/public/media/cache/someone_elses.webp';

        foreach ([$old, $unversioned, $orphan, $other] as $file) {
            mkdir(dirname($file), 0777, true);
            touch($file);
        }

        $application = new Application($this->kernel);

        $warm = new CommandTester($application->find('image-filter:warm'));
        self::assertSame(0, $warm->execute(['paths' => ['public/uploads'], '--sync' => true]));
        self::assertFileExists($this->projectDir . '/public/media/thumbnail/v3/public/uploads/a_1.webp');
        self::assertFileExists($this->projectDir . '/public/media/thumbnail/v3/public/uploads/b_1.webp');

        $prune = new CommandTester($application->find('image-filter:prune'));
        self::assertSame(0, $prune->execute(['--dry-run' => true]));
        self::assertFileExists($old);

        self::assertSame(0, $prune->execute([]));
        self::assertFileDoesNotExist($old);
        self::assertFileDoesNotExist($unversioned);
        self::assertFileDoesNotExist($orphan);
        self::assertFileExists($other, 'not a preset\'s directory');
        self::assertFileExists($this->projectDir . '/public/media/thumbnail/v3/public/uploads/a_1.webp');
    }

    private function imageFilter(): ImageFilter
    {
        return $this->kernel->getContainer()->get(ImageFilter::class);
    }
}
