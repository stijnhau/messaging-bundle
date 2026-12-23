<?php

declare(strict_types=1);

namespace Stijnhau\MessagingBundle\Tests;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Stijnhau\MessagingBundle\Event\MessageSentEvent;
use Stijnhau\MessagingBundle\Exception\MessagingException;
use Stijnhau\MessagingBundle\Model\AbstractMessage;
use Stijnhau\MessagingBundle\Query\MailboxReader;
use Stijnhau\MessagingBundle\Service\BlockList;
use Stijnhau\MessagingBundle\Service\Mailbox;
use Stijnhau\MessagingBundle\Tests\App\Entity\Message;
use Stijnhau\MessagingBundle\Tests\App\Entity\User;
use Stijnhau\MessagingBundle\Tests\App\Guards;
use Stijnhau\MessagingBundle\Tests\App\TestKernel;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

final class MailboxTest extends KernelTestCase
{
    private EntityManagerInterface $em;

    protected static function getKernelClass(): string
    {
        return TestKernel::class;
    }

    protected function setUp(): void
    {
        self::bootKernel();
        $this->em = self::getContainer()->get('doctrine.orm.entity_manager');
        $this->em->getConnection()->executeStatement('PRAGMA foreign_keys = ON');
        (new SchemaTool($this->em))->createSchema($this->em->getMetadataFactory()->getAllMetadata());
    }

    public function testSendingSanitizesAndLandsInBothBoxes(): void
    {
        [$alice, $bob] = $this->users('alice', 'bob');
        $sent = [];
        self::getContainer()->get(EventDispatcherInterface::class)->addListener(MessageSentEvent::class, function (MessageSentEvent $e) use (&$sent): void {
            $sent[] = $e->message->getSubject();
        });

        $message = $this->mailbox()->send($alice, $bob, '  Hi  ', '<p>Hello <script>x()</script><b>Bob</b></p>');

        self::assertSame('Hi', $message->getSubject());
        self::assertSame('<p>Hello <b>Bob</b></p>', $message->getBody());
        self::assertEquals(new \DateTimeImmutable('2026-01-01 12:00:00'), $message->getSentAt());
        self::assertSame(['Hi'], $sent);
        self::assertSame([$message], $this->reader()->inbox($bob)->items);
        self::assertSame([$message], $this->reader()->sent($alice)->items);
        self::assertSame([], $this->reader()->inbox($alice)->items);
        self::assertSame(1, $this->reader()->countUnread($bob));
    }

    public function testTheRulesRefuseBadMessages(): void
    {
        [$alice, $bob] = $this->users('alice', 'bob');
        self::getContainer()->get(Guards::class)->blocks = [['bob', 'alice']];

        foreach ([
            [$alice, $alice, 'S', 'b', 'error.to_self'],
            [$bob, $alice, '', 'b', 'error.empty_fields'],
            [$bob, $alice, 'S', '<p> </p>', 'error.empty_fields'],
            [$bob, $alice, str_repeat('s', 151), 'b', 'error.subject_too_long'],
            [$bob, $alice, 'S', str_repeat('b', 101), 'error.body_too_long'],
            [$alice, $bob, 'S', 'b', 'error.blocked'],
        ] as [$from, $to, $subject, $body, $key]) {
            try {
                $this->mailbox()->send($from, $to, $subject, $body);
                self::fail('Expected '.$key);
            } catch (MessagingException $e) {
                self::assertSame($key, $e->getKey());
            }
        }
        self::assertSame(0, $this->em->getRepository(Message::class)->count([]));
    }

