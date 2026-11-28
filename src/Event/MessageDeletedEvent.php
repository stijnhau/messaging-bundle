<?php

declare(strict_types=1);

namespace Stijnhau\MessagingBundle\Event;

/**
 * One side deleted its copy ($actor). $purged: neither side had a copy
 * left, so the row is about to go.
 */
final class MessageDeletedEvent extends MessageEvent
{
    public bool $purged = false;
}
