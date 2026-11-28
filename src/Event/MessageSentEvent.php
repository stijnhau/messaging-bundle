<?php

declare(strict_types=1);

namespace Stijnhau\MessagingBundle\Event;

/**
 * A message was sent. Dispatched inside the transaction that saves it, so
 * a listener's own writes (a notification row, a Doctrine-transport
 * Messenger message) commit or roll back with it. Keep listeners quick;
 * anything slow belongs in an async message.
 */
final class MessageSentEvent extends MessageEvent
{
}
