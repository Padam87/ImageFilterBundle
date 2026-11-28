<?php

declare(strict_types=1);

namespace Padam87\ImageFilterBundle;

use Padam87\ImageFilterBundle\Attribute\AsImageFilter;
use Padam87\ImageFilterBundle\Attribute\AsPreloader;
use Padam87\ImageFilterBundle\Command\PruneCommand;
use Padam87\ImageFilterBundle\Command\WarmCommand;
use Padam87\ImageFilterBundle\Controller\MediaController;
use Padam87\ImageFilterBundle\Filter\DownscaleFilter;
use Padam87\ImageFilterBundle\Filter\FilterRegistry;
use Padam87\ImageFilterBundle\Filter\PadFilter;
use Padam87\ImageFilterBundle\Filter\ResizeFilter;
use Padam87\ImageFilterBundle\Filter\ThumbnailFilter;
use Padam87\ImageFilterBundle\Filter\TrimFilter;
use Padam87\ImageFilterBundle\ImageFilter;
use Padam87\ImageFilterBundle\Message\FilterImageMessageHandler;
use Padam87\ImageFilterBundle\Preloader\FfmpegPreloader;
use Padam87\ImageFilterBundle\Preloader\GhostscriptPreloader;
use Padam87\ImageFilterBundle\Preloader\ImagickReader;
use Padam87\ImageFilterBundle\Preloader\MutoolPreloader;
use Padam87\ImageFilterBundle\Preloader\OnFailure;
use Padam87\ImageFilterBundle\Preloader\PreloaderChain;
use Padam87\ImageFilterBundle\Preloader\RsvgPreloader;
use Padam87\ImageFilterBundle\Preset\PresetRegistry;
use Padam87\ImageFilterBundle\Routing\RouteLoader;
use Padam87\ImageFilterBundle\Twig\ImageFilterExtension;
use Padam87\ImageFilterBundle\Url\ResolveToken;
use Symfony\Component\Config\Definition\Builder\ArrayNodeDefinition;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ChildDefinition;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;

use function Symfony\Component\DependencyInjection\Loader\Configurator\service;
use function Symfony\Component\DependencyInjection\Loader\Configurator\tagged_iterator;
use function Symfony\Component\DependencyInjection\Loader\Configurator\tagged_locator;

class Padam87ImageFilterBundle extends AbstractBundle
{
    public const string PRELOADER_TAG = 'padam87_image_filter.preloader';
    public const string FILTER_TAG = 'padam87_image_filter.filter';

    /**
     * The built-in preloaders: config key => class, priority (the first that handles a file wins), defaults
     */
    private const array PRELOADERS = [
        'mutool' => [MutoolPreloader::class, 40, ['binary' => 'mutool', 'on_failure' => 'fail', 'timeout' => 60, 'resolution' => 144, 'max_resolution' => 600]],
        'rsvg' => [RsvgPreloader::class, 30, ['binary' => 'rsvg-convert', 'on_failure' => 'fallback', 'timeout' => 30, 'width' => 2000, 'max_size' => 8000]],
        'ghostscript' => [GhostscriptPreloader::class, 20, ['binary' => 'gs', 'on_failure' => 'fallback', 'timeout' => 30, 'resolution' => 144, 'max_resolution' => 600]],
        'ffmpeg' => [FfmpegPreloader::class, 10, ['binary' => 'ffmpeg', 'ffprobe_binary' => 'ffprobe', 'on_failure' => 'fail', 'timeout' => 30, 'seek' => 1.0]],
    ];

