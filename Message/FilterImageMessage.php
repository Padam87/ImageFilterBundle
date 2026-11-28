<?php

declare(strict_types=1);

namespace Padam87\ImageFilterBundle\Message;

/**
 * Generates a page of a source in a preset. Handled where it is dispatched; FilterImageMessageAsync is the queued one.
 */
class FilterImageMessage
{
    public function __construct(
        public readonly string $path,
        public readonly int $page = 1,
        public readonly string $preset = 'original',
    ) {
    }
}
