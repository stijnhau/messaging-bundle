<?php

declare(strict_types=1);

namespace Stijnhau\MessagingBundle\Exception;

use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * A message refused by one of the bundle's own rules. The message is a key
 * in the `stijnhau_messaging` translation domain: translate it with
 * `$e->trans($translator)`, or hand the exception to a `|trans` filter.
 * (Send guards may throw the app's own exceptions instead.)
 */
final class MessagingException extends \DomainException implements TranslatableInterface
{
    public const string DOMAIN = 'stijnhau_messaging';

    /**
     * @param array<string, string|int> $parameters
     */
    public function __construct(string $key, private readonly array $parameters = [])
    {
        parent::__construct($key);
    }

    public static function toSelf(): self
    {
        return new self('error.to_self');
    }

    public static function emptyFields(): self
    {
        return new self('error.empty_fields');
    }

    public static function subjectTooLong(): self
    {
        return new self('error.subject_too_long');
    }

    public static function bodyTooLong(): self
    {
        return new self('error.body_too_long');
    }

    public static function sendingTooFast(): self
    {
        return new self('error.sending_too_fast');
    }

    public static function blocked(): self
    {
        return new self('error.blocked');
    }

    public static function blockSelf(): self
    {
        return new self('error.block_self');
    }

    public function getKey(): string
    {
        return $this->getMessage();
    }

    /**
     * @return array<string, string|int>
     */
    public function getParameters(): array
    {
        return $this->parameters;
    }

    public function trans(TranslatorInterface $translator, ?string $locale = null): string
    {
        return $translator->trans($this->getMessage(), $this->parameters, self::DOMAIN, $locale);
    }
}
