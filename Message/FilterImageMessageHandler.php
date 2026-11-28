<?php

declare(strict_types=1);

namespace Padam87\ImageFilterBundle\Message;

use Padam87\ImageFilterBundle\Exception\ImageFilterException;
use Padam87\ImageFilterBundle\Exception\UnknownPresetException;
use Padam87\ImageFilterBundle\ImageFilter;
use Symfony\Component\Messenger\Exception\UnrecoverableMessageHandlingException;

final class FilterImageMessageHandler
{
    public function __construct(private ImageFilter $imageFilter)
    {
    }

    /**
     * @return bool the file is there; false: the source is gone (deleted since it was queued)
     */
    public function __invoke(FilterImageMessage $message): bool
    {
        try {
            return $this->imageFilter->apply($message->path, $message->page, $message->preset);
        } catch (ImageFilterException|UnknownPresetException $e) {
            // a broken file stays broken, a removed preset stays removed: no retries
            throw new UnrecoverableMessageHandlingException($e->getMessage(), previous: $e);
        }
    }
}
