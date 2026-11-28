<?php

declare(strict_types=1);

namespace Padam87\ImageFilterBundle\Filter;

use Padam87\ImageFilterBundle\Exception\ImageFilterException;
use Psr\Container\ContainerInterface;

final class FilterRegistry
{
    /**
     * @param ContainerInterface $filters name => FilterInterface
     */
    public function __construct(private ContainerInterface $filters)
    {
    }

    public function get(string $name): FilterInterface
    {
        if (!$this->filters->has($name)) {
            throw new ImageFilterException(sprintf('Unknown image filter "%s".', $name));
        }

        return $this->filters->get($name);
    }
}
