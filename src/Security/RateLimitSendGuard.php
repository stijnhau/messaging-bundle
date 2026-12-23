<?php

declare(strict_types=1);

namespace Stijnhau\MessagingBundle\Security;

use Stijnhau\MessagingBundle\Exception\MessagingException;
use Stijnhau\MessagingBundle\Model\MessageParticipantInterface;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

/**
 * How often one user may send a message (stijnhau_messaging.limiter). Runs
 * after every other guard, so a message one of those refuses doesn't use any
 * of the allowance. The key is the sender's id, for an app that spends the
 * same limiter elsewhere.
 */
final readonly class RateLimitSendGuard implements SendGuardInterface
{
    public function __construct(private RateLimiterFactoryInterface $limiter)
    {
    }

    public function assertMaySend(MessageParticipantInterface $sender, MessageParticipantInterface $recipient, \DateTimeImmutable $now): void
    {
        if (!$this->limiter->create((string) $sender->getId())->consume()->isAccepted()) {
            throw MessagingException::sendingTooFast();
        }
    }
}
