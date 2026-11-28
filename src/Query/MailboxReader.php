<?php

declare(strict_types=1);

namespace Stijnhau\MessagingBundle\Query;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Doctrine\ORM\Tools\Pagination\Paginator;
use Stijnhau\MessagingBundle\Model\AbstractMessage;
use Stijnhau\MessagingBundle\Model\MessageParticipantInterface;

/**
 * The reads: a user's inbox and sent box (newest first, only what's
 * visible to them), unread counts, and finding a message they may open.
 *
 * inboxQuery()/sentQuery() return a QueryBuilder - message aliased `m`,
 * the other side joined as `other` - so an app can narrow it (a search,
 * a filter) before handing it to page().
 */
final class MailboxReader
{
    /**
     * @param class-string<AbstractMessage> $messageClass
     */
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly string $messageClass,
        private readonly int $perPage,
    ) {
    }

    public function getPerPage(): int
    {
        return $this->perPage;
    }

    public function inboxQuery(MessageParticipantInterface $user): QueryBuilder
    {
        return $this->entityManager->createQueryBuilder()
            ->select('m', 'other')
            ->from($this->messageClass, 'm')
            ->join('m.sender', 'other')
            ->andWhere('m.recipient = :user')
            ->andWhere('m.deletedByRecipientAt IS NULL')
            ->andWhere('m.removedAt IS NULL')
            ->setParameter('user', $user)
            ->orderBy('m.sentAt', 'DESC')
            ->addOrderBy('m.id', 'DESC');
    }

    public function sentQuery(MessageParticipantInterface $user): QueryBuilder
    {
        return $this->entityManager->createQueryBuilder()
            ->select('m', 'other')
            ->from($this->messageClass, 'm')
            ->join('m.recipient', 'other')
            ->andWhere('m.sender = :user')
            ->andWhere('m.deletedBySenderAt IS NULL')
            ->setParameter('user', $user)
            ->orderBy('m.sentAt', 'DESC')
            ->addOrderBy('m.id', 'DESC');
    }

    /**
     * @return Page<AbstractMessage>
     */
    public function page(QueryBuilder $queryBuilder, int $requestedPage, ?int $perPage = null): Page
    {
        $perPage ??= $this->perPage;
        $total = \count(new Paginator(clone $queryBuilder, fetchJoinCollection: false));
        $page = Page::clamp($requestedPage, $total, $perPage);

        $queryBuilder->setFirstResult(($page - 1) * $perPage)->setMaxResults($perPage);
        $items = iterator_to_array(new Paginator($queryBuilder, fetchJoinCollection: false), false);

        return new Page($items, $page, Page::lastPage($total, $perPage), $total);
    }

    /**
     * @return Page<AbstractMessage>
     */
    public function inbox(MessageParticipantInterface $user, int $page = 1): Page
    {
        return $this->page($this->inboxQuery($user), $page);
    }

    /**
     * @return Page<AbstractMessage>
     */
    public function sent(MessageParticipantInterface $user, int $page = 1): Page
    {
        return $this->page($this->sentQuery($user), $page);
    }

    public function countUnread(MessageParticipantInterface $user): int
    {
        return (int) $this->entityManager->createQueryBuilder()
            ->select('COUNT(m.id)')
            ->from($this->messageClass, 'm')
            ->andWhere('m.recipient = :user')
            ->andWhere('m.readAt IS NULL')
            ->andWhere('m.deletedByRecipientAt IS NULL')
            ->andWhere('m.removedAt IS NULL')
            ->setParameter('user', $user)
            ->getQuery()
            ->getSingleScalarResult();
    }

    /** A message $user may open: theirs, and not deleted (or removed) on their side. */
    public function findVisible(int $id, MessageParticipantInterface $user): ?AbstractMessage
    {
        $message = $this->entityManager->find($this->messageClass, $id);

        return null !== $message && $message->isVisibleTo($user) ? $message : null;
    }
}
