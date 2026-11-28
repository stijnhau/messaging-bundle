<?php

declare(strict_types=1);

namespace Stijnhau\MessagingBundle\Tests\App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Stijnhau\MessagingBundle\Model\AbstractMessage;

#[ORM\Entity]
#[ORM\Table(name: 'private_message')]
class Message extends AbstractMessage
{
}