    public function configure(DefinitionConfigurator $definition): void
    {
        $preloaders = $definition->rootNode()
            ->children()
                ->scalarNode('project_dir')
                    ->defaultValue('%kernel.project_dir%')
                    ->info('The sources are stored under it by their path relative to it (sources outside it by a hash)')
                ->end()
                ->scalarNode('public_dir')
                    ->defaultValue('%kernel.project_dir%/public')
                ->end()
                ->scalarNode('media_dir')
                    ->defaultValue('media')
                    ->info('The generated files\' directory under public_dir; also their url path')
                ->end()
                ->scalarNode('secret')
                    ->defaultValue('%kernel.secret%')
                    ->info('Signs the resolve keys of the urls of files not generated yet')
                ->end()
                ->scalarNode('placeholder')
                    ->defaultNull()
                    ->info('Served when a file can\'t be generated; null: 404')
                ->end()
                ->arrayNode('fallback')
                    ->info('Dev with a copy of the prod database: the urls of missing sources point to another host')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('base_url')->defaultValue('')->end()
                        ->scalarNode('secret')->defaultValue('')->info('The other host\'s secret, to resolve what it has not generated yet')->end()
                    ->end()
                ->end()
                ->arrayNode('preloaders')
                    ->info('Render a source to a PNG before Imagick; all disabled by default. An enabled one whose tool is not installed throws a PreloaderUnavailableException')
                    ->addDefaultsIfNotSet()
                    ->children();

        foreach (self::PRELOADERS as $name => [, , $defaults]) {
            $node = $preloaders->arrayNode($name)->addDefaultsIfNotSet()->canBeEnabled()->children();

            foreach ($defaults as $key => $default) {
                match (true) {
                    'on_failure' === $key => $node->enumNode($key)->values(array_column(OnFailure::cases(), 'value'))->defaultValue($default)
                        ->info('The tool ran and failed on the file: "fail" (no image) or "fallback" (Imagick reads it)'),
                    is_int($default) => $node->integerNode($key)->defaultValue($default),
                    is_float($default) => $node->floatNode($key)->defaultValue($default),
                    default => $node->scalarNode($key)->defaultValue($default),
                };
            }
        }

        /** @var ArrayNodeDefinition $presets */
        $presets = $definition->rootNode()->children()->arrayNode('presets');

        $presets
            ->useAttributeAsKey('name')
            ->arrayPrototype()
                ->children()
                    ->scalarNode('format')->defaultValue('webp')->end()
                    ->integerNode('quality')->defaultValue(80)->min(1)->max(100)->end()
                    ->scalarNode('background')->defaultValue('transparent')->info('Behind transparent areas, padding; formats without alpha are flattened onto it (white if transparent)')->end()
                    ->scalarNode('version')->defaultNull()->info('Changing it gives the preset new urls; keep it null for presets whose urls are saved in content')->end()
                    ->booleanNode('passthrough')->defaultFalse()->info('Link images as they are; other sources are rendered')->end()
                    ->booleanNode('auto')->defaultFalse()->info('Generated on upload by ImageFilter::queue()')->end()
                    ->booleanNode('strip')->defaultTrue()->info('Remove the metadata (EXIF, comments)')->end()
                    ->integerNode('resolution')->defaultValue(144)->info('DPI of vector sources without a size hint (no filter that resizes)')->end()
                    ->arrayNode('filters')
                        ->useAttributeAsKey('name')
                        ->variablePrototype()->end()
                    ->end()
                ->end()
            ->end();
    }

    /**
     * @param array<string, mixed> $config
     */
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $services = $container->services();

        $services->set(PresetRegistry::class)
            ->args([$config['presets']]);

        foreach (self::PRELOADERS as $name => [$class, $priority]) {
            $preloader = $config['preloaders'][$name];

            if (!$preloader['enabled']) {
                continue;
            }

            unset($preloader['enabled']);
            $preloader['on_failure'] = OnFailure::from($preloader['on_failure']);

            $services->set($class)
                ->args(array_combine(array_map(fn (string $key) => '$' . lcfirst(str_replace('_', '', ucwords($key, '_'))), array_keys($preloader)), $preloader))
                ->tag(self::PRELOADER_TAG, ['priority' => $priority]);
        }

        $services->set(ImagickReader::class);

        $services->set(PreloaderChain::class)
            ->args([tagged_iterator(self::PRELOADER_TAG), service('logger')->nullOnInvalid()])
            ->tag('monolog.logger', ['channel' => 'image_filter']);

        foreach ([ThumbnailFilter::class, ResizeFilter::class, DownscaleFilter::class, TrimFilter::class, PadFilter::class] as $filter) {
            $services->set($filter)->tag(self::FILTER_TAG, ['name' => $filter::NAME]);
        }

        $services->set(FilterRegistry::class)
            ->args([tagged_locator(self::FILTER_TAG, 'name')]);

        $services->set(ResolveToken::class)
            ->args([$config['secret']]);

        $services->set(ImageFilter::class)
            ->public()
            ->args([
                service(PresetRegistry::class),
                service(PreloaderChain::class),
                service(ImagickReader::class),
                service(FilterRegistry::class),
                service(ResolveToken::class),
                service('messenger.default_bus')->nullOnInvalid(),
                $config['project_dir'],
                $config['public_dir'],
                $config['media_dir'],
                $config['fallback']['base_url'],
                $config['fallback']['secret'],
            ]);

        $services->set(FilterImageMessageHandler::class)
            ->args([service(ImageFilter::class)])
            ->tag('messenger.message_handler');

        $services->set(MediaController::class)
            ->public()
            ->args([service(ImageFilter::class), $config['placeholder']])
            ->tag('controller.service_arguments');

        $services->set(RouteLoader::class)
            ->args([$config['media_dir']])
            ->tag('routing.loader');

        $services->set(WarmCommand::class)
            ->args([service(ImageFilter::class), service(PresetRegistry::class), $config['project_dir']])
            ->tag('console.command');

        $services->set(PruneCommand::class)
            ->args([service(ImageFilter::class), service(PresetRegistry::class)])
            ->tag('console.command');

        if (class_exists(\Twig\Environment::class)) {
            $services->set(ImageFilterExtension::class)
                ->args([service(ImageFilter::class)])
                ->tag('twig.extension');
        }

        $services->alias('padam87_image_filter', ImageFilter::class)->public();

        $builder->registerAttributeForAutoconfiguration(AsImageFilter::class, static function (ChildDefinition $definition, AsImageFilter $attribute): void {
            $definition->addTag(self::FILTER_TAG, ['name' => $attribute->name]);
        });

        $builder->registerAttributeForAutoconfiguration(AsPreloader::class, static function (ChildDefinition $definition, AsPreloader $attribute): void {
            $definition->addTag(self::PRELOADER_TAG, ['priority' => $attribute->priority]);
        });
    }
}
