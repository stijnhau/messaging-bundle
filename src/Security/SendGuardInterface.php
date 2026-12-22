<?php

declare(strict_types=1);

namespace Stijnhau\MessagingBundle\Security;

use Stijnhau\MessagingBundle\Model\MessageParticipantInterface;

/**
 * Runs before every message is sent - the app's hook for mutes,
 * bans, rate limits... (blocks: see BlockSendGuard). Throw to refuse (a MessagingException,
 * or the app's own exception). Every implementation is picked up
 * automatically (tag `stijnhau_messaging.send_guard`). Sending to yourself
 * is refused by the bundle itself.
 */
interface SendGuardInterface
{
    public function assertMaySend(MessageParticipantInterface $sender, MessageParticipantInterface $recipient, \DateTimeImmutable $now): void;
}
