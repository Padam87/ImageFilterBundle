<?php

declare(strict_types=1);

namespace Padam87\ImageFilterBundle\Routing;

use Padam87\ImageFilterBundle\Controller\MediaController;
use Symfony\Component\Config\Loader\Loader;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;

/**
 * The media directory's route, on the same path as the directory:
 *
 *     # config/routes/padam87_image_filter.yaml
 *     padam87_image_filter:
 *         resource: .
 *         type: padam87_image_filter
 */
final class RouteLoader extends Loader
{
    public const string ROUTE = 'padam87_image_filter_resolve';

    private bool $loaded = false;

    public function __construct(private string $mediaDir = 'media')
    {
        parent::__construct();
    }

    public function load(mixed $resource, ?string $type = null): RouteCollection
    {
        if ($this->loaded) {
            throw new \RuntimeException('The padam87_image_filter routes are imported twice.');
        }

        $this->loaded = true;

        $routes = new RouteCollection();
        $routes->add(self::ROUTE, new Route(
            path: '/' . trim($this->mediaDir, '/') . '/{path}',
            defaults: ['_controller' => MediaController::class . '::resolve'],
            requirements: ['path' => '.+'],
            methods: ['GET', 'HEAD'],
        ));

        return $routes;
    }

    public function supports(mixed $resource, ?string $type = null): bool
    {
        return 'padam87_image_filter' === $type;
    }
}
