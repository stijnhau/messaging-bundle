<?php

declare(strict_types=1);

namespace Stijnhau\MessagingBundle\Tests\App;

use Stijnhau\MessagingBundle\Exception\MessagingException;
use Stijnhau\MessagingBundle\Model\AbstractMessage;
use Stijnhau\MessagingBundle\Model\MessageParticipantInterface;
use Stijnhau\MessagingBundle\Security\MessageRetentionInterface;
use Stijnhau\MessagingBundle\Security\SendGuardInterface;
use Stijnhau\MessagingBundle\Tests\App\Entity\User;

/** A block list and a "reported" retention rule, for the tests. */
final class Guards implements SendGuardInterface, MessageRetentionInterface
{
    /** @var list<array{string, string}> blocker, blocked */
    public array $blocks = [];

    /** @var list<int> */
    public array $reported = [];

    public function assertMaySend(MessageParticipantInterface $sender, MessageParticipantInterface $recipient, \DateTimeImmutable $now): void
    {
        \assert($sender instanceof User && $recipient instanceof User);
        if (\in_array([$recipient->name, $sender->name], $this->blocks, true)) {
            throw MessagingException::blocked();
        }
    }

    public function mustKeep(AbstractMessage $message): bool
    {
        return \in_array($message->getId(), $this->reported, true);
    }
}
