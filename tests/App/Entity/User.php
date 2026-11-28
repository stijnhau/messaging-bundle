<?php

declare(strict_types=1);

namespace Stijnhau\MessagingBundle\Tests\App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Stijnhau\MessagingBundle\Model\MessageParticipantInterface;

#[ORM\Entity]
#[ORM\Table(name: 'app_user')]
class User implements MessageParticipantInterface
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    public function __construct(#[ORM\Column(unique: true)] public string $name)
    {
    }

    public function getId(): ?int
    {
        return $this->id;
    }
}
