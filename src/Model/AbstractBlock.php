<?php

declare(strict_types=1);

namespace Stijnhau\MessagingBundle\Model;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * One user blocked another. The app maps a concrete subclass
 * (`stijnhau_messaging.block_class`), with a unique constraint on the pair:
 *
 *     #[ORM\Entity]
 *     #[ORM\UniqueConstraint(name: 'uniq_player_block', fields: ['blocker', 'blocked'])]
 *     class PlayerBlock extends AbstractBlock {}
 */
#[ORM\MappedSuperclass]
abstract class AbstractBlock
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    protected ?int $id = null;

    #[ORM\ManyToOne(targetEntity: MessageParticipantInterface::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    protected MessageParticipantInterface $blocker;

    #[ORM\ManyToOne(targetEntity: MessageParticipantInterface::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    protected MessageParticipantInterface $blocked;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
    protected \DateTimeImmutable $createdAt;

    final public function __construct(MessageParticipantInterface $blocker, MessageParticipantInterface $blocked, \DateTimeImmutable $createdAt)
    {
        $this->blocker = $blocker;
        $this->blocked = $blocked;
        $this->createdAt = $createdAt;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getBlocker(): MessageParticipantInterface
    {
        return $this->blocker;
    }

    public function getBlocked(): MessageParticipantInterface
    {
        return $this->blocked;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}
