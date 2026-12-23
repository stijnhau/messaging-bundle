<?php

declare(strict_types=1);

namespace Stijnhau\MessagingBundle\Tests\App;

use Doctrine\Bundle\DoctrineBundle\DoctrineBundle;
use Stijnhau\MessagingBundle\Query\MailboxReader;
use Stijnhau\MessagingBundle\Service\Mailbox;
use Stijnhau\MessagingBundle\StijnhauMessagingBundle;
use Stijnhau\MessagingBundle\Service\BlockList;
use Stijnhau\MessagingBundle\Tests\App\Entity\Block;
use Stijnhau\MessagingBundle\Tests\App\Entity\Message;
use Stijnhau\MessagingBundle\Tests\App\Entity\User;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\RateLimiter\Storage\InMemoryStorage;

final class TestKernel extends Kernel
{
    use MicroKernelTrait;

    public function __construct(string $environment, bool $debug, private readonly bool $bothWays = true)
    {
        parent::__construct($environment, $debug);
    }

    public function registerBundles(): iterable
    {
        yield new FrameworkBundle();
        yield new DoctrineBundle();
        yield new StijnhauMessagingBundle();
    }

    public function getProjectDir(): string
    {
        return __DIR__;
    }

    public function getCacheDir(): string
    {
        return sys_get_temp_dir().'/stijnhau_messaging_bundle_tests/cache'.($this->bothWays ? '' : '_one_way');
    }

    public function getLogDir(): string
    {
        return sys_get_temp_dir().'/stijnhau_messaging_bundle_tests/log';
    }

    protected function configureContainer(ContainerConfigurator $container): void
    {
        $container->extension('framework', [
            'secret' => 'test',
            'test' => true,
            'http_method_override' => false,
            'translator' => ['fallbacks' => ['en']],
            'default_locale' => 'en',
            'rate_limiter' => ['sending' => ['policy' => 'fixed_window', 'limit' => 20, 'interval' => '1 hour', 'lock_factory' => null, 'storage_service' => InMemoryStorage::class]],
        ]);
        $container->extension('doctrine', [
            'dbal' => ['url' => 'sqlite:///:memory:'],
            'orm' => ['mappings' => ['TestApp' => [
                'type' => 'attribute',
                'is_bundle' => false,
                'dir' => __DIR__.'/Entity',
                'prefix' => 'Stijnhau\MessagingBundle\Tests\App\Entity',
            ]]],
        ]);
        $container->extension('stijnhau_messaging', [
            'user_class' => User::class,
            'message_class' => Message::class,
            'per_page' => 2,
            'body_max_length' => 100,
            'block_class' => Block::class,
            'block_both_ways' => $this->bothWays,
            // The one-way variant also covers the default: no limit.
            'limiter' => $this->bothWays ? 'sending' : null,
        ]);
        $services = $container->services();
        $services->set(Guards::class)->public()->autoconfigure();
        $services->set(InMemoryStorage::class);
        // The bundle's services are private and unused here, so they'd be removed.
        $services->alias('test.'.Mailbox::class, Mailbox::class)->public();
        $services->alias('test.'.MailboxReader::class, MailboxReader::class)->public();
        $services->alias('test.'.BlockList::class, BlockList::class)->public();
        $services->set('clock', MockClock::class)->args(['2026-01-01 12:00:00'])->public();
    }
}
