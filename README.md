# stijnhau/messaging-bundle

Private messages between users for Symfony apps: inbox and sent box, read state,
each side deleting its own copy, moderators removing a message, and users blocking each other. Shared by
CityWars, Crime-Life and F1Manager.

| Piece | What it does |
| --- | --- |
| `Model\AbstractMessage` | Doctrine mapped superclass: sender, recipient, subject, body (sanitized HTML), sent/read, deleted by sender/recipient, removed, in reply to. The app maps a concrete subclass with any class and table name, and may add columns, indexes or `#[ORM\AttributeOverrides]`. |
| `Service\Mailbox` | `send()`, `open()` (marks it read for the recipient), `delete()` (one side's copy; purged once both deleted), `remove()` (moderation). |
| `Query\MailboxReader` | Inbox and sent box a page at a time, unread count, `findVisible()`. `inboxQuery()`/`sentQuery()` return a QueryBuilder you can narrow (a search) before `page()`. |
| `Model\AbstractBlock`, `Service\BlockList` | Optional: who blocked whom. `block()`, `unblock()`, `hasBlocked()`, `isBlockedEitherWay()`, `blockedBy()`, `blockedIds()`, and `forget()` for a deleted account. |
| `Service\ContentPolicy` | The subject/body checks plus sanitizing, for system messages the app writes itself. |

Mutes are app-specific. They plug in as send guards. There's no ready-made UI: each app keeps its own pages on top of
these services.

## Install

```sh
composer require stijnhau/messaging-bundle
```

1. The user entity implements `Stijnhau\MessagingBundle\Model\MessageParticipantInterface` (`getId()`).
2. Map a message entity:

   ```php
   #[ORM\Entity]
   #[ORM\Index(name: 'idx_message_inbox', columns: ['recipient_id', 'sent_at'])]
   class Message extends AbstractMessage {}
   ```

3. Configure `config/packages/stijnhau_messaging.yaml`:

   ```yaml
   stijnhau_messaging:
       user_class: App\Entity\User
       message_class: App\Entity\Message
       per_page: 20
       subject_max_length: 150        # at most 150, the column's length
       subject_required: true
       body_max_length: 4000          # length of the sanitized HTML
       purge_when_deleted_by_both: true
       sanitizer: ~                   # an HtmlSanitizerInterface service id; default: safe elements
       block_class: ~                 # see Blocking; default: no block list
       block_both_ways: true
       limiter: ~                     # see Rate limit; default: none
   ```

4. `bin/console make:migration`. The bundle ships no migrations.

Time comes from the `clock` service (symfony/clock), so a `MockClock` drives it in tests.

## Blocking

Map a block entity and set it as `block_class`:

```php
#[ORM\Entity]
#[ORM\UniqueConstraint(name: 'uniq_player_block', fields: ['blocker', 'blocked'])]
class PlayerBlock extends AbstractBlock {}
```

Messages then stop at a block (`error.blocked`). With `block_both_ways: true`
neither side can write to the other until the blocker undoes it. With `false` it
works like an ignore list: only the blocked user can't write.

To refuse in your own words, ask `BlockList` in a send guard of your own; the
bundle's guard runs after yours. Ask it too for anything else a block should
stop, such as invitations or attacks. `blockedByQuery()` returns a QueryBuilder
(`b`, with the blocked user as `other`) for a list in your own order.

## Rate limit

Name a `framework.rate_limiter` to limit how often each user may send:

```yaml
# config/packages/rate_limiter.yaml
framework:
    rate_limiter:
        message_send: { policy: sliding_window, limit: 20, interval: '10 minutes' }

# config/packages/stijnhau_messaging.yaml
stijnhau_messaging:
    limiter: message_send
```

Sending too fast throws `MessagingException::sendingTooFast()` (`error.sending_too_fast`).
The limit is checked last, so a message refused by another guard or a block doesn't
count. Needs `symfony/rate-limiter`.

## Hooks

- **Who may send**: implement `Security\SendGuardInterface` (mutes, bans).
  Every implementation runs before each message. Throw to refuse,
  with a `MessagingException` or your own exception.
- **Keeping deleted messages**: implement `Security\MessageRetentionInterface`.
  A message both sides deleted stays if any implementation `mustKeep()` it (for
  example, it was reported).
- **Events**: `MessageSentEvent` is dispatched inside the transaction that saves
  the message, so a listener's writes (a notification, a Doctrine-transport
  Messenger message) commit with it. There are also `MessageReadEvent`,
  `MessageDeletedEvent` (with `$purged`) and `MessageRemovedEvent`.
- **Errors**: `MessagingException::getKey()` is a key in the `stijnhau_messaging`
  translation domain (en/nl/fr included). `$e->trans($translator)` gives the text.

## Development

```sh
composer install
vendor/bin/phpunit
```

## License

MIT, see [LICENSE](LICENSE).
