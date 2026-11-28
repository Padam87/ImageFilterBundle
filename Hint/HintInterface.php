<?php

declare(strict_types=1);

namespace Padam87\ImageFilterBundle\Hint;

/**
 * Something a filter tells of what it needs of the source, yielded by FilterInterface::hints(). A preset collects
 * every hint of its filters, in order (Hints); the preloaders read what they can use.
 */
interface HintInterface
{
}
