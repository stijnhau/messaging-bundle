<?php

declare(strict_types=1);

namespace Stijnhau\MessagingBundle\Event;

use Stijnhau\MessagingBundle\Model\AbstractMessage;
use Stijnhau\MessagingBundle\Model\MessageParticipantInterface;

abstract class MessageEvent
{
    public function __construct(
        public readonly AbstractMessage $message,
        /** Who did it: the sender, the reader, the deleting side, the moderator. */
        public readonly ?MessageParticipantInterface $actor = null,
    ) {
    }
}
