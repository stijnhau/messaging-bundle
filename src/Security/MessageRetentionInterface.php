<?php

declare(strict_types=1);

namespace Stijnhau\MessagingBundle\Security;

use Stijnhau\MessagingBundle\Model\AbstractMessage;

/**
 * Once both sides deleted a message it's purged (with
 * `purge_when_deleted_by_both`), unless one of these says it must stay -
 * e.g. because it was reported and moderators still need it. Picked up
 * automatically (tag `stijnhau_messaging.retention`).
 */
interface MessageRetentionInterface
{
    public function mustKeep(AbstractMessage $message): bool;
}
