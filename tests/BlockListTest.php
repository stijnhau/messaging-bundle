<?php

declare(strict_types=1);

namespace Stijnhau\MessagingBundle\Tests;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Stijnhau\MessagingBundle\Exception\MessagingException;
use Stijnhau\MessagingBundle\Model\AbstractBlock;
use Stijnhau\MessagingBundle\Service\BlockList;
use Stijnhau\MessagingBundle\Service\Mailbox;
use Stijnhau\MessagingBundle\Tests\App\Entity\User;
use Stijnhau\MessagingBundle\Tests\App\TestKernel;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpKernel\KernelInterface;

final class BlockListTest extends KernelTestCase
{
    private EntityManagerInterface $em;
    private BlockList $blockList;
    private User $alice;
    private User $bob;
    private User $carol;

    protected static function createKernel(array $options = []): KernelInterface
    {
        return new TestKernel('test', true, $options['both_ways'] ?? true);
    }

    protected function setUp(): void
    {
        $this->boot(bothWays: true);
    }

    public function testBlockingAndUnblocking(): void
    {
        self::assertTrue($this->blockList->block($this->alice, $this->bob));
        self::assertFalse($this->blockList->block($this->alice, $this->bob), 'Blocking twice is one block.');

        self::assertTrue($this->blockList->hasBlocked($this->alice, $this->bob));
        self::assertFalse($this->blockList->hasBlocked($this->bob, $this->alice));
        self::assertTrue($this->blockList->isBlockedEitherWay($this->alice, $this->bob));
        self::assertTrue($this->blockList->isBlockedEitherWay($this->bob, $this->alice));
        self::assertFalse($this->blockList->isBlockedEitherWay($this->bob, $this->carol));

        self::assertFalse($this->blockList->unblock($this->bob, $this->alice), 'Only the blocker can undo it.');
        self::assertTrue($this->blockList->unblock($this->alice, $this->bob));
        self::assertFalse($this->blockList->isBlockedEitherWay($this->alice, $this->bob));
    }

    public function testNobodyBlocksThemselves(): void
    {
        $this->expectExceptionObject(MessagingException::blockSelf());

        $this->blockList->block($this->alice, $this->alice);
    }

    public function testTheListIsTheBlockersOwn(): void
    {
        $this->blockList->block($this->alice, $this->carol);
        $this->blockList->block($this->alice, $this->bob);
        $this->blockList->block($this->bob, $this->carol);

        $names = static fn (array $blocks): array => array_map(static fn (AbstractBlock $block): string => $block->getBlocked()->name, $blocks);
        self::assertSame(['bob', 'carol'], $names($this->blockList->blockedBy($this->alice)));
        self::assertSame(['carol', 'bob'], $names($this->blockList->blockedByQuery($this->alice)->orderBy('other.name', 'DESC')->getQuery()->getResult()));
        self::assertEqualsCanonicalizing([$this->bob->getId(), $this->carol->getId()], $this->blockList->blockedIds($this->alice));
        self::assertSame([], $this->blockList->blockedIds($this->carol));
    }

    public function testForgettingAUserTakesTheBlocksOnBothSides(): void
    {
        $this->blockList->block($this->alice, $this->bob);
        $this->blockList->block($this->carol, $this->alice);
        $this->blockList->block($this->bob, $this->carol);

        $this->blockList->forget($this->alice);
        $this->em->clear();

        self::assertFalse($this->blockList->isBlockedEitherWay($this->alice, $this->bob));
        self::assertFalse($this->blockList->isBlockedEitherWay($this->alice, $this->carol));
        self::assertTrue($this->blockList->hasBlocked($this->bob, $this->carol));
    }

    public function testABlockStopsMessagesBothWays(): void
    {
        $this->blockList->block($this->alice, $this->bob);

        self::assertTrue($this->isRefused($this->bob, $this->alice));
        self::assertTrue($this->isRefused($this->alice, $this->bob));
        self::assertFalse($this->isRefused($this->alice, $this->carol));

        $this->blockList->unblock($this->alice, $this->bob);
        self::assertFalse($this->isRefused($this->bob, $this->alice));
    }

    public function testOneWayTheBlockerCanStillWrite(): void
    {
        $this->boot(bothWays: false);
        $this->blockList->block($this->alice, $this->bob);

        self::assertTrue($this->isRefused($this->bob, $this->alice));
        self::assertFalse($this->isRefused($this->alice, $this->bob));
    }

    private function isRefused(User $from, User $to): bool
    {
        try {
            self::getContainer()->get('test.'.Mailbox::class)->send($from, $to, 'Hi', '<p>Hello</p>');
        } catch (MessagingException $e) {
            self::assertSame('error.blocked', $e->getKey());

            return true;
        }

        return false;
    }

    private function boot(bool $bothWays): void
    {
        self::ensureKernelShutdown();
        self::bootKernel(['both_ways' => $bothWays]);
        $this->em = self::getContainer()->get('doctrine.orm.entity_manager');
        (new SchemaTool($this->em))->createSchema($this->em->getMetadataFactory()->getAllMetadata());
        $this->blockList = self::getContainer()->get('test.'.BlockList::class);
        foreach (['alice', 'bob', 'carol'] as $name) {
            $this->em->persist($this->$name = new User($name));
        }
        $this->em->flush();
    }
}
