<?php

declare(strict_types=1);

namespace Padam87\ImageFilterBundle\Twig;

use Padam87\ImageFilterBundle\ImageFilter;
use Symfony\Component\HttpFoundation\File\File;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 *     <img src="{{ image_filter(product.image.file, 'thumbnail') }}">
 */
final class ImageFilterExtension extends AbstractExtension
{
    public function __construct(private ImageFilter $imageFilter)
    {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('image_filter', $this->url(...)),
        ];
    }

    public function url(File|string|null $source, string $preset = 'original', int $page = 1): ?string
    {
        return $this->imageFilter->getPublicUrl($source, $page, $preset);
    }
}
