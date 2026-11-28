<?php

declare(strict_types=1);

namespace Stijnhau\MessagingBundle\Model;

use Doctrine\ORM\Mapping as ORM;

/**
 * A private message from one user to another. The app maps a concrete
 * subclass (any class and table name), which may add columns, indexes or
 * #[ORM\AttributeOverrides] - e.g. timezone-aware date columns.
 *
 * Each side keeps its own copy: deleting only hides it for that side
 * (deletedBy*At). A moderator removing a message hides it from the
 * recipient for good; the sender still sees that it was removed.
 */
#[ORM\MappedSuperclass]
abstract class AbstractMessage implements MessageInterface
{
    public const int SUBJECT_MAX_LENGTH = 150;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    protected ?int $id = null;

    #[ORM\ManyToOne(targetEntity: MessageParticipantInterface::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    protected MessageParticipantInterface $sender;

    #[ORM\ManyToOne(targetEntity: MessageParticipantInterface::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    protected MessageParticipantInterface $recipient;

    #[ORM\Column(length: self::SUBJECT_MAX_LENGTH)]
    protected string $subject;

    #[ORM\Column(type: 'text')]
    protected string $body;

    #[ORM\Column]
    protected \DateTimeImmutable $sentAt;

    #[ORM\Column(nullable: true)]
    protected ?\DateTimeImmutable $readAt = null;

    #[ORM\Column(nullable: true)]
    protected ?\DateTimeImmutable $deletedBySenderAt = null;

    #[ORM\Column(nullable: true)]
    protected ?\DateTimeImmutable $deletedByRecipientAt = null;

    #[ORM\Column(nullable: true)]
    protected ?\DateTimeImmutable $removedAt = null;

    /** The message this one answers; deleting that one leaves the reply. */
    #[ORM\ManyToOne(targetEntity: MessageInterface::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    protected ?MessageInterface $inReplyTo = null;

    public function __construct(
        MessageParticipantInterface $sender,
        MessageParticipantInterface $recipient,
        string $subject,
        string $body,
        ?\DateTimeImmutable $sentAt = null,
        ?self $inReplyTo = null,
    ) {
        $this->sender = $sender;
        $this->recipient = $recipient;
        $this->subject = $subject;
        $this->body = $body;
        $this->sentAt = $sentAt ?? new \DateTimeImmutable();
        $this->inReplyTo = $inReplyTo;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getSender(): MessageParticipantInterface
    {
        return $this->sender;
    }

    public function getRecipient(): MessageParticipantInterface
    {
        return $this->recipient;
    }

    public function getSubject(): string
    {
        return $this->subject;
    }

    public function getBody(): string
    {
        return $this->body;
    }

    public function getSentAt(): \DateTimeImmutable
    {
        return $this->sentAt;
    }

    public function getInReplyTo(): ?self
    {
        \assert(null === $this->inReplyTo || $this->inReplyTo instanceof self);

        return $this->inReplyTo;
    }

    public function getReadAt(): ?\DateTimeImmutable
    {
        return $this->readAt;
    }

    public function isRead(): bool
    {
        return null !== $this->readAt;
    }

    public function markRead(?\DateTimeImmutable $at = null): void
    {
        $this->readAt ??= $at ?? new \DateTimeImmutable();
    }

    public function isSentBy(MessageParticipantInterface $user): bool
    {
        return self::same($user, $this->sender);
    }

    public function isSentTo(MessageParticipantInterface $user): bool
    {
        return self::same($user, $this->recipient);
    }

    /** The other side of the conversation, seen from $user. */
    public function getOtherParty(MessageParticipantInterface $user): MessageParticipantInterface
    {
        return $this->isSentBy($user) ? $this->recipient : $this->sender;
    }

    /**
     * Only the two users see a message, each until they delete their copy.
     * A removed message is gone for the recipient; the sender still sees it.
     */
    public function isVisibleTo(MessageParticipantInterface $user): bool
    {
        return ($this->isSentBy($user) && null === $this->deletedBySenderAt)
            || ($this->isSentTo($user) && null === $this->deletedByRecipientAt && null === $this->removedAt);
    }

    public function deleteFor(MessageParticipantInterface $user, ?\DateTimeImmutable $at = null): void
    {
        $at ??= new \DateTimeImmutable();
        if ($this->isSentBy($user)) {
            $this->deletedBySenderAt ??= $at;
        }
        if ($this->isSentTo($user)) {
            $this->deletedByRecipientAt ??= $at;
        }
    }

    public function getDeletedBySenderAt(): ?\DateTimeImmutable
    {
        return $this->deletedBySenderAt;
    }

    public function getDeletedByRecipientAt(): ?\DateTimeImmutable
    {
        return $this->deletedByRecipientAt;
    }

    /** Neither side has a copy left. */
    public function isDeletedByBoth(): bool
    {
        return null !== $this->deletedBySenderAt && null !== $this->deletedByRecipientAt;
    }

    public function remove(?\DateTimeImmutable $at = null): void
    {
        $this->removedAt ??= $at ?? new \DateTimeImmutable();
    }

    public function isRemoved(): bool
    {
        return null !== $this->removedAt;
    }

    public function getRemovedAt(): ?\DateTimeImmutable
    {
        return $this->removedAt;
    }

    private static function same(MessageParticipantInterface $a, MessageParticipantInterface $b): bool
    {
        return $a === $b || (null !== $a->getId() && $a->getId() === $b->getId());
    }
}
