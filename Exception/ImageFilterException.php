<?php

declare(strict_types=1);

namespace Padam87\ImageFilterBundle\Exception;

/**
 * A source that can't be turned into the preset: unreadable, or a preloader that fails on it with on_failure: fail.
 */
class ImageFilterException extends \RuntimeException
{
}
