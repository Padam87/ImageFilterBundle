<?php

declare(strict_types=1);

namespace Padam87\ImageFilterBundle\Exception;

/**
 * An enabled preloader's tool is not installed: a configuration error, not a broken file. Install the tool, or disable
 * the preloader.
 */
class PreloaderUnavailableException extends \LogicException
{
}
