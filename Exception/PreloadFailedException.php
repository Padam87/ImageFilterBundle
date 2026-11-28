<?php

declare(strict_types=1);

namespace Padam87\ImageFilterBundle\Exception;

/**
 * A preloader's tool ran and failed on the file. Whether Imagick tries next is the preloader's on_failure.
 */
class PreloadFailedException extends \RuntimeException
{
}
