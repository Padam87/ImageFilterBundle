<?php

declare(strict_types=1);

namespace Padam87\ImageFilterBundle\Message;

/**
 * The queued FilterImageMessage: route it to a transport
 *
 *     framework:
 *         messenger:
 *             routing:
 *                 'Padam87\ImageFilterBundle\Message\FilterImageMessageAsync': async
 */
class FilterImageMessageAsync extends FilterImageMessage
{
}
