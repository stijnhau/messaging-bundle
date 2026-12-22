<?php

declare(strict_types=1);

namespace Stijnhau\MessagingBundle\Tests\App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Stijnhau\MessagingBundle\Model\AbstractBlock;

#[ORM\Entity]
#[ORM\UniqueConstraint(name: 'uniq_block', fields: ['blocker', 'blocked'])]
class Block extends AbstractBlock
{
}
