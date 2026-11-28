<?php

declare(strict_types=1);

namespace Padam87\ImageFilterBundle\Preloader;

/**
 * When a preloader's tool runs and fails on a file
 */
enum OnFailure: string
{
    /**
     * No image: the tool's failure means the file is broken, and Imagick would draw a wrong image of it
     */
    case Fail = 'fail';

    /**
     * The next preloader, or Imagick, reads it: its image is worse, but better than none
     */
    case Fallback = 'fallback';
}