    public function testSendingTooFastIsRefusedPerUserButRefusedMessagesDoNotCount(): void
    {
        [$alice, $bob, $carol] = $this->users('alice', 'bob', 'carol');
        self::getContainer()->get('test.'.BlockList::class)->block($carol, $alice);
        for ($i = 0; $i < 25; ++$i) {
            try {
                $this->mailbox()->send($alice, $carol, 'S', 'b');
                self::fail('Expected a refusal.');
            } catch (MessagingException $e) {
                self::assertSame('error.blocked', $e->getKey());
            }
        }

        // The limit in TestKernel.
        for ($i = 0; $i < 20; ++$i) {
            $this->mailbox()->send($alice, $bob, 'S', 'b');
        }
        $this->mailbox()->send($bob, $alice, 'S', 'b');

        $this->expectExceptionObject(MessagingException::sendingTooFast());
        $this->mailbox()->send($alice, $bob, 'One too many', 'b');
    }

    public function testOnlyTheRecipientMarksItReadAndPagesAreClamped(): void
    {
        [$alice, $bob] = $this->users('alice', 'bob');
        $clock = self::getContainer()->get('clock');
        \assert($clock instanceof MockClock);
        $messages = [];
        foreach (range(1, 3) as $i) {
            $clock->sleep(60);
            $messages[] = $this->mailbox()->send($alice, $bob, 'S'.$i, 'b');
        }

        $this->mailbox()->open($messages[0], $alice);
        self::assertFalse($messages[0]->isRead());
        $this->mailbox()->open($messages[0], $bob);
        self::assertTrue($messages[0]->isRead());
        self::assertSame(2, $this->reader()->countUnread($bob));

        $last = $this->reader()->inbox($bob, 9);
        self::assertSame(2, $last->page);
        self::assertSame(3, $last->totalItems);
        self::assertSame(['S1'], array_map(static fn (AbstractMessage $m) => $m->getSubject(), $last->items));

        $search = $this->reader()->inboxQuery($bob)->andWhere('m.subject = :s')->setParameter('s', 'S2');
        self::assertSame(['S2'], array_map(static fn (AbstractMessage $m) => $m->getSubject(), $this->reader()->page($search, 1)->items));
    }

    public function testEachSideDeletesItsOwnCopyAndBothPurgesUnlessKept(): void
    {
        [$alice, $bob] = $this->users('alice', 'bob');
        $kept = $this->mailbox()->send($alice, $bob, 'Reported', 'b');
        $gone = $this->mailbox()->send($alice, $bob, 'Plain', 'b');
        self::getContainer()->get(Guards::class)->reported = [$kept->getId()];

        $this->mailbox()->delete($gone, $bob);
        self::assertNull($this->reader()->findVisible((int) $gone->getId(), $bob));
        self::assertNotNull($this->reader()->findVisible((int) $gone->getId(), $alice));

        $this->mailbox()->delete($gone, $alice);
        $this->mailbox()->delete($kept, $alice);
        $this->mailbox()->delete($kept, $bob);
        $this->em->clear();
        self::assertSame(['Reported'], array_map(static fn (Message $m) => $m->getSubject(), $this->em->getRepository(Message::class)->findAll()));
    }

    public function testARemovedMessageLeavesTheRecipientButNotTheSender(): void
    {
        [$alice, $bob] = $this->users('alice', 'bob');
        $first = $this->mailbox()->send($alice, $bob, 'Rude', 'b');
        $reply = $this->mailbox()->send($bob, $alice, 'Re: Rude', 'b', $first);
        self::assertSame($first, $reply->getInReplyTo());

        $this->mailbox()->remove($first);

        self::assertNull($this->reader()->findVisible((int) $first->getId(), $bob));
        self::assertTrue($this->reader()->findVisible((int) $first->getId(), $alice)?->isRemoved());
        self::assertSame(0, $this->reader()->countUnread($bob));
        self::assertSame([$reply], $this->reader()->inbox($alice)->items);
    }

    /**
     * @return list<User>
     */
    private function users(string ...$names): array
    {
        $users = array_map(static fn (string $n) => new User($n), $names);
        array_walk($users, $this->em->persist(...));
        $this->em->flush();

        return $users;
    }

    private function mailbox(): Mailbox
    {
        return self::getContainer()->get('test.'.Mailbox::class);
    }

    private function reader(): MailboxReader
    {
        return self::getContainer()->get('test.'.MailboxReader::class);
    }
}
