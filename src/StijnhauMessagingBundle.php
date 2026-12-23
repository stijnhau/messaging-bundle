<?php

declare(strict_types=1);

namespace Stijnhau\MessagingBundle;

use Stijnhau\MessagingBundle\Model\AbstractBlock;
use Stijnhau\MessagingBundle\Model\AbstractMessage;
use Stijnhau\MessagingBundle\Model\MessageInterface;
use Stijnhau\MessagingBundle\Model\MessageParticipantInterface;
use Stijnhau\MessagingBundle\Query\MailboxReader;
use Stijnhau\MessagingBundle\Security\BlockSendGuard;
use Stijnhau\MessagingBundle\Security\MessageRetentionInterface;
use Stijnhau\MessagingBundle\Security\RateLimitSendGuard;
use Stijnhau\MessagingBundle\Security\SendGuardInterface;
use Stijnhau\MessagingBundle\Service\BlockList;
use Stijnhau\MessagingBundle\Service\ContentPolicy;
use Stijnhau\MessagingBundle\Service\Mailbox;
use Stijnhau\MessagingBundle\Service\RichTextSanitizer;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;

use function Symfony\Component\DependencyInjection\Loader\Configurator\service;
use function Symfony\Component\DependencyInjection\Loader\Configurator\tagged_iterator;

/**
 * stijnhau_messaging:
 *     user_class: App\Entity\User          # implements MessageParticipantInterface
 *     message_class: App\Entity\Message    # extends AbstractMessage
 *     per_page: 20
 *     subject_max_length: 150              # at most 150 (the column)
 *     subject_required: true
 *     body_max_length: 4000                # sanitized HTML length
 *     purge_when_deleted_by_both: true
 *     sanitizer: ~                         # an HtmlSanitizerInterface service id; default: safe elements
 *     block_class: ~                       # extends AbstractBlock; default: no block list
 *     block_both_ways: true                # false: only the blocked user can't write
 *     limiter: ~                           # a framework.rate_limiter name: messages sent per user
 */
final class StijnhauMessagingBundle extends AbstractBundle
{
    protected string $extensionAlias = 'stijnhau_messaging';

    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->scalarNode('user_class')->isRequired()->cannotBeEmpty()->end()
                ->scalarNode('message_class')->isRequired()->cannotBeEmpty()->end()
                ->integerNode('per_page')->defaultValue(20)->min(1)->end()
                ->integerNode('subject_max_length')->defaultValue(AbstractMessage::SUBJECT_MAX_LENGTH)->min(1)->max(AbstractMessage::SUBJECT_MAX_LENGTH)->end()
                ->booleanNode('subject_required')->defaultTrue()->end()
                ->integerNode('body_max_length')->defaultValue(4000)->min(1)->end()
                ->booleanNode('purge_when_deleted_by_both')->defaultTrue()->end()
                ->scalarNode('sanitizer')->defaultNull()->end()
                ->scalarNode('block_class')->defaultNull()->end()
                ->booleanNode('block_both_ways')->defaultTrue()->end()
                ->scalarNode('limiter')->defaultNull()->end()
            ->end();
    }

    public function prependExtension(ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $resolve = [];
        foreach ($builder->getExtensionConfig($this->extensionAlias) as $config) {
            if (isset($config['user_class'])) {
                $resolve[MessageParticipantInterface::class] = $config['user_class'];
            }
            if (isset($config['message_class'])) {
                $resolve[MessageInterface::class] = $config['message_class'];
            }
        }

        $builder->prependExtensionConfig('doctrine', ['orm' => [
            'resolve_target_entities' => $resolve,
            'mappings' => [
                'StijnhauMessagingBundle' => [
                    'type' => 'attribute',
                    'is_bundle' => false,
                    'dir' => __DIR__.'/Model',
                    'prefix' => 'Stijnhau\MessagingBundle\Model',
                ],
            ],
        ]]);
    }

    /**
     * @param array<string, mixed> $config
     */
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        if (class_exists($config['message_class']) && !is_subclass_of($config['message_class'], AbstractMessage::class)) {
            throw new \InvalidArgumentException(\sprintf('stijnhau_messaging.message_class (%s) must extend %s.', $config['message_class'], AbstractMessage::class));
        }

        if (null !== $config['block_class'] && !is_subclass_of($config['block_class'], AbstractBlock::class)) {
            throw new \InvalidArgumentException(\sprintf('stijnhau_messaging.block_class (%s) must extend %s.', $config['block_class'], AbstractBlock::class));
        }

        $builder->registerForAutoconfiguration(SendGuardInterface::class)->addTag('stijnhau_messaging.send_guard');
        $builder->registerForAutoconfiguration(MessageRetentionInterface::class)->addTag('stijnhau_messaging.retention');

        $services = $container->services()->defaults()->private();

        $services->set('stijnhau_messaging.sanitizer', RichTextSanitizer::class)
            ->args([null !== $config['sanitizer'] ? service($config['sanitizer']) : null]);
        $services->alias(RichTextSanitizer::class, 'stijnhau_messaging.sanitizer');

        $services->set(ContentPolicy::class)
            ->args([service('stijnhau_messaging.sanitizer'), $config['subject_max_length'], $config['body_max_length'], $config['subject_required']]);

        $services->set(MailboxReader::class)
            ->args([service('doctrine.orm.entity_manager'), $config['message_class'], $config['per_page']]);

        if (null !== $config['block_class']) {
            $services->set(BlockList::class)
                ->args([service('doctrine.orm.entity_manager'), service('clock'), $config['block_class']]);
            $services->set(BlockSendGuard::class)
                ->args([service(BlockList::class), $config['block_both_ways']])
                ->tag('stijnhau_messaging.send_guard', ['priority' => -100]);
        }

        if (null !== $config['limiter']) {
            $services->set(RateLimitSendGuard::class)
                ->args([service('limiter.'.$config['limiter'])])
                ->tag('stijnhau_messaging.send_guard', ['priority' => -200]);
        }

        $services->set(Mailbox::class)
            ->args([
                service('doctrine.orm.entity_manager'),
                service(ContentPolicy::class),
                service('clock'),
                tagged_iterator('stijnhau_messaging.send_guard'),
                tagged_iterator('stijnhau_messaging.retention'),
                $config['message_class'],
                $config['purge_when_deleted_by_both'],
                service('event_dispatcher')->nullOnInvalid(),
            ]);
    }
}
