<?php

declare(strict_types=1);

namespace Stijnhau\MessagingBundle\Model;

/**
 * Resolved to the configured `stijnhau_messaging.message_class`, which
 * extends AbstractMessage - only there so a reply can point at the app's
 * concrete message class.
 */
interface MessageInterface
{
    public function getId(): ?int;
}
