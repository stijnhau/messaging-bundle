<?php

declare(strict_types=1);

namespace Stijnhau\MessagingBundle\Security;

use Stijnhau\MessagingBundle\Exception\MessagingException;
use Stijnhau\MessagingBundle\Model\MessageParticipantInterface;
use Stijnhau\MessagingBundle\Service\BlockList;

/**
 * No messages to someone who blocked you and, with `block_both_ways`, none to
 * someone you blocked. Runs after the app's own guards, so one of those can
 * refuse in its own words.
 */
final class BlockSendGuard implements SendGuardInterface
{
    public function __construct(private readonly BlockList $blockList, private readonly bool $bothWays)
    {
    }

    public function assertMaySend(MessageParticipantInterface $sender, MessageParticipantInterface $recipient, \DateTimeImmutable $now): void
    {
        if ($this->bothWays ? $this->blockList->isBlockedEitherWay($sender, $recipient) : $this->blockList->hasBlocked($recipient, $sender)) {
            throw MessagingException::blocked();
        }
    }
}
