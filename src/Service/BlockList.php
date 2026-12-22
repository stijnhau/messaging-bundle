<?php

declare(strict_types=1);

namespace Stijnhau\MessagingBundle\Service;

use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Psr\Clock\ClockInterface;
use Stijnhau\MessagingBundle\Exception\MessagingException;
use Stijnhau\MessagingBundle\Model\AbstractBlock;
use Stijnhau\MessagingBundle\Model\MessageParticipantInterface;

/**
 * Who blocked whom. BlockSendGuard keeps messages from passing a block; an
 * app asks this service for anything else a block should stop.
 */
final class BlockList
{
    /**
     * @param class-string<AbstractBlock> $blockClass
     */
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly ClockInterface $clock,
        private readonly string $blockClass,
    ) {
    }

    /**
     * @return bool false when $blocker had already blocked $blocked
     *
     * @throws MessagingException when they are the same user
     */
    public function block(MessageParticipantInterface $blocker, MessageParticipantInterface $blocked): bool
    {
        if ($blocker === $blocked || (null !== $blocker->getId() && $blocker->getId() === $blocked->getId())) {
            throw MessagingException::blockSelf();
        }
        if ($this->hasBlocked($blocker, $blocked)) {
            return false;
        }

        $this->entityManager->persist(new ($this->blockClass)($blocker, $blocked, $this->clock->now()));
        try {
            $this->entityManager->flush();
        } catch (UniqueConstraintViolationException) {
            // Blocked twice at the same moment (a double click): the first one counts.
            return false;
        }

        return true;
    }

    /** @return bool false when there was no block to undo */
    public function unblock(MessageParticipantInterface $blocker, MessageParticipantInterface $blocked): bool
    {
        $block = $this->find($blocker, $blocked);
        if (null === $block) {
            return false;
        }

        $this->entityManager->remove($block);
        $this->entityManager->flush();

        return true;
    }

    /** One direction only: $blocker's own choice. */
    public function hasBlocked(MessageParticipantInterface $blocker, MessageParticipantInterface $blocked): bool
    {
        return null !== $this->find($blocker, $blocked);
    }

    public function isBlockedEitherWay(MessageParticipantInterface $a, MessageParticipantInterface $b): bool
    {
        return [] !== $this->entityManager->createQueryBuilder()
            ->select('b.id')
            ->from($this->blockClass, 'b')
            ->where('(b.blocker = :a AND b.blocked = :b) OR (b.blocker = :b AND b.blocked = :a)')
            ->setParameter('a', $a)
            ->setParameter('b', $b)
            ->setMaxResults(1)
            ->getQuery()
            ->getScalarResult();
    }

    /**
     * The blocks $blocker made, last one first. The block is aliased `b` and
     * the blocked user joined as `other`, to sort or join further.
     */
    public function blockedByQuery(MessageParticipantInterface $blocker): QueryBuilder
    {
        return $this->entityManager->createQueryBuilder()
            ->select('b', 'other')
            ->from($this->blockClass, 'b')
            ->join('b.blocked', 'other')
            ->andWhere('b.blocker = :blocker')
            ->setParameter('blocker', $blocker)
            ->orderBy('b.createdAt', 'DESC')
            ->addOrderBy('b.id', 'DESC');
    }

    /** @return list<AbstractBlock> */
    public function blockedBy(MessageParticipantInterface $blocker): array
    {
        return $this->blockedByQuery($blocker)->getQuery()->getResult();
    }

    /**
     * Only the ids of who $blocker blocked, to mark or leave out many users at once.
     *
     * @return list<int>
     */
    public function blockedIds(MessageParticipantInterface $blocker): array
    {
        return array_map(intval(...), $this->entityManager->createQueryBuilder()
            ->select('IDENTITY(b.blocked)')
            ->from($this->blockClass, 'b')
            ->where('b.blocker = :blocker')
            ->setParameter('blocker', $blocker)
            ->getQuery()
            ->getSingleColumnResult());
    }

    /** Every block $user made or is on the receiving end of, for when an account is deleted. */
    public function forget(MessageParticipantInterface $user): void
    {
        $this->entityManager->createQueryBuilder()
            ->delete($this->blockClass, 'b')
            ->where('b.blocker = :user OR b.blocked = :user')
            ->setParameter('user', $user)
            ->getQuery()
            ->execute();
    }

    private function find(MessageParticipantInterface $blocker, MessageParticipantInterface $blocked): ?AbstractBlock
    {
        return $this->entityManager->getRepository($this->blockClass)->findOneBy(['blocker' => $blocker, 'blocked' => $blocked]);
    }
}
