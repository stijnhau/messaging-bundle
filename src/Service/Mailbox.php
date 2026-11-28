<?php

declare(strict_types=1);

namespace Stijnhau\MessagingBundle\Service;

use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use Stijnhau\MessagingBundle\Event\MessageDeletedEvent;
use Stijnhau\MessagingBundle\Event\MessageReadEvent;
use Stijnhau\MessagingBundle\Event\MessageRemovedEvent;
use Stijnhau\MessagingBundle\Event\MessageSentEvent;
use Stijnhau\MessagingBundle\Exception\MessagingException;
use Stijnhau\MessagingBundle\Model\AbstractMessage;
use Stijnhau\MessagingBundle\Model\MessageParticipantInterface;
use Stijnhau\MessagingBundle\Security\MessageRetentionInterface;
use Stijnhau\MessagingBundle\Security\SendGuardInterface;

/**
 * Everything that changes a message: sending (with every rule it has to
 * pass), opening it (read state), deleting a side's copy, and a moderator
 * removing it.
 */
final class Mailbox
{
    /**
     * @param iterable<SendGuardInterface>        $sendGuards
     * @param iterable<MessageRetentionInterface> $retention
     * @param class-string<AbstractMessage>       $messageClass
     */
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly ContentPolicy $policy,
        private readonly ClockInterface $clock,
        private readonly iterable $sendGuards,
        private readonly iterable $retention,
        private readonly string $messageClass,
        private readonly bool $purgeWhenDeletedByBoth,
        private readonly ?EventDispatcherInterface $eventDispatcher = null,
    ) {
    }

    /**
     * $body is HTML (from an editor) and is sanitized here: the endpoint
     * can be called directly, bypassing any editor.
     *
     * @throws MessagingException or whatever a send guard throws
     */
    public function send(MessageParticipantInterface $sender, MessageParticipantInterface $recipient, string $subject, string $body, ?AbstractMessage $inReplyTo = null): AbstractMessage
    {
        if ($sender === $recipient || (null !== $sender->getId() && $sender->getId() === $recipient->getId())) {
            throw MessagingException::toSelf();
        }

        $now = $this->clock->now();
        foreach ($this->sendGuards as $guard) {
            $guard->assertMaySend($sender, $recipient, $now);
        }

        $message = new ($this->messageClass)($sender, $recipient, $this->policy->subject($subject), $this->policy->body($body), $now, $inReplyTo);

        $this->entityManager->wrapInTransaction(function () use ($message, $sender): void {
            $this->entityManager->persist($message);
            $this->entityManager->flush();
            $this->eventDispatcher?->dispatch(new MessageSentEvent($message, $sender));
        });

        return $message;
    }

    /** Opening a message marks it read - only for the user it was sent to. */
    public function open(AbstractMessage $message, MessageParticipantInterface $reader): void
    {
        if ($message->isRead() || !$message->isSentTo($reader)) {
            return;
        }

        $message->markRead($this->clock->now());
        $this->entityManager->flush();
        $this->eventDispatcher?->dispatch(new MessageReadEvent($message, $reader));
    }

    /**
     * Takes the message out of $user's inbox or sent box; the other side
     * keeps theirs. Once neither has a copy it's purged (see
     * `purge_when_deleted_by_both`), unless a MessageRetentionInterface
     * must keep it.
     */
    public function delete(AbstractMessage $message, MessageParticipantInterface $user): void
    {
        $message->deleteFor($user, $this->clock->now());

        $event = new MessageDeletedEvent($message, $user);
        $event->purged = $this->purgeWhenDeletedByBoth && $message->isDeletedByBoth() && !$this->mustKeep($message);
        $this->eventDispatcher?->dispatch($event);

        if ($event->purged) {
            $this->entityManager->remove($message);
        }
        $this->entityManager->flush();
    }

    /** A moderator removing a message: gone for the recipient, marked removed for the sender. */
    public function remove(AbstractMessage $message, ?MessageParticipantInterface $moderator = null): void
    {
        if ($message->isRemoved()) {
            return;
        }

        $message->remove($this->clock->now());
        $this->entityManager->flush();
        $this->eventDispatcher?->dispatch(new MessageRemovedEvent($message, $moderator));
    }

    private function mustKeep(AbstractMessage $message): bool
    {
        foreach ($this->retention as $policy) {
            if ($policy->mustKeep($message)) {
                return true;
            }
        }

        return false;
    }
}
