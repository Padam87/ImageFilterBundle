<?php

declare(strict_types=1);

namespace Padam87\ImageFilterBundle\Tests\Functional;

use Padam87\ImageFilterBundle\Padam87ImageFilterBundle;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

final class TestKernel extends Kernel
{
    use MicroKernelTrait;

    public function __construct(private string $testDir)
    {
        parent::__construct('test', true);
    }

    public function registerBundles(): iterable
    {
        yield new FrameworkBundle();
        yield new Padam87ImageFilterBundle();
    }

    public function getProjectDir(): string
    {
        return $this->testDir;
    }

    public function getCacheDir(): string
    {
        return $this->testDir . '/var/cache';
    }

    public function getLogDir(): string
    {
        return $this->testDir . '/var/log';
    }

    protected function build(ContainerBuilder $container): void
    {
        // the bundle's services (and the bus) fetched in the tests: private ones are inlined or removed
        $container->addCompilerPass(new class implements CompilerPassInterface {
            public function process(ContainerBuilder $container): void
            {
                foreach ($container->getDefinitions() as $id => $definition) {
                    if (str_starts_with($id, 'Padam87\\ImageFilterBundle\\') || 'messenger.default_bus' === $id) {
                        $definition->setPublic(true);
                    }
                }
            }
        });
    }

    protected function configureContainer(ContainerConfigurator $container): void
    {
        $container->extension('framework', [
            'secret' => 'test secret',
            'test' => true,
            'http_method_override' => false,
            'messenger' => [
                // no transport: the queued messages are handled right away
                'enabled' => true,
            ],
            'session' => [
                'storage_factory_id' => 'session.storage.factory.mock_file',
            ],
        ]);

        // the framework's logger writes to stderr
        $container->services()->set('logger', \Psr\Log\NullLogger::class);
        $container->services()->set(GrayscaleFilter::class)->autoconfigure();
        $container->services()->set(SessionStartingListener::class)->autoconfigure();

        $container->extension('padam87_image_filter', [
            'placeholder' => '%kernel.project_dir%/public/placeholder.png',
            'preloaders' => [
                // disabled by default: mutool and ffmpeg stay so; the shorthand
                'ghostscript' => true,
                // enabled, but not installed: fails loudly
                'rsvg' => ['enabled' => true, 'binary' => 'rsvg-convert-not-installed'],
            ],
            'presets' => [
                'original' => ['format' => 'webp'],
                'gray' => ['format' => 'png', 'filters' => ['grayscale' => []]],
                'thumbnail' => [
                    'format' => 'webp',
                    'auto' => true,
                    'version' => 3,
                    'filters' => [
                        'thumbnail' => ['width' => 100, 'height' => 100],
                        'pad' => ['width' => 100, 'height' => 100],
                    ],
                ],
            ],
        ]);
    }

    protected function configureRoutes(RoutingConfigurator $routes): void
    {
        $routes->import('.', 'padam87_image_filter');
    }
}
